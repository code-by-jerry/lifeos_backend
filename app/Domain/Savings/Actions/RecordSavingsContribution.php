<?php

declare(strict_types=1);

namespace App\Domain\Savings\Actions;

use App\Domain\Money\Enums\TransactionSource;
use App\Domain\Money\Enums\TransactionType;
use App\Domain\Money\Models\Account;
use App\Domain\Money\Models\Transaction;
use App\Domain\Savings\Enums\SavingsGoalStatus;
use App\Domain\Savings\Models\SavingsContribution;
use App\Domain\Savings\Models\SavingsGoal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RecordSavingsContribution
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $user, SavingsGoal $goal, array $data): SavingsContribution
    {
        return DB::transaction(function () use ($user, $goal, $data): SavingsContribution {
            $amount = (int) $data['amount'];
            $transactionId = null;

            $contribution = new SavingsContribution;
            $contribution->user_id = $user->id;
            $contribution->savings_goal_id = $goal->id;
            $contribution->amount = $amount;
            $contribution->contributed_on = $data['contributed_on'];
            $contribution->note = $data['note'] ?? null;
            $contribution->save();

            if (! empty($data['account_id'])) {
                $account = Account::query()
                    ->where('user_id', $user->id)
                    ->where('ulid', $data['account_id'])
                    ->first();

                if (! $account instanceof Account) {
                    throw ValidationException::withMessages([
                        'account_id' => ['The selected account is invalid.'],
                    ]);
                }

                $transaction = new Transaction;
                $transaction->user_id = $user->id;
                $transaction->account_id = $account->id;
                $transaction->savings_contribution_id = $contribution->id;
                $transaction->type = TransactionType::Expense;
                $transaction->amount = $amount;
                $transaction->occurred_on = $data['contributed_on'];
                $transaction->note = "Savings contribution: {$goal->name}";
                $transaction->source = TransactionSource::Manual;
                $transaction->save();

                $transactionId = $transaction->id;
                $contribution->forceFill(['transaction_id' => $transactionId])->save();
            }

            $totalSaved = (int) $goal->contributions()->sum('amount');

            if ($goal->status === SavingsGoalStatus::Active && $totalSaved >= $goal->target_amount) {
                $goal->forceFill(['status' => SavingsGoalStatus::Achieved])->save();
            }

            return $contribution->load('transaction');
        });
    }
}
