<?php

use App\Actions\ChangeOrderStatus;
use App\Actions\ManageCashSession;
use App\Actions\RecordPayment;
use App\Actions\ReturnPayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentKind;
use App\Enums\Role;
use App\Enums\Tender;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RestaurantSettings;
use App\Models\User;
use Illuminate\Database\QueryException;
use Livewire\Livewire;

beforeEach(function () {
    RestaurantSettings::factory()->create(['currency_symbol' => 'Rs', 'timezone' => 'Asia/Karachi', 'loyalty_spend_per_point' => 10000, 'loyalty_point_value' => 100]);
    $this->actingAs($this->manager = User::factory()->create(['name' => 'Nadia', 'role' => Role::Manager]));
});

/** An order of Rs 1,000 with its payment. */
function paidOrder(Tender $tender = Tender::Cash, ?Order $order = null): Order
{
    $order ??= Order::factory()->create();
    app(RecordPayment::class)->handle($order, $tender, $order->total, test()->manager);

    return $order->refresh();
}

test('a refund gives money back without making the guest owe it again', function () {
    $order = paidOrder(Tender::Card);

    Livewire::test('pages::admin.order', ['order' => $order])->call('askReturn')->assertSet('returnAmount', '1000')
        ->call('returnMoney')->assertHasErrors(['returnReason' => 'required'])
        ->set('returnReason', 'Cold food')->set('returnAmount', '1000.01')->call('returnMoney')->assertHasErrors('return')
        ->set('returnAmount', '400')->call('returnMoney')->assertHasNoErrors()->assertSee(['Refund, cash', '-Rs 400', 'Cold food', 'Nothing left to pay']);

    expect($order->fresh())->paid()->toBe(60000)->refunded()->toBe(40000)->due()->toBe(0);
    expect(fn () => app(ReturnPayment::class)->handle($order, PaymentKind::Refund, Tender::Cash, 60001, 'More', $this->manager))->toThrow('up to Rs 600');
});

test('a correction undoes a wrong entry, so the right one can be made', function () {
    $order = paidOrder(Tender::Cash);

    expect(fn () => app(ReturnPayment::class)->handle($order, PaymentKind::Correction, Tender::Card, 100000, 'It was cash', $this->manager))->toThrow('no such payment');
    app(ReturnPayment::class)->handle($order, PaymentKind::Correction, Tender::Cash, 100000, 'It was the card', $this->manager);
    expect($order->fresh()->due())->toBe(100000);

    paidOrder(Tender::Card, $order);
    expect($order->fresh())->due()->toBe(0)->paid(Tender::Card)->toBe(100000)->paid(Tender::Cash)->toBe(0)->refunded()->toBe(0);
});

test('the money of a cancelled order is shown until it went back', function () {
    $order = paidOrder();
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $this->manager, 'Asked');

    $page = Livewire::test('pages::admin.order', ['order' => $order->fresh()])->assertSee('Rs 1,000 still has to go back');
    $page->call('askReturn')->set('returnReason', 'Cancelled')->call('returnMoney')->assertHasNoErrors()->assertDontSee('still has to go back');
});

test('a cashier cannot give money back', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Cashier]));
    $order = paidOrder();

    Livewire::test('pages::admin.order', ['order' => $order])->assertDontSee('Refund or correct')->call('askReturn')->assertForbidden();
    Livewire::test('pages::admin.order', ['order' => $order])->set('returnAmount', '1')->set('returnReason', 'Mine')->call('returnMoney')->assertForbidden();
    expect(Payment::count())->toBe(1);
});

test('a refund takes back the points of the refunded part', function () {
    $customer = Customer::factory()->create();
    $order = paidOrder(order: Order::factory()->status(OrderStatus::Ready)->create(['customer_id' => $customer->id]));
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Completed, $this->manager);
    expect($customer->points())->toBe(10);

    $refund = fn (int $amount) => app(ReturnPayment::class)->handle($order, PaymentKind::Refund, Tender::Cash, $amount, 'Cold', $this->manager);
    $refund(25000);
    expect($customer->points())->toBe(7);
    $refund(75000);
    expect($customer->points())->toBe(0)->and((int) $customer->loyaltyEntries()->sum('points'))->toBe(0);
});

