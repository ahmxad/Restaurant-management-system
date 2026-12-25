<x-layouts::app :title="__('Dashboard')">
    <x-admin.heading :title="__('Dashboard')" :description="__('Signed in as :name.', ['name' => auth()->user()->name]).(auth()->user()->role ? ' '.__('Role: :role.', ['role' => auth()->user()->role->label()]) : '')" />

    @can('manage-content')
        <div class="grid max-w-4xl gap-4 sm:grid-cols-2">
            @foreach ([
                ['admin.orders', 'Orders', 'What guests ordered, and how far each order is.'],
                ['admin.dishes', 'Dishes', 'Prices, sizes, photos and what is sold out.'],
                ['admin.categories', 'Categories', 'The sections of the menu and their order.'],
                ['admin.extras', 'Extras', 'Choices guests can add to a dish.'],
                ['admin.hours', 'Opening hours', 'When the restaurant is open each week.'],
            ] as [$route, $title, $description])
                <flux:card class="relative">
                    <flux:heading size="lg" level="2">
                        <a href="{{ route($route) }}" wire:navigate class="after:absolute after:inset-0">{{ $title }}</a>
                    </flux:heading>
                    <flux:text class="mt-2 text-base">{{ $description }}</flux:text>
                </flux:card>
            @endforeach
        </div>
    @else
        <flux:card class="max-w-xl">
            <flux:heading size="lg" level="2">{{ __('No tools for your account yet') }}</flux:heading>
            <flux:text class="mt-2 text-base">{{ __('The screens for your role are not built yet, or the owner has not given you a role.') }}</flux:text>
            <flux:button class="mt-6" :href="route('home')">{{ __('View website') }}</flux:button>
        </flux:card>
    @endcan
</x-layouts::app>
