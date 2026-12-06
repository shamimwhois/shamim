<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Comments\ApproveComment;
use App\Actions\Comments\RejectComment;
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
use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Rules\PostSlug;
use App\Support\ApiPresenter;
use App\Support\ContentCache;
use App\Support\MarkdownRenderer;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $scopeAuthorId = $user->isAdmin() ? null : $user->id;
        $metrics = $user->isAdmin() ? PostMetrics::forAll() : PostMetrics::forAuthor($user);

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

    public function posts(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $query = Post::query()
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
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

    public function showPost(Post $post): JsonResponse
    {
        Gate::authorize('update', $post);
        $post->load(['user', 'category', 'tags']);

        return response()->json([
            'post' => ApiPresenter::postDetail($post, includeRawBody: true),
        ]);
    }

    public function storePost(Request $request, CreatePost $createPost): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{title: string, slug?: string|null, excerpt?: string|null, body: string, category_id?: int|null, tag_ids?: list<int>, is_featured?: bool, status?: string|null, seo_title?: string|null, seo_description?: string|null} $validated */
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
            'seo_title' => ['nullable', 'string', 'max:160'],
            'seo_description' => ['nullable', 'string', 'max:320'],
        ]);

        $tagIds = array_map('intval', $validated['tag_ids'] ?? []);
        $wantsPublish = ($validated['status'] ?? PostStatus::Draft->value) === PostStatus::Published->value;

        if ($wantsPublish && ! $user->hasPermission(AccountPermission::PublishPost)) {
            $wantsPublish = false;
        }

        $post = $createPost->handle($user, [
            'title' => $validated['title'],
            'slug' => $validated['slug'] ?? null,
            'excerpt' => $validated['excerpt'] ?? null,
            'body' => $validated['body'],
            'category_id' => $validated['category_id'] ?? null,
            'is_featured' => (bool) ($validated['is_featured'] ?? false),
            'status' => $wantsPublish ? PostStatus::Published : PostStatus::Draft,
            'published_at' => $wantsPublish ? now() : null,
            'seo_title' => $validated['seo_title'] ?? null,
            'seo_description' => $validated['seo_description'] ?? null,
        ], $tagIds);

        $post->load(['user', 'category', 'tags']);

        return response()->json([
            'message' => $wantsPublish ? 'Article published.' : 'Draft saved.',
            'post' => ApiPresenter::postDetail($post, includeRawBody: true),
        ], 201);
    }

    public function updatePost(Request $request, Post $post, UpdatePost $updatePost): JsonResponse
    {
        Gate::authorize('update', $post);

        /** @var array{title: string, slug?: string|null, excerpt?: string|null, body: string, category_id?: int|null, tag_ids?: list<int>, is_featured?: bool, seo_title?: string|null, seo_description?: string|null} $validated */
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200', new PostSlug($post->id)],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'min:10', 'max:100000'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'tag_ids' => ['nullable', 'array', 'max:15'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'is_featured' => ['sometimes', 'boolean'],
            'seo_title' => ['nullable', 'string', 'max:160'],
            'seo_description' => ['nullable', 'string', 'max:320'],
        ]);

        $tagIds = array_key_exists('tag_ids', $validated)
            ? array_map('intval', $validated['tag_ids'])
            : null;

        $updated = $updatePost->handle($post, [
            'title' => $validated['title'],
            'slug' => $validated['slug'] ?? $post->slug,
            'excerpt' => $validated['excerpt'] ?? null,
            'body' => $validated['body'],
            'category_id' => $validated['category_id'] ?? null,
            'is_featured' => (bool) ($validated['is_featured'] ?? $post->is_featured),
            'seo_title' => $validated['seo_title'] ?? null,
            'seo_description' => $validated['seo_description'] ?? null,
        ], $tagIds);

        $updated->load(['user', 'category', 'tags']);

        return response()->json([
            'message' => 'Article updated.',
            'post' => ApiPresenter::postDetail($updated, includeRawBody: true),
        ]);
    }

    public function publishPost(Post $post, PublishPost $publishPost): JsonResponse
    {
        Gate::authorize('publish', $post);
        $updated = $publishPost->handle($post);
        $updated->load(['user', 'category', 'tags']);

        return response()->json([
            'message' => 'Article published.',
            'post' => ApiPresenter::postSummary($updated),
        ]);
    }

    public function unpublishPost(Post $post, UnpublishPost $unpublishPost): JsonResponse
    {
        Gate::authorize('publish', $post);
        $updated = $unpublishPost->handle($post);
        $updated->load(['user', 'category', 'tags']);

        return response()->json([
            'message' => 'Article moved to draft.',
            'post' => ApiPresenter::postSummary($updated),
        ]);
    }

    public function archivePost(Post $post, ArchivePost $archivePost): JsonResponse
    {
        if ($post->status === PostStatus::Published) {
            Gate::authorize('publish', $post);
        } else {
            Gate::authorize('update', $post);
        }

        $updated = $archivePost->handle($post);
        $updated->load(['user', 'category', 'tags']);

        return response()->json([
            'message' => 'Article archived.',
            'post' => ApiPresenter::postSummary($updated),
        ]);
    }

    public function destroyPost(Post $post, DeletePost $deletePost): JsonResponse
    {
        Gate::authorize('delete', $post);
        $deletePost->handle($post);

        return response()->json(['message' => 'Article deleted.']);
    }

    public function previewMarkdown(Request $request, MarkdownRenderer $renderer): JsonResponse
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

    public function comments(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $status = trim((string) $request->query('status', ''));

        $query = Comment::query()
            ->whereHas('post', fn ($pq) => ! $user->isAdmin() ? $pq->where('user_id', $user->id) : $pq)
            ->with(['post', 'user'])
            ->latest();

        if ($status !== '' && CommentStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        $paginator = $query->paginate(20);

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn (Comment $c): array => ApiPresenter::comment($c))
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

    public function approveComment(Request $request, Comment $comment, ApproveComment $approve): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $comment->load('post');

        if (! $user->isAdmin() && $comment->post->user_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $updated = $approve->handle($comment);

        return response()->json([
            'message' => 'Comment approved.',
            'comment' => ApiPresenter::comment($updated->load(['post', 'user'])),
        ]);
    }

    public function rejectComment(Request $request, Comment $comment, RejectComment $reject): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $comment->load('post');

        if (! $user->isAdmin() && $comment->post->user_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $updated = $reject->handle($comment);

        return response()->json([
            'message' => 'Comment rejected.',
            'comment' => ApiPresenter::comment($updated->load(['post', 'user'])),
        ]);
    }

    public function destroyComment(Request $request, Comment $comment): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $comment->load('post');

        if (! $user->isAdmin() && $comment->post->user_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $comment->delete();
        ContentCache::flush();

        return response()->json(['message' => 'Comment deleted.']);
    }

    public function taxonomy(): JsonResponse
    {
        return response()->json([
            'categories' => Category::query()->orderBy('name')->get()->map(fn (Category $c): array => ApiPresenter::category($c))->values()->all(),
            'tags' => Tag::query()->orderBy('name')->get()->map(fn (Tag $t): array => ApiPresenter::tag($t))->values()->all(),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        /** @var array{name: string, description?: string|null} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80', Rule::unique(Category::class, 'name')],
            'description' => ['nullable', 'string', 'max:300'],
        ]);

        $category = Category::query()->create([
            'name' => trim($validated['name']),
            'slug' => Str::slug($validated['name']),
            'description' => $validated['description'] ?? null,
        ]);
        ContentCache::flush();

        return response()->json([
            'message' => 'Category created.',
            'category' => ApiPresenter::category($category),
        ], 201);
    }

    public function destroyCategory(Category $category): JsonResponse
    {
        $category->delete();
        ContentCache::flush();

        return response()->json(['message' => 'Category deleted.']);
    }

    public function storeTag(Request $request): JsonResponse
    {
        /** @var array{name: string} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60', Rule::unique(Tag::class, 'name')],
        ]);

        $tag = Tag::query()->create([
            'name' => trim($validated['name']),
            'slug' => Str::slug($validated['name']),
        ]);
        ContentCache::flush();

        return response()->json([
            'message' => 'Tag created.',
            'tag' => ApiPresenter::tag($tag),
        ], 201);
    }

    public function destroyTag(Tag $tag): JsonResponse
    {
        $tag->delete();
        ContentCache::flush();

        return response()->json(['message' => 'Tag deleted.']);
    }
}
