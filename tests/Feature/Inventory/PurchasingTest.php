<?php

use App\Actions\ManagePurchase;
use App\Enums\PurchaseStatus;
use App\Enums\Role;
use App\Models\Ingredient;
use App\Models\PurchaseOrder;
use App\Models\RestaurantSettings;
use App\Models\Supplier;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    RestaurantSettings::factory()->create(['currency_symbol' => 'Rs']);
    $this->actingAs($this->staff = User::factory()->create(['role' => Role::Inventory]));
    $this->supplier = Supplier::factory()->create(['name' => 'Test Foods']);
    $this->chicken = Ingredient::factory()->create(['name' => 'Chicken']);
    $this->lemon = Ingredient::factory()->create(['name' => 'Lemon', 'unit' => 'piece']);
});

function ordered(): PurchaseOrder
{
    $purchase = app(ManagePurchase::class)->save(null, test()->supplier->id, null, [
        ['ingredient_id' => test()->chicken->id, 'quantity' => 10000, 'cost_per_thousand' => 65000],
        ['ingredient_id' => test()->lemon->id, 'quantity' => 40, 'cost_per_thousand' => 1500000],
    ], test()->staff);

    return app(ManagePurchase::class)->send($purchase);
}

test('every inventory screen is open to owner, manager and inventory staff only', function () {
    $purchase = ordered();
    $screens = [route('admin.ingredients'), route('admin.ingredients.show', $this->chicken), route('admin.recipes'), route('admin.suppliers'), route('admin.purchases'), route('admin.purchases.create'), route('admin.purchases.show', $purchase)];

    foreach ([null, ...Role::cases()] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]));

        foreach ($screens as $screen) {
            $this->get($screen)->assertStatus(in_array($role, [Role::Owner, Role::Manager, Role::Inventory], true) ? 200 : 403);
        }
    }
});

test('a purchase is written, ordered and received in parts', function () {
    Livewire::test('pages::admin.purchase')
        ->call('save')->assertHasErrors(['supplier_id', 'rows.0.ingredient_id', 'rows.0.quantity', 'rows.0.price'])
        ->set('supplier_id', (string) $this->supplier->id)
        ->set('rows', [
            ['ingredient_id' => (string) $this->chicken->id, 'quantity' => '10000', 'price' => '650'],
            ['ingredient_id' => (string) $this->lemon->id, 'quantity' => '40', 'price' => '15'],
        ])->call('save')->assertHasNoErrors()->assertRedirect();

    $purchase = PurchaseOrder::query()->sole();
    [$chicken, $lemon] = $purchase->lines->all();
    expect($purchase)->status->toBe(PurchaseStatus::Draft)->total()->toBe(710000)->created_by_id->toBe($this->staff->id)
        ->and($lemon->cost_per_thousand)->toBe(1500000);

    $page = Livewire::test('pages::admin.purchase', ['purchase' => $purchase])->assertSet('rows.1.price', '15')
        ->call('receive')->assertHasErrors('purchase')
        ->call('send')->assertHasNoErrors()->assertSee('Rs 7,100')
        ->call('receive')->assertSee('Enter what has arrived')
        ->set("received.{$chicken->id}", '4000')->call('receive')->assertHasNoErrors()->assertSee('Partly received');
    expect($this->chicken->fresh())->stock->toBe(4000)->unitCost()->toBe(65000)->and($this->lemon->fresh()->stock)->toBe(0);

    $page->set("received.{$chicken->id}", '6001')->set("received.{$lemon->id}", '40')->call('receive')->assertSee('Only 6 kg of Chicken is still to come');
    expect($this->lemon->fresh()->stock)->toBe(0);

    $page->set("received.{$chicken->id}", '6000')->call('receive')->assertHasNoErrors()->assertDontSee('Put in stock');
    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Received)
        ->and($this->chicken->fresh()->stock)->toBe(10000)
        ->and($this->lemon->fresh())->stock->toBe(40)->unitCost()->toBe(1500);
    expect(fn () => app(ManagePurchase::class)->receive($purchase, [$chicken->id => 1], $this->staff))->toThrow('Nothing was changed');
});

test('an ordered purchase cannot be rewritten or ordered again', function () {
    $purchase = ordered();

    expect(fn () => app(ManagePurchase::class)->save($purchase, $this->supplier->id, null, [], $this->staff))->toThrow('Nothing was changed')
        ->and(fn () => app(ManagePurchase::class)->send($purchase))->toThrow('Nothing was changed')
        ->and($purchase->lines()->count())->toBe(2);
});

test('cancelling keeps what has arrived and ends the purchase', function () {
    $purchase = ordered();
    app(ManagePurchase::class)->receive($purchase, [$purchase->lines()->first()->id => 4000], $this->staff);

    Livewire::test('pages::admin.purchase', ['purchase' => $purchase->fresh()])->call('cancel')->assertHasNoErrors()->assertDontSee('Put in stock');
    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Cancelled)->and($this->chicken->fresh()->stock)->toBe(4000);
    expect(fn () => app(ManagePurchase::class)->receive($purchase, [$purchase->lines()->first()->id => 1], $this->staff))->toThrow('Nothing was changed')
        ->and(fn () => app(ManagePurchase::class)->cancel($purchase))->toThrow('Nothing was changed');
});

test('suppliers are managed, and one with purchases cannot be deleted', function () {
    ordered();
    $other = Supplier::factory()->create();

    Livewire::test('pages::admin.suppliers')
        ->call('create')->set('name', 'Test Foods')->set('email', 'nobody')->call('save')->assertHasErrors(['name' => 'unique', 'email' => 'email'])
        ->set('name', 'New Foods')->set('email', '')->call('save')->assertHasNoErrors()->assertSee('New Foods')
        ->call('delete', $other->id)->call('delete', $this->supplier->id);
    expect(Supplier::query()->orderBy('name')->pluck('name')->all())->toBe(['New Foods', 'Test Foods']);
});
