@props(['title' => null, 'description' => null])

@inject('restaurant', 'App\Models\RestaurantSettings')

@php
    $links = [
        'The grill' => route('home').'#grill',
        'The name' => route('home').'#name',
        'Find us' => route('home').'#visit',
    ];
    $fullTitle = implode(' | ', array_filter([$title, trim($restaurant->name.' '.$restaurant->tagline)]));
    $description ??= $restaurant->description;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['fullTitle' => $fullTitle, 'description' => $description, 'appearance' => false])
    </head>
    <body class="ground-coal min-h-dvh text-lg antialiased">
        <a href="#main" class="sr-only z-50 rounded-lg bg-saffron-400 px-5 py-3 font-semibold text-coal-950 focus:not-sr-only focus:fixed focus:start-4 focus:top-4">
            Skip to content
        </a>

        <x-site.header :$links />

        <main id="main">
            {{ $slot }}
        </main>

        <x-site.footer :$links />

        @fluxScripts
    </body>
</html>
