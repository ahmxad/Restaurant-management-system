@props(['links'])

@inject('cart', 'App\Services\Cart')

<header class="ground-coal sticky top-0 z-40 border-b border-coal-800" x-data>
    <div class="shell flex h-20 items-center justify-between gap-6">
        <x-site.logo />

        <nav aria-label="Main" class="hidden items-center gap-9 md:flex">
            @foreach ($links as $label => $url)
                <a
                    href="{{ $url }}"
                    @if (str_starts_with(url()->current(), $url)) aria-current="page" @endif
                    class="link-draw py-2 text-lg font-medium aria-[current]:text-saffron-400"
                >{{ $label }}</a>
            @endforeach
        </nav>

        @unless (config('app.static_site'))
            <a
                href="{{ route('cart') }}"
                x-data="{ count: {{ $cart->count() }} }"
                x-on:cart-updated.window="count = $event.detail.count"
                x-bind:aria-label="'Your order, ' + count + (count === 1 ? ' dish' : ' dishes')"
                aria-label="Your order"
                class="relative ms-auto inline-flex size-12 items-center justify-center rounded-lg hover:bg-coal-800 md:ms-0"
            >
                <flux:icon.shopping-bag class="size-7" />
                <span x-cloak x-show="count > 0" x-text="count" aria-hidden="true" class="absolute end-0 top-0 min-w-6 rounded-full bg-saffron-400 px-1.5 text-center text-sm leading-6 font-bold text-coal-950 tabular-nums"></span>
            </a>
        @endunless

        <button
            type="button"
            class="-me-3 inline-flex size-12 items-center justify-center rounded-lg hover:bg-coal-800 md:hidden"
            aria-haspopup="dialog"
            aria-controls="site-menu"
            aria-label="Open menu"
            x-on:click="document.getElementById('site-menu').showModal()"
        >
            <flux:icon.bars-2 class="size-7" />
        </button>
    </div>
</header>

{{-- A native dialog gives the phone menu focus trapping and Escape for free. --}}
<dialog
    id="site-menu"
    aria-label="Menu"
    class="site-menu ground-coal m-0 h-dvh max-h-none w-full max-w-none"
    x-data
>
    <div class="shell flex min-h-full flex-col pb-10">
        <div class="flex h-20 shrink-0 items-center justify-between">
            <x-site.logo x-on:click="$root.close()" />
            <button
                type="button"
                class="-me-3 inline-flex size-12 items-center justify-center rounded-lg hover:bg-coal-800"
                aria-label="Close menu"
                x-on:click="$root.close()"
            >
                <flux:icon.x-mark class="size-7" />
            </button>
        </div>

        <nav aria-label="Phone menu" class="mt-6 grid gap-1">
            @foreach ($links as $label => $url)
                <a
                    href="{{ $url }}"
                    @if (str_starts_with(url()->current(), $url)) aria-current="page" @endif
                    class="py-3 font-display text-5xl leading-none hover:text-saffron-400 aria-[current]:text-saffron-400"
                    x-on:click="$root.close()"
                >{{ $label }}</a>
            @endforeach
        </nav>

        <x-site.skewer class="mt-10 text-saffron-400" />
        <x-site.contact class="mt-10 text-xl" />
    </div>
</dialog>
