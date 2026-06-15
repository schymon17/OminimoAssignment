<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function posts(Request $request): JsonResponse
    {
        $filters = $request->validate($this->filterRules());
        $logic = $filters['logic'] ?? 'and';

        $query = $this->postReportQuery();

        $this->applyPostFilters($query, $filters, $logic);
        $this->applySorting($query, $request, ['created_at', 'risk_score', 'comments_count', 'title']);

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function comments(Request $request): JsonResponse
    {
        $filters = $request->validate($this->filterRules());
        $logic = $filters['logic'] ?? 'and';

        $query = $this->commentReportQuery();

        $this->applyCommentFilters($query, $filters, $logic);
        $this->applySorting($query, $request, ['created_at', 'flagged']);

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function analytics(): JsonResponse
    {
        $totalPosts = Post::query()->count();
        $totalComments = Comment::query()->count();

        return response()->json([
            'total_posts' => $totalPosts,
            'total_comments' => $totalComments,
            'average_comments_per_post' => $totalPosts === 0 ? 0 : round($totalComments / $totalPosts, 2),
            'top_users' => User::query()
                ->withCount(['posts', 'comments'])
                ->orderByDesc('posts_count')
                ->limit(5)
                ->get(['id', 'name', 'email', 'role']),
            'most_common_tags' => Tag::query()
                ->withCount('posts')
                ->orderByDesc('posts_count')
                ->limit(10)
                ->get(['id', 'name', 'slug']),
            'risk_breakdown' => Post::query()
                ->select('risk_level', DB::raw('count(*) as total'))
                ->groupBy('risk_level')
                ->pluck('total', 'risk_level'),
        ]);
    }

    public function exportPosts(Request $request): StreamedResponse
    {
        $filters = $request->validate($this->filterRules());
        $logic = $filters['logic'] ?? 'and';

        $query = $this->postReportQuery(includeAuthorEmail: true);

        $this->applyPostFilters($query, $filters, $logic);
        $this->applySorting($query, $request, ['created_at', 'risk_score', 'comments_count', 'title']);

        return $this->streamCsv('posts-report.csv', [
            'id',
            'title',
            'author',
            'author_email',
            'author_role',
            'risk_score',
            'risk_level',
            'comments_count',
            'tags',
            'created_at',
        ], function ($output) use ($query): void {
            $query->chunk(200, function ($posts) use ($output): void {
                foreach ($posts as $post) {
                    fputcsv($output, [
                        $post->id,
                        $post->title,
                        $post->user?->name,
                        $post->user?->email,
                        $post->user?->role,
                        $post->risk_score,
                        $post->risk_level,
                        $post->comments_count,
                        $post->tags->pluck('name')->join(', '),
                        $post->created_at?->toISOString(),
                    ]);
                }
            });
        });
    }

    public function exportComments(Request $request): StreamedResponse
    {
        $filters = $request->validate($this->filterRules());
        $logic = $filters['logic'] ?? 'and';

        $query = $this->commentReportQuery(includeAuthorEmail: true);

        $this->applyCommentFilters($query, $filters, $logic);
        $this->applySorting($query, $request, ['created_at', 'flagged']);

        return $this->streamCsv('comments-report.csv', [
            'id',
            'post_id',
            'post_title',
            'post_risk_level',
            'author',
            'author_email',
            'author_role',
            'flagged',
            'body',
            'created_at',
        ], function ($output) use ($query): void {
            $query->chunk(200, function ($comments) use ($output): void {
                foreach ($comments as $comment) {
                    fputcsv($output, [
                        $comment->id,
                        $comment->post_id,
                        $comment->post?->title,
                        $comment->post?->risk_level,
                        $comment->user?->name,
                        $comment->user?->email,
                        $comment->user?->role,
                        $comment->flagged ? 'yes' : 'no',
                        $comment->body,
                        $comment->created_at?->toISOString(),
                    ]);
                }
            });
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function filterRules(): array
    {
        return [
            'logic' => ['sometimes', Rule::in(['and', 'or'])],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date'],
            'risk_level' => ['sometimes', Rule::in(['low', 'medium', 'high'])],
            'flagged' => ['sometimes', 'boolean'],
            'min_comments' => ['sometimes', 'integer', 'min:0'],
            'max_comments' => ['sometimes', 'integer', 'min:0'],
            'user_role' => ['sometimes', Rule::in(User::ROLES)],
            'sort' => ['sometimes', 'string'],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
        ];
    }

    /**
     * @return Builder<Post>
     */
    private function postReportQuery(bool $includeAuthorEmail = false): Builder
    {
        $authorFields = $includeAuthorEmail ? 'user:id,name,email,role' : 'user:id,name,role';

        return Post::query()
            ->with([$authorFields, 'tags:id,name,slug'])
            ->withCount('comments');
    }

    /**
     * @return Builder<Comment>
     */
    private function commentReportQuery(bool $includeAuthorEmail = false): Builder
    {
        $authorFields = $includeAuthorEmail ? 'user:id,name,email,role' : 'user:id,name,role';

        return Comment::query()
            ->with([$authorFields, 'post:id,title,risk_level'])
            ->select('comments.*');
    }

    /**
     * @param  Builder<Post>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyPostFilters(Builder $query, array $filters, string $logic): void
    {
        if ($logic === 'or') {
            $query->where(fn (Builder $query) => $this->applyPostOrFilters($query, $filters));

            return;
        }

        if (isset($filters['date_from'])) {
            $query->where('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->where('created_at', '<=', $filters['date_to']);
        }

        if (isset($filters['risk_level'])) {
            $query->where('risk_level', $filters['risk_level']);
        }

        if (isset($filters['user_role'])) {
            $query->whereHas('user', fn (Builder $query) => $query->where('role', $filters['user_role']));
        }

        if (isset($filters['flagged'])) {
            $query->whereHas('comments', fn (Builder $query) => $query->where('flagged', $filters['flagged']));
        }

        if (isset($filters['min_comments'])) {
            $query->has('comments', '>=', $filters['min_comments']);
        }

        if (isset($filters['max_comments'])) {
            $query->has('comments', '<=', $filters['max_comments']);
        }
    }

    /**
     * @param  Builder<Comment>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyCommentFilters(Builder $query, array $filters, string $logic): void
    {
        if ($logic === 'or') {
            $query->where(fn (Builder $query) => $this->applyCommentOrFilters($query, $filters));

            return;
        }

        if (isset($filters['date_from'])) {
            $query->where('comments.created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->where('comments.created_at', '<=', $filters['date_to']);
        }

        if (isset($filters['flagged'])) {
            $query->where('flagged', $filters['flagged']);
        }

        if (isset($filters['risk_level'])) {
            $query->whereHas('post', fn (Builder $query) => $query->where('risk_level', $filters['risk_level']));
        }

        if (isset($filters['user_role'])) {
            $query->whereHas('user', fn (Builder $query) => $query->where('role', $filters['user_role']));
        }
    }

    /**
     * @param  Builder<Post>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyPostOrFilters(Builder $query, array $filters): void
    {
        if (isset($filters['date_from'])) {
            $query->orWhere('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->orWhere('created_at', '<=', $filters['date_to']);
        }

        if (isset($filters['risk_level'])) {
            $query->orWhere('risk_level', $filters['risk_level']);
        }

        if (isset($filters['user_role'])) {
            $query->orWhereHas('user', fn (Builder $query) => $query->where('role', $filters['user_role']));
        }

        if (isset($filters['flagged'])) {
            $query->orWhereHas('comments', fn (Builder $query) => $query->where('flagged', $filters['flagged']));
        }

        if (isset($filters['min_comments'])) {
            $query->has('comments', '>=', $filters['min_comments'], 'or');
        }

        if (isset($filters['max_comments'])) {
            $query->has('comments', '<=', $filters['max_comments'], 'or');
        }
    }

    /**
     * @param  Builder<Comment>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyCommentOrFilters(Builder $query, array $filters): void
    {
        if (isset($filters['date_from'])) {
            $query->orWhere('comments.created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->orWhere('comments.created_at', '<=', $filters['date_to']);
        }

        if (isset($filters['flagged'])) {
            $query->orWhere('flagged', $filters['flagged']);
        }

        if (isset($filters['risk_level'])) {
            $query->orWhereHas('post', fn (Builder $query) => $query->where('risk_level', $filters['risk_level']));
        }

        if (isset($filters['user_role'])) {
            $query->orWhereHas('user', fn (Builder $query) => $query->where('role', $filters['user_role']));
        }
    }

    /**
     * @param  Builder<Post|Comment>  $query
     * @param  array<int, string>  $allowed
     */
    private function applySorting(Builder $query, Request $request, array $allowed): void
    {
        $sort = $request->string('sort', 'created_at')->toString();
        $direction = $request->string('direction', 'desc')->toString();

        if (! in_array($sort, $allowed, true)) {
            $sort = 'created_at';
        }

        $query->orderBy($sort, $direction === 'asc' ? 'asc' : 'desc');
    }

    /**
     * @param  array<int, string>  $headers
     */
    private function streamCsv(string $filename, array $headers, callable $writeRows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $writeRows): void {
            $output = fopen('php://output', 'w');

            fputcsv($output, $headers);
            $writeRows($output);
            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
