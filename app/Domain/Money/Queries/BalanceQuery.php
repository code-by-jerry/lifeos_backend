<?php

declare(strict_types=1);

namespace App\Domain\Money\Queries;

use App\Domain\Money\Models\Account;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class BalanceQuery
{
    /**
     * Compute current balances (in integer paise) for all accounts belonging to the user.
     *
     * Balance = opening_balance
     *         + income on account
     *         - expense on account
     *         - outgoing transfers (account_id)
     *         + incoming transfers (transfer_account_id)
     *
     * @return Collection<int, Account>
     */
    public function forUser(User $user, bool $includeArchived = false): Collection
    {
        $query = Account::query()->where('user_id', $user->id);

        if (! $includeArchived) {
            $query->where('is_archived', false);
        }

        $accounts = $query->orderBy('name')->get();

        if ($accounts->isEmpty()) {
            return $accounts;
        }

        $accountIds = $accounts->pluck('id')->all();

        $deltas = $this->computeDeltas($user->id, $accountIds);

        foreach ($accounts as $account) {
            $account->balance = $account->opening_balance + ($deltas[$account->id] ?? 0);
        }

        return $accounts;
    }

    public function forAccount(Account $account): int
    {
        $deltas = $this->computeDeltas($account->user_id, [$account->id]);

        return $account->opening_balance + ($deltas[$account->id] ?? 0);
    }

    /**
     * @param  list<int>  $accountIds
     * @return array<int, int>
     */
    private function computeDeltas(int $userId, array $accountIds): array
    {
        $deltas = [];

        $primaryRows = DB::table('transactions')
            ->selectRaw("
                account_id,
                SUM(CASE
                    WHEN type = 'income' THEN amount
                    WHEN type IN ('expense', 'transfer') THEN -amount
                    ELSE 0
                END) AS delta
            ")
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->whereIn('account_id', $accountIds)
            ->groupBy('account_id')
            ->get();

        foreach ($primaryRows as $row) {
            $accountId = (int) $row->account_id;
            $deltas[$accountId] = ($deltas[$accountId] ?? 0) + (int) $row->delta;
        }

        $incomingRows = DB::table('transactions')
            ->selectRaw('transfer_account_id AS account_id, SUM(amount) AS delta')
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->where('type', 'transfer')
            ->whereIn('transfer_account_id', $accountIds)
            ->groupBy('transfer_account_id')
            ->get();

        foreach ($incomingRows as $row) {
            $accountId = (int) $row->account_id;
            $deltas[$accountId] = ($deltas[$accountId] ?? 0) + (int) $row->delta;
        }

        return $deltas;
    }
}
