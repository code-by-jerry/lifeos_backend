<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\Actions\CreateTransaction;
use App\Domain\Money\Actions\DeleteTransaction;
use App\Domain\Money\Actions\UpdateTransaction;
use App\Domain\Money\Models\Account;
use App\Domain\Money\Models\Category;
use App\Domain\Money\Models\Transaction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Money\StoreTransactionRequest;
use App\Http\Requests\Api\V1\Money\UpdateTransactionRequest;
use App\Http\Resources\Api\V1\TransactionResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

final class TransactionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Transaction::class);

        $perPage = max(1, min(100, (int) $request->integer('per_page', 20)));
        $query = Transaction::query()->with(['account', 'transferAccount', 'category']);

        if ($request->filled('updated_since')) {
            $since = Carbon::parse((string) $request->input('updated_since'))->utc();
            $query->withTrashed()
                ->where('updated_at', '>=', $since)
                ->orderBy('updated_at')
                ->orderBy('id');
        } else {
            $query->orderByDesc('occurred_on')->orderByDesc('id');
        }

        if ($request->filled('filter.type')) {
            $query->where('type', (string) $request->input('filter.type'));
        }

        if ($request->filled('filter.payment_method')) {
            $query->where('payment_method', (string) $request->input('filter.payment_method'));
        }

        if ($request->filled('filter.upi_app')) {
            $query->where('upi_app', (string) $request->input('filter.upi_app'));
        }

        if ($request->filled('q')) {
            $search = trim((string) $request->input('q'));
            $query->whereRaw('LOWER(merchant) LIKE ?', ['%'.strtolower($search).'%']);
        }

        if ($request->filled('filter.account')) {
            $accountUlid = (string) $request->input('filter.account');
            $accountId = Account::query()->where('ulid', $accountUlid)->value('id');

            if ($accountId === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($sub) use ($accountId): void {
                    $sub->where('account_id', $accountId)
                        ->orWhere('transfer_account_id', $accountId);
                });
            }
        }

        if ($request->filled('filter.category')) {
            $categoryUlid = (string) $request->input('filter.category');
            $categoryId = Category::query()->where('ulid', $categoryUlid)->value('id');

            if ($categoryId === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('category_id', $categoryId);
            }
        }

        if ($request->filled('from')) {
            $query->whereDate('occurred_on', '>=', (string) $request->input('from'));
        }

        if ($request->filled('to')) {
            $query->whereDate('occurred_on', '<=', (string) $request->input('to'));
        }

        $paginator = $query->cursorPaginate($perPage);

        return response()->json([
            'data' => TransactionResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'per_page' => $paginator->perPage(),
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    public function store(StoreTransactionRequest $request, CreateTransaction $action): JsonResponse
    {
        Gate::authorize('create', Transaction::class);

        /** @var User $user */
        $user = $request->user();
        $transaction = $action->handle($user, $request->validated());

        return response()->json([
            'data' => TransactionResource::make($transaction)->resolve($request),
        ], 201);
    }

    public function lookups(): JsonResponse
    {
        Gate::authorize('viewAny', Transaction::class);

        $latest = Transaction::query()
            ->with(['account', 'category'])
            ->orderByDesc('id')
            ->first();

        $merchantRows = Transaction::query()
            ->with(['account', 'category'])
            ->whereNotNull('merchant')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $recentMerchants = [];
        $seen = [];

        foreach ($merchantRows as $row) {
            $key = strtolower((string) $row->merchant);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $recentMerchants[] = [
                'merchant' => $row->merchant,
                'type' => $row->type->value,
                'account_id' => $row->account->ulid,
                'category_id' => $row->category?->ulid,
                'payment_method' => $row->payment_method?->value,
                'upi_app' => $row->upi_app?->value,
            ];

            if (count($recentMerchants) >= 25) {
                break;
            }
        }

        return response()->json([
            'data' => [
                'defaults' => $latest instanceof Transaction ? [
                    'account_id' => $latest->account->ulid,
                    'payment_method' => $latest->payment_method?->value,
                    'upi_app' => $latest->upi_app?->value,
                ] : null,
                'recent_merchants' => $recentMerchants,
            ],
        ]);
    }

    public function show(Request $request, Transaction $transaction): JsonResponse
    {
        Gate::authorize('view', $transaction);

        return response()->json([
            'data' => TransactionResource::make(
                $transaction->load(['account', 'transferAccount', 'category']),
            )->resolve($request),
        ]);
    }

    public function update(UpdateTransactionRequest $request, Transaction $transaction, UpdateTransaction $action): JsonResponse
    {
        Gate::authorize('update', $transaction);

        /** @var User $user */
        $user = $request->user();
        $updated = $action->handle($user, $transaction, $request->validated());

        return response()->json([
            'data' => TransactionResource::make($updated)->resolve($request),
        ]);
    }

    public function destroy(Transaction $transaction, DeleteTransaction $action): JsonResponse
    {
        Gate::authorize('delete', $transaction);

        $action->handle($transaction);

        return response()->json([
            'data' => [
                'message' => 'Transaction deleted successfully.',
            ],
        ]);
    }
}
