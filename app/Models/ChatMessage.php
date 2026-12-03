<?php

namespace App\Models;

use App\Enums\ProjectRole;
use App\Support\Roles;
use Database\Factories\ChatMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'reply_to_id', 'body', 'mentions'])]
class ChatMessage extends Model
{
    /**
     * @use HasFactory<ChatMessageFactory>
     */
    use HasFactory;

    protected $table = 'global_chat_messages';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mentions' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<ChatMessage, $this>
     */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    /**
     * Label badge untuk penulis pesan.
     *
     * Urutan prioritas: Administrator, Project Manager, Reviewer,
     * lalu spesialisasi project (Frontend/Backend/Fullstack/UI/UX).
     */
    public static function roleLabelFor(User $user): string
    {
        if ($user->hasRole(Roles::ADMINISTRATOR)) {
            return 'Administrator';
        }
        if ($user->hasRole(Roles::PROJECT_MANAGER)) {
            return 'Project Manager';
        }
        if ($user->hasRole(Roles::REVIEWER)) {
            return 'Reviewer';
        }
        $specialization = $user->projectMemberships()->first()?->specialization;

        return match ($specialization) {
            ProjectRole::FRONTEND => 'Frontend',
            ProjectRole::BACKEND => 'Backend',
            ProjectRole::FULLSTACK => 'Fullstack',
            ProjectRole::UI_UX => 'UI/UX',
            default => 'Developer',
        };
    }
}
