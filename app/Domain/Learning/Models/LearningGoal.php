<?php

declare(strict_types=1);

namespace App\Domain\Learning\Models;

use App\Domain\Learning\Enums\LearningGoalStatus;
use App\Support\Concerns\BelongsToUser;
use App\Support\Concerns\HasUlidPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $title
 * @property int $target_hours
 * @property LearningGoalStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['ulid', 'title', 'target_hours', 'status'])]
#[Hidden(['id', 'user_id'])]
final class LearningGoal extends Model
{
    use BelongsToUser, HasUlidPublicId, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_hours' => 'integer',
            'status' => LearningGoalStatus::class,
        ];
    }

    /**
     * @return HasMany<LearningLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(LearningLog::class);
    }
}
