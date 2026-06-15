<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\CalculatePostRisk;
use App\Models\Post;
use App\Models\Tag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PostController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Post::class);

        $posts = Post::query()
            ->with(['user:id,name,role', 'tags:id,name,slug'])
            ->withCount('comments')
            ->latest()
            ->paginate($request->integer('per_page', 15));

        return response()->json($posts);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Post::class);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['string', 'max:50'],
        ]);

        $tagNames = $data['tags'] ?? [];
        unset($data['tags']);

        $post = $request->user()->posts()->create($data);

        if ($tagNames !== []) {
            $post->tags()->sync($this->tagIds($tagNames));
        }

        CalculatePostRisk::dispatch($post->id);

        return response()->json($post->load(['user:id,name,role', 'tags:id,name,slug']), 201);
    }

    public function show(Post $post): JsonResponse
    {
        Gate::authorize('view', $post);

        return response()->json(
            $post->load(['user:id,name,role', 'tags:id,name,slug', 'comments.user:id,name,role'])
                ->loadCount('comments')
        );
    }

    public function update(Request $request, Post $post): JsonResponse
    {
        Gate::authorize('update', $post);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'content' => ['sometimes', 'string'],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['string', 'max:50'],
        ]);

        $tagNames = $data['tags'] ?? null;
        unset($data['tags']);

        $post->update($data);

        if ($tagNames !== null) {
            $post->tags()->sync($this->tagIds($tagNames));
        }

        if (array_key_exists('content', $data)) {
            CalculatePostRisk::dispatch($post->id);
        }

        return response()->json($post->load(['user:id,name,role', 'tags:id,name,slug']));
    }

    public function destroy(Post $post): JsonResponse
    {
        Gate::authorize('delete', $post);

        $post->delete();

        return response()->json(status: 204);
    }

    public function syncTags(Request $request, Post $post): JsonResponse
    {
        Gate::authorize('tag', $post);

        $data = $request->validate([
            'tags' => ['present', 'array'],
            'tags.*' => ['string', 'max:50'],
        ]);

        $post->tags()->sync($this->tagIds($data['tags']));

        return response()->json($post->load('tags:id,name,slug'));
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, int>
     */
    private function tagIds(array $names): array
    {
        return collect($names)
            ->map(fn (string $name) => trim($name))
            ->filter()
            ->unique(fn (string $name) => Str::slug($name))
            ->map(function (string $name): int {
                $tag = Tag::query()->firstOrCreate(
                    ['slug' => Str::slug($name)],
                    ['name' => $name],
                );

                return $tag->id;
            })
            ->values()
            ->all();
    }
}
