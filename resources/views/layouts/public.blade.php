@props(['title' => null, 'description' => null, 'image' => null])

@inject('restaurant', 'App\Models\RestaurantSettings')

@php
    $links = [
        'Menu' => route('menu'),
        ...(config('app.static_site') ? ['The project' => route('project')] : ['Book a table' => route('reserve')]),
        'About' => route('about'),
        'Gallery' => route('gallery'),
        'Contact' => route('contact'),
    ];
    $footerLinks = [
        ...$links,
        'Questions' => route('faq'),
        'The project' => route('project'),
        'Privacy' => route('privacy'),
        'Terms' => route('terms'),
    ];
    $fullTitle = implode(' | ', array_filter([$title, trim($restaurant->name.' '.$restaurant->tagline)]));
    $social = [
        'site_name' => $restaurant->name,
        'type' => 'website',
        'title' => $title ?? $fullTitle,
        'description' => $description ??= $restaurant->description,
        'url' => url()->current(),
        'image' => $image ?? asset('images/site/kebabs-over-coals-1400.webp'),
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['fullTitle' => $fullTitle, 'description' => $description, 'social' => $social, 'appearance' => false])
    </head>
    <body class="ground-coal min-h-dvh text-lg antialiased">
        <a href="#main" class="sr-only z-50 rounded-lg bg-saffron-400 px-5 py-3 font-semibold text-coal-950 focus:not-sr-only focus:fixed focus:start-4 focus:top-4">
            Skip to content
        </a>

        @if (config('app.static_site'))
            <p class="bg-saffron-400 px-5 py-2 text-center text-base text-coal-950">
                This is a preview without a server, so ordering is switched off. <a href="{{ route('project') }}" class="font-semibold underline underline-offset-4">See the full project</a>
            </p>
        @endif

        <x-site.header :$links />

        <main id="main">
            {{ $slot }}
        </main>

        <x-site.footer :links="$footerLinks" />

        @fluxScripts
    </body>
</html>
