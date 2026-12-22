<?php

declare(strict_types=1);

namespace App\Domain\Planner\Models;

use App\Domain\Planner\Enums\TaskPriority;
use App\Domain\Planner\Enums\TaskStatus;
use App\Support\Concerns\BelongsToUser;
use App\Support\Concerns\HasUlidPublicId;
use Database\Factories\TaskFactory;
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
 * @property int|null $parent_task_id
 * @property string $title
 * @property string|null $notes
 * @property Carbon|null $due_at
 * @property TaskPriority $priority
 * @property TaskStatus $status
 * @property Carbon|null $completed_at
 * @property string|null $recurrence_rule
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'ulid',
    'parent_task_id',
    'title',
    'notes',
    'due_at',
    'priority',
    'status',
    'completed_at',
    'recurrence_rule',
])]
#[Hidden(['id', 'user_id', 'parent_task_id'])]
final class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use BelongsToUser, HasFactory, HasUlidPublicId, SoftDeletes;

    protected static function newFactory(): TaskFactory
    {
        return TaskFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
            'priority' => TaskPriority::class,
            'status' => TaskStatus::class,
            'notes' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parentTask(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_task_id');
    }
}
