<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Actions\Comments\ApproveComment;
use App\Actions\Comments\RejectComment;
use App\Enums\AccountPermission;
use App\Enums\CommentStatus;
use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\User;
use App\Support\ApiPresenter;
use App\Support\ContentCache;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommentModerationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canModerateAll = $user->hasPermission(AccountPermission::ModerateComments);
        $status = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));

        $query = Comment::query()
            ->whereHas('post', fn ($pq) => ! $canModerateAll ? $pq->where('user_id', $user->id) : $pq)
            ->with(['post', 'user'])
            ->latest();

        if ($status !== '' && CommentStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            SqlLike::whereContains($query, ['body'], $search);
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

    public function approve(Request $request, Comment $comment, ApproveComment $approve): JsonResponse
    {
        if (! $this->canModerate($request, $comment)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $updated = $approve->handle($comment)->load(['post', 'user']);

        return response()->json([
            'message' => 'Comment approved.',
            'comment' => ApiPresenter::comment($updated),
        ]);
    }

    public function reject(Request $request, Comment $comment, RejectComment $reject): JsonResponse
    {
        if (! $this->canModerate($request, $comment)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $updated = $reject->handle($comment)->load(['post', 'user']);

        return response()->json([
            'message' => 'Comment rejected.',
            'comment' => ApiPresenter::comment($updated),
        ]);
    }

    public function destroy(Request $request, Comment $comment): JsonResponse
    {
        if (! $this->canModerate($request, $comment)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $comment->delete();
        ContentCache::flush();

        return response()->json(['message' => 'Comment deleted.']);
    }

    public function bulk(
        Request $request,
        ApproveComment $approve,
        RejectComment $reject,
    ): JsonResponse {
        /** @var array{action: string, ids: list<int>} $validated */
        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(['approve', 'reject', 'delete'])],
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer', 'exists:comments,id'],
        ]);

        $comments = Comment::query()->with('post')->whereIn('id', $validated['ids'])->get();
        $processed = 0;

        foreach ($comments as $comment) {
            if (! $this->canModerate($request, $comment)) {
                continue;
            }

            match ($validated['action']) {
                'approve' => $approve->handle($comment),
                'reject' => $reject->handle($comment),
                'delete' => $comment->delete(),
                default => null,
            };
            $processed++;
        }

        ContentCache::flush();

        return response()->json([
            'message' => "Processed {$processed} comments.",
            'processed' => $processed,
        ]);
    }

    private function canModerate(Request $request, Comment $comment): bool
    {
        /** @var User $user */
        $user = $request->user();
        $comment->loadMissing('post');

        return $user->hasPermission(AccountPermission::ModerateComments)
            || $comment->post->user_id === $user->id;
    }
}
