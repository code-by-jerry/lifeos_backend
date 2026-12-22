<?php

declare(strict_types=1);

namespace App\Domain\Savings\Models;

use App\Domain\Savings\Enums\SavingsGoalStatus;
use App\Support\Concerns\BelongsToUser;
use App\Support\Concerns\HasUlidPublicId;
use Database\Factories\SavingsGoalFactory;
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
 * @property string $name
 * @property int $target_amount
 * @property Carbon|null $target_date
 * @property SavingsGoalStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['ulid', 'name', 'target_amount', 'target_date', 'status'])]
#[Hidden(['id', 'user_id'])]
final class SavingsGoal extends Model
{
    /** @use HasFactory<SavingsGoalFactory> */
    use BelongsToUser, HasFactory, HasUlidPublicId, SoftDeletes;

    protected static function newFactory(): SavingsGoalFactory
    {
        return SavingsGoalFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_amount' => 'integer',
            'target_date' => 'date',
            'status' => SavingsGoalStatus::class,
        ];
    }

    /**
     * @return HasMany<SavingsContribution, $this>
     */
    public function contributions(): HasMany
    {
        return $this->hasMany(SavingsContribution::class);
    }
}
