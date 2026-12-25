@props(['title'])

<header class="shell py-14 lg:py-20">
    <h1 class="enter-rise max-w-[14ch] font-display text-display-lg">{{ $title }}</h1>
    @if ($slot->isNotEmpty())
        <div class="enter-rise mt-7 max-w-[52ch] text-xl leading-relaxed text-parchment-200 [animation-delay:120ms]">{{ $slot }}</div>
    @endif
</header>
