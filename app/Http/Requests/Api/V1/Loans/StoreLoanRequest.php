<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Loans;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

final class StoreLoanRequest extends FormRequest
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
            'lender' => ['required', 'string', 'max:120'],
            'principal' => ['required', 'integer', 'min:1', 'max:'.Money::MAX_PAISE],
            'interest_rate_bps' => ['required', 'integer', 'min:0', 'max:10000'],
            'emi_amount' => ['sometimes', 'integer', 'min:1', 'max:'.Money::MAX_PAISE],
            'emi_day' => ['required', 'integer', 'min:1', 'max:31'],
            'tenure_months' => ['required', 'integer', 'min:1', 'max:600'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
