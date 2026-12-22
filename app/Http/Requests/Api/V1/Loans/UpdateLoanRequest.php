<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Loans;

use App\Domain\Loans\Enums\LoanStatus;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateLoanRequest extends FormRequest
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
            'lender' => ['sometimes', 'string', 'max:120'],
            'emi_amount' => ['sometimes', 'integer', 'min:1', 'max:'.Money::MAX_PAISE],
            'emi_day' => ['sometimes', 'integer', 'min:1', 'max:31'],
            'status' => ['sometimes', 'string', Rule::enum(LoanStatus::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
