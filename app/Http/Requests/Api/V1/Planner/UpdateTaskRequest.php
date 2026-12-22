<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Planner;

use App\Domain\Planner\Enums\TaskPriority;
use App\Domain\Planner\Enums\TaskStatus;
use App\Domain\Planner\Services\RecurrenceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'due_at' => ['nullable', 'date'],
            'priority' => ['sometimes', 'string', Rule::enum(TaskPriority::class)],
            'status' => ['sometimes', 'string', Rule::enum(TaskStatus::class)],
            'recurrence_rule' => ['nullable', 'string', Rule::in(RecurrenceService::SUPPORTED_RULES)],
        ];
    }
}
