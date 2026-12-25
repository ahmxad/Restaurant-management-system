<?php

namespace App\Actions;

use App\Enums\OrderStatus;
use App\Events\OrdersChanged;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that changes an order's status. The row is locked, so two people cannot both move the same order.
 */
class ChangeOrderStatus
{
    public function __construct(private readonly UseStockForOrder $stock, private readonly ManageLoyalty $loyalty) {}

    /**
     * @param  string|null  $reason  Required for a cancellation, ignored otherwise
     *
     * @throws ValidationException
     */
    public function handle(Order $order, OrderStatus $status, User $user, ?string $reason = null): Order
    {
        return DB::transaction(function () use ($order, $status, $user, $reason): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! $locked->status->canBecome($status, $locked->type)) {
                throw ValidationException::withMessages([
                    'status' => "Nothing was changed. This order is \"{$locked->status->label()}\" and cannot become \"{$status->label()}\".",
                ]);
            }

            if ($status === OrderStatus::Cancelled && blank($reason)) {
                throw ValidationException::withMessages(['reason' => 'Enter why the order is cancelled.']);
            }

            $wasCooking = $locked->status === OrderStatus::Preparing;
            $locked->forceFill(['status' => $status])->save();
            $locked->statusChanges()->create([
                'status' => $status,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'reason' => $status === OrderStatus::Cancelled ? $reason : null,
            ]);

            if ($status === OrderStatus::Preparing) {
                $this->stock->take($locked, $user);
            } elseif ($status === OrderStatus::Cancelled && $wasCooking) {
                $this->stock->giveBack($locked, $user);
            }

            match ($status) {
                OrderStatus::Completed => $this->loyalty->earn($locked),
                OrderStatus::Cancelled => $this->loyalty->giveBack($locked),
                default => null,
            };

            OrdersChanged::dispatch();

            return $locked;
        });
    }
}
