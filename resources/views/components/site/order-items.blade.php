@props(['order'])

@inject('restaurant', 'App\Models\RestaurantSettings')

{{-- What was ordered, from the order's own copies of names and prices. --}}
<div {{ $attributes }}>
    <ul class="grid gap-3 border-b border-coal-950/20 pb-5">
        @foreach ($order->items as $item)
            <li class="flex justify-between gap-6">
                <div>
                    <p class="text-lg font-medium">{{ $item->quantity }} × {{ $item->name }}</p>
                    <p class="text-ash-on-parchment">{{ collect([$item->variant_name])->concat($item->addOns->pluck('name'))->join(', ') }}</p>
                </div>
                <p class="text-lg tabular-nums">{{ $restaurant->formatMoney($item->total) }}</p>
            </li>
        @endforeach
    </ul>
    <x-site.totals :subtotal="$order->subtotal" :fee="$order->type === App\Enums\OrderType::Delivery ? $order->delivery_fee : null" :discounts="$order->discounts" :total="$order->total" class="mt-5" />
</div>
