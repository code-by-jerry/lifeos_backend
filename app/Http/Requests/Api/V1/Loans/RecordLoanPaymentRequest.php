<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Loans;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

final class RecordLoanPaymentRequest extends FormRequest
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
            'amount' => ['required', 'integer', 'min:1', 'max:'.Money::MAX_PAISE],
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'account_id' => ['nullable', 'string', 'ulid'],
            'principal_part' => ['sometimes', 'required_with:interest_part', 'integer', 'min:0'],
            'interest_part' => ['sometimes', 'required_with:principal_part', 'integer', 'min:0'],
        ];
    }
}
