<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiPresenter;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $search = trim((string) $request->query('q', ''));
        $role = trim((string) $request->query('role', ''));

        $query = User::query()
            ->orderByRaw("case role when 'admin' then 0 when 'seller' then 1 else 2 end")
            ->latest();

        if ($search !== '') {
            SqlLike::whereContains($query, ['name', 'email'], $search);
        }

        if ($role !== '' && AccountRole::tryFrom($role) !== null) {
            $query->where('role', $role);
        }

        $paginator = $query->paginate(20);

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn (User $u): array => ApiPresenter::user($u))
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

    public function updateRole(Request $request, User $user): JsonResponse
    {
        Gate::authorize('updateRole', User::class);

        /** @var User $actor */
        $actor = $request->user();

        $assignableValues = array_column(AccountRole::assignableBy($actor->accountRole()), 'value');

        /** @var array{role: string} $validated */
        $validated = $request->validate([
            'role' => ['required', Rule::in($assignableValues)],
        ]);

        $newRole = AccountRole::from($validated['role']);

        if ($user->id === $actor->id) {
            throw ValidationException::withMessages([
                'role' => ['You cannot modify your own administrator role.'],
            ]);
        }

        if ($user->accountRole()->isAtLeast($actor->accountRole())) {
            abort(403, 'You cannot modify the role of a peer or higher-privileged account.');
        }

        $user->role = $newRole;
        $user->save();

        return response()->json([
            'message' => "Updated {$user->name} to {$newRole->label()}.",
            'user' => ApiPresenter::user($user),
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($user->id === $actor->id) {
            return response()->json(['message' => 'You cannot delete your own account from User Management.'], 422);
        }

        Gate::authorize('delete', $user);

        if ($user->isAdmin() && User::query()->where('role', AccountRole::Admin->value)->count() <= 1) {
            return response()->json(['message' => 'Cannot delete the last administrator account.'], 422);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => 'User deleted.']);
    }
}
