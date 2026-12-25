@inject('restaurant', 'App\Models\RestaurantSettings')

<x-layouts::public title="Contact" :description="'Address, phone number and opening hours for '.$restaurant->name.'.'">
    <div class="shell grid items-center gap-12 py-14 lg:grid-cols-12 lg:gap-8 lg:py-20">
        <div class="lg:col-span-6">
            <h1 class="enter-rise font-display text-display-lg">Come and eat</h1>
            <x-site.status class="mt-8 text-xl text-saffron-300" />
            <x-site.contact class="mt-6 text-xl lg:text-2xl" />
        </div>
        <x-site.map class="aspect-[4/3] lg:col-span-6" />
    </div>

    <div class="ground-parchment py-20 lg:py-32">
        <div class="shell grid gap-x-8 gap-y-16 lg:grid-cols-12">
            <section aria-labelledby="hours-title" class="lg:col-span-5">
                <h2 id="hours-title" class="font-display text-display-md">Opening hours</h2>
                <x-site.hours class="mt-8" />
            </section>
            <section aria-labelledby="services-title" class="lg:col-span-6 lg:col-start-7">
                <h2 id="services-title" class="font-display text-display-md">Ways to eat</h2>
                <x-site.services class="mt-8" />
            </section>
        </div>
    </div>
</x-layouts::public>
