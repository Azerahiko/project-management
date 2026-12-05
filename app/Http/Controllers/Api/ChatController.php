<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class ChatController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ChatMessage::class);

        $validated = $request->validate([
            'after_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = ChatMessage::query()
            ->with([
                'user:id,name,avatar',
                'replyTo:id,body,user_id',
                'replyTo.user:id,name',
            ]);

        if (isset($validated['after_id'])) {
            $messages = $query
                ->where('id', '>', $validated['after_id'])
                ->orderBy('id')
                ->get();
        } else {
            $messages = $query
                ->orderByDesc('id')
                ->limit(60)
                ->get()
                ->reverse()
                ->values();
        }

        return response()->json([
            'messages' => $messages
                ->map(fn (ChatMessage $message): array => $this->messagePayload($message, $request->user()))
                ->values(),
            'mentionable_users' => $this->mentionableUsers(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', ChatMessage::class);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'reply_to_id' => ['nullable', 'integer', 'exists:global_chat_messages,id'],
            'mention_ids' => ['nullable', 'array'],
            'mention_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $message = ChatMessage::create([
            'user_id' => $request->user()->id,
            'reply_to_id' => $validated['reply_to_id'] ?? null,
            'body' => $validated['body'],
            'mentions' => $this->sanitizeMentionIds($validated['mention_ids'] ?? []),
        ]);

        $message->load([
            'user:id,name,avatar',
            'replyTo:id,body,user_id',
            'replyTo.user:id,name',
        ]);

        return response()->json([
            'message' => $this->messagePayload($message, $request->user()),
        ], 201);
    }

    public function update(Request $request, ChatMessage $message): JsonResponse
    {
        Gate::authorize('update', $message);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'mention_ids' => ['nullable', 'array'],
            'mention_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $message->update([
            'body' => $validated['body'],
            'mentions' => $this->sanitizeMentionIds($validated['mention_ids'] ?? []),
            'edited_at' => now(),
        ]);

        $message->load([
            'user:id,name,avatar',
            'replyTo:id,body,user_id',
            'replyTo.user:id,name',
        ]);

        return response()->json([
            'message' => $this->messagePayload($message, $request->user()),
        ]);
    }

    public function destroy(Request $request, ChatMessage $message): JsonResponse
    {
        Gate::authorize('delete', $message);

        $message->delete();

        return response()->json(null, 204);
    }

    /**
     * @param  array<int, mixed>  $submittedMentionIds
     * @return list<int>
     */
    private function sanitizeMentionIds(array $submittedMentionIds): array
    {
        $uniqueIds = array_values(array_unique(array_map(
            fn (mixed $id): int => (int) $id,
            $submittedMentionIds
        )));

        if ($uniqueIds === []) {
            return [];
        }

        $allowedIds = User::query()
            ->withoutRole(Roles::CLIENT)
            ->where('is_active', true)
            ->whereIn('id', $uniqueIds)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return array_values(array_filter(
            $uniqueIds,
            fn (int $id): bool => in_array($id, $allowedIds, true)
        ));
    }

    /**
     * @return Collection<int, array{id: int, name: string, avatar: string|null, initials: string}>
     */
    private function mentionableUsers(): Collection
    {
        return User::query()
            ->withoutRole(Roles::CLIENT)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'avatar'])
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar' => $user->avatar,
                'initials' => $user->initials,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function messagePayload(ChatMessage $message, ?User $viewer = null): array
    {
        return [
            'id' => $message->id,
            'user_id' => $message->user_id,
            'body' => $message->body,
            'mentions' => $message->mentions ?? [],
            'created_at' => $message->created_at?->toISOString(),
            'edited_at' => $message->edited_at?->toISOString(),
            'can_edit' => $viewer?->can('update', $message) ?? false,
            'can_delete' => $viewer?->can('delete', $message) ?? false,
            'user' => [
                'id' => $message->user->id,
                'name' => $message->user->name,
                'avatar' => $message->user->avatar,
                'initials' => $message->user->initials,
            ],
            'reply_to' => $message->replyTo
                ? [
                    'id' => $message->replyTo->id,
                    'body' => $message->replyTo->body,
                    'user_name' => $message->replyTo->user->name ?? 'Pengguna',
                ]
                : null,
        ];
    }
}
