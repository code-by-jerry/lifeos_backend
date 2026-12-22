<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Savings;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

final class StoreSavingsGoalRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'target_amount' => ['required', 'integer', 'min:1', 'max:'.Money::MAX_PAISE],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
