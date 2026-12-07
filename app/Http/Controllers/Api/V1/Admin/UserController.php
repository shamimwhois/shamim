<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\ApiPresenter;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $search = trim((string) $request->query('q', ''));
        $role = trim((string) $request->query('role', ''));

        $query = User::query()
            ->withCount(['posts', 'products', 'orders'])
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

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        /** @var User $actor */
        $actor = $request->user();
        $assignableValues = array_column(AccountRole::assignableBy($actor->accountRole()), 'value');

        $request->merge(['email' => strtolower(trim((string) $request->input('email', '')))]);

        /** @var array{name: string, email: string, password: string, role: string} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->whereNull('deleted_at')],
            'password' => ['required', 'string', Password::defaults()],
            'role' => ['required', Rule::in($assignableValues)],
        ]);

        $user = new User;
        $user->forceFill([
            'name' => trim($validated['name']),
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => AccountRole::from($validated['role']),
            'email_verified_at' => now(),
        ])->save();

        $audit->record($actor, 'user.created', 'User', $user->id, null, [
            'email' => $user->email,
            'role' => $user->role->value,
        ], $request);

        return response()->json([
            'message' => "Created {$user->role->label()} account for {$user->name}.",
            'user' => ApiPresenter::user($user),
        ], 201);
    }

    public function updateRole(Request $request, User $user, AuditLogger $audit): JsonResponse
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

        $oldRole = $user->role->value;
        $user->role = $newRole;
        $user->save();

        $audit->record($actor, 'user.role_updated', 'User', $user->id, ['role' => $oldRole], ['role' => $newRole->value], $request);

        return response()->json([
            'message' => "Updated {$user->name} to {$newRole->label()}.",
            'user' => ApiPresenter::user($user),
        ]);
    }

    public function toggleSuspend(Request $request, User $user, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($user->id === $actor->id) {
            return response()->json(['message' => 'You cannot suspend your own account.'], 422);
        }

        if ($user->accountRole()->isAtLeast($actor->accountRole())) {
            abort(403, 'You cannot suspend a peer or higher-privileged account.');
        }

        $willSuspend = ! $user->isSuspended();
        $user->forceFill(['suspended_at' => $willSuspend ? now() : null])->save();

        if ($willSuspend) {
            $user->tokens()->delete();
            if (config('session.driver') === 'database' && Schema::hasTable((string) config('session.table', 'sessions'))) {
                DB::table((string) config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->delete();
            }
        }

        $audit->record($actor, $willSuspend ? 'user.suspended' : 'user.reactivated', 'User', $user->id, null, ['suspended' => $willSuspend], $request);

        return response()->json([
            'message' => $willSuspend ? "Suspended {$user->name} and revoked active sessions." : "Reactivated {$user->name}.",
            'user' => ApiPresenter::user($user->fresh() ?? $user),
        ]);
    }

    public function destroy(Request $request, User $user, AuditLogger $audit): JsonResponse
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

        $deletedId = $user->id;
        $deletedEmail = $user->email;
        $user->tokens()->delete();
        $user->delete();

        $audit->record($actor, 'user.deleted', 'User', $deletedId, ['email' => $deletedEmail], null, $request);

        return response()->json(['message' => 'User archived cleanly (order & invoice history preserved).']);
    }
}
