@props(['name', 'alt', 'sizes' => '100vw', 'eager' => false])

{{-- Local photo from public/images/site in two widths. Size and crop come from the caller's classes. --}}
<img
    src="{{ asset("images/site/{$name}-1400.webp") }}"
    srcset="{{ asset("images/site/{$name}-800.webp") }} 800w, {{ asset("images/site/{$name}-1400.webp") }} 1400w"
    sizes="{{ $sizes }}"
    alt="{{ $alt }}"
    @if ($eager) fetchpriority="high" @else loading="lazy" @endif
    decoding="async"
    {{ $attributes->class('block bg-coal-800 object-cover') }}
>
