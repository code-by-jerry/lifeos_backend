<?php

declare(strict_types=1);

namespace App\Domain\Money\Enums;

enum UpiApp: string
{
    case Gpay = 'gpay';
    case PhonePe = 'phonepe';
    case Paytm = 'paytm';
    case Cred = 'cred';
    case AmazonPay = 'amazon_pay';
    case Bhim = 'bhim';
    case Other = 'other';
}
