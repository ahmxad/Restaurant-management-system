@inject('restaurant', 'App\Models\RestaurantSettings')

{{-- Contact details from settings. Missing details are left out. --}}
<address {{ $attributes->class('grid justify-items-start gap-1 not-italic') }}>
    @if ($restaurant->fullAddress())
        <span class="py-2">{{ $restaurant->fullAddress() }}</span>
    @endif
    @if ($restaurant->phone)
        <a href="{{ $restaurant->phoneUri() }}" class="link-draw py-2">{{ $restaurant->phone }}</a>
    @endif
    @if ($restaurant->email)
        <a href="mailto:{{ $restaurant->email }}" class="link-draw py-2 break-all">{{ $restaurant->email }}</a>
    @endif
</address>
