<?php

declare(strict_types=1);

namespace App\Domain\Savings\Policies;

use App\Domain\Savings\Models\SavingsGoal;
use App\Models\User;

final class SavingsGoalPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, SavingsGoal $savingsGoal): bool
    {
        return $savingsGoal->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, SavingsGoal $savingsGoal): bool
    {
        return $savingsGoal->user_id === $user->id;
    }

    public function delete(User $user, SavingsGoal $savingsGoal): bool
    {
        return $savingsGoal->user_id === $user->id;
    }
}
