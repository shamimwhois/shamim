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
use App\Support\ContentCache;
use App\Support\MarkdownRenderer;
use App\Support\SqlLike;
use Carbon\CarbonImmutable;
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
            ->cardColumns()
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
        $categoryId = (int) $request->query('category_id', 0);
        $trashed = $request->boolean('trashed') || $status === 'trashed';

        $query = Post::query()
            ->cardColumns()
            ->when($trashed, fn ($q) => $q->onlyTrashed())
            ->when(! $canManageAll, fn ($q) => $q->where('user_id', $user->id))
            ->with(['user', 'category', 'tags'])
            ->latest($trashed ? 'deleted_at' : 'updated_at');

        if ($search !== '') {
            SqlLike::whereContains($query, ['title', 'slug', 'excerpt'], $search);
        }

        if (! $trashed && $status !== '' && PostStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        if ($categoryId > 0) {
            $query->where('category_id', $categoryId);
        }

        $paginator = $query->paginate(15);

        $trashedCount = Post::query()
            ->onlyTrashed()
            ->when(! $canManageAll, fn ($q) => $q->where('user_id', $user->id))
            ->count();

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
            'trashed_count' => $trashedCount,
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

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200', new PostSlug],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'og_image_url' => ['nullable', 'url:https', 'max:500'],
            'canonical_url' => ['nullable', 'url:https', 'max:500'],
            'body' => ['required', 'string', 'min:10', 'max:100000'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'tag_ids' => ['nullable', 'array', 'max:15'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'is_featured' => ['sometimes', 'boolean'],
            'status' => ['nullable', Rule::in([PostStatus::Draft->value, PostStatus::Published->value])],
            'published_at' => ['nullable', 'date'],
        ]);

        $tagIds = array_map('intval', is_array($validated['tag_ids'] ?? null) ? $validated['tag_ids'] : []);
        $wantsPublish = ($validated['status'] ?? PostStatus::Draft->value) === PostStatus::Published->value
            && $user->hasPermission(AccountPermission::PublishPost);
        $canFeature = $user->can('feature', Post::class);
        $scheduledAt = ! empty($validated['published_at'])
            ? CarbonImmutable::parse((string) $validated['published_at'])
            : null;

        $post = $createPost->handle($user, [
            'title' => (string) $validated['title'],
            'slug' => $validated['slug'] ?? null,
            'excerpt' => $validated['excerpt'] ?? null,
            'meta_title' => $validated['meta_title'] ?? null,
            'meta_description' => $validated['meta_description'] ?? null,
            'og_image_url' => $validated['og_image_url'] ?? null,
            'canonical_url' => $validated['canonical_url'] ?? null,
            'body' => (string) $validated['body'],
            'category_id' => $validated['category_id'] ?? null,
            'is_featured' => $canFeature && (bool) ($validated['is_featured'] ?? false),
            'status' => $wantsPublish ? PostStatus::Published : PostStatus::Draft,
            'published_at' => $wantsPublish ? ($scheduledAt ?? now()->toImmutable()) : null,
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

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200', new PostSlug($post->id)],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'og_image_url' => ['nullable', 'url:https', 'max:500'],
            'canonical_url' => ['nullable', 'url:https', 'max:500'],
            'body' => ['required', 'string', 'min:10', 'max:100000'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'tag_ids' => ['nullable', 'array', 'max:15'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'is_featured' => ['sometimes', 'boolean'],
            'status' => ['nullable', Rule::in([PostStatus::Draft->value, PostStatus::Published->value, PostStatus::Archived->value])],
            'published_at' => ['nullable', 'date'],
        ]);

        $tagIds = array_key_exists('tag_ids', $validated) && is_array($validated['tag_ids'])
            ? array_map('intval', $validated['tag_ids'])
            : null;
        $canFeature = $user->can('feature', Post::class);

        $payload = [
            'title' => (string) $validated['title'],
            'slug' => $validated['slug'] ?? $post->slug,
            'excerpt' => $validated['excerpt'] ?? null,
            'meta_title' => $validated['meta_title'] ?? null,
            'meta_description' => $validated['meta_description'] ?? null,
            'og_image_url' => $validated['og_image_url'] ?? null,
            'canonical_url' => $validated['canonical_url'] ?? null,
            'body' => (string) $validated['body'],
            'category_id' => $validated['category_id'] ?? null,
            'is_featured' => $canFeature && array_key_exists('is_featured', $validated)
                ? (bool) $validated['is_featured']
                : $post->is_featured,
        ];

        if (! empty($validated['status'])) {
            $requested = PostStatus::from((string) $validated['status']);
            if ($requested === PostStatus::Published || $post->status === PostStatus::Published) {
                if ($user->hasPermission(AccountPermission::PublishPost)) {
                    $payload['status'] = $requested;
                }
            } else {
                $payload['status'] = $requested;
            }
        }

        if (array_key_exists('published_at', $validated) && ! empty($validated['published_at'])) {
            $payload['published_at'] = CarbonImmutable::parse((string) $validated['published_at']);
        }

        $updated = $updatePost->handle($post, $payload, $tagIds);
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

        return response()->json(['message' => 'Article moved to trash.']);
    }

    public function restore(int $postId): JsonResponse
    {
        $post = Post::query()->onlyTrashed()->findOrFail($postId);
        Gate::authorize('delete', $post);
        $post->restore();
        ContentCache::flush();
        $post->load(['user', 'category', 'tags']);

        return response()->json([
            'message' => 'Article restored from trash.',
            'post' => ApiPresenter::postSummary($post),
        ]);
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
