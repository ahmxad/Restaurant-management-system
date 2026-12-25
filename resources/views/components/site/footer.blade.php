@props(['links'])

@inject('restaurant', 'App\Models\RestaurantSettings')

<footer class="ground-coal overflow-hidden border-t border-coal-800">
    <div class="shell grid gap-12 pt-16 lg:gap-8 md:grid-cols-12 md:pt-24">
        <p class="max-w-[24ch] font-display text-display-sm md:col-span-5">
            {{ $restaurant->description ?? $restaurant->tagline }}
        </p>

        <nav aria-label="Footer" class="md:col-span-3">
            <ul class="grid grid-cols-2 justify-items-start gap-x-8 gap-y-1 text-lg">
                @foreach ($links as $label => $url)
                    <li><a href="{{ $url }}" class="link-draw inline-block py-2">{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>

        <x-site.contact class="content-start text-lg md:col-span-4" />
    </div>

    <div class="shell mt-16 grid gap-3 pb-10 text-base text-ash-on-coal md:grid-cols-12 md:gap-12">
        <p class="max-w-[60ch] md:col-span-6">
            <strong class="font-semibold text-parchment-100">{{ $restaurant->name }} is a fictional restaurant.</strong>
            This website is a portfolio demonstration. Its address, contact details and content are sample data.
        </p>
        <p class="max-w-[60ch] md:col-span-6">
            Photographs from Pexels and Unsplash, by Mohamed Olwy, Bilal Moazzam, Imtiaz Ahmed, No name no last name, Prabal Pratap Singh, arijit dey, Kunal Lakhotia, Jessie Maxwell, Karan Mridha, gourav sarkar, Pure Punjabi, Francesco Paggiaro, I Own My Food Art, Alberta Studios, Denys Gromov, SimplyArt4794, Amir Shrestha and Nishess Shakya.
        </p>
    </div>
</footer>
