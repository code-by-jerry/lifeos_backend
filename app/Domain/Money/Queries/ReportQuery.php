<?php

declare(strict_types=1);

namespace App\Domain\Money\Queries;

use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Services\AmortizationCalculator;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ReportQuery
{
    public function __construct(
        private readonly BalanceQuery $balanceQuery,
        private readonly AmortizationCalculator $amortizationCalculator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function monthlySummary(User $user, string $month): array
    {
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m', $month)->endOfMonth()->toDateString();

        $totals = DB::table('transactions')
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS expense,
                COUNT(*) AS transaction_count
            ")
            ->where('user_id', $user->id)
            ->whereNull('deleted_at')
            ->whereBetween('occurred_on', [$start, $end])
            ->first();

        $income = (int) ($totals->income ?? 0);
        $expense = (int) ($totals->expense ?? 0);

        return [
            'month' => $month,
            'from' => $start,
            'to' => $end,
            'income_amount' => $income,
            'expense_amount' => $expense,
            'net_amount' => $income - $expense,
            'transaction_count' => (int) ($totals->transaction_count ?? 0),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function spendingByCategory(User $user, string $from, string $to): array
    {
        $rows = DB::table('transactions')
            ->leftJoin('categories', 'transactions.category_id', '=', 'categories.id')
            ->selectRaw('
                categories.ulid AS category_ulid,
                categories.name AS category_name,
                categories.icon AS category_icon,
                categories.color AS category_color,
                SUM(transactions.amount) AS total_amount,
                COUNT(*) AS transaction_count
            ')
            ->where('transactions.user_id', $user->id)
            ->whereNull('transactions.deleted_at')
            ->where('transactions.type', 'expense')
            ->whereBetween('transactions.occurred_on', [$from, $to])
            ->groupBy('categories.ulid', 'categories.name', 'categories.icon', 'categories.color')
            ->orderByDesc('total_amount')
            ->get();

        $results = [];
        foreach ($rows as $row) {
            $results[] = [
                'category' => $row->category_ulid !== null ? [
                    'id' => (string) $row->category_ulid,
                    'name' => (string) $row->category_name,
                    'icon' => $row->category_icon,
                    'color' => $row->category_color,
                ] : null,
                'total_amount' => (int) $row->total_amount,
                'transaction_count' => (int) $row->transaction_count,
            ];
        }

        return $results;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function cashFlow(User $user, string $from, string $to, string $interval): array
    {
        $driver = DB::getDriverName();

        $bucketExpression = match ($driver) {
            'pgsql' => match ($interval) {
                'week' => "to_char(date_trunc('week', occurred_on), 'YYYY-MM-DD')",
                'month' => "to_char(date_trunc('month', occurred_on), 'YYYY-MM')",
                default => "to_char(occurred_on, 'YYYY-MM-DD')",
            },
            default => match ($interval) {
                'week' => "strftime('%Y-%W', occurred_on)",
                'month' => "strftime('%Y-%m', occurred_on)",
                default => "strftime('%Y-%m-%d', occurred_on)",
            },
        };

        $rows = DB::table('transactions')
            ->selectRaw("
                {$bucketExpression} AS period,
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS income_amount,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS expense_amount
            ")
            ->where('user_id', $user->id)
            ->whereNull('deleted_at')
            ->whereIn('type', ['income', 'expense'])
            ->whereBetween('occurred_on', [$from, $to])
            ->groupByRaw($bucketExpression)
            ->orderByRaw($bucketExpression)
            ->get();

        $results = [];
        foreach ($rows as $row) {
            $income = (int) $row->income_amount;
            $expense = (int) $row->expense_amount;

            $results[] = [
                'period' => (string) $row->period,
                'income_amount' => $income,
                'expense_amount' => $expense,
                'net_amount' => $income - $expense,
            ];
        }

        return $results;
    }

    /**
     * @return array<string, mixed>
     */
    public function netWorth(User $user): array
    {
        $accounts = $this->balanceQuery->forUser($user, false);

        $assets = 0;
        $creditLiabilities = 0;

        foreach ($accounts as $account) {
            $balance = $account->balance ?? $account->opening_balance;

            if ($balance >= 0) {
                $assets += $balance;
            } else {
                $creditLiabilities += abs($balance);
            }
        }

        $loanLiabilities = 0;
        $activeLoans = Loan::query()
            ->where('user_id', $user->id)
            ->where('status', LoanStatus::Active)
            ->get();

        foreach ($activeLoans as $loan) {
            $loanLiabilities += $this->amortizationCalculator->outstandingBalance($loan);
        }

        $totalLiabilities = $creditLiabilities + $loanLiabilities;

        return [
            'assets_amount' => $assets,
            'liabilities_amount' => $totalLiabilities,
            'loan_liabilities_amount' => $loanLiabilities,
            'net_worth_amount' => $assets - $totalLiabilities,
            'account_count' => $accounts->count(),
            'active_loan_count' => $activeLoans->count(),
        ];
    }
}
