<?php

declare(strict_types=1);

namespace App\Domain\Loans\Policies;

use App\Domain\Loans\Models\Loan;
use App\Models\User;

final class LoanPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Loan $loan): bool
    {
        return $loan->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Loan $loan): bool
    {
        return $loan->user_id === $user->id;
    }

    public function delete(User $user, Loan $loan): bool
    {
        return $loan->user_id === $user->id;
    }
}
