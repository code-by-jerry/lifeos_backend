<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Jobs\Enums\ApplicationStatus;
use App\Domain\Jobs\Models\JobApplication;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class JobController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', JobApplication::class);

        $query = JobApplication::query()->orderByDesc('updated_at')->orderByDesc('id');

        if ($request->filled('filter.status')) {
            $query->where('status', (string) $request->input('filter.status'));
        }

        $data = $query->get()->map(fn (JobApplication $app): array => $this->serialize($app));

        return response()->json(['data' => $data]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', JobApplication::class);

        $validated = $request->validate([
            'company' => ['required', 'string', 'max:120'],
            'role' => ['required', 'string', 'max:150'],
            'url' => ['nullable', 'url:http,https', 'max:500'],
            'source' => ['nullable', 'string', 'max:80'],
            'status' => ['sometimes', 'string', Rule::enum(ApplicationStatus::class)],
            'applied_on' => ['nullable', 'date_format:Y-m-d'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d'],
            'resume_version' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $app = JobApplication::query()->create([
            ...$validated,
            'status' => $validated['status'] ?? ApplicationStatus::Saved->value,
        ]);

        return response()->json(['data' => $this->serialize($app)], 201);
    }

    public function show(JobApplication $jobApplication): JsonResponse
    {
        Gate::authorize('view', $jobApplication);

        return response()->json(['data' => $this->serialize($jobApplication)]);
    }

    public function update(Request $request, JobApplication $jobApplication): JsonResponse
    {
        Gate::authorize('update', $jobApplication);

        $validated = $request->validate([
            'company' => ['sometimes', 'string', 'max:120'],
            'role' => ['sometimes', 'string', 'max:150'],
            'url' => ['nullable', 'url:http,https', 'max:500'],
            'source' => ['nullable', 'string', 'max:80'],
            'status' => ['sometimes', 'string', Rule::enum(ApplicationStatus::class)],
            'applied_on' => ['nullable', 'date_format:Y-m-d'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d'],
            'resume_version' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $jobApplication->fill($validated)->save();

        return response()->json(['data' => $this->serialize($jobApplication)]);
    }

    public function destroy(JobApplication $jobApplication): JsonResponse
    {
        Gate::authorize('delete', $jobApplication);

        $jobApplication->delete();

        return response()->json(['data' => ['message' => 'Application deleted successfully.']]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(JobApplication $app): array
    {
        return [
            'id' => $app->ulid,
            'company' => $app->company,
            'role' => $app->role,
            'url' => $app->url,
            'source' => $app->source,
            'status' => $app->status->value,
            'applied_on' => $app->applied_on?->format('Y-m-d'),
            'follow_up_on' => $app->follow_up_on?->format('Y-m-d'),
            'resume_version' => $app->resume_version,
            'notes' => $app->notes,
            'created_at' => $app->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $app->updated_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
