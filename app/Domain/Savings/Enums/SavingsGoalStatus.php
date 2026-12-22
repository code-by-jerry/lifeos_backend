<?php

declare(strict_types=1);

namespace App\Domain\Savings\Enums;

enum SavingsGoalStatus: string
{
    case Active = 'active';
    case Achieved = 'achieved';
    case Archived = 'archived';
}
