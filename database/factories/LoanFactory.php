<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Loan>
 */
final class LoanFactory extends Factory
{
    protected $model = Loan::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ulid' => (string) Str::ulid(),
            'user_id' => User::factory(),
            'lender' => fake()->company().' Bank',
            'principal' => 10_000_000, // ₹1,00,000.00
            'interest_rate_bps' => 1200, // 12.00% p.a.
            'emi_amount' => 888_488, // ₹8,884.88
            'emi_day' => 5,
            'tenure_months' => 12,
            'start_date' => now()->startOfMonth()->toDateString(),
            'status' => LoanStatus::Active,
            'notes' => null,
        ];
    }
}
