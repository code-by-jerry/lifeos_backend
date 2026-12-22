<?php

declare(strict_types=1);

namespace App\Domain\Learning\Policies;

use App\Domain\Learning\Models\LearningGoal;
use App\Models\User;

final class LearningGoalPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, LearningGoal $learningGoal): bool
    {
        return $learningGoal->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, LearningGoal $learningGoal): bool
    {
        return $learningGoal->user_id === $user->id;
    }

    public function delete(User $user, LearningGoal $learningGoal): bool
    {
        return $learningGoal->user_id === $user->id;
    }
}
