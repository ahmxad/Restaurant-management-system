<?php

use App\Actions\PlaceOrder;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantSettings;
use App\Models\User;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    RestaurantSettings::factory()->create(['currency_symbol' => 'Rs']);
    $this->manager = User::factory()->create(['role' => Role::Manager]);
    $this->variant = MenuItem::factory()->priced(50000)->create()->variants()->sole();
});

function sell(string $name, ?string $phone): Order
{
    return app(PlaceOrder::class)->handle((string) Str::uuid(), [
        'type' => OrderType::Pickup, 'channel' => OrderChannel::Counter, 'customer_name' => $name, 'customer_phone' => $phone,
        'delivery_zone_id' => null, 'delivery_address' => null, 'dining_table_id' => null, 'slot' => null, 'note' => null,
    ], [['variant_id' => test()->variant->id, 'add_on_ids' => [], 'quantity' => 1]], 50000, test()->manager);
}

test('orders with one phone number belong to one customer, however it is written', function () {
    $orders = [sell('Sana', '0300 1234567'), sell('Someone Else', '+92 300-1234567'), sell('Omar', '0300 7654321'), sell('Walk-in guest', null)];

    $sana = Customer::query()->where('phone_key', '3001234567')->sole();
    expect($sana)->name->toBe('Sana')->phone->toBe('0300 1234567')
        ->and(Customer::count())->toBe(2)
        ->and(array_map(fn (Order $order) => $order->fresh()->customer_id, $orders))->toBe([$sana->id, $sana->id, $orders[2]->customer_id, null]);
});

test('only the owner and managers see customers', function () {
    $customer = Customer::factory()->create();

    foreach ([null, ...Role::cases()] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]));

        foreach ([route('admin.customers'), route('admin.customers.show', $customer), route('admin.coupons')] as $screen) {
            $this->get($screen)->assertStatus(in_array($role, [Role::Owner, Role::Manager], true) ? 200 : 403);
        }
    }
});

test('the list counts what was sold and finds a guest by name or number', function () {
    sell('Sana', '0300 1234567');
    sell('Sana', '0300 1234567')->forceFill(['status' => OrderStatus::Cancelled])->save();
    sell('Omar', '0300 7654321');

    Livewire::actingAs($this->manager)->test('pages::admin.customers')->assertSeeInOrder(['Omar', 'Sana'])
        ->set('search', 'san')->assertSee('Rs 500')->assertDontSee('Rs 1,000')->assertDontSee('Omar')
        ->set('search', '0300-765')->assertSee('Omar')->assertDontSee('Sana')
        ->set('search', '+92 300 1234567')->assertSee('Sana')->assertDontSee('Omar')
        ->set('search', '%')->assertSee('Nobody matches');
});

test('the profile shows the history and keeps a note', function () {
    $order = sell('Sana', '0300 1234567');
    $customer = Customer::query()->sole();

    Livewire::actingAs($this->manager)->test('pages::admin.customer', ['customer' => $customer])
        ->assertSee([$order->number(), 'Rs 500'])
        ->set('name', '')->call('save')->assertHasErrors('name')
        ->set('name', 'Sana A.')->set('note', 'No peanuts')->call('save')->assertHasNoErrors();
    expect($customer->fresh())->name->toBe('Sana A.')->note->toBe('No peanuts');
});
