<?php

namespace App\Models;

use Database\Factories\TaskActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $task_id
 * @property int|null $user_id
 * @property int|null $from_assignee_id
 * @property int|null $to_assignee_id
 * @property string $activity_type
 * @property string|null $field
 * @property string|null $old_value
 * @property string|null $new_value
 * @property string $description
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $created_at
 * @property-read Task $task
 * @property-read User|null $user
 * @property-read User|null $fromAssignee
 * @property-read User|null $toAssignee
 */
#[Fillable(['task_id', 'user_id', 'from_assignee_id', 'to_assignee_id', 'activity_type', 'field', 'old_value', 'new_value', 'description', 'metadata'])]
class TaskActivity extends Model
{
    /** @use HasFactory<TaskActivityFactory> */
    use HasFactory;

    protected $table = 'task_activities';

    public $timestamps = false;

    protected $casts = [
        'created_at' => 'datetime',
        'from_assignee_id' => 'integer',
        'to_assignee_id' => 'integer',
        'metadata' => 'array',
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

    /**
     * Get the user who was the assignee before the activity.
     *
     * @return BelongsTo<User, $this>
     */
    public function fromAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_assignee_id')->withTrashed();
    }

    /**
     * Get the user who became the assignee after the activity.
     *
     * @return BelongsTo<User, $this>
     */
    public function toAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_assignee_id')->withTrashed();
    }
}
