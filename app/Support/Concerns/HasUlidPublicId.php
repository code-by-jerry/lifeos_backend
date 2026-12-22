<?php

declare(strict_types=1);

namespace App\Support\Concerns;

use Illuminate\Support\Str;

trait HasUlidPublicId
{
    public static function bootHasUlidPublicId(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->getAttribute('ulid'))) {
                $model->setAttribute('ulid', (string) Str::ulid());
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }
}
