<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Services\AmortizationCalculator;
use App\Domain\Planner\Enums\TaskStatus;
use App\Domain\Planner\Models\Task;
use App\Domain\Savings\Queries\SavingsStreakQuery;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\TaskResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TodayController extends Controller
{
    public function __invoke(
        Request $request,
        AmortizationCalculator $calculator,
        SavingsStreakQuery $streakQuery,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));
        $today = now($timezone);
        $todayStartUtc = $today->copy()->startOfDay()->utc();
        $todayEndUtc = $today->copy()->endOfDay()->utc();
        $upcomingCutoff = $today->copy()->addDays(7)->format('Y-m-d');

        $tasksDue = Task::query()
            ->where('status', '!=', TaskStatus::Done->value)
            ->whereBetween('due_at', [$todayStartUtc, $todayEndUtc])
            ->orderBy('due_at')
            ->get();

        $overdueTasks = Task::query()
            ->where('status', '!=', TaskStatus::Done->value)
            ->where('due_at', '<', $todayStartUtc)
            ->orderBy('due_at')
            ->get();

        $emisDue = [];
        $activeLoans = Loan::query()->where('status', LoanStatus::Active)->get();

        foreach ($activeLoans as $loan) {
            $nextDue = $calculator->nextEmiDate($loan, $today);

            if ($nextDue !== null && $nextDue <= $upcomingCutoff) {
                $emisDue[] = [
                    'loan_id' => $loan->ulid,
                    'lender' => $loan->lender,
                    'emi_amount' => $loan->emi_amount,
                    'due_date' => $nextDue,
                    'outstanding_balance' => $calculator->outstandingBalance($loan),
                ];
            }
        }

        usort($emisDue, fn (array $a, array $b): int => $a['due_date'] <=> $b['due_date']);

        return response()->json([
            'data' => [
                'date' => $today->format('Y-m-d'),
                'timezone' => $timezone,
                'tasks_due' => TaskResource::collection($tasksDue)->resolve($request),
                'overdue_tasks' => TaskResource::collection($overdueTasks)->resolve($request),
                'emis_due' => $emisDue,
                'savings_streak' => $streakQuery->forUser($user, $timezone, $today),
            ],
        ]);
    }
}
