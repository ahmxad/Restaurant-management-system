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
 * Takes money off an order, always with a reason and without touching the first entry. A refund gives money back to
 * the guest. A correction undoes an entry that was typed wrong, so the guest owes that amount again.
 */
class ReturnPayment
{
    public function __construct(private readonly RestaurantSettings $settings, private readonly ManageLoyalty $loyalty) {}

    /**
     * @throws ValidationException
     */
    public function handle(Order $order, PaymentKind $kind, Tender $tender, int $amount, string $reason, User $user): Payment
    {
        return DB::transaction(function () use ($order, $kind, $tender, $amount, $reason, $user): Payment {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            // A refund can leave by another way than the payment came in. A correction cannot.
            $possible = $kind === PaymentKind::Correction ? min($locked->paid(), $locked->paid($tender)) : $locked->paid();

            $problem = match (true) {
                $kind === PaymentKind::Payment => 'Choose a refund or a correction.',
                $amount < 1 || $amount > $possible => $possible < 1
                    ? 'There is no such payment left on this order.'
                    : "Enter an amount up to {$this->settings->formatMoney($possible)}.",
                default => null,
            };

            if ($problem !== null) {
                throw ValidationException::withMessages(['return' => $problem]);
            }

            $payment = $locked->payments()->create([
                'kind' => $kind,
                'tender' => $tender,
                'amount' => $amount,
                'reason' => $reason,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'cash_session_id' => $tender === Tender::Cash ? CashSession::query()->open()->sharedLock()->value('id') : null,
            ]);

            if ($kind === PaymentKind::Refund && $locked->status === OrderStatus::Completed) {
                $this->loyalty->reverse($locked);
            }

            return $payment;
        });
    }
}
