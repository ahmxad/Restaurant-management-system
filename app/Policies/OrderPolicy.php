<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    /**
     * A rider sees and delivers only the orders assigned to them.
     */
    public function deliver(User $user, Order $order): bool
    {
        return $user->is_active && $user->role === Role::Delivery && $order->rider_id === $user->id;
    }
}
