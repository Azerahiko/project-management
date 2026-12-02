<?php

namespace App\Http\Resources;

use App\Models\ProjectComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectCommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ProjectComment $comment */
        $comment = $this->resource;

        return [
            'id' => $comment->id,
            'project_id' => $comment->project_id,
            'user_id' => $comment->user_id,
            'content' => $comment->content,
            'author_name' => $comment->user->name ?? 'User',
            'author_avatar' => $comment->user->avatar ?? null,
            'author_initials' => $comment->user->initials ?? 'US',
            'created_at' => $comment->created_at?->toISOString(),
            'updated_at' => $comment->updated_at?->toISOString(),
            'can_update' => $request->user()?->can('update', $comment) ?? false,
            'can_delete' => $request->user()?->can('delete', $comment) ?? false,
        ];
    }
}
