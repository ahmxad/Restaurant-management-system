@props(['subtotal', 'fee' => null, 'discounts' => [], 'total' => null])

@inject('restaurant', 'App\Models\RestaurantSettings')

<dl {{ $attributes->class('grid gap-2 text-lg') }}>
    <div class="flex justify-between gap-6"><dt>Food and drink</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($subtotal) }}</dd></div>
    @if ($fee !== null)
        <div class="flex justify-between gap-6"><dt>Delivery</dt><dd class="tabular-nums">{{ $fee > 0 ? $restaurant->formatMoney($fee) : 'Free' }}</dd></div>
    @endif
    @foreach ($discounts as $discount)
        <div class="flex justify-between gap-6"><dt>{{ $discount->publicLabel() }}</dt><dd class="tabular-nums">{{ $restaurant->formatMoney(-$discount->amount) }}</dd></div>
    @endforeach
    @if ($total !== null)
        <div class="mt-2 flex justify-between gap-6 border-t-2 border-coal-950 pt-4 text-2xl font-semibold"><dt>Total</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($total) }}</dd></div>
    @endif
</dl>
