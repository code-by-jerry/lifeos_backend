<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Domain\Money\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Transaction
 */
final class TransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'type' => $this->type->value,
            'amount' => $this->amount,
            'occurred_on' => $this->occurred_on->format('Y-m-d'),
            'note' => $this->note,
            'source' => $this->source->value,
            'payment_method' => $this->payment_method?->value,
            'upi_app' => $this->upi_app?->value,
            'merchant' => $this->merchant,
            'reference_id' => $this->reference_id,
            'is_linked' => $this->isLinked(),
            'account' => $this->whenLoaded('account', fn (): array => [
                'id' => $this->account->ulid,
                'name' => $this->account->name,
                'type' => $this->account->type->value,
            ]),
            'transfer_account' => $this->whenLoaded('transferAccount', fn (): ?array => $this->transferAccount !== null ? [
                'id' => $this->transferAccount->ulid,
                'name' => $this->transferAccount->name,
                'type' => $this->transferAccount->type->value,
            ] : null),
            'category' => $this->whenLoaded('category', fn (): ?array => $this->category !== null ? [
                'id' => $this->category->ulid,
                'name' => $this->category->name,
                'type' => $this->category->type->value,
                'icon' => $this->category->icon,
                'color' => $this->category->color,
            ] : null),
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->utc()->toIso8601ZuluString(),
            'deleted_at' => $this->deleted_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
