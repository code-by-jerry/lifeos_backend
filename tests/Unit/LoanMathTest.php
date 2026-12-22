<?php

declare(strict_types=1);

use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Services\AmortizationCalculator;
use Illuminate\Support\Carbon;
use Tests\TestCase;

uses(TestCase::class);

test('calculates standard reducing balance EMI accurately', function (): void {
    $calculator = new AmortizationCalculator;

    // ₹1,00,000 (10,000,000 paise) at 12% p.a. (1200 bps) for 12 months => EMI ≈ ₹8,884.88 (888,488 paise)
    expect($calculator->calculateEmi(10_000_000, 1200, 12))->toBe(888_488);

    // Zero interest: ₹12,000 over 12 months => ₹1,000/month
    expect($calculator->calculateEmi(1_200_000, 0, 12))->toBe(100_000);
});

test('generates amortization schedule that closes exactly at zero', function (): void {
    $calculator = new AmortizationCalculator;

    $loan = new Loan([
        'lender' => 'HDFC',
        'principal' => 10_000_000,
        'interest_rate_bps' => 1200,
        'emi_amount' => 888_488,
        'emi_day' => 5,
        'tenure_months' => 12,
        'start_date' => Carbon::parse('2026-01-05'),
    ]);

    $schedule = $calculator->schedule($loan);

    expect($schedule)->toHaveCount(12)
        ->and($schedule[0]['opening_balance'])->toBe(10_000_000)
        ->and($schedule[0]['interest_part'])->toBe(100_000) // 1% of 10,000,000
        ->and($schedule[0]['principal_part'])->toBe(788_488)
        ->and($schedule[11]['closing_balance'])->toBe(0);

    $totalPrincipal = array_sum(array_column($schedule, 'principal_part'));
    expect($totalPrincipal)->toBe(10_000_000);
});
