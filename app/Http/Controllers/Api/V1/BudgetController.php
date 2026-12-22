<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\Models\Budget;
use App\Domain\Money\Models\Category;
use App\Domain\Money\Queries\BudgetQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Money\UpsertBudgetRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BudgetController extends Controller
{
    public function index(Request $request, BudgetQuery $budgetQuery): JsonResponse
    {
        Gate::authorize('viewAny', Budget::class);

        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));
        $month = (string) $request->query('month', now($timezone)->format('Y-m'));

        $validator = Validator::make(['month' => $month], [
            'month' => ['required', 'date_format:Y-m'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $budgetQuery->forMonth($user, $month),
        ]);
    }

    public function upsert(UpsertBudgetRequest $request, Category $category, string $month, BudgetQuery $budgetQuery): JsonResponse
    {
        Gate::authorize('view', $category);
        Gate::authorize('create', Budget::class);

        $validator = Validator::make(['month' => $month], [
            'month' => ['required', 'date_format:Y-m'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /** @var User $user */
        $user = $request->user();
        $monthDate = Carbon::createFromFormat('Y-m', $month)->startOfMonth()->toDateString();

        $budget = Budget::query()->where('user_id', $user->id)
            ->where('category_id', $category->id)
            ->whereDate('month', $monthDate)
            ->first();

        if ($budget instanceof Budget) {
            $budget->forceFill(['limit_amount' => (int) $request->validated('limit_amount')])->save();
            $status = 200;
        } else {
            $budget = Budget::query()->forceCreate([
                'ulid' => (string) Str::ulid(),
                'user_id' => $user->id,
                'category_id' => $category->id,
                'month' => $monthDate,
                'limit_amount' => (int) $request->validated('limit_amount'),
            ]);
            $status = 201;
        }

        $items = $budgetQuery->forMonth($user, $month);
        $current = collect($items)->firstWhere('id', $budget->ulid);

        return response()->json([
            'data' => $current,
        ], $status);
    }

    public function destroy(Budget $budget): JsonResponse
    {
        Gate::authorize('delete', $budget);

        $budget->delete();

        return response()->json([
            'data' => [
                'message' => 'Budget deleted successfully.',
            ],
        ]);
    }
}
