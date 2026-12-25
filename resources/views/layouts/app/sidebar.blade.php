<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
        @canany(['work-kitchen', 'manage-orders'])
            @vite('resources/js/echo.js')
        @endcanany
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav :aria-label="__('Main')">
                <flux:sidebar.group :heading="__('Restaurant')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    @can('use-pos')
                        <flux:sidebar.item icon="calculator" :href="route('admin.pos')" :current="request()->routeIs('admin.pos')" wire:navigate>
                            {{ __('New order') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('use-pos')
                        <flux:sidebar.item icon="banknotes" :href="route('admin.till')" :current="request()->routeIs('admin.till')" wire:navigate>
                            {{ __('Till') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('work-kitchen')
                        <flux:sidebar.item icon="fire" :href="route('admin.kitchen')" :current="request()->routeIs('admin.kitchen')" wire:navigate>
                            {{ __('Kitchen') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('manage-orders')
                        <flux:sidebar.item icon="clipboard-document-list" :href="route('admin.orders')" :current="request()->routeIs('admin.orders*')" wire:navigate>
                            {{ __('Orders') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('manage-deliveries')
                        <flux:sidebar.item icon="truck" :href="route('admin.dispatch')" :current="request()->routeIs('admin.dispatch')" wire:navigate>
                            {{ __('Deliveries') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('deliver-orders')
                        <flux:sidebar.item icon="truck" :href="route('admin.my-deliveries')" :current="request()->routeIs('admin.my-deliveries')" wire:navigate>
                            {{ __('My deliveries') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('manage-floor')
                        <flux:sidebar.item icon="squares-2x2" :href="route('admin.tables')" :current="request()->routeIs('admin.tables')" wire:navigate>
                            {{ __('Tables') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="calendar" :href="route('admin.reservations')" :current="request()->routeIs('admin.reservations')" wire:navigate>
                            {{ __('Reservations') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>

                @can('manage-inventory')
                    <flux:sidebar.group :heading="__('Stock')" class="mt-4 grid">
                        <flux:sidebar.item icon="archive-box" :href="route('admin.ingredients')" :current="request()->routeIs('admin.ingredients*')" wire:navigate>
                            {{ __('Ingredients') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="beaker" :href="route('admin.recipes')" :current="request()->routeIs('admin.recipes')" wire:navigate>
                            {{ __('Recipes') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="shopping-cart" :href="route('admin.purchases')" :current="request()->routeIs('admin.purchases*')" wire:navigate>
                            {{ __('Purchases') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="building-storefront" :href="route('admin.suppliers')" :current="request()->routeIs('admin.suppliers')" wire:navigate>
                            {{ __('Suppliers') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @canany(['view-customers', 'manage-coupons', 'manage-staff', 'view-finance'])
                    <flux:sidebar.group :heading="__('Business')" class="mt-4 grid">
                        @can('view-finance')
                            <flux:sidebar.item icon="chart-bar" :href="route('admin.reports')" :current="request()->routeIs('admin.reports')" wire:navigate>
                                {{ __('Reports') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="receipt-percent" :href="route('admin.expenses')" :current="request()->routeIs('admin.expenses')" wire:navigate>
                                {{ __('Expenses') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('view-customers')
                            <flux:sidebar.item icon="users" :href="route('admin.customers')" :current="request()->routeIs('admin.customers*')" wire:navigate>
                                {{ __('Customers') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('manage-coupons')
                            <flux:sidebar.item icon="ticket" :href="route('admin.coupons')" :current="request()->routeIs('admin.coupons')" wire:navigate>
                                {{ __('Coupons') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('manage-staff')
                            <flux:sidebar.item icon="identification" :href="route('admin.staff')" :current="request()->routeIs('admin.staff', 'admin.attendance')" wire:navigate>
                                {{ __('Staff') }}
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcanany

                @can('manage-content')
                    <flux:sidebar.group :heading="__('Menu')" class="mt-4 grid">
                        <flux:sidebar.item icon="book-open-text" :href="route('admin.dishes')" :current="request()->routeIs('admin.dishes*')" wire:navigate>
                            {{ __('Dishes') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="layout-grid" :href="route('admin.categories')" :current="request()->routeIs('admin.categories')" wire:navigate>
                            {{ __('Categories') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="plus-circle" :href="route('admin.extras')" :current="request()->routeIs('admin.extras')" wire:navigate>
                            {{ __('Extras') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>

                    <flux:sidebar.group :heading="__('Website details')" class="mt-4 grid">
                        <flux:sidebar.item icon="clock" :href="route('admin.hours')" :current="request()->routeIs('admin.hours')" wire:navigate>
                            {{ __('Opening hours') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="calendar-days" :href="route('admin.closures')" :current="request()->routeIs('admin.closures')" wire:navigate>
                            {{ __('Closures') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="question-mark-circle" :href="route('admin.questions')" :current="request()->routeIs('admin.questions')" wire:navigate>
                            {{ __('Questions') }}
                        </flux:sidebar.item>
                        @can('manage-deliveries')
                            <flux:sidebar.item icon="map-pin" :href="route('admin.zones')" :current="request()->routeIs('admin.zones')" wire:navigate>
                                {{ __('Delivery areas') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('manage-settings')
                            <flux:sidebar.item icon="cog-6-tooth" :href="route('admin.settings')" :current="request()->routeIs('admin.settings')" wire:navigate>
                                {{ __('Restaurant details') }}
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcan
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav :aria-label="__('Website')">
                <flux:sidebar.item icon="arrow-top-right-on-square" :href="route('home')">
                    {{ __('View website') }}
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
