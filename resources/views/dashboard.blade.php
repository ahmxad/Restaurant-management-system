<x-layouts::app :title="__('Dashboard')">
    <x-admin.heading :title="__('Dashboard')" :description="__('Signed in as :name.', ['name' => auth()->user()->name]).(auth()->user()->role ? ' '.__('Role: :role.', ['role' => auth()->user()->role->label()]) : '')" />

    @if (auth()->user()->role)
        <livewire:work-clock />
    @endif

    @canany(['use-pos', 'work-kitchen', 'manage-orders', 'manage-floor', 'manage-deliveries', 'deliver-orders', 'manage-inventory', 'manage-content'])
        <div class="grid max-w-4xl gap-4 sm:grid-cols-2">
            @foreach ([
                ['use-pos', 'admin.pos', 'New order', 'Take an order at the counter or by phone.'],
                ['use-pos', 'admin.till', 'Till', 'Open it, count it, and record cash in or out.'],
                ['work-kitchen', 'admin.kitchen', 'Kitchen', 'What to cook now, on a screen for the kitchen.'],
                ['manage-orders', 'admin.orders', 'Orders', 'What guests ordered, and how far each order is.'],
                ['manage-deliveries', 'admin.dispatch', 'Deliveries', 'Give orders to riders and see what is on the road.'],
                ['deliver-orders', 'admin.my-deliveries', 'My deliveries', 'Addresses, phone numbers and money to collect.'],
                ['manage-inventory', 'admin.ingredients', 'Ingredients', 'What is in stock, and what is running low.'],
                ['manage-floor', 'admin.tables', 'Tables', 'Which tables are free, and the codes guests scan.'],
                ['manage-floor', 'admin.reservations', 'Reservations', 'Requests to answer and guests to expect.'],
                ['view-finance', 'admin.reports', 'Reports', 'Sales, stock, deliveries and money for any period.'],
                ['view-customers', 'admin.customers', 'Customers', 'Who ordered, how often, and their points.'],
                ['manage-staff', 'admin.staff', 'Staff', 'Who can sign in, and who is at work.'],
                ['manage-content', 'admin.dishes', 'Dishes', 'Prices, sizes, photos and what is sold out.'],
                ['manage-content', 'admin.categories', 'Categories', 'The sections of the menu and their order.'],
                ['manage-content', 'admin.extras', 'Extras', 'Choices guests can add to a dish.'],
                ['manage-content', 'admin.hours', 'Opening hours', 'When the restaurant is open each week.'],
            ] as [$ability, $route, $title, $description])
                @can($ability)
                    <flux:card class="relative">
                        <flux:heading size="lg" level="2">
                            <a href="{{ route($route) }}" wire:navigate class="after:absolute after:inset-0">{{ $title }}</a>
                        </flux:heading>
                        <flux:text class="mt-2 text-base">{{ $description }}</flux:text>
                    </flux:card>
                @endcan
            @endforeach
        </div>
    @else
        <flux:card class="max-w-xl">
            <flux:heading size="lg" level="2">{{ __('No tools for your account yet') }}</flux:heading>
            <flux:text class="mt-2 text-base">{{ __('The screens for your role are not built yet, or the owner has not given you a role.') }}</flux:text>
            <flux:button class="mt-6" :href="route('home')">{{ __('View website') }}</flux:button>
        </flux:card>
    @endcanany
</x-layouts::app>
