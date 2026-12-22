<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\Enums\PaymentMethod;
use App\Domain\Money\Enums\TransactionSource;
use App\Domain\Money\Enums\TransactionType;
use App\Domain\Money\Enums\UpiApp;
use App\Domain\Money\Import\CategoryAutoMatcher;
use App\Domain\Money\Import\StatementParser;
use App\Domain\Money\Models\Account;
use App\Domain\Money\Models\Category;
use App\Domain\Money\Models\Transaction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class StatementImportController extends Controller
{
    public function preview(
        Request $request,
        StatementParser $parser,
        CategoryAutoMatcher $matcher,
    ): JsonResponse {
        Gate::authorize('create', Transaction::class);

        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,csv,txt', 'max:10240'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $contents = (string) file_get_contents($file->getRealPath());

        try {
            $parsed = $extension === 'pdf'
                ? $parser->parsePdf($contents)
                : $parser->parseCsv($contents);
        } catch (\Throwable $e) {
            Log::warning('Statement import parse failed', [
                'extension' => $extension,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => [
                    'code' => 'validation_failed',
                    'message' => 'Could not parse this file. Make sure it is an unlocked Google Pay PDF, Paytm PDF, or valid CSV.',
                ],
            ], 422);
        }

        $categories = Category::query()->where('user_id', $user->id)->get();
        $accounts = Account::query()->where('user_id', $user->id)->where('is_archived', false)->get();

        $refs = array_values(array_filter(array_map(
            fn (array $r): ?string => isset($r['reference_id']) ? (string) $r['reference_id'] : null,
            $parsed['rows'],
        )));

        $existingRefs = $refs !== []
            ? Transaction::query()
                ->where('user_id', $user->id)
                ->whereIn('reference_id', $refs)
                ->pluck('reference_id')
                ->all()
            : [];
        $existingRefSet = array_flip(array_map('strval', $existingRefs));

        $seenInFile = [];
        $enrichedRows = [];
        $detectedAccountCounts = [];
        $detectedAccountMatches = [];

        foreach ($parsed['rows'] as $row) {
            $ref = isset($row['reference_id']) ? (string) $row['reference_id'] : '';
            $isDuplicate = $ref !== '' && (isset($existingRefSet[$ref]) || isset($seenInFile[$ref]));
            if ($ref !== '') {
                $seenInFile[$ref] = true;
            }

            $suggestedCategory = $matcher->match(
                $categories,
                (string) ($row['merchant'] ?? ''),
                (string) $row['type'],
                isset($row['tag']) ? (string) $row['tag'] : null,
            );

            $suggestedAccountId = null;
            $rawHint = isset($row['account_hint']) ? trim((string) $row['account_hint']) : '';
            if ($rawHint !== '') {
                $cleanHint = $this->normalizeAccountHint($rawHint);
                $matchedAccount = $this->matchAccountByHint($accounts, $cleanHint);
                $suggestedAccountId = $matchedAccount?->ulid;

                if ($cleanHint !== '' && strtolower($cleanHint) !== 'other upi app') {
                    $detectedAccountCounts[$cleanHint] = ($detectedAccountCounts[$cleanHint] ?? 0) + 1;
                    $detectedAccountMatches[$cleanHint] = $suggestedAccountId;
                }
            }

            $enrichedRows[] = [
                ...$row,
                'suggested_category_id' => $suggestedCategory?->ulid,
                'suggested_account_id' => $suggestedAccountId,
                'is_duplicate' => $isDuplicate,
            ];
        }

        $detectedAccounts = [];
        foreach ($detectedAccountCounts as $hint => $count) {
            $detectedAccounts[] = [
                'hint' => $hint,
                'row_count' => $count,
                'suggested_account_id' => $detectedAccountMatches[$hint] ?? null,
            ];
        }

        $duplicateCount = count(array_filter($enrichedRows, fn (array $r): bool => $r['is_duplicate']));

        return response()->json([
            'data' => [
                'source_app' => $parsed['source_app'],
                'page_count' => $parsed['page_count'] ?? 0,
                'has_text' => $parsed['has_text'] ?? true,
                'total_rows' => count($enrichedRows),
                'duplicate_count' => $duplicateCount,
                'ready_count' => count($enrichedRows) - $duplicateCount,
                'detected_accounts' => $detectedAccounts,
                'rows' => $enrichedRows,
            ],
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        Gate::authorize('create', Transaction::class);

        $validated = $request->validate([
            'account_id' => ['nullable', 'string', 'ulid'],
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*.account_id' => ['nullable', 'string', 'ulid'],
            'rows.*.occurred_on' => ['required', 'date_format:Y-m-d'],
            'rows.*.type' => ['required', 'string', Rule::in(['income', 'expense'])],
            'rows.*.amount' => ['required', 'integer', 'min:1', 'max:'.Money::MAX_PAISE],
            'rows.*.category_id' => ['nullable', 'string', 'ulid'],
            'rows.*.payment_method' => ['nullable', 'string', Rule::enum(PaymentMethod::class)],
            'rows.*.upi_app' => ['nullable', 'string', Rule::enum(UpiApp::class)],
            'rows.*.merchant' => ['nullable', 'string', 'max:120'],
            'rows.*.reference_id' => ['nullable', 'string', 'max:100'],
            'rows.*.note' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $accountMap = Account::query()
            ->where('user_id', $user->id)
            ->pluck('id', 'ulid')
            ->all();

        $fallbackAccountUlid = isset($validated['account_id']) ? (string) $validated['account_id'] : null;
        if ($fallbackAccountUlid !== null && ! isset($accountMap[$fallbackAccountUlid])) {
            throw ValidationException::withMessages([
                'account_id' => ['The selected account is invalid.'],
            ]);
        }

        // Validate every row resolves to an owned account before inserting anything.
        $resolvedAccountIds = [];
        foreach ($validated['rows'] as $idx => $row) {
            $rowAccountUlid = isset($row['account_id']) && trim((string) $row['account_id']) !== ''
                ? trim((string) $row['account_id'])
                : $fallbackAccountUlid;

            if ($rowAccountUlid === null || ! isset($accountMap[$rowAccountUlid])) {
                throw ValidationException::withMessages([
                    "rows.{$idx}.account_id" => ['Each row must specify a valid account.'],
                ]);
            }

            $resolvedAccountIds[$idx] = (int) $accountMap[$rowAccountUlid];
        }

        $categoryMap = Category::query()
            ->where('user_id', $user->id)
            ->pluck('id', 'ulid')
            ->all();

        $result = DB::transaction(function () use ($user, $resolvedAccountIds, $categoryMap, $validated): array {
            $imported = 0;
            $skipped = 0;

            foreach ($validated['rows'] as $idx => $row) {
                $ref = isset($row['reference_id']) && trim((string) $row['reference_id']) !== ''
                    ? trim((string) $row['reference_id'])
                    : null;

                if ($ref !== null) {
                    $exists = Transaction::query()
                        ->where('user_id', $user->id)
                        ->where('reference_id', $ref)
                        ->exists();

                    if ($exists) {
                        $skipped++;

                        continue;
                    }
                }

                $categoryId = null;
                if (! empty($row['category_id']) && isset($categoryMap[$row['category_id']])) {
                    $categoryId = (int) $categoryMap[$row['category_id']];
                }

                $paymentMethod = isset($row['payment_method'])
                    ? PaymentMethod::from((string) $row['payment_method'])
                    : null;

                Transaction::query()->create([
                    'account_id' => $resolvedAccountIds[$idx],
                    'category_id' => $categoryId,
                    'type' => TransactionType::from((string) $row['type']),
                    'amount' => (int) $row['amount'],
                    'occurred_on' => $row['occurred_on'],
                    'source' => TransactionSource::Import,
                    'payment_method' => $paymentMethod,
                    'upi_app' => $paymentMethod === PaymentMethod::Upi && isset($row['upi_app'])
                        ? UpiApp::from((string) $row['upi_app'])
                        : null,
                    'merchant' => $row['merchant'] ?? null,
                    'reference_id' => $ref,
                    'note' => $row['note'] ?? null,
                ]);

                $imported++;
            }

            return ['imported' => $imported, 'skipped' => $skipped];
        });

        return response()->json([
            'data' => [
                'imported_count' => $result['imported'],
                'skipped_count' => $result['skipped'],
            ],
        ], 201);
    }

    private function normalizeAccountHint(string $rawHint): string
    {
        $clean = preg_replace('/^Paid\s+(?:by|to)\s+/i', '', trim($rawHint)) ?? trim($rawHint);
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;

        return substr(trim($clean), 0, 80);
    }

    /**
     * Match a parsed statement bank hint against the user's accounts by:
     * 1) exact last-4 digits match,
     * 2) normalized name substring match (excluding Cash unless explicit),
     * 3) bank brand + 2-digit suffix match (for Paytm masked suffixes).
     *
     * @param  Collection<int, Account>  $accounts
     */
    private function matchAccountByHint(Collection $accounts, string $hint): ?Account
    {
        $hintLower = strtolower($hint);
        if ($hintLower === '' || $hintLower === 'other upi app') {
            return null;
        }

        // 1. Exact 4-digit suffix match (e.g. "Demo Bank 1234" matches "Demo 1234").
        if (preg_match('/\b(\d{4})\b/', $hint, $digitMatch) === 1) {
            $last4 = $digitMatch[1];
            $byLast4 = $accounts->first(
                fn (Account $a): bool => preg_match('/\b'.preg_quote($last4, '/').'\b/', $a->name) === 1,
            );
            if ($byLast4 instanceof Account) {
                return $byLast4;
            }
        }

        // 2. Direct name substring match.
        $byName = $accounts->first(function (Account $a) use ($hintLower): bool {
            $nameLower = strtolower(trim($a->name));
            if ($nameLower === '' || ($nameLower === 'cash' && $hintLower !== 'cash')) {
                return false;
            }

            return str_contains($hintLower, $nameLower) || str_contains($nameLower, $hintLower);
        });
        if ($byName instanceof Account) {
            return $byName;
        }

        // 3. Bank brand word + 2-digit suffix match (e.g. "HDFC Bank - 42" matches "HDFC Bank 1242").
        if (preg_match('/\b(idfc|union|hdfc|icici|sbi|axis|kotak)\b/i', $hint, $brandMatch) === 1
            && preg_match('/(\d{2})\s*$/', $hint, $tailMatch) === 1
        ) {
            $brand = strtolower($brandMatch[1]);
            $tail = $tailMatch[1];
            $byBrandTail = $accounts->first(
                fn (Account $a): bool => str_contains(strtolower($a->name), $brand)
                    && preg_match('/'.preg_quote($tail, '/').'\b/', $a->name) === 1,
            );
            if ($byBrandTail instanceof Account) {
                return $byBrandTail;
            }
        }

        return null;
    }
}
