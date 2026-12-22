<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Savings;

use App\Domain\Savings\Enums\SavingsGoalStatus;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateSavingsGoalRequest extends FormRequest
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
            'name' => ['sometimes', 'string', 'max:120'],
            'target_amount' => ['sometimes', 'integer', 'min:1', 'max:'.Money::MAX_PAISE],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'string', Rule::enum(SavingsGoalStatus::class)],
        ];
    }
}
