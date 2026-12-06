<?php

namespace App\Policies;

use App\Enums\AccountPermission;
use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(
            AccountPermission::CreateProduct,
            AccountPermission::ManageAnyProduct,
        );
    }

    public function create(User $user): bool
    {
        if (! $user->hasPermission(AccountPermission::CreateProduct)) {
            return false;
        }

        $limit = $user->plan()->productListingLimit();

        if ($limit === null) {
            return true;
        }

        return $user->products()->count() < $limit;
    }

    public function update(User $user, Product $product): bool
    {
        if ($user->hasPermission(AccountPermission::ManageAnyProduct)) {
            return true;
        }

        return $product->user_id === $user->id
            && $user->hasPermission(AccountPermission::UpdateOwnProduct);
    }

    public function delete(User $user, Product $product): bool
    {
        if ($user->hasPermission(AccountPermission::ManageAnyProduct)) {
            return true;
        }

        return $product->user_id === $user->id
            && $user->hasPermission(AccountPermission::DeleteOwnProduct);
    }

    public function publish(User $user, Product $product): bool
    {
        if ($user->hasPermission(AccountPermission::ManageAnyProduct) || $user->hasPermission(AccountPermission::ReviewProducts)) {
            return true;
        }

        return $product->user_id === $user->id
            && $user->hasPermission(AccountPermission::SubmitProductForReview);
    }
}
