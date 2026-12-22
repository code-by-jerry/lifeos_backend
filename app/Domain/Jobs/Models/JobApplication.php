<?php

declare(strict_types=1);

namespace App\Domain\Jobs\Models;

use App\Domain\Jobs\Enums\ApplicationStatus;
use App\Support\Concerns\BelongsToUser;
use App\Support\Concerns\HasUlidPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $company
 * @property string $role
 * @property string|null $url
 * @property string|null $source
 * @property ApplicationStatus $status
 * @property Carbon|null $applied_on
 * @property Carbon|null $follow_up_on
 * @property string|null $resume_version
 * @property string|null $notes
 */
#[Fillable([
    'ulid',
    'company',
    'role',
    'url',
    'source',
    'status',
    'applied_on',
    'follow_up_on',
    'resume_version',
    'notes',
])]
#[Hidden(['id', 'user_id'])]
final class JobApplication extends Model
{
    use BelongsToUser, HasUlidPublicId, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'applied_on' => 'date',
            'follow_up_on' => 'date',
            'notes' => 'encrypted',
        ];
    }
}
