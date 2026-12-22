<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanPayment;
use App\Domain\Loans\Services\AmortizationCalculator;
use App\Domain\Money\Enums\TransactionSource;
use App\Domain\Money\Enums\TransactionType;
use App\Domain\Money\Models\Account;
use App\Domain\Money\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class RecordLoanPayment
{
    public function __construct(
        private readonly AmortizationCalculator $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $user, Loan $loan, array $data): LoanPayment
    {
        return DB::transaction(function () use ($user, $loan, $data): LoanPayment {
            $outstanding = $this->calculator->outstandingBalance($loan);

            if ($loan->status === LoanStatus::Closed || $outstanding <= 0) {
                throw new ConflictHttpException('This loan is already closed.');
            }

            $amount = (int) $data['amount'];

            if (array_key_exists('interest_part', $data) && array_key_exists('principal_part', $data)) {
                $interestPart = (int) $data['interest_part'];
                $principalPart = (int) $data['principal_part'];

                if ($interestPart + $principalPart !== $amount) {
                    throw ValidationException::withMessages([
                        'amount' => ['Principal part plus interest part must equal the total payment amount.'],
                    ]);
                }
            } else {
                $interestPart = min($amount, $this->calculator->monthlyInterest($outstanding, $loan->interest_rate_bps));
                $principalPart = $amount - $interestPart;
            }

            if ($principalPart > $outstanding) {
                $principalPart = $outstanding;
                $interestPart = $amount - $principalPart;
            }

            $transactionId = null;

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
                $transaction->loan_id = $loan->id;
                $transaction->type = TransactionType::Expense;
                $transaction->amount = $amount;
                $transaction->occurred_on = $data['paid_on'];
                $transaction->note = "Loan EMI payment: {$loan->lender}";
                $transaction->source = TransactionSource::Manual;
                $transaction->save();

                $transactionId = $transaction->id;
            }

            $payment = new LoanPayment;
            $payment->user_id = $user->id;
            $payment->loan_id = $loan->id;
            $payment->transaction_id = $transactionId;
            $payment->paid_on = $data['paid_on'];
            $payment->amount = $amount;
            $payment->principal_part = $principalPart;
            $payment->interest_part = $interestPart;
            $payment->save();

            if ($outstanding - $principalPart <= 0) {
                $loan->forceFill(['status' => LoanStatus::Closed])->save();
            }

            return $payment;
        });
    }
}
