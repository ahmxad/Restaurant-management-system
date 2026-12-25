<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ $fullTitle ?? (filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel')) }}
</title>

@if (filled($description ?? null))
    <meta name="description" content="{{ $description }}">
@endif
<meta name="theme-color" content="#15100c">

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])

{{-- Public pages have one fixed look; staff screens follow the user's light or dark choice. --}}
@if ($appearance ?? true)
    @fluxAppearance
@endif
