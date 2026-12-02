<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'title', 'content'])]
class CollaborationThread extends Model
{
    protected $table = 'collaboration_threads';

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<CollaborationReply, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(CollaborationReply::class, 'thread_id')->oldest();
    }

    /**
     * @return HasMany<CollaborationReply, $this>
     */
    public function repliesLatest(): HasMany
    {
        return $this->hasMany(CollaborationReply::class, 'thread_id')->latest();
    }
}
