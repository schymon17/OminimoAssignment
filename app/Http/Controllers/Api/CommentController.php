<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CommentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Comment::class);

        $comments = Comment::query()
            ->with(['user:id,name,role', 'post:id,title'])
            ->when($request->filled('post_id'), fn ($query) => $query->where('post_id', $request->integer('post_id')))
            ->latest()
            ->paginate($request->integer('per_page', 15));

        return response()->json($comments);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Comment::class);

        $data = $request->validate([
            'post_id' => ['required', 'exists:posts,id'],
            'body' => ['required', 'string'],
        ]);

        $post = Post::query()->findOrFail($data['post_id']);
        $comment = $post->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $data['body'],
        ]);

        return response()->json($comment->load(['user:id,name,role', 'post:id,title']), 201);
    }

    public function show(Comment $comment): JsonResponse
    {
        Gate::authorize('view', $comment);

        return response()->json($comment->load(['user:id,name,role', 'post:id,title']));
    }

    public function update(Request $request, Comment $comment): JsonResponse
    {
        Gate::authorize('update', $comment);

        $data = $request->validate([
            'body' => ['required', 'string'],
        ]);

        $comment->update($data);

        return response()->json($comment->load(['user:id,name,role', 'post:id,title']));
    }

    public function destroy(Comment $comment): JsonResponse
    {
        Gate::authorize('delete', $comment);

        $comment->delete();

        return response()->json(status: 204);
    }

    public function flag(Request $request, Comment $comment): JsonResponse
    {
        Gate::authorize('moderate', $comment);

        $comment->update([
            'flagged' => true,
            'flagged_by' => $request->user()->id,
            'flagged_at' => now(),
        ]);

        return response()->json($comment->fresh()->load(['user:id,name,role', 'flaggedBy:id,name,role']));
    }

    public function unflag(Comment $comment): JsonResponse
    {
        Gate::authorize('moderate', $comment);

        $comment->update([
            'flagged' => false,
            'flagged_by' => null,
            'flagged_at' => null,
        ]);

        return response()->json($comment->fresh()->load(['user:id,name,role']));
    }
}
