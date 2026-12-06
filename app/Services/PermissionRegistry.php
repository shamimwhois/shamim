<?php

namespace App\Services;

use App\Enums\AccountPermission;
use App\Enums\AccountRole;
use App\Enums\PermissionGroup;
use App\Models\User;
use Throwable;

/**
 * Dynamic RBAC permission rules resolver backed by cached SiteSettings.
 *
 * Uses {@see AccountRole::permissions()} as the fail-closed baseline and allows
 * administrators to customize per-role permission rules while preventing
 * administrative lockout on core governance permissions.
 */
class PermissionRegistry
{
    public const SETTING_KEY = 'rbac.role_rules';

    public function __construct(
        private readonly SiteSettings $settings,
    ) {}

    /**
     * Resolve the effective permission list for a given role.
     *
     * @return list<AccountPermission>
     */
    public function forRole(AccountRole $role): array
    {
        $overrides = $this->storedOverrides();

        if (! array_key_exists($role->value, $overrides)) {
            return array_values($role->permissions());
        }

        $resolved = [];
        $seen = [];

        foreach ($overrides[$role->value] as $value) {
            $perm = AccountPermission::tryFrom($value);

            if ($perm !== null && ! isset($seen[$perm->value])) {
                $seen[$perm->value] = true;
                $resolved[] = $perm;
            }
        }

        foreach ($this->lockedPermissions($role) as $locked) {
            if (! isset($seen[$locked->value])) {
                $seen[$locked->value] = true;
                $resolved[] = $locked;
            }
        }

        return $resolved;
    }

    public function roleHasPermission(AccountRole $role, AccountPermission $permission): bool
    {
        return in_array($permission, $this->forRole($role), true);
    }

    /**
     * Core permissions that cannot be removed from a role to prevent lockout.
     *
     * @return list<AccountPermission>
     */
    public function lockedPermissions(AccountRole $role): array
    {
        if ($role === AccountRole::Admin) {
            return [
                AccountPermission::AccessAdminPanel,
                AccountPermission::ManageUsers,
                AccountPermission::ManageRoles,
            ];
        }

        return [];
    }

    /**
     * Persist updated permission rules for a role.
     *
     * @param  list<string>  $permissionValues
     * @return list<AccountPermission>
     */
    public function updateRole(AccountRole $role, array $permissionValues, ?int $updatedBy = null): array
    {
        $normalized = [];

        foreach ($permissionValues as $value) {
            $perm = AccountPermission::tryFrom($value);

            if ($perm !== null) {
                $normalized[$perm->value] = $perm->value;
            }
        }

        foreach ($this->lockedPermissions($role) as $locked) {
            $normalized[$locked->value] = $locked->value;
        }

        $overrides = $this->storedOverrides();
        $overrides[$role->value] = array_values($normalized);

        $encoded = json_encode($overrides, JSON_THROW_ON_ERROR);
        $this->settings->set(self::SETTING_KEY, $encoded, 'rbac', $updatedBy);

        return $this->forRole($role);
    }

    /**
     * Reset all custom role rules back to fail-closed enum defaults.
     */
    public function reset(?int $updatedBy = null): void
    {
        $this->settings->set(self::SETTING_KEY, null, 'rbac', $updatedBy);
    }

    /**
     * Build the full structured RBAC rules matrix for the Admin console UI.
     *
     * @return array<string, mixed>
     */
    public function matrix(): array
    {
        $overrides = $this->storedOverrides();

        /** @var array<string, int> $counts */
        $counts = User::query()
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role')
            ->map(fn (mixed $v): int => (int) $v)
            ->all();

        $groups = [];
        foreach (PermissionGroup::cases() as $group) {
            $items = [];

            foreach (AccountPermission::cases() as $perm) {
                if ($perm->group() === $group) {
                    $items[] = [
                        'value' => $perm->value,
                        'label' => $perm->label(),
                    ];
                }
            }

            $groups[] = [
                'key' => $group->value,
                'label' => $group->label(),
                'permissions' => $items,
            ];
        }

        $roles = [];
        foreach (AccountRole::cases() as $role) {
            $roles[] = [
                'value' => $role->value,
                'label' => $role->label(),
                'description' => $role->description(),
                'users_count' => $counts[$role->value] ?? 0,
                'is_customized' => array_key_exists($role->value, $overrides),
                'permissions' => array_map(
                    static fn (AccountPermission $p): string => $p->value,
                    $this->forRole($role),
                ),
                'default_permissions' => array_map(
                    static fn (AccountPermission $p): string => $p->value,
                    $role->permissions(),
                ),
                'locked_permissions' => array_map(
                    static fn (AccountPermission $p): string => $p->value,
                    $this->lockedPermissions($role),
                ),
            ];
        }

        return [
            'has_custom_rules' => $overrides !== [],
            'groups' => $groups,
            'roles' => $roles,
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function storedOverrides(): array
    {
        try {
            $raw = $this->settings->get(self::SETTING_KEY);
        } catch (Throwable) {
            return [];
        }

        if ($raw === null || trim($raw) === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return [];
        }

        if (! is_array($decoded)) {
            return [];
        }

        $result = [];

        foreach ($decoded as $roleKey => $list) {
            if (! is_string($roleKey) || AccountRole::tryFrom($roleKey) === null || ! is_array($list)) {
                continue;
            }

            $result[$roleKey] = array_values(array_filter($list, 'is_string'));
        }

        return $result;
    }
}
