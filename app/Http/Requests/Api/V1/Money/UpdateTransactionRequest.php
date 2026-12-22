<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Money;

use App\Domain\Money\Enums\PaymentMethod;
use App\Domain\Money\Enums\TransactionType;
use App\Domain\Money\Enums\UpiApp;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTransactionRequest extends FormRequest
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
            'account_id' => ['sometimes', 'string', 'ulid'],
            'transfer_account_id' => ['nullable', 'string', 'ulid'],
            'category_id' => ['nullable', 'string', 'ulid'],
            'type' => ['sometimes', 'string', Rule::enum(TransactionType::class)],
            'amount' => ['sometimes', 'integer', 'min:1', 'max:'.Money::MAX_PAISE],
            'occurred_on' => ['sometimes', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['nullable', 'string', Rule::enum(PaymentMethod::class)],
            'upi_app' => ['nullable', 'string', Rule::enum(UpiApp::class)],
            'merchant' => ['nullable', 'string', 'max:120'],
            'reference_id' => ['nullable', 'string', 'max:100'],
        ];
    }
}
