<?php

declare(strict_types=1);

namespace App\Domain\Money\Enums;

enum TransactionSource: string
{
    case Manual = 'manual';
    case Ai = 'ai';
    case Import = 'import';
}
