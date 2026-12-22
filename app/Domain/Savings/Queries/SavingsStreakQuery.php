<?php

declare(strict_types=1);

namespace App\Domain\Savings\Queries;

use App\Domain\Savings\Models\SavingsContribution;
use App\Models\User;
use Illuminate\Support\Carbon;

final class SavingsStreakQuery
{
    /**
     * Compute weekly savings streak in the user's timezone.
     *
     * @return array{
     *     current_streak_weeks: int,
     *     longest_streak_weeks: int,
     *     contributed_this_week: bool,
     *     total_contributed_amount: int
     * }
     */
    public function forUser(User $user, string $timezone, ?Carbon $today = null): array
    {
        $today = ($today ?? now($timezone))->copy()->setTimezone($timezone)->startOfDay();
        $currentWeekStart = $today->copy()->startOfWeek(Carbon::MONDAY);

        $contributions = SavingsContribution::query()
            ->where('user_id', $user->id)
            ->orderBy('contributed_on')
            ->get(['contributed_on', 'amount']);

        if ($contributions->isEmpty()) {
            return [
                'current_streak_weeks' => 0,
                'longest_streak_weeks' => 0,
                'contributed_this_week' => false,
                'total_contributed_amount' => 0,
            ];
        }

        $totalAmount = 0;
        $weekStarts = [];

        foreach ($contributions as $row) {
            $totalAmount += $row->amount;
            $weekKey = $row->contributed_on->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
            $weekStarts[$weekKey] = true;
        }

        $sortedWeeks = array_keys($weekStarts);
        sort($sortedWeeks);

        // Longest consecutive weekly streak
        $longest = 0;
        $run = 0;
        $prev = null;

        foreach ($sortedWeeks as $weekKey) {
            $week = Carbon::createFromFormat('Y-m-d', $weekKey)->startOfDay();

            if ($prev !== null && $prev->copy()->addWeek()->isSameDay($week)) {
                $run++;
            } else {
                $run = 1;
            }

            if ($run > $longest) {
                $longest = $run;
            }

            $prev = $week;
        }

        $thisWeekKey = $currentWeekStart->format('Y-m-d');
        $contributedThisWeek = isset($weekStarts[$thisWeekKey]);

        // Current streak counts backwards from this week, or last week if user hasn't saved yet this week
        $cursor = $contributedThisWeek
            ? $currentWeekStart->copy()
            : $currentWeekStart->copy()->subWeek();

        $current = 0;
        while (isset($weekStarts[$cursor->format('Y-m-d')])) {
            $current++;
            $cursor->subWeek();
        }

        return [
            'current_streak_weeks' => $current,
            'longest_streak_weeks' => $longest,
            'contributed_this_week' => $contributedThisWeek,
            'total_contributed_amount' => $totalAmount,
        ];
    }
}
