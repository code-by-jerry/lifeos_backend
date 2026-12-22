<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Domain\Money\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
final class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'parent_id' => $this->whenLoaded('parent', fn (): ?string => $this->parent?->ulid),
            'name' => $this->name,
            'type' => $this->type->value,
            'icon' => $this->icon,
            'color' => $this->color,
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
