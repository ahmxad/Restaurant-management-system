@use('App\Enums\OrderType')
@inject('restaurant', 'App\Models\RestaurantSettings')

@php($time = $order->scheduled_for?->timezone($restaurant->timezone))

<x-layouts::public title="Order received">
    <x-site.page-header title="Order received">
        <p>Thank you, {{ $order->customer_name }}. Your order number is <strong class="font-semibold text-saffron-300">{{ $order->number() }}</strong>.</p>
    </x-site.page-header>

    <div class="ground-parchment pt-12 pb-20 lg:pt-16 lg:pb-32">
        <div class="shell grid gap-12 lg:grid-cols-2 lg:gap-16">
            <dl class="grid content-start gap-6 text-lg">
                <div>
                    <dt class="font-semibold">{{ $order->type->label() }}</dt>
                    <dd>
                        {{ match ($order->type) {
                            OrderType::Delivery => $order->delivery_address.', '.$order->delivery_zone_name,
                            OrderType::Pickup => $restaurant->fullAddress() ?: 'Collect it at the restaurant.',
                            OrderType::DineIn => $order->dining_table_name,
                        } }}
                    </dd>
                </div>
                <div>
                    <dt class="font-semibold">When</dt>
                    <dd>{{ $time ? $time->format('l j F').', '.App\Services\OpeningSchedule::formatTime($time) : 'As soon as possible' }}</dd>
                </div>
                <div>
                    <dt class="font-semibold">Payment</dt>
                    <dd>{{ $order->payment_method->label() }}</dd>
                </div>
                @if ($order->note)
                    <div>
                        <dt class="font-semibold">Your note</dt>
                        <dd>{{ $order->note }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="font-semibold">Need to change something?</dt>
                    <dd>
                        @if ($restaurant->phone)
                            Call <a href="{{ $restaurant->phoneUri() }}" class="underline underline-offset-4">{{ $restaurant->phone }}</a> and give your order number.
                        @else
                            Ask the team and give your order number.
                        @endif
                    </dd>
                </div>
            </dl>

            <section aria-labelledby="summary" class="self-start rounded-lg bg-parchment-200 p-6">
                <h2 id="summary" class="font-display text-display-sm">What you ordered</h2>
                <ul class="mt-5 grid gap-3 border-b border-coal-950/20 pb-5">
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
                <x-site.totals :subtotal="$order->subtotal" :fee="$order->type === OrderType::Delivery ? $order->delivery_fee : null" :total="$order->total" class="mt-5" />
            </section>
        </div>
    </div>
</x-layouts::public>
