<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\Models\Category;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Money\StoreCategoryRequest;
use App\Http\Requests\Api\V1\Money\UpdateCategoryRequest;
use App\Http\Resources\Api\V1\CategoryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Category::class);

        $query = Category::query()->with('parent')->orderBy('type')->orderBy('name');

        if ($request->filled('filter.type')) {
            $query->where('type', (string) $request->input('filter.type'));
        }

        return response()->json([
            'data' => CategoryResource::collection($query->get())->resolve($request),
        ]);
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        Gate::authorize('create', Category::class);

        $validated = $request->validated();
        $parentId = null;

        if (! empty($validated['parent_id'])) {
            $parent = Category::query()->where('ulid', $validated['parent_id'])->first();

            if (! $parent instanceof Category) {
                throw ValidationException::withMessages([
                    'parent_id' => ['The selected parent category is invalid.'],
                ]);
            }

            $parentId = $parent->id;
        }

        $category = Category::query()->create([
            'name' => $validated['name'],
            'type' => $validated['type'],
            'parent_id' => $parentId,
            'icon' => $validated['icon'] ?? null,
            'color' => $validated['color'] ?? null,
        ])->load('parent');

        return response()->json([
            'data' => CategoryResource::make($category)->resolve($request),
        ], 201);
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        Gate::authorize('update', $category);

        $validated = $request->validated();

        if (array_key_exists('parent_id', $validated)) {
            if ($validated['parent_id'] === null) {
                $validated['parent_id'] = null;
            } else {
                $parent = Category::query()->where('ulid', $validated['parent_id'])->first();

                if (! $parent instanceof Category || $parent->id === $category->id) {
                    throw ValidationException::withMessages([
                        'parent_id' => ['The selected parent category is invalid.'],
                    ]);
                }

                $validated['parent_id'] = $parent->id;
            }
        }

        $category->fill($validated)->save();

        return response()->json([
            'data' => CategoryResource::make($category->load('parent'))->resolve($request),
        ]);
    }

    public function destroy(Category $category): JsonResponse
    {
        Gate::authorize('delete', $category);

        if ($category->transactions()->withTrashed()->exists()) {
            return response()->json([
                'error' => [
                    'code' => 'conflict',
                    'message' => 'Cannot delete a category that is used by transactions.',
                ],
            ], 409);
        }

        $category->delete();

        return response()->json([
            'data' => [
                'message' => 'Category deleted successfully.',
            ],
        ]);
    }
}
