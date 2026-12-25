@props(['item'])

@inject('restaurant', 'App\Models\RestaurantSettings')

<p {{ $attributes->class('font-semibold whitespace-nowrap tabular-nums') }}>
    @if ($item->variants->unique('price')->count() > 1)<span class="font-normal">From</span>@endif
    {{ $restaurant->formatMoney($item->startingPrice()) }}
</p>
