<x-layouts::public title="Gallery" description="Photographs of the coals, the tandoor and dishes from the menu.">
    <x-site.page-header title="Smoke, iron and clay">
        <p>The fire first, then what comes off it. Choose a dish to see its sizes and prices.</p>
    </x-site.page-header>

    <div class="shell columns-1 gap-4 pb-20 sm:columns-2 lg:columns-3 lg:gap-5 lg:pb-32">
        @foreach ([
            'kebabs-over-coals' => 'Three long kebabs on flat skewers, smoking over a bed of red coals',
            'tandoor-bread' => 'Rounds of bread baking on the inside wall of a clay tandoor',
            'skewer-beside-embers' => 'A long skewer of meat cooking beside a bank of glowing embers',
        ] as $name => $alt)
            <x-site.photo :$name :$alt sizes="(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw" class="mb-4 w-full break-inside-avoid rounded-lg lg:mb-5" />
        @endforeach
        @foreach ($items as $item)
            <a href="{{ route('menu.item', [$item->category, $item]) }}" class="group relative mb-4 block break-inside-avoid overflow-hidden rounded-lg lg:mb-5">
                <x-site.menu-photo :$item class="w-full transition duration-500 ease-settle group-hover:scale-[1.03]" />
                <span class="absolute start-0 bottom-0 bg-coal-950 px-4 py-2 font-display text-2xl leading-none">{{ $item->name }}</span>
            </a>
        @endforeach
    </div>
</x-layouts::public>
