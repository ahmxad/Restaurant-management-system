@inject('restaurant', 'App\Models\RestaurantSettings')

<a href="{{ route('home') }}" {{ $attributes->class('inline-flex min-h-11 items-center gap-3') }}>
    @if ($restaurant->logoUrl())
        <img src="{{ $restaurant->logoUrl() }}" alt="" class="h-10 max-w-24 shrink-0 object-contain">
    @else
        <x-app-logo-icon class="size-10 shrink-0 text-accent" />
    @endif
    <span class="grid">
        <span class="font-display text-3xl leading-none">{{ $restaurant->name }}</span>
        @if ($restaurant->tagline)
            <span class="text-sm leading-tight opacity-80">{{ $restaurant->tagline }}</span>
        @endif
    </span>
</a>
