<?php

declare(strict_types=1);

namespace App\Domain\Savings\Models;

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
 * @property int $savings_goal_id
 * @property int|null $transaction_id
 * @property int $amount
 * @property Carbon $contributed_on
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['ulid', 'savings_goal_id', 'transaction_id', 'amount', 'contributed_on', 'note'])]
#[Hidden(['id', 'user_id', 'savings_goal_id', 'transaction_id'])]
final class SavingsContribution extends Model
{
    use BelongsToUser, HasUlidPublicId;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'contributed_on' => 'date',
            'note' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<SavingsGoal, $this>
     */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(SavingsGoal::class, 'savings_goal_id');
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
