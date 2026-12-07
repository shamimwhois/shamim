<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Posts\ResolveRelatedPosts;
use App\Enums\AccountPermission;
use App\Enums\CommentStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Support\ApiPresenter;
use App\Support\ContentCache;
use App\Support\MarkdownRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class BlogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $categorySlug = trim((string) $request->query('category', ''));
        $tagSlug = trim((string) $request->query('tag', ''));
        $perPage = max(1, min(24, (int) $request->query('per_page', (string) config('portfolio.blog.per_page', 9))));

        $query = Post::query()
            ->published()
            ->cardColumns()
            ->with(['user', 'category', 'tags'])
            ->latest('published_at');

        if ($search !== '') {
            $query->search($search);
        }

        if ($categorySlug !== '') {
            $query->whereHas('category', fn (Builder $q) => $q->where('slug', $categorySlug));
        }

        if ($tagSlug !== '') {
            $query->whereHas('tags', fn (Builder $q) => $q->where('slug', $tagSlug));
        }

        $paginator = $query->paginate($perPage);

        $facets = ContentCache::flexible('api.v1.blog.facets', 180, 900, static function (): array {
            return [
                'categories' => Category::query()
                    ->where('posts_count', '>', 0)
                    ->orderBy('name')
                    ->get()
                    ->map(fn (Category $c): array => ApiPresenter::category($c))
                    ->values()
                    ->all(),
                'tags' => Tag::query()
                    ->where('posts_count', '>', 0)
                    ->orderByDesc('posts_count')
                    ->orderBy('name')
                    ->limit(24)
                    ->get()
                    ->map(fn (Tag $t): array => ApiPresenter::tag($t))
                    ->values()
                    ->all(),
            ];
        });

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn (Post $post): array => ApiPresenter::postSummary($post))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'facets' => $facets,
        ]);
    }

    public function show(
        Request $request,
        Post $post,
        ResolveRelatedPosts $resolveRelated,
        MarkdownRenderer $renderer,
    ): JsonResponse {
        if (! $post->isPublished()) {
            return response()->json(['message' => 'Article not found.'], 404);
        }

        $ipHash = hash('sha256', (string) $request->ip().'|'.(string) config('app.key'));
        if (Cache::add("post:view:{$post->id}:{$ipHash}", 1, 900)) {
            Post::query()->whereKey($post->id)->increment('view_count');
            $post->view_count++;
        }

        $post->load(['user', 'category', 'tags']);

        $comments = $post->comments()
            ->with('user')
            ->where('status', CommentStatus::Approved->value)
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (Comment $comment): array => ApiPresenter::comment($comment))
            ->values()
            ->all();

        $relatedCollection = $resolveRelated->handle($post, (int) config('portfolio.blog.related_limit', 3));
        $relatedCollection->loadMissing(['user', 'category', 'tags']);

        $related = $relatedCollection
            ->map(fn (Post $item): array => ApiPresenter::postSummary($item))
            ->values()
            ->all();

        $toc = $renderer->outline($post->body_html ?? '');

        return response()->json([
            'post' => ApiPresenter::postDetail($post),
            'toc' => $toc,
            'comments' => $comments,
            'related' => $related,
        ]);
    }

    public function storeComment(Request $request, Post $post): JsonResponse
    {
        if (! $post->isPublished()) {
            return response()->json(['message' => 'Article not found.'], 404);
        }

        /** @var User $user */
        $user = $request->user();

        /** @var array{body: string} $validated */
        $validated = $request->validate([
            'body' => [
                'required',
                'string',
                'min:'.(int) config('portfolio.blog.comment_min_length', 3),
                'max:'.(int) config('portfolio.blog.comment_max_length', 2000),
            ],
        ]);

        $autoApprove = $user->hasPermission(AccountPermission::ModerateComments);

        $comment = new Comment([
            'post_id' => $post->id,
            'body' => trim($validated['body']),
        ]);
        $comment->user_id = $user->id;
        $comment->status = $autoApprove ? CommentStatus::Approved : CommentStatus::Pending;
        $comment->save();
        $comment->load('user');

        return response()->json([
            'message' => $autoApprove
                ? 'Comment published.'
                : 'Comment submitted and queued for moderation.',
            'comment' => ApiPresenter::comment($comment),
        ], 201);
    }
}
