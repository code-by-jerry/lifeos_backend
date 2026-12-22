<?php

declare(strict_types=1);

namespace App\Domain\Money\Queries;

use App\Domain\Money\Models\Budget;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class BudgetQuery
{
    /**
     * Return all budgets for the given month (YYYY-MM) with spent/remaining paise.
     *
     * @return list<array<string, mixed>>
     */
    public function forMonth(User $user, string $month): array
    {
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m', $month)->endOfMonth()->toDateString();

        $budgets = Budget::query()
            ->with('category')
            ->where('user_id', $user->id)
            ->whereDate('month', $start)
            ->orderBy('id')
            ->get();

        if ($budgets->isEmpty()) {
            return [];
        }

        $categoryIds = $budgets->pluck('category_id')->all();

        $spentRows = DB::table('transactions')
            ->selectRaw('category_id, SUM(amount) AS spent')
            ->where('user_id', $user->id)
            ->whereNull('deleted_at')
            ->where('type', 'expense')
            ->whereIn('category_id', $categoryIds)
            ->whereBetween('occurred_on', [$start, $end])
            ->groupBy('category_id')
            ->get();

        $spentByCategory = [];
        foreach ($spentRows as $row) {
            $spentByCategory[(int) $row->category_id] = (int) $row->spent;
        }

        $results = [];
        foreach ($budgets as $budget) {
            $spent = $spentByCategory[$budget->category_id] ?? 0;
            $remaining = $budget->limit_amount - $spent;
            $utilizationBps = $budget->limit_amount > 0
                ? intdiv(($spent * 10_000) + intdiv($budget->limit_amount, 2), $budget->limit_amount)
                : 0;

            $results[] = [
                'id' => $budget->ulid,
                'month' => $month,
                'limit_amount' => $budget->limit_amount,
                'spent_amount' => $spent,
                'remaining_amount' => $remaining,
                'utilization_bps' => $utilizationBps,
                'category' => [
                    'id' => $budget->category->ulid,
                    'name' => $budget->category->name,
                    'type' => $budget->category->type->value,
                    'icon' => $budget->category->icon,
                    'color' => $budget->category->color,
                ],
                'created_at' => $budget->created_at?->utc()->toIso8601ZuluString(),
                'updated_at' => $budget->updated_at?->utc()->toIso8601ZuluString(),
            ];
        }

        return $results;
    }
}
