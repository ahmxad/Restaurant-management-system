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
                <x-site.button href="#visit">Find the restaurant</x-site.button>
                <x-site.button href="#grill" variant="outline">See what we grill</x-site.button>
            </div>
        </div>
    </section>

    <section id="grill" class="ground-parchment scroll-mt-20 py-20 lg:py-32" aria-labelledby="grill-title">
        <div class="shell grid gap-x-8 gap-y-14 lg:grid-cols-12 lg:gap-y-20">
            <div class="lg:order-2 lg:col-span-6 lg:col-start-7 lg:self-end">
                <h2 id="grill-title" class="font-display text-display-md">Skewer, karahi and tandoor</h2>
                <p class="mt-6 max-w-[48ch] text-xl leading-relaxed text-ash-on-parchment">
                    Everything here meets direct heat. Kebabs hang over the coals, karahi goes hard on the flame, and bread bakes against the wall of the oven.
                </p>
            </div>

            <x-site.dish
                name="Seekh kebab"
                photo="seekh-kebab"
                alt="Rows of glazed seekh kebabs on steel skewers"
                sizes="(min-width: 1024px) 40vw, 100vw"
                frame="aspect-[4/5]"
                class="lg:order-1 lg:col-span-5 lg:row-span-2"
            >
                Minced meat worked with green chilli, coriander and roasted cumin, pressed by hand onto a flat skewer.
            </x-site.dish>

            <x-site.dish
                name="Boti"
                photo="boti-skewers"
                alt="Cubes of marinated meat on skewers above grey-white coals"
                sizes="(min-width: 1024px) 50vw, 100vw"
                frame="aspect-[3/2]"
                class="lg:order-3 lg:col-span-6 lg:col-start-7"
            >
                Cubes of meat marinated in yoghurt and spice until tender, then charred at the edges.
            </x-site.dish>

            <x-site.dish
                name="Chicken karahi"
                photo="karahi"
                alt="Chicken in a dark spiced sauce with fresh coriander, in a black iron pan"
                sizes="(min-width: 1024px) 58vw, 100vw"
                frame="aspect-[16/10]"
                class="lg:order-4 lg:col-span-7"
            >
                Tomato, ginger and green chilli cooked down fast in the iron pan that gives the dish its name.
            </x-site.dish>

            <x-site.dish
                name="Tandoor bread"
                photo="tandoor-bread"
                alt="Rounds of bread baking on the inside wall of a clay tandoor"
                sizes="(min-width: 1024px) 40vw, 100vw"
                frame="aspect-[4/3]"
                class="lg:order-5 lg:col-span-5 lg:self-end"
            >
                Dough slapped onto hot clay and pulled out blistered, minutes before it reaches the table.
            </x-site.dish>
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
            </div>
            <x-site.photo
                name="skewer-beside-embers"
                alt="A long skewer of meat cooking beside a bank of glowing embers"
                sizes="(min-width: 1024px) 34vw, 100vw"
                class="h-[60svh] w-full lg:col-span-4 lg:h-full"
            />
        </div>
    </section>

    <section id="visit" class="scroll-mt-20 py-20 lg:py-32" aria-labelledby="visit-title">
        <div class="shell grid items-end gap-12 lg:grid-cols-12 lg:gap-8">
            <div class="overflow-hidden rounded-lg lg:col-span-7">
                <x-site.photo
                    name="karachi-grill"
                    alt="Tikka, seekh kebab and boti lined up on steel skewers at a Karachi grill"
                    sizes="(min-width: 1024px) 58vw, 100vw"
                    class="aspect-[16/9] w-full object-bottom"
                />
            </div>
            <div class="lg:col-span-5 lg:ps-8">
                <h2 id="visit-title" class="font-display text-display-md">Find the grill{{ $restaurant->city ? ' in '.$restaurant->city : '' }}</h2>
                <x-site.contact class="mt-8 text-xl lg:text-2xl" />
            </div>
        </div>
    </section>
</x-layouts::public>
