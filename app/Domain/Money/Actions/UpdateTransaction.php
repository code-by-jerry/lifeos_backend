<?php

declare(strict_types=1);

namespace App\Domain\Money\Actions;

use App\Domain\Money\Enums\PaymentMethod;
use App\Domain\Money\Enums\TransactionType;
use App\Domain\Money\Enums\UpiApp;
use App\Domain\Money\Models\Account;
use App\Domain\Money\Models\Category;
use App\Domain\Money\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class UpdateTransaction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $user, Transaction $transaction, array $data): Transaction
    {
        if ($transaction->isLinked()) {
            throw new ConflictHttpException(
                'This transaction is linked to a loan payment or savings contribution. Edit it from the linked module instead.',
            );
        }

        return DB::transaction(function () use ($user, $transaction, $data): Transaction {
            if (array_key_exists('type', $data)) {
                $transaction->type = TransactionType::from((string) $data['type']);
            }

            if (array_key_exists('account_id', $data)) {
                $account = Account::query()
                    ->where('user_id', $user->id)
                    ->where('ulid', $data['account_id'])
                    ->first();

                if (! $account instanceof Account) {
                    throw ValidationException::withMessages([
                        'account_id' => ['The selected account is invalid.'],
                    ]);
                }

                $transaction->account_id = $account->id;
            }

            if ($transaction->type === TransactionType::Transfer) {
                if (array_key_exists('transfer_account_id', $data)) {
                    $transferAccount = Account::query()
                        ->where('user_id', $user->id)
                        ->where('ulid', $data['transfer_account_id'])
                        ->first();

                    if (! $transferAccount instanceof Account || $transferAccount->id === $transaction->account_id) {
                        throw ValidationException::withMessages([
                            'transfer_account_id' => ['Transfers must go to a different valid account.'],
                        ]);
                    }

                    $transaction->transfer_account_id = $transferAccount->id;
                } elseif ($transaction->transfer_account_id === null || $transaction->transfer_account_id === $transaction->account_id) {
                    throw ValidationException::withMessages([
                        'transfer_account_id' => ['Transfers must go to a different valid account.'],
                    ]);
                }

                $transaction->category_id = null;
            } else {
                $transaction->transfer_account_id = null;

                if (array_key_exists('category_id', $data)) {
                    if ($data['category_id'] === null) {
                        $transaction->category_id = null;
                    } else {
                        $category = Category::query()
                            ->where('user_id', $user->id)
                            ->where('ulid', $data['category_id'])
                            ->first();

                        if (! $category instanceof Category) {
                            throw ValidationException::withMessages([
                                'category_id' => ['The selected category is invalid.'],
                            ]);
                        }

                        $transaction->category_id = $category->id;
                    }
                }
            }

            if (array_key_exists('amount', $data)) {
                $transaction->amount = (int) $data['amount'];
            }

            if (array_key_exists('occurred_on', $data)) {
                $transaction->occurred_on = $data['occurred_on'];
            }

            if (array_key_exists('note', $data)) {
                $transaction->note = $data['note'];
            }

            if (array_key_exists('payment_method', $data)) {
                $transaction->payment_method = $data['payment_method'] !== null
                    ? PaymentMethod::from((string) $data['payment_method'])
                    : null;

                if ($transaction->payment_method !== PaymentMethod::Upi) {
                    $transaction->upi_app = null;
                }
            }

            if (array_key_exists('upi_app', $data) && $transaction->payment_method === PaymentMethod::Upi) {
                $transaction->upi_app = $data['upi_app'] !== null
                    ? UpiApp::from((string) $data['upi_app'])
                    : null;
            }

            if (array_key_exists('merchant', $data)) {
                $merchant = $data['merchant'] !== null ? trim((string) $data['merchant']) : '';
                $transaction->merchant = $merchant !== '' ? $merchant : null;
            }

            if (array_key_exists('reference_id', $data)) {
                $ref = $data['reference_id'] !== null ? trim((string) $data['reference_id']) : '';
                $transaction->reference_id = $ref !== '' ? $ref : null;
            }

            $transaction->save();

            return $transaction->load(['account', 'transferAccount', 'category']);
        });
    }
}
