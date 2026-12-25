<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ $fullTitle ?? (filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel')) }}
</title>

@if (filled($description ?? null))
    <meta name="description" content="{{ $description }}">
@endif
@isset($social)
    <link rel="canonical" href="{{ $social['url'] }}">
    @foreach (array_filter($social) as $property => $content)
        <meta property="og:{{ $property }}" content="{{ $content }}">
    @endforeach
    <meta name="twitter:card" content="summary_large_image">
@endisset
<meta name="theme-color" content="#15100c">

<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])

{{-- Public pages have one fixed look; staff screens follow the user's light or dark choice. --}}
@if ($appearance ?? true)
    @fluxAppearance
@endif
