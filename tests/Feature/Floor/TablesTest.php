<?php

use App\Actions\ChangeOrderStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\OpeningHour;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use App\Models\User;
use App\Services\Cart;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    RestaurantSettings::factory()->create(['timezone' => 'Asia/Karachi']);
    $this->table = DiningTable::factory()->create(['name' => 'Table 1']);
    $this->actingAs($this->staff = User::factory()->create(['role' => Role::FrontDesk]));
});

test('front desk, manager and owner work with tables and reservations', function (Role $role) {
    $this->actingAs(User::factory()->create(['role' => $role]));

    foreach (['tables', 'tables.codes', 'reservations'] as $screen) {
        $this->get(route("admin.{$screen}"))->assertOk();
    }
})->with([Role::Owner, Role::Manager, Role::FrontDesk]);

test('other accounts are refused', function (?Role $role) {
    $this->actingAs(User::factory()->create(['role' => $role]));

    foreach (['tables', 'tables.codes', 'reservations'] as $screen) {
        $this->get(route("admin.{$screen}"))->assertForbidden();
    }

    Livewire::test('pages::admin.tables')->assertForbidden();
    Livewire::test('pages::admin.reservations')->assertForbidden();
})->with([null, Role::Kitchen, Role::Cashier, Role::Delivery, Role::Inventory]);

test('a table is taken while it has an open order', function () {
    $order = Order::factory()->dineIn()->status(OrderStatus::Ready)->create(['dining_table_id' => $this->table->id]);
    Livewire::test('pages::admin.tables')->assertSee('Taken')->assertSee("Order {$order->number()}")->assertDontSeeHtml(route('admin.orders.show', $order));

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Completed, $this->staff);
    Livewire::test('pages::admin.tables')->assertSee('Free')->assertDontSee('Taken');
});

test('a table is taken while guests with a reservation are here', function () {
    $reservation = Reservation::factory()->for($this->table, 'table')->at(CarbonImmutable::now()->subHours(3))->create(['name' => 'Sana']);
    $reservation->forceFill(['status' => ReservationStatus::Confirmed])->save();
    Livewire::test('pages::admin.tables')->assertSee('Free')->assertDontSee('Sana');

    $reservation->forceFill(['status' => ReservationStatus::Arrived])->save();
    Livewire::test('pages::admin.tables')->assertSee('Taken')->assertSee('Here now: Sana');
});

test('tables are added, changed and deleted', function () {
    Livewire::test('pages::admin.tables')
        ->call('create')->set('name', 'Table 1')->call('save')->assertHasErrors(['name' => 'unique'])
        ->set('name', 'Terrace')->set('seats', '0')->call('save')->assertHasErrors('seats')
        ->set('seats', '6')->call('save')->assertHasNoErrors()->assertSee('Terrace')
        ->call('delete', $this->table->id)->assertDontSee('Table 1');

    expect(DiningTable::query()->sole())->name->toBe('Terrace')->seats->toBe(6);
});

test('a table with guests cannot be closed or deleted', function () {
    Order::factory()->dineIn()->create(['dining_table_id' => $this->table->id]);

    Livewire::test('pages::admin.tables')->call('delete', $this->table->id)
        ->call('edit', $this->table->id)->set('is_active', false)->call('save')->assertHasErrors('is_active');
    expect($this->table->fresh())->is_active->toBeTrue();
});

test('a guest who scans the code orders to the right table', function () {
    DiningTable::factory()->create(['name' => 'Another table']);
    OpeningHour::factory()->count(7)->sequence(fn ($sequence) => ['weekday' => $sequence->index])->create(['starts_at' => '13:00', 'ends_at' => '01:00']);
    $this->travelTo(CarbonImmutable::parse('2026-12-28 14:00', 'Asia/Karachi'));
    Livewire::test('pages::admin.tables')->call('renewCode', $this->table->id);
    auth()->logout();

    $this->get(route('table', $this->table->fresh()->qr_token))->assertRedirect(route('menu'));
    $this->get(route('menu'))->assertSee('You are ordering to Table 1');

    app(Cart::class)->add(MenuItem::factory()->priced()->create()->variants()->sole()->id, [], 1);
    Livewire::test('pages::checkout')->assertSet('type', 'dine_in')->assertSet('dining_table_id', (string) $this->table->id)
        ->set('customer_name', 'Sana')->set('customer_phone', '0300 0000000')->call('place')->assertHasNoErrors();

    expect(Order::query()->sole())->type->toBe(OrderType::DineIn)->dining_table_id->toBe($this->table->id);
});

test('codes are random, and an old, removed or closed one stops working', function () {
    $page = Livewire::test('pages::admin.tables')->call('renewCode', $this->table->id);
    $first = $this->table->fresh()->qr_token;
    $page->call('renewCode', $this->table->id);
    $second = $this->table->fresh()->qr_token;

    expect($first)->toHaveLength(40)->not->toBe($second);
    $this->get(route('table', $first))->assertNotFound()->assertSee('no longer works')->assertSessionMissing('table');
    $this->get(route('table', $this->table->id))->assertNotFound();

    $this->get(route('table', $second))->assertRedirect()->assertSessionHas('table.name', 'Table 1');
    $page->call('removeCode', $this->table->id);
    $this->get(route('table', $second))->assertNotFound();
    // A phone that scanned the code earlier falls back to choosing a table.
    session(['table' => ['token' => $second, 'name' => 'Table 1']]);
    app(Cart::class)->add(MenuItem::factory()->priced()->create()->variants()->sole()->id, [], 1);
    Livewire::test('pages::checkout')->assertSet('type', 'pickup');

    $page->call('renewCode', $this->table->id);
    $this->table->fresh()->update(['is_active' => false]);
    $this->get(route('table', $this->table->fresh()->qr_token))->assertNotFound();
});

test('the print page shows a code for each table that has one', function () {
    $this->table->forceFill(['qr_token' => 'a-token'])->save();
    DiningTable::factory()->create(['name' => 'Without a code']);

    $this->get(route('admin.tables.codes'))->assertOk()->assertSee('Table 1')->assertSee('<svg', escape: false)->assertDontSee('Without a code');
    $this->get(route('admin.tables.codes', ['table' => 999]))->assertOk()->assertSee('No table has a working code');
});
