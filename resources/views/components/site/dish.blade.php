@props(['item', 'layout' => 'row', 'frame' => 'aspect-[4/3]', 'heading' => 'h3'])

{{-- One menu item. "card" has a large photo for featured dishes, "row" is compact. --}}
@php($url = route('menu.item', [$item->category, $item]))

@if ($layout === 'card')
    <article {{ $attributes->class('group relative') }}>
        <div @class(['overflow-hidden rounded-lg', $frame])>
            <x-site.menu-photo :$item class="size-full transition duration-500 ease-settle group-hover:scale-[1.03]" />
        </div>
        <div class="mt-5 flex items-baseline justify-between gap-6">
            <{{ $heading }} class="font-display text-display-sm">
                <a href="{{ $url }}" class="after:absolute after:inset-0">{{ $item->name }}</a>
            </{{ $heading }}>
            <x-site.price :$item class="text-xl" />
        </div>
        <p class="mt-2 max-w-[52ch] text-lg leading-relaxed text-ash-on-parchment">{{ $item->description }}</p>
        <x-site.labels :$item class="mt-3" />
    </article>
@else
    <article {{ $attributes->class('group relative grid grid-cols-[6rem_1fr] items-start gap-x-5 sm:grid-cols-[9rem_1fr] sm:gap-x-7') }}>
        <div class="aspect-square overflow-hidden rounded-lg">
            <x-site.menu-photo :$item thumbnail class="size-full transition duration-500 ease-settle group-hover:scale-[1.03]" />
        </div>
        <div>
            <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                <{{ $heading }} class="font-display text-3xl leading-none">
                    <a href="{{ $url }}" class="after:absolute after:inset-0">{{ $item->name }}</a>
                </{{ $heading }}>
                <x-site.price :$item class="text-lg" />
            </div>
            <p class="mt-2 max-w-[56ch] text-lg leading-snug text-ash-on-parchment">{{ $item->description }}</p>
            <x-site.labels :$item class="mt-3" />
        </div>
    </article>
@endif
