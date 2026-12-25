@inject('restaurant', 'App\Models\RestaurantSettings')

<x-layouts::public title="About" :description="'The idea behind '.$restaurant->name.': charcoal, iron and clay.'">
    <x-site.page-header title="A restaurant built around the fire">
        <p>{{ $restaurant->name }} cooks the way a roadside grill does, with live coals, an iron pan and a clay oven, and brings it to a proper table.</p>
    </x-site.page-header>

    <x-site.photo name="boti-skewers" alt="Cubes of marinated meat on skewers above grey-white coals" eager class="aspect-[4/3] max-h-[80svh] w-full sm:aspect-[21/9]" />

    <section class="ground-parchment py-20 lg:py-32">
        <div class="shell grid gap-x-8 gap-y-16 lg:grid-cols-12">
            <h2 class="font-display text-display-md lg:col-span-5">Why the embers matter</h2>
            <div class="grid max-w-[60ch] gap-6 text-xl leading-relaxed lg:col-span-6 lg:col-start-7">
                <p>Flames burn the outside of meat before the inside is ready. Embers hold a steady heat, so fat drips, smoke rises and the kebab cooks through while the edges char.</p>
                <p>That is why the grill is lit well before the doors open, and why nothing goes on a skewer until the fire has settled.</p>
                <p>The rest of the kitchen follows the same rule. A karahi stays on high heat from the first tomato to the last chilli. Naan goes from dough to plate in a few minutes.</p>
            </div>
        </div>
    </section>

    <section class="ground-saffron py-20 lg:py-28">
        <div class="shell grid gap-x-8 gap-y-10 lg:grid-cols-12">
            <h2 class="font-display text-display-md lg:col-span-5">An honest note</h2>
            <div class="max-w-[56ch] text-xl leading-relaxed font-medium lg:col-span-6 lg:col-start-7">
                <p>{{ $restaurant->name }} is a fictional restaurant, made to demonstrate a restaurant management and ordering system. The dishes are real Pakistani food. The address, prices and contact details are sample data, and the photographs are licensed stock.</p>
                <x-site.button :href="route('menu')" variant="coal" class="mt-8">See the menu</x-site.button>
            </div>
        </div>
    </section>
</x-layouts::public>
