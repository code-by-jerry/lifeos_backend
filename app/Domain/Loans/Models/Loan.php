<?php

declare(strict_types=1);

namespace App\Domain\Loans\Models;

use App\Domain\Loans\Enums\LoanStatus;
use App\Support\Concerns\BelongsToUser;
use App\Support\Concerns\HasUlidPublicId;
use Database\Factories\LoanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $lender
 * @property int $principal
 * @property int $interest_rate_bps
 * @property int $emi_amount
 * @property int $emi_day
 * @property int $tenure_months
 * @property Carbon $start_date
 * @property LoanStatus $status
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'ulid',
    'lender',
    'principal',
    'interest_rate_bps',
    'emi_amount',
    'emi_day',
    'tenure_months',
    'start_date',
    'status',
    'notes',
])]
#[Hidden(['id', 'user_id'])]
final class Loan extends Model
{
    /** @use HasFactory<LoanFactory> */
    use BelongsToUser, HasFactory, HasUlidPublicId, SoftDeletes;

    protected static function newFactory(): LoanFactory
    {
        return LoanFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'principal' => 'integer',
            'interest_rate_bps' => 'integer',
            'emi_amount' => 'integer',
            'emi_day' => 'integer',
            'tenure_months' => 'integer',
            'start_date' => 'date',
            'status' => LoanStatus::class,
            'notes' => 'encrypted',
        ];
    }

    /**
     * @return HasMany<LoanPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(LoanPayment::class);
    }
}
