<?php

namespace App\Concerns;

use App\Enums\AccountPermission;
use App\Enums\AccountRole;
use App\Enums\RolePlan;
use App\Services\PermissionRegistry;
use Illuminate\Database\Eloquent\Model;

/**
 * Account-level role and permission behaviour.
 *
 * This trait answers a single question: "what may this account do at all",
 * independent of any other account. It is the only authorisation axis in the
 * application — the team-scoped role axis and the team feature itself were
 * removed, so there is no longer a second, narrower role to reconcile against.
 *
 * @phpstan-require-extends Model
 *
 * @property AccountRole $role
 */
trait HasAccountRole
{
    /**
     * Get the account's role.
     *
     * The `role` column is cast to {@see AccountRole}, so this accessor exists
     * for the null-safe reads below rather than to transform the value.
     */
    public function accountRole(): AccountRole
    {
        return $this->role;
    }

    public function isAdmin(): bool
    {
        return $this->role === AccountRole::Admin;
    }

    /**
     * Get the plan attached to the account's role.
     */
    public function plan(): RolePlan
    {
        return $this->accountRole()->plan();
    }

    /**
     * Resolve all effective permissions granted to this account.
     *
     * @return list<AccountPermission>
     */
    public function resolvedPermissions(): array
    {
        return app(PermissionRegistry::class)->forRole($this->accountRole());
    }

    /**
     * Determine whether the account has the given permission.
     */
    public function hasPermission(AccountPermission $permission): bool
    {
        return app(PermissionRegistry::class)->roleHasPermission($this->accountRole(), $permission);
    }

    /**
     * Determine whether the account has every given permission.
     */
    public function hasAllPermissions(AccountPermission ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if (! $this->hasPermission($permission)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Determine whether the account has at least one of the given permissions.
     */
    public function hasAnyPermission(AccountPermission ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the route name of this account's dashboard home.
     */
    public function dashboardRoute(): string
    {
        return $this->accountRole()->dashboardRoute();
    }
}
