<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Domain\Planner\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Task
 */
final class TaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'title' => $this->title,
            'notes' => $this->notes,
            'due_at' => $this->due_at?->utc()->toIso8601ZuluString(),
            'priority' => $this->priority->value,
            'status' => $this->status->value,
            'completed_at' => $this->completed_at?->utc()->toIso8601ZuluString(),
            'recurrence_rule' => $this->recurrence_rule,
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->utc()->toIso8601ZuluString(),
            'deleted_at' => $this->deleted_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
