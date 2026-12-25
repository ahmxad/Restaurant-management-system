<?php

use App\Actions\ChangeOrderStatus;
use App\Actions\MoveStock;
use App\Enums\IngredientUnit;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\StockMovementKind;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantSettings;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\QueryException;
use Livewire\Livewire;

beforeEach(function () {
    RestaurantSettings::factory()->create(['currency_symbol' => 'Rs']);
    $this->actingAs($this->staff = User::factory()->create(['role' => Role::Inventory]));
});

/** Every ledger must add up to the stock, and every balance to the lines before it. */
afterEach(function () {
    foreach (Ingredient::query()->get() as $ingredient) {
        $sum = 0;

        foreach ($ingredient->movements()->orderBy('id')->get() as $movement) {
            expect($movement->balance)->toBe($sum += $movement->quantity);
        }

        expect($ingredient->stock)->toBe($sum);
    }
});

function stocked(string $name, int $quantity, int $cost = 0, IngredientUnit $unit = IngredientUnit::Gram): Ingredient
{
    $ingredient = Ingredient::factory()->create(['name' => $name, 'unit' => $unit]);
    app(MoveStock::class)->handle($ingredient->id, StockMovementKind::Received, $quantity, test()->staff, ['cost_per_thousand' => $cost]);

    return $ingredient->refresh();
}

/** An order of two portions of one dish, next to one portion of another dish that shares an ingredient. */
function orderWithRecipe(Ingredient $chicken, Ingredient $oil): Order
{
    $karahi = MenuItem::factory()->priced()->create()->variants()->sole();
    $karahi->ingredients()->attach([$chicken->id => ['quantity' => 500], $oil->id => ['quantity' => 60]]);
    $tikka = MenuItem::factory()->priced()->create()->variants()->sole();
    $tikka->ingredients()->attach($chicken->id, ['quantity' => 250]);

    $order = Order::factory()->create();

    foreach ([[$karahi, 2], [$tikka, 1], [MenuItem::factory()->priced()->create()->variants()->sole(), 3]] as [$variant, $quantity]) {
        $order->items()->create(['menu_item_id' => $variant->menu_item_id, 'menu_item_variant_id' => $variant->id, 'name' => 'Dish', 'variant_name' => 'One', 'unit_price' => 100, 'quantity' => $quantity, 'total' => 100 * $quantity]);
    }

    return $order;
}

function become(Order $order, OrderStatus $status): void
{
    app(ChangeOrderStatus::class)->handle($order, $status, test()->staff, 'Asked by the guest');
}

test('cooking takes the recipes from stock once, and serving takes nothing more', function () {
    [$chicken, $oil] = [stocked('Chicken', 5000), stocked('Oil', 1000)];
    $order = orderWithRecipe($chicken, $oil);
    expect($chicken->fresh()->stock)->toBe(5000);

    foreach ([OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed] as $status) {
        become($order, $status);
        expect($chicken->fresh()->stock)->toBe(3750)->and($oil->fresh()->stock)->toBe(880);
    }

    expect(StockMovement::query()->where('order_id', $order->id)->count())->toBe(2);
});

test('an order cancelled while cooking gives everything back, even after a recipe change', function () {
    [$chicken, $oil] = [stocked('Chicken', 5000), stocked('Oil', 1000)];
    become($order = orderWithRecipe($chicken, $oil), OrderStatus::Preparing);
    $chicken->variants()->detach();

    become($order, OrderStatus::Cancelled);
    expect($chicken->fresh()->stock)->toBe(5000)->and($oil->fresh()->stock)->toBe(1000);
    expect(fn () => become($order, OrderStatus::Cancelled))->toThrow('Nothing was changed');
    expect(StockMovement::query()->where('kind', StockMovementKind::Returned)->count())->toBe(2);
});

test('food that is ready stays used when its order is cancelled, and an order that was never cooked moves nothing', function () {
    [$chicken, $oil] = [stocked('Chicken', 5000), stocked('Oil', 1000)];
    $ready = orderWithRecipe($chicken, $oil);
    become($ready, OrderStatus::Preparing);
    become($ready, OrderStatus::Ready);
    become($ready, OrderStatus::Cancelled);
    become(orderWithRecipe($chicken, $oil), OrderStatus::Cancelled);

    expect($chicken->fresh()->stock)->toBe(3750);
});

test('the database refuses to take the same ingredient twice for one order', function () {
    $chicken = stocked('Chicken', 5000);
    $order = Order::factory()->create();
    $take = fn () => app(MoveStock::class)->handle($chicken->id, StockMovementKind::Used, -100, $this->staff, ['order_id' => $order->id]);
    $take();

    // The nested transaction becomes a savepoint, so the test can go on after the error.
    expect(fn () => DB::transaction($take))->toThrow(QueryException::class, 'unique');
    expect($chicken->fresh()->stock)->toBe(4900);
});

test('an empty shelf does not stop the kitchen, but is shown', function () {
    [$chicken, $oil] = [stocked('Chicken', 1000), stocked('Oil', 1000)];
    become(orderWithRecipe($chicken, $oil), OrderStatus::Preparing);

    expect($chicken->fresh()->stock)->toBe(-250);
    Livewire::test('pages::admin.ingredients')->assertSee('-250 g')->assertSee('Out')
        ->set('low', true)->assertSee('Chicken')->assertDontSee('880');
});

