<?php

declare(strict_types=1);

namespace App\Domain\Loans\Services;

use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Support\Money;
use Illuminate\Support\Carbon;

final class AmortizationCalculator
{
    /**
     * Compute reducing-balance monthly EMI in integer paise.
     */
    public function calculateEmi(int $principalPaise, int $interestRateBps, int $tenureMonths): int
    {
        if ($tenureMonths <= 0 || $principalPaise <= 0) {
            return 0;
        }

        if ($interestRateBps <= 0) {
            return Money::fromPaise($principalPaise)->multiplyAndDivide(1, $tenureMonths)->paise;
        }

        $monthlyRate = $interestRateBps / 10_000 / 12;
        $factor = (1 + $monthlyRate) ** $tenureMonths;
        $emi = $principalPaise * $monthlyRate * $factor / ($factor - 1);

        return (int) round($emi, 0, PHP_ROUND_HALF_UP);
    }

    /**
     * Compute monthly interest in integer paise from an outstanding balance and annual rate in bps.
     */
    public function monthlyInterest(int $balancePaise, int $interestRateBps): int
    {
        if ($balancePaise <= 0 || $interestRateBps <= 0) {
            return 0;
        }

        return Money::fromPaise($balancePaise)->multiplyAndDivide($interestRateBps, 120_000)->paise;
    }

    /**
     * Generate a reducing-balance amortization schedule.
     *
     * @return list<array{
     *     month: int,
     *     due_date: string,
     *     opening_balance: int,
     *     emi_amount: int,
     *     interest_part: int,
     *     principal_part: int,
     *     closing_balance: int
     * }>
     */
    public function schedule(Loan $loan): array
    {
        $balance = $loan->principal;
        $emi = $loan->emi_amount > 0
            ? $loan->emi_amount
            : $this->calculateEmi($loan->principal, $loan->interest_rate_bps, $loan->tenure_months);

        $rows = [];
        $start = $loan->start_date->copy();

        for ($month = 1; $month <= $loan->tenure_months && $balance > 0; $month++) {
            $opening = $balance;
            $interest = $this->monthlyInterest($opening, $loan->interest_rate_bps);
            $isFinalMonth = $month === $loan->tenure_months || ($opening + $interest <= $emi);

            if ($isFinalMonth) {
                $principalPart = $opening;
                $payment = $principalPart + $interest;
            } else {
                $principalPart = max(0, $emi - $interest);
                if ($principalPart > $opening) {
                    $principalPart = $opening;
                }
                $payment = $principalPart + $interest;
            }

            $closing = $opening - $principalPart;
            $dueDate = $this->dueDateForMonth($start->copy()->addMonthsNoOverflow($month - 1), $loan->emi_day);

            $rows[] = [
                'month' => $month,
                'due_date' => $dueDate->format('Y-m-d'),
                'opening_balance' => $opening,
                'emi_amount' => $payment,
                'interest_part' => $interest,
                'principal_part' => $principalPart,
                'closing_balance' => $closing,
            ];

            $balance = $closing;
        }

        return $rows;
    }

    public function outstandingBalance(Loan $loan): int
    {
        $principalPaid = (int) $loan->payments()->sum('principal_part');

        return max(0, $loan->principal - $principalPaid);
    }

    public function nextEmiDate(Loan $loan, ?Carbon $today = null): ?string
    {
        if ($loan->status === LoanStatus::Closed || $this->outstandingBalance($loan) === 0) {
            return null;
        }

        $today = ($today ?? now())->copy()->startOfDay();
        $candidate = $this->dueDateForMonth($today->copy(), $loan->emi_day);

        if ($candidate->lt($today)) {
            $candidate = $this->dueDateForMonth($today->copy()->addMonthNoOverflow(), $loan->emi_day);
        }

        return $candidate->format('Y-m-d');
    }

    private function dueDateForMonth(Carbon $monthDate, int $emiDay): Carbon
    {
        $day = min($emiDay, $monthDate->daysInMonth);

        return $monthDate->copy()->day($day)->startOfDay();
    }
}
