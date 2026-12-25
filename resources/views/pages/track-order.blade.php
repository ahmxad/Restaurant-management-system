@use('App\Enums\OrderStatus')
@use('App\Enums\OrderType')
@inject('restaurant', 'App\Models\RestaurantSettings')

<x-layouts::public title="Order {{ $order->number() }}">
    <x-site.page-header title="Order {{ $order->number() }}">
        <p class="font-semibold text-saffron-300">{{ $order->status->label() }}</p>
    </x-site.page-header>

    <div class="ground-parchment pt-12 pb-20 lg:pt-16 lg:pb-32">
        <div class="shell grid gap-12 lg:grid-cols-2 lg:gap-16">
            <div>
                <h2 class="font-display text-display-sm">Progress</h2>
                <ol class="mt-5 grid gap-5 text-lg">
                    <x-site.step :label="OrderStatus::Placed->label()" :at="$order->created_at" :current="$order->status === OrderStatus::Placed" />
                    @foreach ($order->statusChanges as $change)
                        <x-site.step :label="$change->status->label()" :at="$change->created_at" :current="$loop->last" />
                    @endforeach
                    @for ($next = $order->status->forward($order->type); $next; $next = $next->forward($order->type))
                        <x-site.step :label="$next->label()" />
                    @endfor
                </ol>

                @unless ($order->status->isFinal())
                    <x-site.button :href="url()->current()" variant="coal" class="mt-8">Check again</x-site.button>
                @endunless

                <p class="mt-8 max-w-[44ch] text-lg">
                    @if ($restaurant->phone)
                        Questions? Call <a href="{{ $restaurant->phoneUri() }}" class="underline underline-offset-4">{{ $restaurant->phone }}</a> and give your order number.
                    @else
                        Questions? Ask the team and give your order number.
                    @endif
                </p>
            </div>

            <section aria-labelledby="summary" class="self-start rounded-lg bg-parchment-200 p-6">
                <h2 id="summary" class="font-display text-display-sm">{{ $order->type->label() }}</h2>
                <p class="mt-3 text-lg">{{ $order->scheduled_for ? $restaurant->formatDateTime($order->scheduled_for) : 'As soon as possible' }}</p>
                <p class="text-lg">{{ $order->delivery_zone_name ?? $order->dining_table_name }}</p>
                @if ($order->customer_phone)
                <p class="text-ash-on-parchment">Phone number ending in {{ $order->phoneEnding() }}</p>
                @endif
                <x-site.order-items :$order class="mt-5" />
            </section>
        </div>
    </div>
</x-layouts::public>
