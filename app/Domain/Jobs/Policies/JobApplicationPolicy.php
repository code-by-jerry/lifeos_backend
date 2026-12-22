<?php

declare(strict_types=1);

namespace App\Domain\Jobs\Policies;

use App\Domain\Jobs\Models\JobApplication;
use App\Models\User;

final class JobApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, JobApplication $jobApplication): bool
    {
        return $jobApplication->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, JobApplication $jobApplication): bool
    {
        return $jobApplication->user_id === $user->id;
    }

    public function delete(User $user, JobApplication $jobApplication): bool
    {
        return $jobApplication->user_id === $user->id;
    }
}
