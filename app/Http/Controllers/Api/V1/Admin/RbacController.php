<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AccountPermission;
use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PermissionRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RbacController extends Controller
{
    public function index(PermissionRegistry $registry): JsonResponse
    {
        return response()->json($registry->matrix());
    }

    public function updateRole(Request $request, string $role, PermissionRegistry $registry): JsonResponse
    {
        $targetRole = AccountRole::tryFrom($role);

        if ($targetRole === null) {
            return response()->json(['message' => 'Role not found.'], 404);
        }

        $validPermissions = array_map(
            static fn (AccountPermission $p): string => $p->value,
            AccountPermission::cases(),
        );

        /** @var array{permissions: list<string>} $validated */
        $validated = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in($validPermissions)],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $registry->updateRole($targetRole, $validated['permissions'], $actor->id);

        return response()->json([
            'message' => "Updated permission rules for {$targetRole->label()}.",
            ...$registry->matrix(),
        ]);
    }

    public function reset(Request $request, PermissionRegistry $registry): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $registry->reset($actor->id);

        return response()->json([
            'message' => 'Restored default RBAC permission rules.',
            ...$registry->matrix(),
        ]);
    }
}
