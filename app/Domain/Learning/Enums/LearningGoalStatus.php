<?php

declare(strict_types=1);

namespace App\Domain\Learning\Enums;

enum LearningGoalStatus: string
{
    case Active = 'active';
    case Completed = 'completed';
    case Archived = 'archived';
}
