<?php

namespace App\Actions;

use App\Enums\OrderStatus;
use App\Enums\PaymentKind;
use App\Enums\Tender;
use App\Models\CashSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RestaurantSettings;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Takes money for an order. The order is locked, so two tills cannot both take the full amount.
 */
class RecordPayment
{
    public function __construct(private readonly RestaurantSettings $settings) {}

    /**
     * @param  int|null  $received  Cash handed over, when it is more than the amount
     *
     * @throws ValidationException
     */
    public function handle(Order $order, Tender $tender, int $amount, User $user, ?int $received = null): Payment
    {
        return DB::transaction(function () use ($order, $tender, $amount, $user, $received): Payment {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $due = $locked->due();

            $problem = match (true) {
                $locked->status === OrderStatus::Cancelled => 'This order is cancelled, so no payment can be taken.',
                $due === 0 => 'This order is already paid.',
                $amount < 1 || $amount > $due => "Enter an amount up to {$this->settings->formatMoney($due)}, which is still to pay.",
                $received !== null && $received < $amount => 'The cash received is less than the amount to pay.',
                default => null,
            };

            if ($problem !== null) {
                throw ValidationException::withMessages(['payment' => $problem]);
            }

            return $locked->payments()->create([
                'kind' => PaymentKind::Payment,
                'tender' => $tender,
                'amount' => $amount,
                'received' => $tender === Tender::Cash ? $received : null,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'cash_session_id' => $tender === Tender::Cash ? CashSession::query()->open()->sharedLock()->value('id') : null,
            ]);
        });
    }
}
