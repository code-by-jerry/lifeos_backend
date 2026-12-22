<?php

declare(strict_types=1);

namespace App\Domain\Learning\Models;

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
 * @property int $learning_goal_id
 * @property int $minutes
 * @property Carbon $studied_on
 * @property string|null $note
 */
#[Fillable(['ulid', 'learning_goal_id', 'minutes', 'studied_on', 'note'])]
#[Hidden(['id', 'user_id', 'learning_goal_id'])]
final class LearningLog extends Model
{
    use BelongsToUser, HasUlidPublicId;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'minutes' => 'integer',
            'studied_on' => 'date',
            'note' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<LearningGoal, $this>
     */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(LearningGoal::class, 'learning_goal_id');
    }
}
