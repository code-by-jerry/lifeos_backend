<?php

declare(strict_types=1);

namespace App\Domain\Loans\Enums;

enum PayoffStrategy: string
{
    case Avalanche = 'avalanche';
    case Snowball = 'snowball';
}
