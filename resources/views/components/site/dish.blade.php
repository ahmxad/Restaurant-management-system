@props(['name', 'photo', 'alt', 'sizes', 'frame' => 'aspect-[4/3]'])

<article {{ $attributes }}>
    <div @class(['overflow-hidden rounded-lg', $frame])>
        <x-site.photo :name="$photo" :$alt :$sizes class="size-full" />
    </div>
    <h3 class="mt-5 font-display text-display-sm">{{ $name }}</h3>
    <p class="mt-2 max-w-[46ch] text-lg leading-relaxed text-ash-on-parchment">{{ $slot }}</p>
</article>
