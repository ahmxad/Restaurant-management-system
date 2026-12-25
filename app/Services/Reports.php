<?php

namespace App\Services;

use App\Enums\IngredientUnit;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentKind;
use App\Enums\ReportKind;
use App\Enums\Tender;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RestaurantSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Every report, for whole days on the restaurant's clock. The rules are the same in all of them:
 * an order counts on the day it was placed, unless it is cancelled; dishes are counted before discounts on the order;
 * a refund counts on the day the money went back. No tax is worked out, so prices are shown as they were charged.
 */
class Reports
{
    private const int CUSTOMERS = 100;

    public function __construct(private readonly RestaurantSettings $settings) {}

    /**
     * @param  CarbonImmutable  $from  The first day
     * @param  CarbonImmutable  $to  The last day
     */
    public function make(ReportKind $kind, CarbonImmutable $from, CarbonImmutable $to): Report
    {
        $midnight = fn (CarbonImmutable $day) => CarbonImmutable::parse($day->toDateString(), $this->settings->timezone)->utc();
        $period = [$midnight($from), $midnight($to->addDay())];

        return match ($kind) {
            ReportKind::Sales => $this->sales($period),
            ReportKind::Products => $this->products($period),
            ReportKind::Categories => $this->categories($period),
            ReportKind::Payments => $this->payments($period),
            ReportKind::Deliveries => $this->deliveries($period),
            ReportKind::Inventory => $this->inventory($period),
            ReportKind::Purchases => $this->purchases($period),
            ReportKind::Expenses => $this->expenses($from, $to),
            ReportKind::Customers => $this->customers($period),
        };
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     */
    private function sales(array $period): Report
    {
        $timezone = [$this->settings->timezone];
        $empty = ['orders' => 0, 'food' => 0, 'discounts' => 0, 'fees' => 0, 'total' => 0, 'refunds' => 0, 'net' => 0];
        $days = [];

        $orders = $this->orders($period)
            ->selectRaw("(orders.created_at AT TIME ZONE 'UTC' AT TIME ZONE ?)::date::text AS day, count(*) AS orders, sum(subtotal) AS food, sum(discount) AS discounts, sum(delivery_fee) AS fees, sum(total) AS total", $timezone)
            ->groupBy('day')->get();

        foreach ($orders as $row) {
            $days[$row->day] = [
                'orders' => (int) $row->orders, 'food' => (int) $row->food, 'discounts' => -(int) $row->discounts,
                'fees' => (int) $row->fees, 'total' => (int) $row->total, 'refunds' => 0, 'net' => (int) $row->total,
            ];
        }

        // The money of a cancelled order was never counted, so giving it back does not lower the sales.
        $refunds = $this->within(DB::table('payments'), 'payments.created_at', $period)
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('payments.kind', PaymentKind::Refund)
            ->where('orders.status', '!=', OrderStatus::Cancelled)
            ->selectRaw("(payments.created_at AT TIME ZONE 'UTC' AT TIME ZONE ?)::date::text AS day, sum(amount) AS amount", $timezone)
            ->groupBy('day')->get();

        foreach ($refunds as $row) {
            $days[$row->day] ??= $empty;
            $days[$row->day]['refunds'] = -(int) $row->amount;
            $days[$row->day]['net'] -= (int) $row->amount;
        }

        ksort($days);

        return new Report('Sales by day', 'Orders by the day they were placed. Cancelled orders are left out. A refund counts on the day the money went back.', [
            'day' => ['Day', 'text'], 'orders' => ['Orders', 'number'], 'food' => ['Food', 'money'], 'discounts' => ['Discounts', 'money'],
            'fees' => ['Delivery fees', 'money'], 'total' => ['Total', 'money'], 'refunds' => ['Refunds', 'money'], 'net' => ['After refunds', 'money'],
        ], array_map(fn (string $date, array $row) => ['day' => $date, ...$row], array_keys($days), array_values($days)), array_keys($empty));
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     */
    private function products(array $period): Report
    {
        $rows = $this->orders($period)
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->selectRaw('order_items.name, order_items.variant_name, sum(order_items.quantity) AS sold, sum(order_items.total) AS amount')
            ->groupBy('order_items.name', 'order_items.variant_name')
            ->orderByRaw('amount DESC, order_items.name, order_items.variant_name')->get();

        return new Report('Dishes', 'What was sold, with extras and before discounts on the order. Cancelled orders are left out.', [
            'dish' => ['Dish', 'text'], 'size' => ['Size', 'text'], 'sold' => ['Sold', 'number'], 'amount' => ['Amount', 'money'],
        ], $this->rows($rows, fn (stdClass $row) => ['dish' => $row->name, 'size' => $row->variant_name, 'sold' => (int) $row->sold, 'amount' => (int) $row->amount]), ['sold', 'amount']);
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     */
    private function categories(array $period): Report
    {
        $rows = $this->orders($period)
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->leftJoin('menu_categories', 'menu_categories.id', '=', 'menu_items.menu_category_id')
            ->selectRaw("coalesce(menu_categories.name, 'Deleted dishes') AS category, sum(order_items.quantity) AS sold, sum(order_items.total) AS amount")
            ->groupBy('category')
            ->orderByRaw('amount DESC, category')->get();

        return new Report('Menu categories', 'What was sold by the category a dish is in today, before discounts on the order. Cancelled orders are left out.', [
            'category' => ['Category', 'text'], 'sold' => ['Sold', 'number'], 'amount' => ['Amount', 'money'],
        ], $this->rows($rows, fn (stdClass $row) => ['category' => $row->category, 'sold' => (int) $row->sold, 'amount' => (int) $row->amount]), ['sold', 'amount']);
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     */
    private function payments(array $period): Report
    {
        $rows = $this->within(DB::table('payments'), 'created_at', $period)
            ->selectRaw('kind, tender, count(*) AS entries, sum('.Payment::signedSql().') AS amount')
            ->groupBy('kind', 'tender')->orderBy('kind')->orderBy('tender')->get();

        return new Report('Payments', 'Money by the day it was received or returned, for every order, also when it was cancelled later.', [
            'kind' => ['Entry', 'text'], 'tender' => ['Paid with', 'text'], 'entries' => ['Entries', 'number'], 'amount' => ['Amount', 'money'],
        ], $this->rows($rows, fn (stdClass $row) => [
            'kind' => PaymentKind::from($row->kind)->label(), 'tender' => Tender::from($row->tender)->label(), 'entries' => (int) $row->entries, 'amount' => (int) $row->amount,
        ]), ['entries', 'amount']);
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     */
    private function deliveries(array $period): Report
    {
        $rows = $this->orders($period)
            ->where('type', OrderType::Delivery)
            ->selectRaw('delivery_zone_name AS area, rider_name AS rider, count(*) AS orders, count(*) FILTER (WHERE status = ?) AS delivered, sum(delivery_fee) AS fees, sum(total) AS total', [OrderStatus::Completed->value])
            ->groupBy('area', 'rider')->orderBy('area')->orderBy('rider')->get();

        return new Report('Deliveries', 'Delivery orders by area and rider. Cancelled orders are left out.', [
            'area' => ['Area', 'text'], 'rider' => ['Rider', 'text'], 'orders' => ['Orders', 'number'], 'delivered' => ['Delivered', 'number'],
            'fees' => ['Delivery fees', 'money'], 'total' => ['Total', 'money'],
        ], $this->rows($rows, fn (stdClass $row) => [
            'area' => (string) $row->area, 'rider' => $row->rider ?? 'No rider', 'orders' => (int) $row->orders, 'delivered' => (int) $row->delivered, 'fees' => (int) $row->fees, 'total' => (int) $row->total,
        ]), ['orders', 'delivered', 'fees', 'total']);
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     */
    private function inventory(array $period): Report
    {
        $rows = $this->within(DB::table('stock_movements'), 'stock_movements.created_at', $period)
            ->join('ingredients', 'ingredients.id', '=', 'stock_movements.ingredient_id')
            ->selectRaw("ingredients.name, unit, stock,
                coalesce(sum(quantity) FILTER (WHERE kind = 'received'), 0) AS received,
                coalesce(sum(-quantity) FILTER (WHERE kind IN ('used', 'returned')), 0) AS used,
                coalesce(sum(-quantity) FILTER (WHERE kind = 'wasted'), 0) AS wasted,
                coalesce(sum(quantity) FILTER (WHERE kind = 'counted'), 0) AS corrected,
                coalesce(sum(round(-quantity * stock_movements.cost_per_thousand / 1000.0)) FILTER (WHERE kind IN ('used', 'returned')), 0) AS used_cost,
                coalesce(sum(round(-quantity * stock_movements.cost_per_thousand / 1000.0)) FILTER (WHERE kind = 'wasted'), 0) AS wasted_cost")
            ->groupBy('ingredients.id')->orderBy('ingredients.name')->get();

        return new Report('Stock', 'What came in and went out. Ingredients of orders cancelled in time are not counted as used. "In stock" is the stock now.', [
            'ingredient' => ['Ingredient', 'text'], 'received' => ['Received', 'text'], 'used' => ['Used', 'text'], 'wasted' => ['Wasted', 'text'],
            'corrected' => ['Corrected', 'text'], 'stock' => ['In stock', 'text'], 'used_cost' => ['Cost of used', 'money'], 'wasted_cost' => ['Cost of waste', 'money'],
        ], $this->rows($rows, function (stdClass $row): array {
            $quantity = fn (int|string $value) => IngredientUnit::from($row->unit)->format((int) $value);

            return [
                'ingredient' => $row->name, 'received' => $quantity($row->received), 'used' => $quantity($row->used), 'wasted' => $quantity($row->wasted),
                'corrected' => $quantity($row->corrected), 'stock' => $quantity($row->stock), 'used_cost' => (int) $row->used_cost, 'wasted_cost' => (int) $row->wasted_cost,
            ];
        }), ['used_cost', 'wasted_cost']);
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     */
    private function purchases(array $period): Report
    {
        $rows = $this->within(DB::table('stock_movements'), 'stock_movements.created_at', $period)
            ->join('purchase_orders', 'purchase_orders.id', '=', 'stock_movements.purchase_order_id')
            ->join('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')
            ->join('ingredients', 'ingredients.id', '=', 'stock_movements.ingredient_id')
            ->selectRaw('suppliers.name AS supplier, ingredients.name AS ingredient, unit, sum(quantity) AS quantity, sum(round(quantity * stock_movements.cost_per_thousand / 1000.0)) AS amount')
            ->groupBy('suppliers.id', 'ingredients.id')->orderBy('supplier')->orderBy('ingredient')->get();

        return new Report('Purchases', 'Goods by the day they arrived, at the price on the purchase order.', [
            'supplier' => ['Supplier', 'text'], 'ingredient' => ['Ingredient', 'text'], 'quantity' => ['Received', 'text'], 'amount' => ['Amount', 'money'],
        ], $this->rows($rows, fn (stdClass $row) => [
            'supplier' => $row->supplier, 'ingredient' => $row->ingredient, 'quantity' => IngredientUnit::from($row->unit)->format((int) $row->quantity), 'amount' => (int) $row->amount,
        ]), ['amount']);
    }

    private function expenses(CarbonImmutable $from, CarbonImmutable $to): Report
    {
        $rows = Expense::query()->toBase()
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->whereNull('voided_at')
            ->whereBetween('spent_on', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('expense_categories.name AS category, count(*) AS entries, sum(amount) AS amount')
            ->groupBy('expense_categories.id')->orderByRaw('amount DESC, category')->get();

        return new Report('Expenses', 'What was spent, by the date on the expense. Voided expenses are left out. Ingredients are in the purchases report.', [
            'category' => ['Category', 'text'], 'entries' => ['Entries', 'number'], 'amount' => ['Amount', 'money'],
        ], $this->rows($rows, fn (stdClass $row) => ['category' => $row->category, 'entries' => (int) $row->entries, 'amount' => (int) $row->amount]), ['entries', 'amount']);
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     */
    private function customers(array $period): Report
    {
        $rows = $this->orders($period)
            ->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->selectRaw('customers.name, customers.phone, count(*) AS orders, sum(total) AS total')
            ->groupBy('customers.id')->orderByRaw('total DESC, customers.id')->limit(self::CUSTOMERS)->get();

        return new Report('Customers', 'The '.self::CUSTOMERS.' guests who ordered most in this period. Cancelled orders and orders without a phone number are left out.', [
            'name' => ['Name', 'text'], 'phone' => ['Phone', 'text'], 'orders' => ['Orders', 'number'], 'total' => ['Total', 'money'],
        ], $this->rows($rows, fn (stdClass $row) => ['name' => $row->name, 'phone' => $row->phone, 'orders' => (int) $row->orders, 'total' => (int) $row->total]));
    }

    /**
     * The orders that count as sales. Every report about orders starts here.
     *
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     */
    private function orders(array $period): Builder
    {
        return $this->within(Order::query()->where('orders.status', '!=', OrderStatus::Cancelled)->toBase(), 'orders.created_at', $period);
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     */
    private function within(Builder $query, string $column, array $period): Builder
    {
        return $query->where($column, '>=', $period[0])->where($column, '<', $period[1]);
    }

    /**
     * @param  iterable<stdClass>  $records
     * @param  callable(stdClass): array<string, string|int>  $map
     * @return list<array<string, string|int>>
     */
    private function rows(iterable $records, callable $map): array
    {
        return array_values(array_map($map, [...$records]));
    }
}
