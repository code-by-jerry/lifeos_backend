<?php

declare(strict_types=1);

namespace App\Domain\Loans\Models;

use App\Domain\Money\Models\Transaction;
use App\Support\Concerns\BelongsToUser;
use App\Support\Concerns\HasUlidPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property int $loan_id
 * @property int|null $transaction_id
 * @property Carbon $paid_on
 * @property int $amount
 * @property int $principal_part
 * @property int $interest_part
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'ulid',
    'loan_id',
    'transaction_id',
    'paid_on',
    'amount',
    'principal_part',
    'interest_part',
])]
#[Hidden(['id', 'user_id', 'loan_id', 'transaction_id'])]
final class LoanPayment extends Model
{
    use BelongsToUser, HasUlidPublicId;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'paid_on' => 'date',
            'amount' => 'integer',
            'principal_part' => 'integer',
            'interest_part' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
