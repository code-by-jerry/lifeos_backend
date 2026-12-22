<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\Models\Account;
use App\Domain\Money\Queries\BalanceQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Money\StoreAccountRequest;
use App\Http\Requests\Api\V1\Money\UpdateAccountRequest;
use App\Http\Resources\Api\V1\AccountResource;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AccountController extends Controller
{
    public function index(Request $request, BalanceQuery $balanceQuery): JsonResponse
    {
        Gate::authorize('viewAny', Account::class);

        /** @var User $user */
        $user = $request->user();
        $includeArchived = $request->boolean('include_archived');

        $accounts = $balanceQuery->forUser($user, $includeArchived);

        return response()->json([
            'data' => AccountResource::collection($accounts)->resolve($request),
        ]);
    }

    public function store(StoreAccountRequest $request, BalanceQuery $balanceQuery): JsonResponse
    {
        Gate::authorize('create', Account::class);

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $duplicate = Account::query()
            ->where('user_id', $user->id)
            ->whereRaw('LOWER(name) = ?', [strtolower($validated['name'])])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'name' => ['An account with this name already exists.'],
            ]);
        }

        $account = Account::query()->create($validated);
        $account->balance = $balanceQuery->forAccount($account);

        return response()->json([
            'data' => AccountResource::make($account)->resolve($request),
        ], 201);
    }

    public function show(Request $request, Account $account, BalanceQuery $balanceQuery): JsonResponse
    {
        Gate::authorize('view', $account);

        $account->balance = $balanceQuery->forAccount($account);

        return response()->json([
            'data' => AccountResource::make($account)->resolve($request),
        ]);
    }

    public function update(UpdateAccountRequest $request, Account $account, BalanceQuery $balanceQuery): JsonResponse
    {
        Gate::authorize('update', $account);

        $validated = $request->validated();

        if (isset($validated['name'])) {
            $duplicate = Account::query()
                ->where('user_id', $account->user_id)
                ->where('id', '!=', $account->id)
                ->whereRaw('LOWER(name) = ?', [strtolower($validated['name'])])
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'name' => ['An account with this name already exists.'],
                ]);
            }
        }

        $account->fill($validated)->save();
        $account->balance = $balanceQuery->forAccount($account);

        return response()->json([
            'data' => AccountResource::make($account)->resolve($request),
        ]);
    }

    /**
     * Reconcile an account's balance by adjusting opening_balance so the computed
     * balance matches the user's real-world bank/wallet balance to the exact paisa.
     */
    public function reconcile(Request $request, Account $account, BalanceQuery $balanceQuery): JsonResponse
    {
        Gate::authorize('update', $account);

        $validated = $request->validate([
            'actual_balance' => ['required', 'integer', 'min:-'.Money::MAX_PAISE, 'max:'.Money::MAX_PAISE],
        ]);

        $actualBalance = (int) $validated['actual_balance'];
        $currentBalance = $balanceQuery->forAccount($account);
        $transactionDelta = $currentBalance - $account->opening_balance;
        $newOpeningBalance = $actualBalance - $transactionDelta;

        $account->forceFill(['opening_balance' => $newOpeningBalance])->save();
        $account->balance = $balanceQuery->forAccount($account);

        return response()->json([
            'data' => AccountResource::make($account)->resolve($request),
        ]);
    }

    public function destroy(Account $account): JsonResponse
    {
        Gate::authorize('delete', $account);

        $hasTransactions = $account->transactions()->withTrashed()->exists()
            || $account->incomingTransfers()->withTrashed()->exists();

        if ($hasTransactions) {
            $account->forceFill(['is_archived' => true])->save();

            return response()->json([
                'data' => [
                    'message' => 'Account has transactions and was archived instead of deleted.',
                    'is_archived' => true,
                ],
            ]);
        }

        $account->delete();

        return response()->json([
            'data' => [
                'message' => 'Account deleted successfully.',
            ],
        ]);
    }
}
