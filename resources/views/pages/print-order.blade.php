@inject('restaurant', 'App\Models\RestaurantSettings')

{{-- Standalone, black on white and narrow, so it also suits a receipt printer. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['fullTitle' => 'Order '.$order->number(), 'appearance' => false])
    </head>
    <body class="bg-white p-6 text-base text-black print:p-0">
        <main class="max-w-80">
            <button type="button" onclick="window.print()" class="mb-6 min-h-11 rounded-lg border-2 border-black px-5 font-semibold print:hidden">Print</button>

            <p>{{ $restaurant->name }}</p>
            <h1 class="text-3xl font-bold">Order {{ $order->number() }}</h1>
            <p class="text-xl font-semibold">{{ $order->dining_table_name ?? $order->type->label() }}</p>
            <p>Placed: {{ $restaurant->formatDateTime($order->created_at) }}</p>
            <p>Wanted: {{ $order->scheduled_for ? $restaurant->formatDateTime($order->scheduled_for) : 'as soon as possible' }}</p>
            @if ($order->status === App\Enums\OrderStatus::Cancelled)
                <p class="text-xl font-bold">Cancelled</p>
            @endif

            <ul class="mt-4 grid gap-3 border-y-2 border-black py-4">
                @foreach ($order->items as $item)
                    <li class="flex break-inside-avoid justify-between gap-4">
                        <div>
                            <p class="font-semibold">{{ $item->quantity }} × {{ $item->name }}</p>
                            <p>{{ $item->variant_name }}</p>
                            @foreach ($item->addOns as $addOn)
                                <p>+ {{ $addOn->name }}</p>
                            @endforeach
                        </div>
                        <p class="whitespace-nowrap tabular-nums">{{ $restaurant->formatMoney($item->total) }}</p>
                    </li>
                @endforeach
            </ul>

            <dl class="mt-4 grid gap-1">
                @if ($order->delivery_address)
                    <div class="flex justify-between gap-4"><dt>Delivery</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($order->delivery_fee) }}</dd></div>
                @endif
                @foreach ($order->discounts as $discount)
                    <div class="flex justify-between gap-4"><dt>{{ $discount->publicLabel() }}</dt><dd class="tabular-nums">{{ $restaurant->formatMoney(-$discount->amount) }}</dd></div>
                @endforeach
                <div class="flex justify-between gap-4 text-xl font-bold"><dt>Total</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($order->total) }}</dd></div>
                @foreach ($order->payments as $payment)
                    <div class="flex justify-between gap-4"><dt>{{ $payment->kind === App\Enums\PaymentKind::Refund ? 'Refund' : 'Paid' }}, {{ Str::lower($payment->tender->label()) }}</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($payment->signedAmount()) }}</dd></div>
                    @if ($payment->received > $payment->amount)
                        <div class="flex justify-between gap-4"><dt>Received</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($payment->received) }}</dd></div>
                        <div class="flex justify-between gap-4"><dt>Change</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($payment->received - $payment->amount) }}</dd></div>
                    @endif
                @endforeach
                @if ($order->due() > 0)
                    <div class="flex justify-between gap-4 font-bold"><dt>To pay</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($order->due()) }}</dd></div>
                @endif
            </dl>
            @if ($order->payments->isEmpty())
                <p>{{ $order->payment_method->label() }}</p>
            @endif

            <div class="mt-4 break-words">
                @if ($order->note)
                    <p class="font-semibold">Note: {{ $order->note }}</p>
                @endif
                <p>{{ implode(', ', array_filter([$order->customer_name, $order->customer_phone])) }}</p>
                @if ($order->placed_by_name)
                    <p>Served by {{ $order->placed_by_name }}</p>
                @endif
                @if ($order->delivery_address)
                    <p>{{ $order->delivery_address }}, {{ $order->delivery_zone_name }}</p>
                @endif
            </div>
        </main>
    </body>
</html>
