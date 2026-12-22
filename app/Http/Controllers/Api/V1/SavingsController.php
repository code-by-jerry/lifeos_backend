<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Savings\Actions\RecordSavingsContribution;
use App\Domain\Savings\Enums\SavingsGoalStatus;
use App\Domain\Savings\Models\SavingsGoal;
use App\Domain\Savings\Queries\SavingsStreakQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Savings\StoreSavingsContributionRequest;
use App\Http\Requests\Api\V1\Savings\StoreSavingsGoalRequest;
use App\Http\Requests\Api\V1\Savings\UpdateSavingsGoalRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class SavingsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SavingsGoal::class);

        $query = SavingsGoal::query()
            ->withSum('contributions as saved_amount', 'amount')
            ->orderBy('status')
            ->orderBy('id');

        if ($request->filled('filter.status')) {
            $query->where('status', (string) $request->input('filter.status'));
        }

        $data = $query->get()->map(fn (SavingsGoal $goal): array => $this->serializeGoal($goal));

        return response()->json([
            'data' => $data,
        ]);
    }

    public function store(StoreSavingsGoalRequest $request): JsonResponse
    {
        Gate::authorize('create', SavingsGoal::class);

        $goal = SavingsGoal::query()->create([
            ...$request->validated(),
            'status' => SavingsGoalStatus::Active,
        ]);

        return response()->json([
            'data' => $this->serializeGoal($goal, 0),
        ], 201);
    }

    public function show(SavingsGoal $savingsGoal): JsonResponse
    {
        Gate::authorize('view', $savingsGoal);

        $savedAmount = (int) $savingsGoal->contributions()->sum('amount');

        return response()->json([
            'data' => $this->serializeGoal($savingsGoal, $savedAmount),
        ]);
    }

    public function update(UpdateSavingsGoalRequest $request, SavingsGoal $savingsGoal): JsonResponse
    {
        Gate::authorize('update', $savingsGoal);

        $savingsGoal->fill($request->validated())->save();
        $savedAmount = (int) $savingsGoal->contributions()->sum('amount');

        return response()->json([
            'data' => $this->serializeGoal($savingsGoal, $savedAmount),
        ]);
    }

    public function destroy(SavingsGoal $savingsGoal): JsonResponse
    {
        Gate::authorize('delete', $savingsGoal);

        $savingsGoal->delete();

        return response()->json([
            'data' => [
                'message' => 'Savings goal deleted successfully.',
            ],
        ]);
    }

    public function contributions(SavingsGoal $savingsGoal): JsonResponse
    {
        Gate::authorize('view', $savingsGoal);

        $contributions = $savingsGoal->contributions()
            ->with('transaction')
            ->orderByDesc('contributed_on')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($contribution): array => [
                'id' => $contribution->ulid,
                'amount' => $contribution->amount,
                'contributed_on' => $contribution->contributed_on->format('Y-m-d'),
                'note' => $contribution->note,
                'transaction_id' => $contribution->transaction?->ulid,
                'created_at' => $contribution->created_at?->utc()->toIso8601ZuluString(),
            ]);

        return response()->json([
            'data' => $contributions,
        ]);
    }

    public function storeContribution(
        StoreSavingsContributionRequest $request,
        SavingsGoal $savingsGoal,
        RecordSavingsContribution $action,
    ): JsonResponse {
        Gate::authorize('update', $savingsGoal);

        /** @var User $user */
        $user = $request->user();
        $contribution = $action->handle($user, $savingsGoal, $request->validated());
        $freshGoal = $savingsGoal->fresh() ?? $savingsGoal;
        $savedAmount = (int) $freshGoal->contributions()->sum('amount');

        return response()->json([
            'data' => [
                'id' => $contribution->ulid,
                'goal_id' => $freshGoal->ulid,
                'amount' => $contribution->amount,
                'contributed_on' => $contribution->contributed_on->format('Y-m-d'),
                'note' => $contribution->note,
                'transaction_id' => $contribution->transaction?->ulid,
                'goal_saved_amount' => $savedAmount,
                'goal_status' => $freshGoal->status->value,
            ],
        ], 201);
    }

    public function streak(Request $request, SavingsStreakQuery $streakQuery): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));

        return response()->json([
            'data' => $streakQuery->forUser($user, $timezone),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeGoal(SavingsGoal $goal, ?int $savedAmount = null): array
    {
        $saved = $savedAmount ?? (int) ($goal->getAttribute('saved_amount') ?? 0);
        $remaining = max(0, $goal->target_amount - $saved);
        $progressBps = $goal->target_amount > 0
            ? min(10_000, intdiv(($saved * 10_000) + intdiv($goal->target_amount, 2), $goal->target_amount))
            : 0;

        return [
            'id' => $goal->ulid,
            'name' => $goal->name,
            'target_amount' => $goal->target_amount,
            'saved_amount' => $saved,
            'remaining_amount' => $remaining,
            'progress_bps' => $progressBps,
            'target_date' => $goal->target_date?->format('Y-m-d'),
            'status' => $goal->status->value,
            'created_at' => $goal->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $goal->updated_at?->utc()->toIso8601ZuluString(),
            'deleted_at' => $goal->deleted_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
