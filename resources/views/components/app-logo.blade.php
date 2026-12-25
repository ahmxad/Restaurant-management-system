@props([
    'sidebar' => false,
])

@inject('restaurant', 'App\Models\RestaurantSettings')

@if($sidebar)
    <flux:sidebar.brand :name="$restaurant->name" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-accent text-accent-foreground">
            @if ($restaurant->logoUrl())
                <img src="{{ $restaurant->logoUrl() }}" alt="" class="size-full object-contain">
            @else
                <x-app-logo-icon class="size-6" />
            @endif
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="$restaurant->name" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-accent text-accent-foreground">
            @if ($restaurant->logoUrl())
                <img src="{{ $restaurant->logoUrl() }}" alt="" class="size-full object-contain">
            @else
                <x-app-logo-icon class="size-6" />
            @endif
        </x-slot>
    </flux:brand>
@endif
