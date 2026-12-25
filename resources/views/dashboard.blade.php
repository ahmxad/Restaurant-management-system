<x-layouts::app :title="__('Dashboard')">
    <flux:heading size="xl" level="1">{{ __('Dashboard') }}</flux:heading>
    <flux:text class="mt-2 text-base">{{ __('Signed in as :name.', ['name' => auth()->user()->name]) }}</flux:text>

    <flux:card class="mt-8 max-w-xl">
        <flux:heading size="lg">{{ __('No restaurant tools yet') }}</flux:heading>
        <flux:text class="mt-2 text-base">{{ __('Menu management is the first tool planned for this area.') }}</flux:text>
        <flux:button class="mt-6" :href="route('home')">{{ __('View website') }}</flux:button>
    </flux:card>
</x-layouts::app>
