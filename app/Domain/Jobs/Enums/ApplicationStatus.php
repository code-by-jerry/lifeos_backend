<?php

declare(strict_types=1);

namespace App\Domain\Jobs\Enums;

enum ApplicationStatus: string
{
    case Saved = 'saved';
    case Applied = 'applied';
    case Screening = 'screening';
    case Interview = 'interview';
    case Offer = 'offer';
    case Rejected = 'rejected';
    case Accepted = 'accepted';
}
