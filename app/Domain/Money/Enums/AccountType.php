<?php

declare(strict_types=1);

namespace App\Domain\Money\Enums;

enum AccountType: string
{
    case Cash = 'cash';
    case Bank = 'bank';
    case Wallet = 'wallet';
    case CreditCard = 'credit_card';
}
