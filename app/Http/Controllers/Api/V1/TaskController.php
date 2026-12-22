<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Planner\Actions\CompleteTask;
use App\Domain\Planner\Enums\TaskPriority;
use App\Domain\Planner\Enums\TaskStatus;
use App\Domain\Planner\Models\Task;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Planner\StoreTaskRequest;
use App\Http\Requests\Api\V1\Planner\UpdateTaskRequest;
use App\Http\Resources\Api\V1\TaskResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

final class TaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Task::class);

        $perPage = max(1, min(100, (int) $request->integer('per_page', 20)));
        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));
        $query = Task::query();

        if ($request->filled('updated_since')) {
            $since = Carbon::parse((string) $request->input('updated_since'))->utc();
            $query->withTrashed()
                ->where('updated_at', '>=', $since)
                ->orderBy('updated_at')
                ->orderBy('id');
        } else {
            $query->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_at')
                ->orderByDesc('id');
        }

        if ($request->filled('filter.status')) {
            $query->where('status', (string) $request->input('filter.status'));
        }

        if ($request->filled('filter.priority')) {
            $query->where('priority', (string) $request->input('filter.priority'));
        }

        if ($request->filled('filter.due')) {
            $todayStartUtc = now($timezone)->startOfDay()->utc();
            $todayEndUtc = now($timezone)->endOfDay()->utc();

            match ((string) $request->input('filter.due')) {
                'today' => $query->whereBetween('due_at', [$todayStartUtc, $todayEndUtc]),
                'overdue' => $query->where('status', '!=', TaskStatus::Done->value)->where('due_at', '<', $todayStartUtc),
                'upcoming' => $query->where('due_at', '>', $todayEndUtc),
                default => null,
            };
        }

        $paginator = $query->cursorPaginate($perPage);

        return response()->json([
            'data' => TaskResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'per_page' => $paginator->perPage(),
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        Gate::authorize('create', Task::class);

        $validated = $request->validated();

        $task = Task::query()->create([
            'title' => $validated['title'],
            'notes' => $validated['notes'] ?? null,
            'due_at' => isset($validated['due_at']) ? Carbon::parse((string) $validated['due_at'])->utc() : null,
            'priority' => $validated['priority'] ?? TaskPriority::Medium->value,
            'status' => $validated['status'] ?? TaskStatus::Todo->value,
            'recurrence_rule' => $validated['recurrence_rule'] ?? null,
        ]);

        return response()->json([
            'data' => TaskResource::make($task)->resolve($request),
        ], 201);
    }

    public function show(Request $request, Task $task): JsonResponse
    {
        Gate::authorize('view', $task);

        return response()->json([
            'data' => TaskResource::make($task)->resolve($request),
        ]);
    }

    public function update(UpdateTaskRequest $request, Task $task): JsonResponse
    {
        Gate::authorize('update', $task);

        $validated = $request->validated();

        if (array_key_exists('due_at', $validated) && $validated['due_at'] !== null) {
            $validated['due_at'] = Carbon::parse((string) $validated['due_at'])->utc();
        }

        $task->fill($validated)->save();

        return response()->json([
            'data' => TaskResource::make($task)->resolve($request),
        ]);
    }

    public function destroy(Task $task): JsonResponse
    {
        Gate::authorize('delete', $task);

        $task->delete();

        return response()->json([
            'data' => [
                'message' => 'Task deleted successfully.',
            ],
        ]);
    }

    public function complete(Request $request, Task $task, CompleteTask $action): JsonResponse
    {
        Gate::authorize('update', $task);

        $result = $action->handle($task);

        return response()->json([
            'data' => [
                'task' => TaskResource::make($result['task'])->resolve($request),
                'next_task' => $result['next_task'] !== null
                    ? TaskResource::make($result['next_task'])->resolve($request)
                    : null,
            ],
        ]);
    }
}
