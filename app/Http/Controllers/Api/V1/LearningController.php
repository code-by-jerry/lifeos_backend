<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Learning\Enums\LearningGoalStatus;
use App\Domain\Learning\Models\LearningGoal;
use App\Domain\Learning\Models\LearningLog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class LearningController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', LearningGoal::class);

        $goals = LearningGoal::query()
            ->withSum('logs as logged_minutes', 'minutes')
            ->orderBy('status')
            ->orderBy('id')
            ->get()
            ->map(fn (LearningGoal $goal): array => $this->serialize($goal));

        return response()->json(['data' => $goals]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', LearningGoal::class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'target_hours' => ['required', 'integer', 'min:1', 'max:5000'],
        ]);

        $goal = LearningGoal::query()->create([
            ...$validated,
            'status' => LearningGoalStatus::Active,
        ]);

        return response()->json(['data' => $this->serialize($goal, 0)], 201);
    }

    public function update(Request $request, LearningGoal $learningGoal): JsonResponse
    {
        Gate::authorize('update', $learningGoal);

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:150'],
            'target_hours' => ['sometimes', 'integer', 'min:1', 'max:5000'],
            'status' => ['sometimes', 'string', Rule::enum(LearningGoalStatus::class)],
        ]);

        $learningGoal->fill($validated)->save();
        $logged = (int) $learningGoal->logs()->sum('minutes');

        return response()->json(['data' => $this->serialize($learningGoal, $logged)]);
    }

    public function destroy(LearningGoal $learningGoal): JsonResponse
    {
        Gate::authorize('delete', $learningGoal);

        $learningGoal->delete();

        return response()->json(['data' => ['message' => 'Learning goal deleted successfully.']]);
    }

    public function storeLog(Request $request, LearningGoal $learningGoal): JsonResponse
    {
        Gate::authorize('update', $learningGoal);

        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'studied_on' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = DB::transaction(function () use ($learningGoal, $validated): array {
            $log = LearningLog::query()->create([
                'learning_goal_id' => $learningGoal->id,
                'minutes' => (int) $validated['minutes'],
                'studied_on' => $validated['studied_on'],
                'note' => $validated['note'] ?? null,
            ]);

            $logged = (int) $learningGoal->logs()->sum('minutes');
            $targetMinutes = $learningGoal->target_hours * 60;

            if ($learningGoal->status === LearningGoalStatus::Active && $logged >= $targetMinutes) {
                $learningGoal->forceFill(['status' => LearningGoalStatus::Completed])->save();
            }

            return ['log' => $log, 'logged' => $logged];
        });

        /** @var LearningLog $log */
        $log = $result['log'];

        return response()->json([
            'data' => [
                'id' => $log->ulid,
                'minutes' => $log->minutes,
                'studied_on' => $log->studied_on->format('Y-m-d'),
                'note' => $log->note,
                'goal_logged_minutes' => $result['logged'],
                'goal_status' => ($learningGoal->fresh() ?? $learningGoal)->status->value,
            ],
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(LearningGoal $goal, ?int $loggedMinutes = null): array
    {
        $logged = $loggedMinutes ?? (int) ($goal->getAttribute('logged_minutes') ?? 0);
        $targetMinutes = $goal->target_hours * 60;
        $progressBps = $targetMinutes > 0
            ? min(10_000, intdiv(($logged * 10_000) + intdiv($targetMinutes, 2), $targetMinutes))
            : 0;

        return [
            'id' => $goal->ulid,
            'title' => $goal->title,
            'target_hours' => $goal->target_hours,
            'target_minutes' => $targetMinutes,
            'logged_minutes' => $logged,
            'progress_bps' => $progressBps,
            'status' => $goal->status->value,
            'created_at' => $goal->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $goal->updated_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
