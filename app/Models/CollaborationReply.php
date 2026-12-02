<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['thread_id', 'user_id', 'content'])]
class CollaborationReply extends Model
{
    protected $table = 'collaboration_replies';

    /**
     * @return BelongsTo<CollaborationThread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(CollaborationThread::class, 'thread_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array{
     *     id: int,
     *     thread_id: int,
     *     content: string,
     *     user_id: int,
     *     author_name: string,
     *     author_avatar: string|null,
     *     author_initials: string,
     *     created_at: string
     * }
     */
    public function replyPayload(): array
    {
        return [
            'id' => $this->id,
            'thread_id' => $this->thread_id,
            'content' => $this->content,
            'user_id' => $this->user_id,
            'author_name' => $this->user->name ?? 'User',
            'author_avatar' => $this->user->avatar ?? null,
            'author_initials' => $this->user->initials ?? 'US',
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
