<?php

namespace Database\Seeders;

use App\Actions\MoveStock;
use App\Enums\IngredientUnit;
use App\Enums\StockMovementKind;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;

class InventorySeeder extends Seeder
{
    /**
     * Seed fictional ingredients, a supplier and recipes for some dishes, unless ingredients already exist.
     */
    public function run(MoveStock $moveStock): void
    {
        if (Ingredient::query()->exists()) {
            return;
        }

        Supplier::query()->create(['name' => 'Demo Wholesale Foods', 'note' => 'A fictional supplier']);

        // Name => unit, opening stock, warn at, price in whole rupees per kg, litre or piece.
        foreach ([
            'Chicken' => [IngredientUnit::Gram, 40000, 8000, 650],
            'Minced beef' => [IngredientUnit::Gram, 20000, 5000, 1300],
            'Mutton' => [IngredientUnit::Gram, 25000, 5000, 2200],
            'Tomato' => [IngredientUnit::Gram, 15000, 4000, 150],
            'Basmati rice' => [IngredientUnit::Gram, 30000, 6000, 350],
            'Flour' => [IngredientUnit::Gram, 25000, 5000, 130],
            'Yoghurt' => [IngredientUnit::Gram, 10000, 3000, 280],
            'Cooking oil' => [IngredientUnit::Millilitre, 20000, 5000, 550],
            'Milk' => [IngredientUnit::Millilitre, 12000, 4000, 220],
            'Lemon' => [IngredientUnit::Piece, 60, 20, 15],
        ] as $name => [$unit, $stock, $low, $price]) {
            $ingredient = Ingredient::query()->create(['name' => $name, 'unit' => $unit, 'low_stock_level' => $low]);
            $moveStock->handle($ingredient->id, StockMovementKind::Received, $stock, new User(['name' => 'Demo data']), [
                'note' => 'Opening stock',
                'cost_per_thousand' => intdiv($price * 100 * 1000, $unit->priceBasis()),
            ]);
        }

        $ingredients = Ingredient::query()->pluck('id', 'name');

        // Dish => what its smallest size uses, then how much more each following size uses.
        foreach ([
            'Seekh kebab' => [['Minced beef' => 180, 'Cooking oil' => 10], [1, 2]],
            'Chicken tikka' => [['Chicken' => 280, 'Yoghurt' => 40, 'Cooking oil' => 15], [1, 1, 2]],
            'Mutton boti' => [['Mutton' => 250, 'Cooking oil' => 15], [1, 2, 4]],
            'Chicken karahi' => [['Chicken' => 500, 'Tomato' => 250, 'Cooking oil' => 60], [1, 2]],
            'Mutton karahi' => [['Mutton' => 500, 'Tomato' => 250, 'Cooking oil' => 60], [1, 2]],
            'Chicken biryani' => [['Chicken' => 180, 'Basmati rice' => 150, 'Yoghurt' => 30, 'Cooking oil' => 20], [1, 2, 4]],
            'Roghni naan' => [['Flour' => 120, 'Milk' => 20], [1]],
            'Tandoori roti' => [['Flour' => 100], [1]],
            'Sweet lassi' => [['Yoghurt' => 200, 'Milk' => 50], [1, 2]],
            'Mint lemonade' => [['Lemon' => 2], [1]],
        ] as $dish => [$portion, $sizes]) {
            foreach (MenuItem::query()->where('name', $dish)->first()->variants ?? [] as $index => $variant) {
                foreach ($portion as $name => $quantity) {
                    $variant->ingredients()->attach($ingredients[$name], ['quantity' => $quantity * ($sizes[$index] ?? 1)]);
                }
            }
        }
    }
}
