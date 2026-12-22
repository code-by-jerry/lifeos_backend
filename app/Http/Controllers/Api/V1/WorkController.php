<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Planner\Models\Task;
use App\Domain\Work\Enums\ProjectStatus;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\TimeEntry;
use App\Domain\Work\Queries\TimeSummaryQuery;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class WorkController extends Controller
{
    public function projects(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Project::class);

        $query = Project::query()->orderBy('status')->orderBy('name');

        if ($request->filled('filter.status')) {
            $query->where('status', (string) $request->input('filter.status'));
        }

        $data = $query->get()->map(fn (Project $p): array => $this->serializeProject($p));

        return response()->json(['data' => $data]);
    }

    public function storeProject(Request $request): JsonResponse
    {
        Gate::authorize('create', Project::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'color' => ['nullable', 'string', 'max:20'],
            'hourly_rate_amount' => ['nullable', 'integer', 'min:0', 'max:'.Money::MAX_PAISE],
            'is_billable' => ['sometimes', 'boolean'],
        ]);

        $project = Project::query()->create([
            ...$validated,
            'status' => ProjectStatus::Active,
        ]);

        return response()->json(['data' => $this->serializeProject($project)], 201);
    }

    public function updateProject(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'color' => ['nullable', 'string', 'max:20'],
            'hourly_rate_amount' => ['nullable', 'integer', 'min:0', 'max:'.Money::MAX_PAISE],
            'is_billable' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'string', Rule::enum(ProjectStatus::class)],
        ]);

        $project->fill($validated)->save();

        return response()->json(['data' => $this->serializeProject($project)]);
    }

    public function destroyProject(Project $project): JsonResponse
    {
        Gate::authorize('delete', $project);

        $project->delete();

        return response()->json(['data' => ['message' => 'Project deleted successfully.']]);
    }

    public function timeEntries(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', TimeEntry::class);

        $perPage = max(1, min(100, (int) $request->integer('per_page', 20)));
        $query = TimeEntry::query()->with(['project', 'task']);

        if ($request->filled('updated_since')) {
            $since = Carbon::parse((string) $request->input('updated_since'))->utc();
            $query->withTrashed()
                ->where('updated_at', '>=', $since)
                ->orderBy('updated_at')
                ->orderBy('id');
        } else {
            $query->orderByDesc('started_at')->orderByDesc('id');
        }

        if ($request->filled('filter.project')) {
            $projectId = Project::query()->where('ulid', (string) $request->input('filter.project'))->value('id');
            $projectId !== null
                ? $query->where('project_id', $projectId)
                : $query->whereRaw('1 = 0');
        }

        $paginator = $query->cursorPaginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn (TimeEntry $e): array => $this->serializeEntry($e))->all(),
            'meta' => [
                'per_page' => $paginator->perPage(),
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    public function storeTimeEntry(Request $request): JsonResponse
    {
        Gate::authorize('create', TimeEntry::class);

        $validated = $request->validate([
            'project_id' => ['required', 'string', 'ulid'],
            'task_id' => ['nullable', 'string', 'ulid'],
            'started_at' => ['required', 'date'],
            'ended_at' => ['required', 'date', 'after:started_at'],
            'billable' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $project = $this->resolveProject($user, (string) $validated['project_id']);
        $taskId = ! empty($validated['task_id'])
            ? $this->resolveTaskId($user, (string) $validated['task_id'])
            : null;

        $started = Carbon::parse((string) $validated['started_at'])->utc();
        $ended = Carbon::parse((string) $validated['ended_at'])->utc();

        $entry = TimeEntry::query()->create([
            'project_id' => $project->id,
            'task_id' => $taskId,
            'started_at' => $started,
            'ended_at' => $ended,
            'duration_seconds' => (int) max(0, $started->diffInSeconds($ended, false)),
            'billable' => $validated['billable'] ?? $project->is_billable,
            'note' => $validated['note'] ?? null,
        ])->load(['project', 'task']);

        return response()->json(['data' => $this->serializeEntry($entry)], 201);
    }

    public function destroyTimeEntry(TimeEntry $timeEntry): JsonResponse
    {
        Gate::authorize('delete', $timeEntry);

        $timeEntry->delete();

        return response()->json(['data' => ['message' => 'Time entry deleted successfully.']]);
    }

    public function runningTimer(): JsonResponse
    {
        Gate::authorize('viewAny', TimeEntry::class);

        $running = TimeEntry::query()
            ->with(['project', 'task'])
            ->whereNull('ended_at')
            ->latest('started_at')
            ->first();

        return response()->json([
            'data' => $running instanceof TimeEntry ? $this->serializeEntry($running) : null,
        ]);
    }

    public function startTimer(Request $request): JsonResponse
    {
        Gate::authorize('create', TimeEntry::class);

        $existing = TimeEntry::query()->whereNull('ended_at')->exists();
        if ($existing) {
            throw new ConflictHttpException('A timer is already running. Stop it before starting a new one.');
        }

        $validated = $request->validate([
            'project_id' => ['required', 'string', 'ulid'],
            'task_id' => ['nullable', 'string', 'ulid'],
            'billable' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $project = $this->resolveProject($user, (string) $validated['project_id']);
        $taskId = ! empty($validated['task_id'])
            ? $this->resolveTaskId($user, (string) $validated['task_id'])
            : null;

        $entry = TimeEntry::query()->create([
            'project_id' => $project->id,
            'task_id' => $taskId,
            'started_at' => now()->utc(),
            'ended_at' => null,
            'duration_seconds' => null,
            'billable' => $validated['billable'] ?? $project->is_billable,
            'note' => $validated['note'] ?? null,
        ])->load(['project', 'task']);

        return response()->json(['data' => $this->serializeEntry($entry)], 201);
    }

    public function stopTimer(): JsonResponse
    {
        $running = TimeEntry::query()
            ->with(['project', 'task'])
            ->whereNull('ended_at')
            ->latest('started_at')
            ->first();

        if (! $running instanceof TimeEntry) {
            return response()->json([
                'error' => [
                    'code' => 'not_found',
                    'message' => 'No running timer found.',
                ],
            ], 404);
        }

        Gate::authorize('update', $running);

        $ended = now()->utc();
        $running->forceFill([
            'ended_at' => $ended,
            'duration_seconds' => (int) max(0, $running->started_at->diffInSeconds($ended, false)),
        ])->save();

        return response()->json(['data' => $this->serializeEntry($running)]);
    }

    public function summary(Request $request, TimeSummaryQuery $summaryQuery): JsonResponse
    {
        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));
        $validated = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $from = (string) ($validated['from'] ?? now($timezone)->startOfWeek()->toDateString());
        $to = (string) ($validated['to'] ?? now($timezone)->toDateString());

        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $summaryQuery->forRange($user, $from, $to, $timezone),
        ]);
    }

    private function resolveProject(User $user, string $ulid): Project
    {
        $project = Project::query()
            ->where('user_id', $user->id)
            ->where('ulid', $ulid)
            ->first();

        if (! $project instanceof Project) {
            throw ValidationException::withMessages([
                'project_id' => ['The selected project is invalid.'],
            ]);
        }

        return $project;
    }

    private function resolveTaskId(User $user, string $ulid): int
    {
        $taskId = Task::query()
            ->where('user_id', $user->id)
            ->where('ulid', $ulid)
            ->value('id');

        if ($taskId === null) {
            throw ValidationException::withMessages([
                'task_id' => ['The selected task is invalid.'],
            ]);
        }

        return (int) $taskId;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeProject(Project $project): array
    {
        return [
            'id' => $project->ulid,
            'name' => $project->name,
            'color' => $project->color,
            'hourly_rate_amount' => $project->hourly_rate_amount,
            'is_billable' => $project->is_billable,
            'status' => $project->status->value,
            'created_at' => $project->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $project->updated_at?->utc()->toIso8601ZuluString(),
            'deleted_at' => $project->deleted_at?->utc()->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeEntry(TimeEntry $entry): array
    {
        return [
            'id' => $entry->ulid,
            'project' => [
                'id' => $entry->project->ulid,
                'name' => $entry->project->name,
                'color' => $entry->project->color,
            ],
            'task' => $entry->task !== null ? [
                'id' => $entry->task->ulid,
                'title' => $entry->task->title,
            ] : null,
            'started_at' => $entry->started_at->utc()->toIso8601ZuluString(),
            'ended_at' => $entry->ended_at?->utc()->toIso8601ZuluString(),
            'duration_seconds' => $entry->duration_seconds,
            'billable' => $entry->billable,
            'note' => $entry->note,
            'is_running' => $entry->ended_at === null,
            'created_at' => $entry->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $entry->updated_at?->utc()->toIso8601ZuluString(),
            'deleted_at' => $entry->deleted_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
