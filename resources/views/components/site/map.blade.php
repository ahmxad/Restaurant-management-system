@inject('restaurant', 'App\Models\RestaurantSettings')

{{-- An illustration, because the address is fictional. Replace with a real map for a real restaurant. --}}
<figure {{ $attributes->class('ground-parchment relative isolate overflow-hidden rounded-lg') }}>
    <svg viewBox="0 0 800 500" preserveAspectRatio="xMidYMid slice" aria-hidden="true" class="absolute inset-0 -z-10 size-full">
        <rect width="800" height="500" fill="var(--color-parchment-200)" />
        <path d="M-20 420C160 380 260 470 420 430S700 350 820 390V520H-20Z" fill="var(--color-parchment-300)" />
        <g fill="none" stroke="var(--color-parchment-50)" stroke-linecap="round">
            <path stroke-width="26" d="M-20 130 820 250M250-20 190 520" />
            <path stroke-width="14" d="M560-20 500 520M-20 290 820 380M390-20 340 520M700-20 660 520" />
            <path stroke-width="7" d="M-20 40 820 150M90-20 50 520M-20 210 520 285M620 90 800 120" />
        </g>
        <g transform="translate(372 196)">
            <circle r="46" fill="var(--color-saffron-400)" />
            <circle r="12" fill="var(--color-coal-950)" />
            <path d="M-34 32 0 92 34 32Z" fill="var(--color-saffron-400)" />
        </g>
    </svg>
    <figcaption class="absolute inset-x-0 bottom-0 bg-parchment-100 px-5 py-4 text-base">
        <strong class="font-semibold">{{ $restaurant->fullAddress() ?: $restaurant->name }}</strong><br>
        Illustration only. This address is not a real place.
    </figcaption>
</figure>
