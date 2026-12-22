<?php

declare(strict_types=1);

namespace App\Domain\Money\Actions;

use App\Domain\Money\Enums\PaymentMethod;
use App\Domain\Money\Enums\TransactionSource;
use App\Domain\Money\Enums\TransactionType;
use App\Domain\Money\Enums\UpiApp;
use App\Domain\Money\Models\Account;
use App\Domain\Money\Models\Category;
use App\Domain\Money\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateTransaction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $user, array $data): Transaction
    {
        return DB::transaction(function () use ($user, $data): Transaction {
            $type = TransactionType::from((string) $data['type']);

            $account = Account::query()
                ->where('user_id', $user->id)
                ->where('ulid', $data['account_id'])
                ->first();

            if (! $account instanceof Account) {
                throw ValidationException::withMessages([
                    'account_id' => ['The selected account is invalid.'],
                ]);
            }

            $transferAccountId = null;
            $categoryId = null;

            if ($type === TransactionType::Transfer) {
                if (empty($data['transfer_account_id'])) {
                    throw ValidationException::withMessages([
                        'transfer_account_id' => ['A destination account is required for transfers.'],
                    ]);
                }

                $transferAccount = Account::query()
                    ->where('user_id', $user->id)
                    ->where('ulid', $data['transfer_account_id'])
                    ->first();

                if (! $transferAccount instanceof Account || $transferAccount->id === $account->id) {
                    throw ValidationException::withMessages([
                        'transfer_account_id' => ['Transfers must go to a different valid account.'],
                    ]);
                }

                $transferAccountId = $transferAccount->id;
            } elseif (! empty($data['category_id'])) {
                $category = Category::query()
                    ->where('user_id', $user->id)
                    ->where('ulid', $data['category_id'])
                    ->first();

                if (! $category instanceof Category) {
                    throw ValidationException::withMessages([
                        'category_id' => ['The selected category is invalid.'],
                    ]);
                }

                $categoryId = $category->id;
            }

            $transaction = new Transaction;
            $transaction->user_id = $user->id;
            $transaction->account_id = $account->id;
            $transaction->transfer_account_id = $transferAccountId;
            $transaction->category_id = $categoryId;
            $transaction->type = $type;
            $transaction->amount = (int) $data['amount'];
            $transaction->occurred_on = $data['occurred_on'];
            $transaction->note = $data['note'] ?? null;
            $paymentMethod = isset($data['payment_method'])
                ? PaymentMethod::from((string) $data['payment_method'])
                : null;
            $transaction->payment_method = $paymentMethod;
            $transaction->upi_app = $paymentMethod === PaymentMethod::Upi && isset($data['upi_app'])
                ? UpiApp::from((string) $data['upi_app'])
                : null;
            $transaction->merchant = isset($data['merchant']) && trim((string) $data['merchant']) !== ''
                ? trim((string) $data['merchant'])
                : null;
            $transaction->reference_id = isset($data['reference_id']) && trim((string) $data['reference_id']) !== ''
                ? trim((string) $data['reference_id'])
                : null;
            $transaction->source = isset($data['source'])
                ? TransactionSource::from((string) $data['source'])
                : TransactionSource::Manual;
            $transaction->save();

            return $transaction->load(['account', 'transferAccount', 'category']);
        });
    }
}