test('the till adds up cash from orders and movements', function () {
    paidOrder(); // Before the till opened, so it does not count.
    $page = Livewire::test('pages::admin.till')->set('float', 'some')->call('open')->assertHasErrors('float')
        ->set('float', '5000')->call('open')->assertHasNoErrors();

    paidOrder();
    paidOrder(Tender::Card);
    $refunded = paidOrder();
    app(ReturnPayment::class)->handle($refunded, PaymentKind::Refund, Tender::Cash, 25000, 'Cold', $this->manager);

    $page->set('amount', '300')->call('move')->assertHasErrors('reason')->set('reason', 'Ice')->call('move')->assertHasNoErrors()
        ->set('direction', 'in')->set('amount', '50')->set('reason', 'Coins')->call('move')
        ->set('direction', 'out')->set('amount', '6500.01')->set('reason', 'Bank')->call('move')->assertSee('There is only Rs 6,500 in the till')
        ->assertSee('Rs 1,750');

    $page->set('counted', '6490')->call('close')->assertHasErrors('note')
        ->set('note', 'Rs 10 missing')->call('close')->assertHasNoErrors()->assertSee(['The till is closed', '-Rs 10', 'Rs 10 missing']);
    expect(CashSession::query()->sole())->expected->toBe(650000)->counted->toBe(649000)->closed_by_name->toBe('Nadia')
        ->and(paidOrder()->payments()->sole()->cash_session_id)->toBeNull();
});

test('only one till is open at a time', function () {
    app(ManageCashSession::class)->open(0, $this->manager);

    expect(fn () => app(ManageCashSession::class)->open(0, $this->manager))->toThrow('already open')
        ->and(CashSession::count())->toBe(1);
    app(ManageCashSession::class)->close(0, null, $this->manager);
    expect(fn () => app(ManageCashSession::class)->close(0, null, $this->manager))->toThrow('not open');
});

test('a payment waits while the till is being closed', function () {
    config(['database.connections.rival' => config('database.connections.pgsql')]);
    $rival = DB::connection('rival');
    $id = null;

    try {
        $id = $rival->table('cash_sessions')->insertGetId(['opening_float' => 0, 'opened_by_name' => 'Rival', 'opened_at' => now()]);
        $rival->beginTransaction();
        $rival->table('cash_sessions')->where('id', $id)->lockForUpdate()->first();

        DB::statement("SET LOCAL lock_timeout = '200ms'");
        expect(fn () => DB::transaction(fn () => paidOrder()))->toThrow(QueryException::class, 'lock timeout');
    } finally {
        $rival->rollBack();
        $rival->table('cash_sessions')->where('id', $id)->delete();
        DB::disconnect('rival');
    }
});

test('expenses are added and voided, never changed', function () {
    $this->travelTo('2026-12-27 20:00:00'); // One in the morning of the 28th in Karachi.
    $page = Livewire::test('pages::admin.expenses')
        ->call('create')->assertSet('spent_on', '2026-12-28')->call('save')->assertHasErrors(['expense_category_id', 'amount', 'description'])
        ->set('newCategory', 'Utilities')->set('amount', '12500.50')->set('description', 'Gas bill')->set('spent_on', '2026-12-29')->call('save')->assertHasErrors('spent_on')
        ->set('spent_on', '2026-12-20')->call('save')->assertHasNoErrors()->assertSee(['Gas bill', 'Utilities', 'Rs 12,500.50']);

    $expense = Expense::query()->sole();
    $page->call('askVoid', $expense->id)->call('void')->assertHasErrors('void_reason')
        ->set('void_reason', 'Entered twice')->call('void')->assertHasNoErrors()->assertSee('Voided by Nadia: Entered twice');
    expect($expense->fresh())->amount->toBe(1250050)->voided_at->not->toBeNull()
        ->and(ExpenseCategory::query()->sole()->name)->toBe('Utilities');
});

test('finance screens are closed to other roles', function () {
    foreach ([null, ...Role::cases()] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $finance = in_array($role, [Role::Owner, Role::Manager], true);

        $this->get(route('admin.expenses'))->assertStatus($finance ? 200 : 403);
        $this->get(route('admin.reports'))->assertStatus($finance ? 200 : 403);
        $this->get(route('admin.reports.export', ['kind' => 'customers', 'from' => '2026-12-01', 'to' => '2026-12-31']))->assertStatus($finance ? 200 : 403);
        $this->get(route('admin.till'))->assertStatus($finance || $role === Role::Cashier ? 200 : 403);
    }
});
