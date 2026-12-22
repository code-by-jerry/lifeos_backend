<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Domain\Money\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Account
 */
final class AccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'type' => $this->type->value,
            'opening_balance' => $this->opening_balance,
            'balance' => $this->balance ?? $this->opening_balance,
            'is_archived' => $this->is_archived,
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->utc()->toIso8601ZuluString(),
            'deleted_at' => $this->deleted_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
