<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CollaborationReply;
use App\Models\CollaborationThread;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CollaborationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', CollaborationThread::class);

        $threads = CollaborationThread::query()
            ->with(['user:id,name,avatar', 'replies.user:id,name,avatar'])
            ->latest()
            ->get();

        return response()->json([
            'data' => $threads->map(fn (CollaborationThread $thread): array => $this->threadPayload($thread)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', CollaborationThread::class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string', 'max:5000'],
        ]);

        $thread = CollaborationThread::create([
            'user_id' => $request->user()->id,
            'title' => $validated['title'],
            'content' => $validated['content'],
        ]);

        $thread->load('user:id,name,avatar');

        return response()->json(['data' => $this->threadPayload($thread)], 201);
    }

    public function reply(Request $request, CollaborationThread $thread): JsonResponse
    {
        Gate::authorize('reply', $thread);

        $validated = $request->validate([
            'content' => ['required', 'string', 'max:5000'],
        ]);

        /** @var CollaborationReply */
        $reply = $thread->replies()->create([
            'user_id' => $request->user()->id,
            'content' => $validated['content'],
        ]);

        $reply->load('user:id,name,avatar');

        return response()->json([
            'data' => $this->replyPayload($reply),
        ], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $threadId = $request->route('thread');
        $replyId = $request->route('reply');

        /** @var CollaborationThread|CollaborationReply */
        $model = $threadId
                    ? CollaborationThread::findOrFail($threadId)
                    : CollaborationReply::findOrFail($replyId);

        Gate::authorize('delete', $model);

        $model->delete();

        return response()->json(status: 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function threadPayload(CollaborationThread $thread): array
    {
        return [
            'id' => $thread->id,
            'title' => $thread->title,
            'content' => $thread->content,
            'user_id' => $thread->user_id,
            'author_name' => $thread->user->name ?? 'User',
            'author_avatar' => $thread->user->avatar ?? null,
            'author_initials' => $thread->user->initials ?? 'US',
            'created_at' => $thread->created_at?->toISOString(),
            'replies' => $thread->relationLoaded('replies')
                ? $thread->replies->map(fn (CollaborationReply $reply): array => $reply->replyPayload())->values()
                : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function replyPayload(CollaborationReply $reply): array
    {
        return [
            'id' => $reply->id,
            'thread_id' => $reply->thread_id,
            'content' => $reply->content,
            'user_id' => $reply->user_id,
            'author_name' => $reply->user->name ?? 'User',
            'author_avatar' => $reply->user->avatar ?? null,
            'author_initials' => $reply->user->initials ?? 'US',
            'created_at' => $reply->created_at?->toISOString(),
        ];
    }
}
