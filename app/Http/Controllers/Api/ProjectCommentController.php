<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectCommentResource;
use App\Models\Project;
use App\Models\ProjectComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProjectCommentController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $comments = $project->comments()
            ->with(['user:id,name,avatar', 'project'])
            ->latest()
            ->get();

        return response()->json([
            'data' => ProjectCommentResource::collection($comments)->resolve($request),
        ]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', [ProjectComment::class, $project]);

        $validated = $request->validate([
            'content' => ['required', 'string', 'max:2000'],
        ]);

        $comment = $project->comments()->create([
            'user_id' => $request->user()->id,
            'content' => $validated['content'],
        ]);

        $comment->load(['user:id,name,avatar', 'project']);

        return response()->json([
            'data' => ProjectCommentResource::make($comment)->resolve($request),
        ], 201);
    }

    public function update(Request $request, ProjectComment $comment): JsonResponse
    {
        Gate::authorize('update', $comment);

        $validated = $request->validate([
            'content' => ['required', 'string', 'max:2000'],
        ]);

        $comment->update([
            'content' => $validated['content'],
        ]);

        $comment->load(['user:id,name,avatar', 'project']);

        return response()->json([
            'data' => ProjectCommentResource::make($comment)->resolve($request),
        ]);
    }

    public function destroy(ProjectComment $comment): JsonResponse
    {
        Gate::authorize('delete', $comment);

        $comment->delete();

        return response()->json(status: 204);
    }
}
