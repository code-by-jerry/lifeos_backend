<?php

declare(strict_types=1);

namespace App\Domain\Planner\Enums;

enum TaskStatus: string
{
    case Todo = 'todo';
    case Doing = 'doing';
    case Done = 'done';
}
