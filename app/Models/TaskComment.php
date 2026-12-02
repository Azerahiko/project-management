<?php

namespace App\Models;

use Database\Factories\TaskCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $task_id
 * @property int $user_id
 * @property string $content
 * @property string|null $decision_type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Task $task
 * @property-read User $user
 */
#[Fillable(['task_id', 'user_id', 'content', 'decision_type'])]
class TaskComment extends Model
{
    public const DECISION_APPROVED = 'approved';

    public const DECISION_REVISION = 'revision';

    public const DECISION_REJECTED = 'rejected';

    /** @use HasFactory<TaskCommentFactory> */
    use HasFactory;

    protected $table = 'task_comments';

    protected $casts = [
        'decision_type' => 'string',
    ];

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
