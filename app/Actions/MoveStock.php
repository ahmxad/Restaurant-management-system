<?php

namespace App\Actions;

use App\Enums\StockMovementKind;
use App\Models\Ingredient;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that changes stock. It writes the ledger in the same transaction, with the ingredient locked.
 */
class MoveStock
{
    /**
     * @param  int  $quantity  Negative when stock leaves
     * @param  array{order_id?: int, purchase_order_id?: int, note?: string|null, cost_per_thousand?: int}  $details  The cost is needed for goods received
     *
     * @throws ValidationException
     */
    public function handle(int $ingredientId, StockMovementKind $kind, int $quantity, User $user, array $details = []): StockMovement
    {
        return DB::transaction(function () use ($ingredientId, $kind, $quantity, $user, $details): StockMovement {
            $ingredient = Ingredient::query()->lockForUpdate()->findOrFail($ingredientId);

            return $this->write($ingredient, $kind, $quantity, $user, $details);
        });
    }

    /**
     * Correct the stock to what was counted on the shelf.
     *
     * @throws ValidationException
     */
    public function count(int $ingredientId, int $counted, User $user, ?string $note = null): ?StockMovement
    {
        return DB::transaction(function () use ($ingredientId, $counted, $user, $note): ?StockMovement {
            $ingredient = Ingredient::query()->lockForUpdate()->findOrFail($ingredientId);
            $difference = $counted - $ingredient->stock;

            return $difference === 0 ? null : $this->write($ingredient, StockMovementKind::Counted, $difference, $user, ['note' => $note]);
        });
    }

    /**
     * @param  array{order_id?: int, purchase_order_id?: int, note?: string|null, cost_per_thousand?: int}  $details
     */
    private function write(Ingredient $ingredient, StockMovementKind $kind, int $quantity, User $user, array $details): StockMovement
    {
        $balance = $ingredient->stock + $quantity;

        // Cooking is never stopped by a missing count, but nobody can throw away what is not there.
        if ($kind === StockMovementKind::Wasted && $balance < 0) {
            throw ValidationException::withMessages(['quantity' => "There is not enough {$ingredient->name}: only {$ingredient->unit->format($ingredient->stock)} in stock."]);
        }

        $cost = $details['cost_per_thousand'] ?? $ingredient->cost_per_thousand;

        if ($kind === StockMovementKind::Received) {
            $before = max(0, $ingredient->stock);
            $ingredient->cost_per_thousand = intdiv($before * $ingredient->cost_per_thousand + $quantity * $cost, $before + $quantity);
        }

        $ingredient->stock = $balance;
        $ingredient->save();

        return $ingredient->movements()->create([
            ...$details,
            'kind' => $kind,
            'quantity' => $quantity,
            'balance' => $balance,
            'cost_per_thousand' => $cost,
            'user_id' => $user->id,
            'user_name' => $user->name,
        ]);
    }
}
