<?php

declare(strict_types=1);

namespace App\Domain\Loans\Services;

use App\Domain\Loans\Enums\PayoffStrategy;
use App\Domain\Loans\Models\Loan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class PayoffPlanner
{
    private const int MAX_SIMULATION_MONTHS = 600; // 50 years safety cap

    public function __construct(
        private readonly AmortizationCalculator $calculator,
    ) {}

    /**
     * Simulate month-by-month payoff across active loans using avalanche or snowball.
     *
     * @param  Collection<int, Loan>  $loans
     * @return array{
     *     strategy: string,
     *     extra_monthly_amount: int,
     *     months_to_payoff: int,
     *     payoff_date: string|null,
     *     total_interest_amount: int,
     *     total_paid_amount: int,
     *     plan: list<array<string, mixed>>
     * }
     */
    public function simulate(
        Collection $loans,
        PayoffStrategy $strategy,
        int $extraMonthlyPaise = 0,
        ?Carbon $startDate = null,
    ): array {
        $states = [];
        foreach ($loans as $loan) {
            $balance = $this->calculator->outstandingBalance($loan);
            if ($balance <= 0) {
                continue;
            }

            $states[] = [
                'id' => $loan->ulid,
                'lender' => $loan->lender,
                'balance' => $balance,
                'rate_bps' => $loan->interest_rate_bps,
                'emi' => $loan->emi_amount,
            ];
        }

        if ($states === []) {
            return [
                'strategy' => $strategy->value,
                'extra_monthly_amount' => $extraMonthlyPaise,
                'months_to_payoff' => 0,
                'payoff_date' => null,
                'total_interest_amount' => 0,
                'total_paid_amount' => 0,
                'plan' => [],
            ];
        }

        $cursor = ($startDate ?? now())->copy()->startOfMonth();
        $totalInterest = 0;
        $totalPaid = 0;
        $plan = [];
        $month = 0;

        while ($month < self::MAX_SIMULATION_MONTHS && $this->hasOpenBalance($states)) {
            $month++;
            $monthDate = $cursor->copy()->addMonthsNoOverflow($month);
            $monthInterest = 0;
            $monthPaid = 0;
            $availableExtra = max(0, $extraMonthlyPaise);

            // Step 1: apply monthly interest & minimum EMI to each active loan.
            foreach ($states as &$state) {
                if ($state['balance'] <= 0) {
                    continue;
                }

                $interest = $this->calculator->monthlyInterest($state['balance'], $state['rate_bps']);
                $due = $state['balance'] + $interest;
                $payment = min($due, $state['emi']);

                if ($payment < $state['emi']) {
                    // Snowball rolled-over minimum from a loan finishing this month.
                    $availableExtra += ($state['emi'] - $payment);
                }

                $principalPaid = max(0, $payment - $interest);
                $state['balance'] = max(0, $state['balance'] - $principalPaid);

                $monthInterest += $interest;
                $monthPaid += $payment;
            }
            unset($state);

            // Step 2: allocate extra budget to target loan per strategy.
            $order = array_keys(array_filter($states, fn (array $s): bool => $s['balance'] > 0));
            usort($order, function (int $a, int $b) use ($states, $strategy): int {
                if ($strategy === PayoffStrategy::Avalanche) {
                    return ($states[$b]['rate_bps'] <=> $states[$a]['rate_bps'])
                        ?: ($states[$a]['balance'] <=> $states[$b]['balance']);
                }

                return ($states[$a]['balance'] <=> $states[$b]['balance'])
                    ?: ($states[$b]['rate_bps'] <=> $states[$a]['rate_bps']);
            });

            foreach ($order as $idx) {
                if ($availableExtra <= 0) {
                    break;
                }

                $extraPayment = min($availableExtra, $states[$idx]['balance']);
                $states[$idx]['balance'] -= $extraPayment;
                $availableExtra -= $extraPayment;
                $monthPaid += $extraPayment;
            }

            $totalInterest += $monthInterest;
            $totalPaid += $monthPaid;

            $remainingTotal = array_sum(array_column($states, 'balance'));

            $plan[] = [
                'month' => $month,
                'date' => $monthDate->format('Y-m'),
                'interest_amount' => $monthInterest,
                'paid_amount' => $monthPaid,
                'remaining_balance' => $remainingTotal,
            ];
        }

        $payoffDate = $plan !== [] ? $plan[count($plan) - 1]['date'] : null;

        return [
            'strategy' => $strategy->value,
            'extra_monthly_amount' => $extraMonthlyPaise,
            'months_to_payoff' => $month,
            'payoff_date' => $payoffDate,
            'total_interest_amount' => $totalInterest,
            'total_paid_amount' => $totalPaid,
            'plan' => $plan,
        ];
    }

    /**
     * @param  list<array{id: string, lender: string, balance: int, rate_bps: int, emi: int}>  $states
     */
    private function hasOpenBalance(array $states): bool
    {
        foreach ($states as $state) {
            if ($state['balance'] > 0) {
                return true;
            }
        }

        return false;
    }
}
