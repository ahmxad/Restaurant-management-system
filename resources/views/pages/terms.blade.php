@inject('restaurant', 'App\Models\RestaurantSettings')

<x-layouts::public title="Terms" description="The terms for using this demonstration website.">
    <x-site.page-header title="Terms" />

    <x-site.prose>
        <h2>A demonstration, not a business</h2>
        <p>{{ $restaurant->name }} does not exist. Nothing on this website is an offer to sell food, and no order, booking or payment made here will be fulfilled.</p>

        <h2>Menu and prices</h2>
        <p>Dishes, prices, opening hours, allergens and contact details are sample data. Do not rely on them for a health decision.</p>

        <h2>Photographs</h2>
        <p>Photographs are licensed from Pexels and Unsplash and belong to the photographers named at the bottom of each page. They do not show this restaurant.</p>

        <h2>Before real use</h2>
        <p>These terms are placeholder text and not legal advice. A real restaurant would replace them with terms reviewed for its own country.</p>
    </x-site.prose>
</x-layouts::public>
