<?php

namespace App\Actions;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\Role;
use App\Events\OrdersChanged;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives a delivery to a rider, or takes it back, until the food has left.
 */
class AssignRider
{
    /**
     * @throws ValidationException
     */
    public function handle(Order $order, ?User $rider): Order
    {
        return DB::transaction(function () use ($order, $rider): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            $problem = match (true) {
                $locked->type !== OrderType::Delivery => 'Only delivery orders have a rider.',
                ! in_array($locked->status, [OrderStatus::Placed, OrderStatus::Preparing, OrderStatus::Ready], true) => "Order {$locked->number()} is \"{$locked->status->label()}\", so its rider cannot change.",
                $rider !== null && ($rider->role !== Role::Delivery || ! $rider->is_active) => "{$rider->name} does not deliver orders.",
                default => null,
            };

            if ($problem !== null) {
                throw ValidationException::withMessages(['rider' => $problem]);
            }

            $locked->forceFill(['rider_id' => $rider?->id, 'rider_name' => $rider?->name])->save();
            OrdersChanged::dispatch();

            return $locked;
        });
    }
}
