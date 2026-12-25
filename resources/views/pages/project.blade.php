@php
    $repository = 'https://github.com/ahmxad/Restaurant-management-system';
    $screens = [
        ['pos', 'At the counter', 'Staff tap dishes, choose a table, takeaway or delivery, and take the payment. Discounts, coupons and loyalty points are worked out on the server.', 'Point of sale with a grid of dishes beside the current order'],
        ['kitchen', 'In the kitchen', 'New orders appear on the board by themselves. The order that is due first comes first, and the kitchen never sees a guest\'s phone number.', 'Kitchen board with columns for new, cooking and ready orders'],
        ['tables', 'On the floor', 'A table is taken while it has an open order or seated guests. Each table has a printed code that opens the menu for that table.', 'Cards for each table, marked free or taken'],
        ['dispatch', 'Out for delivery', 'Each order goes to a rider, who has a phone screen with only their own deliveries and the cash to collect.', 'List of deliveries with a rider for each order'],
        ['ingredients', 'In the store room', 'Recipes take ingredients out of stock when cooking starts, and purchases bring them back. Every change is kept in a ledger.', 'Ingredients with stock, warning level and average cost'],
        ['reports', 'At the end of the day', 'Nine reports cover sales, dishes, payments, deliveries and stock for any period, and download as CSV files.', 'Sales by day with food, discounts, fees and refunds'],
    ];
@endphp

<x-layouts::public title="The project" description="What runs behind this restaurant website: ordering, point of sale, kitchen, tables, delivery, stock and reports.">
    <x-site.page-header title="One system behind the grill">
        <p>The restaurant is fictional. The software is real: guests order on the website, and the same system carries the order through the kitchen, the till and the reports.</p>
        <x-site.button :href="$repository" class="mt-9">See the code on GitHub</x-site.button>
    </x-site.page-header>

    <section class="ground-parchment py-20 lg:py-32" aria-labelledby="guests-title">
        <div class="shell grid items-center gap-x-8 gap-y-12 lg:grid-cols-12">
            <div class="lg:col-span-5">
                <h2 id="guests-title" class="font-display text-display-md">On the guest's phone</h2>
                <p class="mt-6 max-w-[46ch] text-xl leading-relaxed text-ash-on-parchment">Guests choose a dish with its sizes and extras, order for delivery, pickup or their table, and follow the order through a private link.</p>
                <p class="mt-4 max-w-[46ch] text-xl leading-relaxed text-ash-on-parchment">They can also book a table. Two parties can never get the same table at the same time.</p>
            </div>
            <div class="grid grid-cols-2 items-start gap-4 sm:gap-8 lg:col-span-6 lg:col-start-7">
                <img src="{{ asset('images/project/checkout-phone.webp') }}" width="780" height="1688" alt="Checkout on a phone, with the kind of order and the guest's details" loading="lazy" decoding="async" class="h-auto w-full rounded-lg border border-coal-950/15">
                <img src="{{ asset('images/project/tracking-phone.webp') }}" width="780" height="1688" alt="Order tracking on a phone, with the steps of the order" loading="lazy" decoding="async" class="mt-10 h-auto w-full rounded-lg border border-coal-950/15">
            </div>
        </div>
    </section>

    <section class="py-20 lg:py-32" aria-labelledby="staff-title">
        <div class="shell">
            <h2 id="staff-title" class="font-display text-display-md">Behind the counter</h2>
            <p class="mt-5 max-w-[52ch] text-xl leading-relaxed text-ash-on-coal">Seven staff roles each see only the screens they need. These are real screens with sample data.</p>
            <div class="mt-14 grid gap-x-8 gap-y-16 lg:grid-cols-2 lg:gap-y-20">
                @foreach ($screens as [$file, $title, $text, $alt])
                    <article>
                        <img src="{{ asset("images/project/{$file}.webp") }}" width="1920" height="1200" alt="{{ $alt }}" loading="lazy" decoding="async" class="h-auto w-full rounded-lg">
                        <h3 class="mt-6 font-display text-display-sm">{{ $title }}</h3>
                        <p class="mt-3 max-w-[52ch] text-lg leading-relaxed text-parchment-200">{{ $text }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section class="ground-parchment py-20 lg:py-32" aria-labelledby="build-title">
        <div class="shell grid gap-x-8 gap-y-10 lg:grid-cols-12">
            <h2 id="build-title" class="font-display text-display-md lg:col-span-5">How it is built</h2>
            <dl class="grid gap-8 lg:col-span-6 lg:col-start-7">
                @foreach ([
                    'Tools' => 'PHP 8.5, Laravel 13, Livewire 4, Tailwind CSS 4 and PostgreSQL 18, with Laravel Reverb for live updates.',
                    'Money' => 'Amounts are whole numbers in paisa. The server works out every price and total, and an order keeps its own copy of names and prices.',
                    'Two people at once' => 'Row locks and database constraints stop a table, a coupon or a payment from being used twice.',
                    'Tests' => 'About 500 automated tests run on PostgreSQL, together with static analysis, on every change.',
                ] as $name => $text)
                    <div>
                        <dt class="font-display text-display-sm">{{ $name }}</dt>
                        <dd class="mt-2 max-w-[52ch] text-xl leading-relaxed text-ash-on-parchment">{{ $text }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>
</x-layouts::public>
