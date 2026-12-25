@props(['item', 'alt' => '', 'eager' => false, 'thumbnail' => false])

{{-- A menu photo, or the brand mark when the dish or category has none. The alt text is empty where the name stands beside it. --}}
@if ($item->imageUrl())
    <img
        src="{{ $thumbnail ? $item->thumbnailUrl() : $item->imageUrl() }}"
        alt="{{ $alt }}"
        @if ($eager) fetchpriority="high" @else loading="lazy" @endif
        decoding="async"
        {{ $attributes->class('block bg-coal-800 object-cover') }}
    >
@else
    <div aria-hidden="true" {{ $attributes->class('grid place-items-center bg-coal-900 text-saffron-400') }}>
        <x-app-logo-icon class="w-2/5 max-w-28" />
    </div>
@endif
