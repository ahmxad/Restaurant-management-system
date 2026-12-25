<?php

namespace App\Actions;

use App\Enums\PurchaseStatus;
use App\Enums\StockMovementKind;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change to a purchase order: write it, send it, receive goods and cancel it. The order is locked each time.
 */
class ManagePurchase
{
    public function __construct(private readonly MoveStock $moveStock) {}

    /**
     * Save a draft. An order that was sent cannot be rewritten.
     *
     * @param  list<array{ingredient_id: int, quantity: int, cost_per_thousand: int}>  $lines
     *
     * @throws ValidationException
     */
    public function save(?PurchaseOrder $purchase, int $supplierId, ?string $note, array $lines, User $user): PurchaseOrder
    {
        return DB::transaction(function () use ($purchase, $supplierId, $note, $lines, $user): PurchaseOrder {
            $draft = $purchase === null ? new PurchaseOrder(['created_by_id' => $user->id]) : $this->lock($purchase);
            $this->require($draft->status === PurchaseStatus::Draft, $draft);

            $draft->fill(['supplier_id' => $supplierId, 'note' => $note])->save();
            $draft->lines()->delete();
            $draft->lines()->createMany($lines);

            return $draft;
        });
    }

    /**
     * @throws ValidationException
     */
    public function send(PurchaseOrder $purchase): PurchaseOrder
    {
        return DB::transaction(function () use ($purchase): PurchaseOrder {
            $locked = $this->lock($purchase);
            $this->require($locked->status === PurchaseStatus::Draft && $locked->lines()->exists(), $locked);
            $locked->forceFill(['status' => PurchaseStatus::Ordered, 'ordered_at' => now()])->save();

            return $locked;
        });
    }

    /**
     * @throws ValidationException
     */
    public function cancel(PurchaseOrder $purchase): PurchaseOrder
    {
        return DB::transaction(function () use ($purchase): PurchaseOrder {
            $locked = $this->lock($purchase);
            $this->require($locked->status->canCancel(), $locked);
            $locked->forceFill(['status' => PurchaseStatus::Cancelled])->save();

            return $locked;
        });
    }

    /**
     * Put what arrived into stock at its price.
     *
     * @param  array<int, int>  $quantities  By line ID
     *
     * @throws ValidationException
     */
    public function receive(PurchaseOrder $purchase, array $quantities, User $user): PurchaseOrder
    {
        return DB::transaction(function () use ($purchase, $quantities, $user): PurchaseOrder {
            $locked = $this->lock($purchase);
            $this->require($locked->status->canReceive(), $locked);
            $lines = $locked->lines()->with('ingredient')->get()->sortBy('ingredient_id');

            if (array_sum($quantities) < 1) {
                throw ValidationException::withMessages(['purchase' => 'Enter what has arrived.']);
            }

            foreach ($lines as $line) {
                $quantity = $quantities[$line->id] ?? 0;

                if ($quantity < 0 || $quantity > $line->missing()) {
                    throw ValidationException::withMessages(["received.{$line->id}" => "Only {$line->ingredient->unit->format($line->missing())} of {$line->ingredient->name} is still to come."]);
                }

                if ($quantity > 0) {
                    $line->forceFill(['received' => $line->received + $quantity])->save();
                    $this->moveStock->handle($line->ingredient_id, StockMovementKind::Received, $quantity, $user, [
                        'purchase_order_id' => $locked->id,
                        'cost_per_thousand' => $line->cost_per_thousand,
                    ]);
                }
            }

            $isComplete = $lines->every(fn (PurchaseOrderLine $line) => $line->missing() === 0);
            $locked->forceFill(['status' => $isComplete ? PurchaseStatus::Received : PurchaseStatus::PartlyReceived])->save();

            return $locked;
        });
    }

    private function lock(PurchaseOrder $purchase): PurchaseOrder
    {
        return PurchaseOrder::query()->lockForUpdate()->findOrFail($purchase->id);
    }

    private function require(bool $isAllowed, PurchaseOrder $purchase): void
    {
        if (! $isAllowed) {
            throw ValidationException::withMessages(['purchase' => "Nothing was changed. This purchase order is \"{$purchase->status->label()}\"."]);
        }
    }
}
