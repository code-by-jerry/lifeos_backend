<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Money;

use App\Domain\Money\Enums\AccountType;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateAccountRequest extends FormRequest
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
            'name' => ['sometimes', 'string', 'max:100'],
            'type' => ['sometimes', 'string', Rule::enum(AccountType::class)],
            'opening_balance' => ['sometimes', 'integer', 'min:-'.Money::MAX_PAISE, 'max:'.Money::MAX_PAISE],
            'is_archived' => ['sometimes', 'boolean'],
        ];
    }
}
