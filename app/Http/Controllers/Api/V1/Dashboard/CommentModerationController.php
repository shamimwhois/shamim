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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommentModerationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canModerateAll = $user->hasPermission(AccountPermission::ModerateComments);
        $status = trim((string) $request->query('status', ''));

        $query = Comment::query()
            ->whereHas('post', fn ($pq) => ! $canModerateAll ? $pq->where('user_id', $user->id) : $pq)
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

    private function canModerate(Request $request, Comment $comment): bool
    {
        /** @var User $user */
        $user = $request->user();
        $comment->loadMissing('post');

        return $user->hasPermission(AccountPermission::ModerateComments)
            || $comment->post->user_id === $user->id;
    }
}
