<?php

declare(strict_types=1);

namespace App\Domain\Money\Actions;

use App\Domain\Money\Enums\AccountType;
use App\Domain\Money\Enums\CategoryType;
use App\Domain\Money\Models\Account;
use App\Domain\Money\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SeedUserDefaults
{
    /**
     * Default categories copied per user on registration.
     *
     * @var list<array{name: string, type: CategoryType, icon: string, color: string}>
     */
    private const array DEFAULT_CATEGORIES = [
        ['name' => 'Salary', 'type' => CategoryType::Income, 'icon' => 'briefcase', 'color' => '#16a34a'],
        ['name' => 'Freelance', 'type' => CategoryType::Income, 'icon' => 'laptop', 'color' => '#059669'],
        ['name' => 'Other Income', 'type' => CategoryType::Income, 'icon' => 'plus-circle', 'color' => '#10b981'],
        ['name' => 'Food & Dining', 'type' => CategoryType::Expense, 'icon' => 'utensils', 'color' => '#ef4444'],
        ['name' => 'Rent & Housing', 'type' => CategoryType::Expense, 'icon' => 'home', 'color' => '#f97316'],
        ['name' => 'Bills & Utilities', 'type' => CategoryType::Expense, 'icon' => 'zap', 'color' => '#eab308'],
        ['name' => 'Transport', 'type' => CategoryType::Expense, 'icon' => 'car', 'color' => '#3b82f6'],
        ['name' => 'Groceries', 'type' => CategoryType::Expense, 'icon' => 'shopping-cart', 'color' => '#84cc16'],
        ['name' => 'Health', 'type' => CategoryType::Expense, 'icon' => 'heart-pulse', 'color' => '#ec4899'],
        ['name' => 'Shopping', 'type' => CategoryType::Expense, 'icon' => 'shopping-bag', 'color' => '#a855f7'],
        ['name' => 'Entertainment', 'type' => CategoryType::Expense, 'icon' => 'film', 'color' => '#6366f1'],
        ['name' => 'EMI & Loans', 'type' => CategoryType::Expense, 'icon' => 'landmark', 'color' => '#dc2626'],
        ['name' => 'Savings', 'type' => CategoryType::Expense, 'icon' => 'piggy-bank', 'color' => '#0d9488'],
        ['name' => 'Education', 'type' => CategoryType::Expense, 'icon' => 'book-open', 'color' => '#0284c7'],
        ['name' => 'Other Expense', 'type' => CategoryType::Expense, 'icon' => 'tag', 'color' => '#64748b'],
    ];

    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            Account::query()->forceCreate([
                'ulid' => (string) Str::ulid(),
                'user_id' => $user->id,
                'name' => 'Cash',
                'type' => AccountType::Cash,
                'opening_balance' => 0,
                'is_archived' => false,
            ]);

            $now = now();
            $rows = array_map(fn (array $category): array => [
                'ulid' => (string) Str::ulid(),
                'user_id' => $user->id,
                'parent_id' => null,
                'name' => $category['name'],
                'type' => $category['type']->value,
                'icon' => $category['icon'],
                'color' => $category['color'],
                'created_at' => $now,
                'updated_at' => $now,
            ], self::DEFAULT_CATEGORIES);

            Category::query()->insert($rows);
        });
    }
}
