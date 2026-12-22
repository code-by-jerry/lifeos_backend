<?php

declare(strict_types=1);

namespace App\Domain\Planner\Services;

use Illuminate\Support\Carbon;

final class RecurrenceService
{
    public const array SUPPORTED_RULES = ['daily', 'weekly', 'monthly'];

    public function nextDueAt(?Carbon $currentDueAt, string $rule): Carbon
    {
        $base = ($currentDueAt ?? now()->utc())->copy()->utc();

        return match ($rule) {
            'daily' => $base->addDay(),
            'weekly' => $base->addWeek(),
            'monthly' => $base->addMonthNoOverflow(),
            default => $base->addDay(),
        };
    }
}
