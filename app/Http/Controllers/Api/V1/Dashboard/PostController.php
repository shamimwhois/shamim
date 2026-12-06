<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Actions\Posts\ArchivePost;
use App\Actions\Posts\CreatePost;
use App\Actions\Posts\DeletePost;
use App\Actions\Posts\PublishPost;
use App\Actions\Posts\UnpublishPost;
use App\Actions\Posts\UpdatePost;
use App\Data\PostMetrics;
use App\Enums\AccountPermission;
use App\Enums\CommentStatus;
use App\Enums\PostStatus;
use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Rules\PostSlug;
use App\Support\ApiPresenter;
use App\Support\MarkdownRenderer;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PostController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canManageAll = $user->hasPermission(AccountPermission::UpdateAnyPost);
        $scopeAuthorId = $canManageAll ? null : $user->id;
        $metrics = $canManageAll ? PostMetrics::forAll() : PostMetrics::forAuthor($user);

        $recentPosts = Post::query()
            ->when($scopeAuthorId !== null, fn ($q) => $q->where('user_id', $scopeAuthorId))
            ->with(['user', 'category', 'tags'])
            ->latest('updated_at')
            ->limit(6)
            ->get()
            ->map(fn (Post $post): array => ApiPresenter::postSummary($post))
            ->values()
            ->all();

        $pendingComments = Comment::query()
            ->where('status', CommentStatus::Pending->value)
            ->whereHas('post', fn ($pq) => $scopeAuthorId !== null ? $pq->where('user_id', $scopeAuthorId) : $pq)
            ->with(['post', 'user'])
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (Comment $c): array => ApiPresenter::comment($c))
            ->values()
            ->all();

        return response()->json([
            'metrics' => [
                'total_posts' => $metrics->totalPosts,
                'published_posts' => $metrics->publishedPosts,
                'draft_posts' => $metrics->draftPosts,
                'archived_posts' => $metrics->archivedPosts,
                'total_views' => $metrics->totalViews,
                'total_comments' => $metrics->totalComments,
                'pending_comments' => $metrics->pendingComments,
            ],
            'recent_posts' => $recentPosts,
            'pending_comments' => $pendingComments,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canManageAll = $user->hasPermission(AccountPermission::UpdateAnyPost);
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $query = Post::query()
            ->when(! $canManageAll, fn ($q) => $q->where('user_id', $user->id))
            ->with(['user', 'category', 'tags'])
            ->latest('updated_at');

        if ($search !== '') {
            SqlLike::whereContains($query, ['title', 'slug', 'excerpt'], $search);
        }

        if ($status !== '' && PostStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        $paginator = $query->paginate(15);

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn (Post $p): array => ApiPresenter::postSummary($p))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Post $post): JsonResponse
    {
        Gate::authorize('update', $post);
        $post->load(['user', 'category', 'tags']);

        return response()->json([
            'post' => ApiPresenter::postDetail($post, includeRawBody: true),
        ]);
    }

    public function store(Request $request, CreatePost $createPost): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{title: string, slug?: string|null, excerpt?: string|null, body: string, category_id?: int|null, tag_ids?: list<int>, is_featured?: bool, status?: string|null} $validated */
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200', new PostSlug],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'min:10', 'max:100000'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'tag_ids' => ['nullable', 'array', 'max:15'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'is_featured' => ['sometimes', 'boolean'],
            'status' => ['nullable', Rule::in([PostStatus::Draft->value, PostStatus::Published->value])],
        ]);

        $tagIds = array_map('intval', $validated['tag_ids'] ?? []);
        $wantsPublish = ($validated['status'] ?? PostStatus::Draft->value) === PostStatus::Published->value
            && $user->hasPermission(AccountPermission::PublishPost);
        $canFeature = $user->can('feature', Post::class);

        $post = $createPost->handle($user, [
            'title' => $validated['title'],
            'slug' => $validated['slug'] ?? null,
            'excerpt' => $validated['excerpt'] ?? null,
            'body' => $validated['body'],
            'category_id' => $validated['category_id'] ?? null,
            'is_featured' => $canFeature && (bool) ($validated['is_featured'] ?? false),
            'status' => $wantsPublish ? PostStatus::Published : PostStatus::Draft,
            'published_at' => $wantsPublish ? now() : null,
        ], $tagIds);

        $post->load(['user', 'category', 'tags']);

        return response()->json([
            'message' => $wantsPublish ? 'Article published.' : 'Draft saved.',
            'post' => ApiPresenter::postDetail($post, includeRawBody: true),
        ], 201);
    }

    public function update(Request $request, Post $post, UpdatePost $updatePost): JsonResponse
    {
        Gate::authorize('update', $post);

        /** @var User $user */
        $user = $request->user();

        /** @var array{title: string, slug?: string|null, excerpt?: string|null, body: string, category_id?: int|null, tag_ids?: list<int>, is_featured?: bool} $validated */
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200', new PostSlug($post->id)],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'min:10', 'max:100000'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'tag_ids' => ['nullable', 'array', 'max:15'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'is_featured' => ['sometimes', 'boolean'],
        ]);

        $tagIds = array_key_exists('tag_ids', $validated)
            ? array_map('intval', $validated['tag_ids'])
            : null;
        $canFeature = $user->can('feature', Post::class);

        $updated = $updatePost->handle($post, [
            'title' => $validated['title'],
            'slug' => $validated['slug'] ?? $post->slug,
            'excerpt' => $validated['excerpt'] ?? null,
            'body' => $validated['body'],
            'category_id' => $validated['category_id'] ?? null,
            'is_featured' => $canFeature && array_key_exists('is_featured', $validated)
                ? (bool) $validated['is_featured']
                : $post->is_featured,
        ], $tagIds);

        $updated->load(['user', 'category', 'tags']);

        return response()->json([
            'message' => 'Article updated.',
            'post' => ApiPresenter::postDetail($updated, includeRawBody: true),
        ]);
    }

    public function publish(Post $post, PublishPost $publishPost): JsonResponse
    {
        Gate::authorize('publish', $post);
        $updated = $publishPost->handle($post)->load(['user', 'category', 'tags']);

        return response()->json([
            'message' => 'Article published.',
            'post' => ApiPresenter::postSummary($updated),
        ]);
    }

    public function unpublish(Post $post, UnpublishPost $unpublishPost): JsonResponse
    {
        Gate::authorize('publish', $post);
        $updated = $unpublishPost->handle($post)->load(['user', 'category', 'tags']);

        return response()->json([
            'message' => 'Article moved to draft.',
            'post' => ApiPresenter::postSummary($updated),
        ]);
    }

    public function archive(Post $post, ArchivePost $archivePost): JsonResponse
    {
        Gate::authorize($post->status === PostStatus::Published ? 'publish' : 'update', $post);
        $updated = $archivePost->handle($post)->load(['user', 'category', 'tags']);

        return response()->json([
            'message' => 'Article archived.',
            'post' => ApiPresenter::postSummary($updated),
        ]);
    }

    public function destroy(Post $post, DeletePost $deletePost): JsonResponse
    {
        Gate::authorize('delete', $post);
        $deletePost->handle($post);

        return response()->json(['message' => 'Article deleted.']);
    }

    public function preview(Request $request, MarkdownRenderer $renderer): JsonResponse
    {
        /** @var array{markdown: string} $validated */
        $validated = $request->validate([
            'markdown' => ['required', 'string', 'max:100000'],
        ]);

        return response()->json([
            'html' => $renderer->render($validated['markdown']),
            'words' => $renderer->countWords($validated['markdown']),
            'reading_time' => $renderer->readingTime($validated['markdown']),
        ]);
    }
}
