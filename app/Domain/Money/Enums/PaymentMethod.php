<?php

declare(strict_types=1);

namespace App\Domain\Money\Enums;

enum PaymentMethod: string
{
    case Upi = 'upi';
    case Card = 'card';
    case Cash = 'cash';
    case NetBanking = 'net_banking';
    case AutoDebit = 'auto_debit';
    case Cheque = 'cheque';
}
