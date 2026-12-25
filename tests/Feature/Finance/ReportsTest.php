<?php

use App\Actions\ManagePurchase;
use App\Actions\MoveStock;
use App\Actions\ReturnPayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentKind;
use App\Enums\ReportKind;
use App\Enums\Role;
use App\Enums\StockMovementKind;
use App\Enums\Tender;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Ingredient;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantSettings;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Report;
use App\Services\Reports;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    RestaurantSettings::factory()->create(['currency' => 'PKR', 'currency_symbol' => 'Rs', 'timezone' => 'Asia/Karachi']);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 20:00', 'Asia/Karachi'));
    $this->actingAs($this->manager = User::factory()->create(['role' => Role::Manager]));
});

function figures(ReportKind $kind, string $from = '2026-12-10', string $to = '2026-12-10'): Report
{
    return app(Reports::class)->make($kind, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
}

/**
 * @param  array<string, mixed>  $attributes
 */
function sold(string $time, int $food, array $attributes = [], int $quantity = 1, ?MenuItem $dish = null): Order
{
    $order = Order::factory()->make([
        'subtotal' => $food, 'discount' => 0, 'delivery_fee' => 0, ...$attributes,
    ]);
    $order->total = $order->subtotal + $order->delivery_fee - $order->discount;
    $order->created_at = CarbonImmutable::parse($time, 'Asia/Karachi')->utc();
    $order->save();
    $order->items()->create(['menu_item_id' => $dish?->id, 'name' => $dish->name ?? 'Old dish', 'variant_name' => 'Plate', 'unit_price' => intdiv($food, $quantity), 'quantity' => $quantity, 'total' => $food]);

    return $order;
}

function payFor(Order $order, Tender $tender = Tender::Cash): void
{
    $order->payments()->create(['kind' => PaymentKind::Payment, 'tender' => $tender, 'amount' => $order->total, 'user_name' => 'Till']);
}

/** Two sales, one with a discount and a refund, and one cancelled order that was paid and returned. */
function mixedDay(): void
{
    $karahi = MenuItem::factory()->for(MenuCategory::factory()->create(['name' => 'Karahi']), 'category')->create(['name' => 'Chicken karahi']);

    payFor(sold('2026-12-10 13:00', 200000, ['discount' => 20000], 2, $karahi));
    payFor($refunded = sold('2026-12-10 14:00', 50000), Tender::Card);
    payFor($cancelled = sold('2026-12-10 15:00', 900000, ['status' => OrderStatus::Cancelled], 9, $karahi));
    $return = app(ReturnPayment::class);
    $return->handle($refunded, PaymentKind::Refund, Tender::Cash, 10000, 'Cold', test()->manager);
    $return->handle($cancelled, PaymentKind::Refund, Tender::Cash, 900000, 'Cancelled', test()->manager);
}

test('sales, dishes and categories agree, and leave cancelled orders out', function () {
    mixedDay();

    expect(figures(ReportKind::Sales)->rows)->toBe([
        ['day' => '2026-12-10', 'orders' => 2, 'food' => 250000, 'discounts' => -20000, 'fees' => 0, 'total' => 230000, 'refunds' => -10000, 'net' => 220000],
    ])->and(figures(ReportKind::Products)->rows)->toBe([
        ['dish' => 'Chicken karahi', 'size' => 'Plate', 'sold' => 2, 'amount' => 200000],
        ['dish' => 'Old dish', 'size' => 'Plate', 'sold' => 1, 'amount' => 50000],
    ])->and(figures(ReportKind::Categories)->rows)->toBe([
        ['category' => 'Karahi', 'sold' => 2, 'amount' => 200000],
        ['category' => 'Deleted dishes', 'sold' => 1, 'amount' => 50000],
    ]);

    $food = figures(ReportKind::Sales)->totals()['food'];
    expect(figures(ReportKind::Products)->totals()['amount'])->toBe($food)->and(figures(ReportKind::Categories)->totals()['amount'])->toBe($food);
});

test('the payments report shows all money, so it equals what was kept', function () {
    mixedDay();

    expect(figures(ReportKind::Payments)->rows)->toBe([
        ['kind' => 'Payment', 'tender' => 'Card machine', 'entries' => 1, 'amount' => 50000],
        ['kind' => 'Payment', 'tender' => 'Cash', 'entries' => 2, 'amount' => 1080000],
        ['kind' => 'Refund', 'tender' => 'Cash', 'entries' => 2, 'amount' => -910000],
    ])->and(figures(ReportKind::Payments)->totals()['amount'])->toBe(figures(ReportKind::Sales)->totals()['net']);
});

test('a day begins and ends at midnight in the restaurant', function () {
    sold('2026-12-09 23:59:59', 100);
    sold('2026-12-10 00:00:00', 200);
    sold('2026-12-10 23:59:59', 400);
    sold('2026-12-11 00:00:00', 800);

    expect(figures(ReportKind::Sales)->totals()['food'])->toBe(600)
        ->and(array_column(figures(ReportKind::Sales, '2026-12-09', '2026-12-11')->rows, 'food', 'day'))->toBe(['2026-12-09' => 100, '2026-12-10' => 600, '2026-12-11' => 800]);
});

test('a refund counts on its own day, also when nothing was sold', function () {
    payFor($order = sold('2026-12-08 13:00', 50000));
    app(ReturnPayment::class)->handle($order, PaymentKind::Refund, Tender::Cash, 50000, 'Cold', $this->manager);

    expect(figures(ReportKind::Sales, '2026-12-08', '2026-12-10')->rows)->sequence(
        fn ($row) => $row->toMatchArray(['day' => '2026-12-08', 'net' => 50000]),
        fn ($row) => $row->toMatchArray(['day' => '2026-12-10', 'orders' => 0, 'refunds' => -50000, 'net' => -50000]),
    );
});

test('deliveries are grouped by area and rider', function () {
    $delivery = fn (array $more) => Order::factory()->delivery()->create($more);
    $delivery(['rider_name' => 'Kamran', 'status' => OrderStatus::Completed]);
    $delivery(['rider_name' => 'Kamran']);
    $delivery(['delivery_zone_name' => 'Saddar']);
    $delivery(['status' => OrderStatus::Cancelled]);
    Order::factory()->create();

    expect(figures(ReportKind::Deliveries)->rows)->toBe([
        ['area' => 'Clifton', 'rider' => 'Kamran', 'orders' => 2, 'delivered' => 1, 'fees' => 30000, 'total' => 230000],
        ['area' => 'Saddar', 'rider' => 'No rider', 'orders' => 1, 'delivered' => 0, 'fees' => 15000, 'total' => 115000],
    ]);
});

test('stock and purchases follow the ledger', function () {
    $chicken = Ingredient::factory()->create(['name' => 'Chicken']);
    $purchase = app(ManagePurchase::class)->save(null, Supplier::factory()->create(['name' => 'Test Foods'])->id, null, [['ingredient_id' => $chicken->id, 'quantity' => 5000, 'cost_per_thousand' => 60000]], $this->manager);
    app(ManagePurchase::class)->send($purchase);
    app(ManagePurchase::class)->receive($purchase, [$purchase->lines()->sole()->id => 4000], $this->manager);
    $order = Order::factory()->create();
    $move = fn (StockMovementKind $kind, int $quantity, array $more = []) => app(MoveStock::class)->handle($chicken->id, $kind, $quantity, $this->manager, $more);
    $move(StockMovementKind::Used, -1000, ['order_id' => $order->id]);
    $move(StockMovementKind::Used, -500);
    $move(StockMovementKind::Returned, 1000, ['order_id' => $order->id]);
    $move(StockMovementKind::Wasted, -250);
    app(MoveStock::class)->count($chicken->id, 3000, $this->manager);

    expect(figures(ReportKind::Inventory)->rows)->toBe([[
        'ingredient' => 'Chicken', 'received' => '4 kg', 'used' => '500 g', 'wasted' => '250 g', 'corrected' => '-250 g', 'stock' => '3 kg', 'used_cost' => 30000, 'wasted_cost' => 15000,
    ]])->and(figures(ReportKind::Purchases)->rows)->toBe([
        ['supplier' => 'Test Foods', 'ingredient' => 'Chicken', 'quantity' => '4 kg', 'amount' => 240000],
    ]);
});

test('expenses count by their own date without voided ones', function () {
    Expense::factory()->create(['spent_on' => '2026-12-10']);
    Expense::factory()->create(['spent_on' => '2026-12-10', 'voided_at' => now(), 'void_reason' => 'Twice']);
    Expense::factory()->create(['spent_on' => '2026-12-09']);

    expect(figures(ReportKind::Expenses)->rows)->toBe([['category' => 'Repairs', 'entries' => 1, 'amount' => 100000]]);
});

test('customers are listed by what they ordered', function () {
    [$sana, $omar] = [Customer::factory()->create(['name' => 'Sana', 'phone' => '0300 1']), Customer::factory()->create(['name' => 'Omar', 'phone' => '0300 2'])];
    sold('2026-12-10 13:00', 1000, ['customer_id' => $omar->id]);
    sold('2026-12-10 13:00', 700, ['customer_id' => $sana->id]);
    sold('2026-12-10 14:00', 700, ['customer_id' => $sana->id]);
    sold('2026-12-10 14:00', 9000, ['customer_id' => $omar->id, 'status' => OrderStatus::Cancelled]);

    expect(figures(ReportKind::Customers)->rows)->toBe([
        ['name' => 'Sana', 'phone' => '0300 1', 'orders' => 2, 'total' => 1400],
        ['name' => 'Omar', 'phone' => '0300 2', 'orders' => 1, 'total' => 1000],
    ]);
});

test('the file holds the same figures as the screen', function () {
    mixedDay();
    $period = ['kind' => 'sales', 'from' => '2026-12-10', 'to' => '2026-12-10'];

    Livewire::withQueryParams($period)->test('pages::admin.reports')->assertSeeInOrder(['2026-12-10', 'Rs 2,500', '-Rs 200', 'Rs 2,300', '-Rs 100', 'Rs 2,200']);
    $response = $this->get(route('admin.reports.export', $period))->assertDownload('sales-2026-12-10-to-2026-12-10.csv');

    expect($response->streamedContent())->toBe("\u{FEFF}".implode("\n", [
        'Day,Orders,"Food (PKR)","Discounts (PKR)","Delivery fees (PKR)","Total (PKR)","Refunds (PKR)","After refunds (PKR)"',
        '2026-12-10,2,2500,-200,0,2300,-100,2200',
        'Total,2,2500,-200,0,2300,-100,2200',
    ])."\n");
});

test('a name cannot run as a formula in a spreadsheet', function () {
    sold('2026-12-10 13:00', 1050, ['customer_id' => Customer::factory()->create(['name' => '=HYPERLINK("x")', 'phone' => '+92 300 1'])->id]);

    expect(figures(ReportKind::Customers)->csv(app(RestaurantSettings::class))[1])->toBe(["'=HYPERLINK(\"x\")", "'+92 300 1", '1', '10.50']);
});

test('every report opens empty and filled, and a wrong period is explained', function () {
    foreach ([false, true] as $filled) {
        if ($filled) {
            mixedDay();
        }

        foreach (ReportKind::cases() as $kind) {
            Livewire::withQueryParams(['kind' => $kind->value])->test('pages::admin.reports')->assertOk()->assertSee(figures($kind)->title);
        }
    }

    Livewire::test('pages::admin.reports')->assertSet('from', '2026-12-01')->assertSet('to', '2026-12-10')
        ->set('from', '2026-12-11')->assertSee('before the first day')
        ->set('from', '2025-12-01')->assertSee('a year at most')
        ->set('from', 'x')->assertSee('Enter the first day')
        ->call('period', 'last-month')->assertSet('from', '2026-11-01')->assertSet('to', '2026-11-30')
        ->set('kind', 'secrets')->assertDontSee('Download CSV');
    $this->get(route('admin.reports.export', ['kind' => 'sales', 'from' => '2020-01-01', 'to' => '2026-01-01']))->assertRedirect();
});
