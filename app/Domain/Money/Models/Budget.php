<?php

declare(strict_types=1);

namespace App\Domain\Money\Models;

use App\Support\Concerns\BelongsToUser;
use App\Support\Concerns\HasUlidPublicId;
use Database\Factories\BudgetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property int $category_id
 * @property Carbon $month
 * @property int $limit_amount
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['ulid', 'category_id', 'month', 'limit_amount'])]
#[Hidden(['id', 'user_id', 'category_id'])]
final class Budget extends Model
{
    /** @use HasFactory<BudgetFactory> */
    use BelongsToUser, HasFactory, HasUlidPublicId;

    protected static function newFactory(): BudgetFactory
    {
        return BudgetFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'month' => 'date',
            'limit_amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
