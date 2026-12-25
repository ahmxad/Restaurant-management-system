<?php

namespace App\Actions;

use App\Enums\StockMovementKind;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;

/**
 * Takes the recipe of every dish from stock when cooking starts, and gives it back when the order is cancelled
 * before the food is ready. Later the food is cooked, so it stays used. Call it with the order locked.
 */
class UseStockForOrder
{
    public function __construct(private readonly MoveStock $moveStock) {}

    public function take(Order $order, User $user): void
    {
        $order->loadMissing('items');
        $variants = MenuItemVariant::query()->with('ingredients')->findMany($order->items->pluck('menu_item_variant_id')->filter());
        $needed = [];

        foreach ($order->items as $item) {
            foreach ($variants->find($item->menu_item_variant_id)->ingredients ?? [] as $ingredient) {
                $needed[$ingredient->id] = ($needed[$ingredient->id] ?? 0) + $ingredient->pivot->quantity * $item->quantity;
            }
        }

        // Always in the same sequence, so two orders cannot wait for each other's locks.
        ksort($needed);

        foreach ($needed as $ingredientId => $quantity) {
            $this->moveStock->handle($ingredientId, StockMovementKind::Used, -$quantity, $user, ['order_id' => $order->id]);
        }
    }

    /**
     * Undo what the ledger says was taken. The recipe may have changed since then.
     */
    public function giveBack(Order $order, User $user): void
    {
        $taken = StockMovement::query()
            ->where('order_id', $order->id)
            ->where('kind', StockMovementKind::Used)
            ->orderBy('ingredient_id')
            ->get();

        foreach ($taken as $movement) {
            $this->moveStock->handle($movement->ingredient_id, StockMovementKind::Returned, -$movement->quantity, $user, [
                'order_id' => $order->id,
                'cost_per_thousand' => $movement->cost_per_thousand,
            ]);
        }
    }
}
