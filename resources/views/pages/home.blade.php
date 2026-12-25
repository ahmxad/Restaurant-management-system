@inject('restaurant', 'App\Models\RestaurantSettings')

<x-layouts::public>
    <section class="relative isolate overflow-hidden lg:min-h-[calc(100svh-5rem)]" aria-labelledby="hero-title">
        <div class="enter-reveal relative h-[46svh] lg:absolute lg:inset-y-0 lg:end-0 lg:-z-10 lg:h-auto lg:w-[54%]">
            <x-site.photo
                name="kebabs-over-coals"
                alt="Three long kebabs on flat skewers, smoking over a bed of red coals"
                sizes="(min-width: 1024px) 54vw, 100vw"
                eager
                class="size-full object-[50%_40%]"
            />
            {{-- Keeps the headline readable where it crosses the photo. --}}
            <div class="absolute -inset-px bg-linear-to-t from-coal-950 to-transparent to-45% lg:bg-linear-to-r lg:to-60%"></div>
        </div>

        <div class="shell flex flex-col justify-center pb-16 lg:min-h-[calc(100svh-5rem)] lg:py-16">
            <h1 id="hero-title" class="enter-rise relative -mt-14 font-display text-display-lg lg:mt-0">
                Pakistani<br>barbecue over<br>live coals
            </h1>
            <p class="enter-rise mt-8 max-w-[34ch] text-xl leading-relaxed text-parchment-200 [animation-delay:120ms] lg:text-2xl lg:leading-normal">
                Seekh kebab, boti and karahi, with bread straight from the tandoor{{ $restaurant->city ? ', in '.$restaurant->city : '' }}.
            </p>
            <div class="enter-rise mt-10 flex flex-col gap-4 [animation-delay:200ms] sm:flex-row">
                <x-site.button :href="route('menu')">See the menu</x-site.button>
                <x-site.button href="#visit" variant="outline">Find the restaurant</x-site.button>
            </div>
            <x-site.status class="enter-rise mt-8 text-saffron-300 [animation-delay:280ms]" />
        </div>
    </section>

    @if ($dishes->isNotEmpty())
        @php($layouts = [
            ['lg:col-span-5 lg:row-span-2', 'aspect-[4/5] sm:max-lg:aspect-[4/3]'],
            ['lg:col-span-6 lg:col-start-7', 'aspect-[4/3] lg:aspect-[3/2]'],
            ['lg:col-span-6 lg:col-start-7', 'aspect-[4/3] lg:aspect-[3/2]'],
            ['lg:col-span-12', 'aspect-[4/3] lg:aspect-[21/9]'],
        ])
        <section id="dishes" class="ground-parchment py-20 lg:py-32" aria-labelledby="dishes-title">
            <div class="shell">
                <h2 id="dishes-title" class="font-display text-display-md">Start with these</h2>
                <div class="mt-10 grid gap-x-8 gap-y-14 sm:grid-cols-2 lg:mt-14 lg:grid-cols-12 lg:gap-y-16">
                    @foreach ($dishes as $item)
                        <x-site.dish :$item layout="card" :class="$layouts[$loop->index][0]" :frame="$layouts[$loop->index][1]" />
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($categories->isNotEmpty())
        <section class="py-20 lg:py-32" aria-labelledby="categories-title">
            <div class="shell">
                <h2 id="categories-title" class="text-2xl font-semibold">Popular parts of the menu</h2>
                <ul class="mt-6 border-t border-parchment-100/25">
                    @foreach ($categories as $category)
                        <li class="group relative grid grid-cols-[1fr_6rem] items-center gap-x-6 border-b border-parchment-100/25 py-5 transition duration-200 hover:text-saffron-400 lg:grid-cols-[7fr_4fr_12rem] lg:py-6">
                            <h3 class="font-display text-display-md"><a href="{{ route('menu.category', $category) }}" class="after:absolute after:inset-0">{{ $category->name }}</a></h3>
                            <p class="order-3 col-span-2 mt-2 text-lg text-ash-on-coal lg:order-none lg:col-span-1 lg:mt-0">{{ $category->description }}</p>
                            <div class="aspect-[4/3] overflow-hidden rounded-lg">
                                <x-site.menu-photo :item="$category" class="size-full transition duration-500 ease-settle group-hover:scale-[1.05]" />
                            </div>
                        </li>
                    @endforeach
                </ul>
                <x-site.button :href="route('menu')" variant="outline" class="mt-10">See the full menu</x-site.button>
            </div>
        </section>
    @endif

    <section class="ground-parchment" aria-labelledby="cooking-title">
        <div class="grid lg:grid-cols-12">
            <x-site.photo
                name="tandoor-bread"
                alt="Rounds of bread baking on the inside wall of a clay tandoor"
                sizes="(min-width: 1024px) 50vw, 100vw"
                class="h-[56svh] w-full lg:col-span-6 lg:h-full"
            />
            <div class="px-5 py-16 sm:px-10 lg:col-span-6 lg:px-16 lg:py-32">
                <h2 id="cooking-title" class="font-display text-display-md">Everything meets direct heat</h2>
                <dl class="mt-10 grid gap-8">
                    @foreach ([
                        'Skewer' => 'Minced and cubed meat goes straight over the coals, turned by hand until the edges char.',
                        'Karahi' => 'Tomato, ginger and green chilli reduce hard in the iron pan that gives the dish its name.',
                        'Tandoor' => 'Dough is slapped onto hot clay and pulled out blistered, minutes before it reaches the table.',
                    ] as $method => $text)
                        <div>
                            <dt class="font-display text-display-sm">{{ $method }}</dt>
                            <dd class="mt-2 max-w-[46ch] text-xl leading-relaxed text-ash-on-parchment">{{ $text }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </div>
    </section>

    <section id="name" class="ground-saffron scroll-mt-20 overflow-hidden" aria-labelledby="name-title">
        <div class="grid lg:min-h-[calc(100svh-5rem)] lg:grid-cols-12">
            <div class="shell flex flex-col justify-center py-20 lg:col-span-8 lg:max-w-none lg:pe-16">
                <h2 id="name-title" class="font-display text-display-lg leading-none">Angaar means embers</h2>
                <x-site.skewer class="mt-10 max-w-3xl" />
                <p class="mt-10 max-w-[44ch] text-xl leading-relaxed font-medium lg:text-2xl lg:leading-relaxed">
                    It is the Urdu word for what is left when the flames drop: red, steady and hotter than the fire looked. That is the moment to start cooking.
                </p>
                <div class="mt-10"><x-site.button :href="route('about')" variant="coal">Read our story</x-site.button></div>
            </div>
            <x-site.photo
                name="skewer-beside-embers"
                alt="A long skewer of meat cooking beside a bank of glowing embers"
                sizes="(min-width: 1024px) 34vw, 100vw"
                class="h-[60svh] w-full lg:col-span-4 lg:h-full"
            />
        </div>
    </section>

    <section class="py-20 lg:py-32" aria-labelledby="gallery-title">
        <div class="shell">
            <div class="flex flex-wrap items-end justify-between gap-6">
                <h2 id="gallery-title" class="font-display text-display-md">From the grill</h2>
                <a href="{{ route('gallery') }}" class="link-draw py-2 text-xl font-medium">Open the gallery</a>
            </div>
            <div class="mt-10 grid grid-cols-2 gap-3 lg:grid-cols-12 lg:gap-5">
                <x-site.photo name="karachi-grill" alt="Tikka, seekh kebab and boti lined up on steel skewers at a Karachi grill" sizes="(min-width: 1024px) 58vw, 100vw" class="col-span-2 aspect-[16/9] w-full rounded-lg object-bottom lg:col-span-7 lg:aspect-auto lg:h-[30rem]" />
                <x-site.photo name="boti-skewers" alt="Cubes of marinated meat on skewers above grey-white coals" sizes="(min-width: 1024px) 25vw, 50vw" class="aspect-square w-full rounded-lg lg:col-span-3 lg:aspect-auto lg:h-[30rem]" />
                <x-site.photo name="seekh-kebab" alt="Rows of glazed seekh kebabs on steel skewers" sizes="(min-width: 1024px) 17vw, 50vw" class="aspect-square w-full rounded-lg lg:col-span-2 lg:aspect-auto lg:h-[30rem]" />
            </div>
        </div>
    </section>

    <section class="ground-parchment py-20 lg:py-32" aria-labelledby="hours-title">
        <div class="shell grid gap-x-8 gap-y-16 lg:grid-cols-12">
            <div class="lg:col-span-5">
                <h2 id="hours-title" class="font-display text-display-md">Opening hours</h2>
                <x-site.hours class="mt-8" />
            </div>
            <div class="lg:col-span-6 lg:col-start-7">
                <h2 class="font-display text-display-md">Ways to eat</h2>
                <x-site.services class="mt-8" />
            </div>
        </div>
    </section>

    <section id="visit" class="scroll-mt-20 py-20 lg:py-32" aria-labelledby="visit-title">
        <div class="shell grid items-center gap-12 lg:grid-cols-12 lg:gap-8">
            <div class="lg:col-span-5">
                <h2 id="visit-title" class="font-display text-display-md">Find the grill{{ $restaurant->city ? ' in '.$restaurant->city : '' }}</h2>
                <x-site.contact class="mt-8 text-xl lg:text-2xl" />
            </div>
            <x-site.map class="aspect-[4/3] lg:col-span-7 lg:aspect-[16/10]" />
        </div>
    </section>

    @if ($faqs->isNotEmpty())
        <section class="ground-parchment py-20 lg:py-32" aria-labelledby="faq-title">
            <div class="shell grid gap-x-8 gap-y-10 lg:grid-cols-12">
                <div class="lg:col-span-4">
                    <h2 id="faq-title" class="font-display text-display-md">Good questions</h2>
                    <a href="{{ route('faq') }}" class="link-draw mt-6 inline-block py-2 text-xl font-medium">Read all questions</a>
                </div>
                <x-site.faqs :$faqs class="lg:col-span-8" />
            </div>
        </section>
    @endif
</x-layouts::public>
