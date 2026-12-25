@use('App\Enums\OrderType')
@inject('restaurant', 'App\Models\RestaurantSettings')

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
                    <dd>{{ $order->scheduled_for ? $restaurant->formatDateTime($order->scheduled_for) : 'As soon as possible' }}</dd>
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
                    <dt class="font-semibold">Follow your order</dt>
                    <dd>
                        <a href="{{ route('order.track', $token) }}" class="underline underline-offset-4">Open the tracking page</a> and save its address. Anyone who has it can see how the order is going.
                    </dd>
                </div>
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
                <x-site.order-items :$order class="mt-5" />
            </section>
        </div>
    </div>
</x-layouts::public>
