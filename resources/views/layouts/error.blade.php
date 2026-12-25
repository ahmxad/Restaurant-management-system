@props(['code', 'title'])

{{-- Standalone on purpose: error pages must render when the database is down. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta name="robots" content="noindex">
        @include('partials.head', ['fullTitle' => $title.' | '.config('app.name'), 'appearance' => false])
    </head>
    <body class="ground-coal min-h-dvh text-lg antialiased">
        <main class="shell flex min-h-dvh flex-col justify-center py-16">
            <x-app-logo-icon class="size-14 text-saffron-400" />
            <p class="mt-10 text-xl font-semibold text-saffron-300">Error {{ $code }}</p>
            <h1 class="mt-3 max-w-[14ch] font-display text-display-lg">{{ $title }}</h1>
            <p class="mt-7 max-w-[48ch] text-xl leading-relaxed text-parchment-200">{{ $slot }}</p>
            <div class="mt-10 flex flex-col gap-4 sm:flex-row">
                <x-site.button :href="route('home')">Go to the home page</x-site.button>
                <x-site.button :href="route('menu')" variant="outline">See the menu</x-site.button>
            </div>
        </main>
    </body>
</html>
