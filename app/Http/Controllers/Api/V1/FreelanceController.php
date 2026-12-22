<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Freelance\Enums\InvoiceStatus;
use App\Domain\Freelance\Models\Client;
use App\Domain\Freelance\Models\Invoice;
use App\Domain\Freelance\Models\InvoiceItem;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class FreelanceController extends Controller
{
    public function clients(): JsonResponse
    {
        Gate::authorize('viewAny', Client::class);

        $data = Client::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Client $c): array => $this->serializeClient($c));

        return response()->json(['data' => $data]);
    }

    public function storeClient(Request $request): JsonResponse
    {
        Gate::authorize('create', Client::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'company' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $client = Client::query()->create($validated);

        return response()->json(['data' => $this->serializeClient($client)], 201);
    }

    public function updateClient(Request $request, Client $client): JsonResponse
    {
        Gate::authorize('update', $client);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'company' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $client->fill($validated)->save();

        return response()->json(['data' => $this->serializeClient($client)]);
    }

    public function destroyClient(Client $client): JsonResponse
    {
        Gate::authorize('delete', $client);

        $client->delete();

        return response()->json(['data' => ['message' => 'Client deleted successfully.']]);
    }

    public function invoices(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Invoice::class);

        $query = Invoice::query()->with(['client', 'items'])->orderByDesc('issued_on')->orderByDesc('id');

        if ($request->filled('filter.status')) {
            $query->where('status', (string) $request->input('filter.status'));
        }

        $data = $query->get()->map(fn (Invoice $inv): array => $this->serializeInvoice($inv));

        return response()->json(['data' => $data]);
    }

    public function storeInvoice(Request $request): JsonResponse
    {
        Gate::authorize('create', Invoice::class);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'client_id' => ['required', 'string', 'ulid'],
            'invoice_number' => [
                'required',
                'string',
                'max:60',
                Rule::unique('invoices', 'invoice_number')->where('user_id', $user->id),
            ],
            'issued_on' => ['required', 'date_format:Y-m-d'],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:issued_on'],
            'tax_amount' => ['sometimes', 'integer', 'min:0', 'max:'.Money::MAX_PAISE],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:200'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price_amount' => ['required', 'integer', 'min:0', 'max:'.Money::MAX_PAISE],
        ]);

        $client = Client::query()
            ->where('user_id', $user->id)
            ->where('ulid', $validated['client_id'])
            ->first();

        if (! $client instanceof Client) {
            throw ValidationException::withMessages([
                'client_id' => ['The selected client is invalid.'],
            ]);
        }

        $invoice = DB::transaction(function () use ($validated, $client): Invoice {
            $subtotal = 0;
            $itemRows = [];

            foreach ($validated['items'] as $item) {
                $qty = (int) $item['quantity'];
                $unit = (int) $item['unit_price_amount'];
                $lineTotal = $qty * $unit;
                $subtotal += $lineTotal;

                $itemRows[] = [
                    'ulid' => (string) Str::ulid(),
                    'description' => $item['description'],
                    'quantity' => $qty,
                    'unit_price_amount' => $unit,
                    'total_amount' => $lineTotal,
                ];
            }

            $tax = (int) ($validated['tax_amount'] ?? 0);

            $invoice = Invoice::query()->create([
                'client_id' => $client->id,
                'invoice_number' => $validated['invoice_number'],
                'issued_on' => $validated['issued_on'],
                'due_on' => $validated['due_on'],
                'status' => InvoiceStatus::Draft,
                'subtotal_amount' => $subtotal,
                'tax_amount' => $tax,
                'total_amount' => $subtotal + $tax,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($itemRows as $row) {
                InvoiceItem::query()->create([
                    ...$row,
                    'invoice_id' => $invoice->id,
                ]);
            }

            return $invoice->load(['client', 'items']);
        });

        return response()->json(['data' => $this->serializeInvoice($invoice)], 201);
    }

    public function showInvoice(Invoice $invoice): JsonResponse
    {
        Gate::authorize('view', $invoice);

        return response()->json([
            'data' => $this->serializeInvoice($invoice->load(['client', 'items'])),
        ]);
    }

    public function updateInvoice(Request $request, Invoice $invoice): JsonResponse
    {
        Gate::authorize('update', $invoice);

        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::enum(InvoiceStatus::class)],
            'due_on' => ['sometimes', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $invoice->fill($validated)->save();

        return response()->json([
            'data' => $this->serializeInvoice($invoice->load(['client', 'items'])),
        ]);
    }

    public function markPaid(Request $request, Invoice $invoice): JsonResponse
    {
        Gate::authorize('update', $invoice);

        $validated = $request->validate([
            'paid_on' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));

        $invoice->forceFill([
            'status' => InvoiceStatus::Paid,
            'paid_on' => $validated['paid_on'] ?? now($timezone)->toDateString(),
        ])->save();

        return response()->json([
            'data' => $this->serializeInvoice($invoice->load(['client', 'items'])),
        ]);
    }

    public function destroyInvoice(Invoice $invoice): JsonResponse
    {
        Gate::authorize('delete', $invoice);

        $invoice->delete();

        return response()->json(['data' => ['message' => 'Invoice deleted successfully.']]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeClient(Client $client): array
    {
        return [
            'id' => $client->ulid,
            'name' => $client->name,
            'email' => $client->email,
            'company' => $client->company,
            'notes' => $client->notes,
            'created_at' => $client->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $client->updated_at?->utc()->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeInvoice(Invoice $invoice): array
    {
        return [
            'id' => $invoice->ulid,
            'invoice_number' => $invoice->invoice_number,
            'client' => [
                'id' => $invoice->client->ulid,
                'name' => $invoice->client->name,
                'company' => $invoice->client->company,
            ],
            'issued_on' => $invoice->issued_on->format('Y-m-d'),
            'due_on' => $invoice->due_on->format('Y-m-d'),
            'paid_on' => $invoice->paid_on?->format('Y-m-d'),
            'status' => $invoice->status->value,
            'subtotal_amount' => $invoice->subtotal_amount,
            'tax_amount' => $invoice->tax_amount,
            'total_amount' => $invoice->total_amount,
            'notes' => $invoice->notes,
            'items' => $invoice->items->map(fn (InvoiceItem $item): array => [
                'id' => $item->ulid,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_price_amount' => $item->unit_price_amount,
                'total_amount' => $item->total_amount,
            ])->all(),
        ];
    }
}
