@inject('restaurant', 'App\Models\RestaurantSettings')
@inject('schedule', 'App\Services\OpeningSchedule')

@php($availability = $item->availabilityAt($schedule->now()))

<x-layouts::public :title="$item->name" :description="$item->description" :image="$item->imageUrl()">
    <article class="ground-parchment">
        <div class="grid lg:grid-cols-2">
            <x-site.menu-photo :$item :alt="$item->name" eager class="h-[46svh] w-full lg:sticky lg:top-20 lg:h-[calc(100svh-5rem)]" />

            <div class="px-5 py-12 sm:px-10 lg:px-16 lg:py-16">
                <nav aria-label="Breadcrumb">
                    <ol class="flex flex-wrap items-center gap-2 text-base">
                        <li><a href="{{ route('menu') }}" class="link-draw inline-block py-2">Menu</a></li>
                        <li aria-hidden="true">/</li>
                        <li><a href="{{ route('menu.category', $item->category) }}" class="link-draw inline-block py-2">{{ $item->category->name }}</a></li>
                    </ol>
                </nav>

                <h1 class="mt-3 font-display text-display-md">{{ $item->name }}</h1>
                <p class="mt-5 max-w-[48ch] text-xl leading-relaxed">{{ $item->description }}</p>
                <x-site.labels :$item class="mt-5 text-lg" />

                <section aria-labelledby="sizes" class="mt-10">
                    <h2 id="sizes" class="font-display text-display-sm">Sizes and prices</h2>
                    <dl class="mt-3 text-xl">
                        @foreach ($item->variants as $variant)
                            <div class="flex items-baseline justify-between gap-6 border-b border-coal-950/20 py-3">
                                <dt>
                                    {{ $variant->name }}
                                    @unless ($variant->is_available)<span class="ms-2 text-base font-semibold text-chilli-700">Sold out</span>@endunless
                                </dt>
                                <dd class="font-semibold whitespace-nowrap tabular-nums">{{ $restaurant->formatMoney($variant->price) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                <section aria-label="Ordering" class="mt-8 rounded-lg bg-parchment-200 p-6">
                    @if ($availability === App\Enums\ItemAvailability::Available)
                        <p class="text-lg">Online ordering is not open yet.</p>
                        <x-site.status class="mt-2 text-lg" />
                        @if ($restaurant->phone)
                            <x-site.button :href="$restaurant->phoneUri()" variant="coal" class="mt-4">Call to order</x-site.button>
                        @endif
                    @else
                        <p class="text-lg font-semibold">{{ $availability->label() }}</p>
                        <p class="mt-1 text-lg">
                            {{ $availability === App\Enums\ItemAvailability::SoldOut ? 'This dish cannot be ordered until it is back.' : 'This dish can be ordered during its serving times only.' }}
                        </p>
                    @endif
                </section>

                @foreach ($item->addOnGroups as $group)
                    <section aria-labelledby="group-{{ $group->id }}" class="mt-10">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-6">
                            <h2 id="group-{{ $group->id }}" class="font-display text-display-sm">{{ $group->name }}</h2>
                            <p class="text-ash-on-parchment">{{ $group->rule() }}</p>
                        </div>
                        <ul class="mt-3 text-lg">
                            @foreach ($group->addOns as $addOn)
                                <li class="flex items-baseline justify-between gap-6 border-b border-coal-950/20 py-2.5">
                                    <span>
                                        {{ $addOn->name }}
                                        @unless ($addOn->is_available)<span class="ms-2 text-base font-semibold text-chilli-700">Sold out</span>@endunless
                                    </span>
                                    <span class="whitespace-nowrap tabular-nums">{{ $addOn->price > 0 ? '+ '.$restaurant->formatMoney($addOn->price) : 'No extra charge' }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach

                <section aria-labelledby="facts" class="mt-10">
                    <h2 id="facts" class="font-display text-display-sm">Good to know</h2>
                    <dl class="mt-4 grid gap-4 text-lg">
                        <div>
                            <dt class="font-semibold">Allergens</dt>
                            <dd>
                                {{ $item->allergens->isEmpty() ? 'None recorded.' : 'Contains '.Str::lower($item->allergens->map->label()->join(', ', ' and ')).'.' }}
                                Tell the team about an allergy before you order.
                            </dd>
                        </div>
                        @if ($item->preparation_minutes)
                            <div>
                                <dt class="font-semibold">Cooking time</dt>
                                <dd>About {{ $item->preparation_minutes }} minutes</dd>
                            </div>
                        @endif
                        @if ($item->schedules->isNotEmpty())
                            <div>
                                <dt class="font-semibold">Served</dt>
                                @foreach ($item->servingTimes() as $hours => $days)
                                    <dd>{{ $days }}, {{ $hours }}</dd>
                                @endforeach
                            </div>
                        @endif
                    </dl>
                </section>
            </div>
        </div>
    </article>

    @if ($related->isNotEmpty())
        <section aria-labelledby="related" class="ground-parchment border-t border-coal-950/15 py-16 lg:py-24">
            <div class="shell">
                <h2 id="related" class="font-display text-display-md">More from {{ $item->category->name }}</h2>
                <div class="mt-8 grid gap-x-12 lg:grid-cols-2">
                    @foreach ($related as $other)
                        <x-site.dish :item="$other" class="border-t border-coal-950/15 py-6" />
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</x-layouts::public>
