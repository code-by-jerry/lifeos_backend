<?php

declare(strict_types=1);

namespace App\Domain\Loans\Enums;

enum LoanStatus: string
{
    case Active = 'active';
    case Closed = 'closed';
}
