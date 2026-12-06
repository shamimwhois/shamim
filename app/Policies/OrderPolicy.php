<?php

namespace App\Policies;

use App\Enums\AccountPermission;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(AccountPermission::ViewAnySales);
    }

    public function view(User $user, Order $order): bool
    {
        return $order->user_id === $user->id
            || $user->hasPermission(AccountPermission::ViewAnySales);
    }

    public function pay(User $user, Order $order): bool
    {
        return $order->user_id === $user->id && $order->isPayable();
    }

    public function refund(User $user, Order $order): bool
    {
        return $user->hasPermission(AccountPermission::ProcessRefunds)
            && $order->status->isRefundable();
    }
}
