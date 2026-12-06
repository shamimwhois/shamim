<?php

namespace App\Enums;

/**
 * The plan attached to an account role.
 *
 * Plans describe the *commercial shape* of a role — what the account may
 * publish and on what terms — as opposed to {@see AccountRole}, which describes
 * *authority*. Keeping them separate matters because the roadmap attaches real
 * plan entitlements (listing limits, commission rates, storage quotas) to
 * roles later, and those limits should be data, not conditionals scattered
 * through policies.
 *
 * Plans are derived from the role today ({@see AccountRole::plan()}). When plan
 * entitlements become configurable per account they move onto the `users` table
 * and this enum becomes a fallback default.
 */
enum RolePlan: string
{
    case Free = 'free';
    case Seller = 'seller';
    case Platform = 'platform';

    /**
     * Get the display label for the plan.
     */
    public function label(): string
    {
        return match ($this) {
            self::Free => __('Free'),
            self::Seller => __('Seller'),
            self::Platform => __('Platform'),
        };
    }

    /**
     * Get the marketing blurb shown on the plan card.
     */
    public function tagline(): string
    {
        return match ($this) {
            self::Free => __('Draft posts, join discussions, and manage your account.'),
            self::Seller => __('Publish articles and manage your own product listings.'),
            self::Platform => __('Operate the whole platform.'),
        };
    }

    /**
     * Get the maximum number of published product listings.
     *
     * `null` means unlimited. This is the first real plan entitlement, and the
     * shape every later quota should follow: a single method on the plan, read
     * through the account, never inlined at a call site.
     */
    public function productListingLimit(): ?int
    {
        return match ($this) {
            self::Free => 0,
            self::Seller => 25,
            self::Platform => null,
        };
    }

    /**
     * Get the platform commission rate, as a percentage.
     *
     * Only meaningful for plans that may sell.
     */
    public function commissionPercent(): ?float
    {
        return match ($this) {
            self::Free => null,
            self::Seller => 15.0,
            self::Platform => 0.0,
        };
    }

    /**
     * Determine whether the plan may sell at all.
     */
    public function canSell(): bool
    {
        return ($this->productListingLimit() ?? 1) > 0;
    }
}
