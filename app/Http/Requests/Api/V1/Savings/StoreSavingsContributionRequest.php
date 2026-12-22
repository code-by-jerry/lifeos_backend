<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Savings;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

final class StoreSavingsContributionRequest extends FormRequest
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
            'contributed_on' => ['required', 'date_format:Y-m-d'],
            'account_id' => ['nullable', 'string', 'ulid'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
