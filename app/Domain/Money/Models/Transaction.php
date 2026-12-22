<?php

declare(strict_types=1);

namespace App\Domain\Money\Models;

use App\Domain\Money\Enums\PaymentMethod;
use App\Domain\Money\Enums\TransactionSource;
use App\Domain\Money\Enums\TransactionType;
use App\Domain\Money\Enums\UpiApp;
use App\Support\Concerns\BelongsToUser;
use App\Support\Concerns\HasUlidPublicId;
use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property int $account_id
 * @property int|null $transfer_account_id
 * @property int|null $category_id
 * @property int|null $loan_id
 * @property int|null $savings_contribution_id
 * @property TransactionType $type
 * @property int $amount
 * @property Carbon $occurred_on
 * @property string|null $note
 * @property TransactionSource $source
 * @property PaymentMethod|null $payment_method
 * @property UpiApp|null $upi_app
 * @property string|null $merchant
 * @property string|null $reference_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'ulid',
    'account_id',
    'transfer_account_id',
    'category_id',
    'loan_id',
    'savings_contribution_id',
    'type',
    'amount',
    'occurred_on',
    'note',
    'source',
    'payment_method',
    'upi_app',
    'merchant',
    'reference_id',
])]
#[Hidden(['id', 'user_id', 'account_id', 'transfer_account_id', 'category_id', 'loan_id', 'savings_contribution_id'])]
final class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use BelongsToUser, HasFactory, HasUlidPublicId, SoftDeletes;

    protected static function newFactory(): TransactionFactory
    {
        return TransactionFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'source' => TransactionSource::class,
            'payment_method' => PaymentMethod::class,
            'upi_app' => UpiApp::class,
            'amount' => 'integer',
            'occurred_on' => 'date',
            'note' => 'encrypted',
        ];
    }

    public function isLinked(): bool
    {
        return $this->loan_id !== null || $this->savings_contribution_id !== null;
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function transferAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'transfer_account_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