test('waste needs a reason and enough stock, and a count corrects the stock', function () {
    $chicken = stocked('Chicken', 1000);

    $page = Livewire::test('pages::admin.ingredients')
        ->call('changeStock', $chicken->id)->set('change', 'wasted')->set('quantity', '1001')->call('saveStock')->assertHasErrors(['note' => 'required'])
        ->set('note', 'Fell on the floor')->call('saveStock')->assertSee('only 1 kg in stock')
        ->set('quantity', '-5')->call('saveStock')->assertHasErrors('quantity')
        ->set('quantity', '200')->call('saveStock')->assertHasNoErrors();
    expect($chicken->fresh()->stock)->toBe(800);

    $page->call('changeStock', $chicken->id)->set('quantity', '750')->call('saveStock')->assertHasNoErrors();
    expect($chicken->fresh()->stock)->toBe(750)
        ->and($chicken->movements()->latest('id')->first())->kind->toBe(StockMovementKind::Counted)->quantity->toBe(-50)->user_name->toBe($this->staff->name);

    $this->get(route('admin.ingredients.show', $chicken))->assertOk()->assertSeeInOrder(['Corrected by a count', '-50 g', '750 g', 'Wasted: Fell on the floor', '-200 g', '800 g']);
});

test('goods at a new price change the average cost', function () {
    $rice = stocked('Rice', 1000, 30000);
    app(MoveStock::class)->handle($rice->id, StockMovementKind::Received, 3000, $this->staff, ['cost_per_thousand' => 50000]);
    expect($rice->refresh())->cost_per_thousand->toBe(45000)->unitCost()->toBe(45000)->costOf(150)->toBe(6750);

    // Stock below zero has no value, so the next delivery sets the price.
    app(MoveStock::class)->count($rice->id, 0, $this->staff);
    app(MoveStock::class)->handle($rice->id, StockMovementKind::Used, -500, $this->staff);
    app(MoveStock::class)->handle($rice->id, StockMovementKind::Received, 1000, $this->staff, ['cost_per_thousand' => 60000]);
    expect($rice->refresh())->cost_per_thousand->toBe(60000)->stock->toBe(500);
});

test('a change waits while another one holds the ingredient', function () {
    config(['database.connections.rival' => config('database.connections.pgsql')]);
    $rival = DB::connection('rival');
    $id = null;

    try {
        $id = $rival->table('ingredients')->insertGetId(['name' => 'Rival', 'unit' => 'g', 'created_at' => now(), 'updated_at' => now()]);
        $rival->beginTransaction();
        $rival->table('ingredients')->where('id', $id)->lockForUpdate()->first();

        DB::statement("SET LOCAL lock_timeout = '200ms'");
        expect(fn () => DB::transaction(fn () => app(MoveStock::class)->handle($id, StockMovementKind::Used, -1, $this->staff)))->toThrow(QueryException::class, 'lock timeout');
    } finally {
        $rival->rollBack();
        $rival->table('ingredients')->where('id', $id)->delete();
        DB::disconnect('rival');
    }
});

test('ingredients are added and changed, but a used unit stays', function () {
    $page = Livewire::test('pages::admin.ingredients')
        ->call('create')->set('name', 'Lemon')->set('unit', 'crate')->call('save')->assertHasErrors('unit')
        ->set('unit', 'piece')->set('low_stock_level', '20')->call('save')->assertHasNoErrors()->assertSee('20 pieces');
    $lemon = Ingredient::query()->sole();

    $page->call('edit', $lemon->id)->set('unit', 'g')->call('save')->assertHasNoErrors();
    app(MoveStock::class)->count($lemon->id, 5, $this->staff);
    $page->call('edit', $lemon->id)->set('unit', 'piece')->call('save')->assertHasErrors('unit');
});

test('a recipe is written per size and shows its cost', function () {
    $chicken = stocked('Chicken', 1000, 65000);
    $variant = MenuItem::factory()->priced()->create(['name' => 'Karahi'])->variants()->sole();

    $page = Livewire::test('pages::admin.recipes')->assertSee('No recipe')
        ->call('edit', $variant->id)
        ->set('rows', [['ingredient_id' => (string) $chicken->id, 'quantity' => '500'], ['ingredient_id' => (string) $chicken->id, 'quantity' => '1.5']])
        ->call('save')->assertHasErrors(['rows.0.ingredient_id' => 'distinct', 'rows.1.quantity' => 'integer'])
        ->call('removeRow', 'rows', 1)->call('save')->assertHasNoErrors()->assertSee('Chicken 500 g')->assertSee('Rs 325');

    $page->call('edit', $variant->id)->assertSet('rows.0.quantity', '500')->call('removeRow', 'rows', 0)->call('save');
    expect($variant->ingredients()->count())->toBe(0);
});

test('quantities are written for people without rounding', function (IngredientUnit $unit, int $quantity, string $text) {
    expect($unit->format($quantity))->toBe($text);
})->with([
    [IngredientUnit::Gram, 999, '999 g'], [IngredientUnit::Gram, 1050, '1.05 kg'], [IngredientUnit::Gram, -12000, '-12 kg'],
    [IngredientUnit::Millilitre, 1001, '1.001 litres'], [IngredientUnit::Piece, 1500, '1,500 pieces'], [IngredientUnit::Piece, 1, '1 piece'],
]);
