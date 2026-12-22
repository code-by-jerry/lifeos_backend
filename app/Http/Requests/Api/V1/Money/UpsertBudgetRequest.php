<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Money;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

final class UpsertBudgetRequest extends FormRequest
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
            'limit_amount' => ['required', 'integer', 'min:1', 'max:'.Money::MAX_PAISE],
        ];
    }
}
