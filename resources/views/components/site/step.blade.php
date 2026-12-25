@props(['label', 'at' => null, 'current' => false])

@inject('restaurant', 'App\Models\RestaurantSettings')

{{-- One step of an order. A step without a time has not happened yet. --}}
<li @if ($current) aria-current="step" @endif class="flex gap-4">
    <span aria-hidden="true" @class(['mt-1.5 size-4 shrink-0 rounded-full border-2', 'border-chilli-700 bg-chilli-700' => $at, 'border-coal-950/40' => ! $at])></span>
    <div>
        <p @class(['font-semibold' => $at, 'text-xl' => $current, 'text-ash-on-parchment' => ! $at])>{{ $label }}</p>
        <p class="text-ash-on-parchment">{{ $at ? $restaurant->formatDateTime($at) : 'Not yet' }}</p>
    </div>
</li>
