@props(['item'])

@inject('schedule', 'App\Services\OpeningSchedule')

@php($availability = $item->availabilityAt($schedule->now()))

{{-- Availability first, then diet and heat. --}}
<ul {{ $attributes->class('flex flex-wrap items-center gap-x-4 gap-y-2 text-base') }}>
    @if ($availability === App\Enums\ItemAvailability::SoldOut || ($availability !== App\Enums\ItemAvailability::Available && ! config('app.static_site')))
        <li class="rounded-lg bg-coal-950 px-2.5 py-0.5 font-semibold text-parchment-100">{{ $availability->label() }}</li>
    @endif
    @foreach ($item->dietary_labels as $label)
        <li class="font-medium">{{ $label->label() }}</li>
    @endforeach
    @if ($item->spice_level)
        <li class="flex items-center gap-1.5 font-medium">
            <span aria-hidden="true" class="flex text-chilli-500">
                @for ($flame = 0; $flame < $item->spice_level->value; $flame++)
                    <flux:icon.fire variant="micro" class="-ms-0.5 size-4" />
                @endfor
            </span>
            {{ $item->spice_level->label() }}
        </li>
    @endif
</ul>
