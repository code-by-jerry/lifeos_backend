<?php

declare(strict_types=1);

namespace App\Support\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Isolates tenant-owned Eloquent queries to the currently authenticated user.
 *
 * @implements Scope<Model>
 */
final class UserScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! Auth::check()) {
            return;
        }

        $builder->where($model->qualifyColumn('user_id'), Auth::id());
    }
}
