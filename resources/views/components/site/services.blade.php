@inject('restaurant', 'App\Models\RestaurantSettings')

{{-- Dine-in, pickup and delivery notes from settings. Empty notes are left out. --}}
<dl {{ $attributes->class('grid gap-8') }}>
    @foreach (array_filter(['Dine in' => $restaurant->dine_in_note, 'Pickup' => $restaurant->pickup_note, 'Delivery' => $restaurant->delivery_note]) as $service => $note)
        <div>
            <dt class="font-display text-display-sm">{{ $service }}</dt>
            <dd class="mt-2 max-w-[46ch] text-lg leading-relaxed">{{ $note }}</dd>
        </div>
    @endforeach
</dl>
