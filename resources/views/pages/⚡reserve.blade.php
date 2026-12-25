<?php

use App\Actions\BookTable;
use App\Concerns\ChoosesTableTime;
use App\Models\Reservation;
use App\Services\OpeningSchedule;
use App\Services\TableAvailability;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use ChoosesTableTime;

    #[Locked]
    public ?Reservation $booked = null;

    public function mount(OpeningSchedule $schedule): void
    {
        $this->date = $schedule->now()->toDateString();
    }

    public function book(BookTable $bookTable): void
    {
        $data = $this->validate($this->reservationRules(), $this->reservationMessages());

        if (! RateLimiter::attempt('reserve:'.request()->ip(), 10, fn () => true, 3600)) {
            throw ValidationException::withMessages(['time' => 'Too many requests from this connection. Try again later, or call us.']);
        }

        $this->booked = $bookTable->handle([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'party_size' => (int) $data['party_size'],
            'note' => $data['note'],
        ], $this->day() ?? abort(422), (int) $data['time']);
    }

    public function rendering(View $view): void
    {
        $view->layout('layouts::public', ['title' => 'Book a table', 'description' => 'Ask for a table online. The team confirms every request by phone.']);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')
@inject('schedule', 'App\Services\OpeningSchedule')

<div>
    <x-site.page-header title="Book a table">
        <p>{{ $booked ? 'Thank you, '.$booked->name.'.' : 'Choose a day and a time. We call you to confirm.' }}</p>
    </x-site.page-header>

    <div class="ground-parchment pt-12 pb-20 lg:pt-16 lg:pb-32">
        <div class="shell">
            @if ($booked)
                <div role="status" class="max-w-2xl text-lg">
                    <h2 class="font-display text-display-sm">We have your request</h2>
                    <p class="mt-5">{{ $booked->party_size }} {{ $booked->party_size === 1 ? 'person' : 'people' }}, {{ $restaurant->formatDateTime($booked->starts_at) }}.</p>
                    <p class="mt-2">The table is yours when we call {{ $booked->phone }} to confirm it.
                        @if ($restaurant->phone)
                            To change the request, call <a href="{{ $restaurant->phoneUri() }}" class="underline underline-offset-4">{{ $restaurant->phone }}</a>.
                        @endif
                    </p>
                    <x-site.button :href="route('menu')" variant="coal" class="mt-8">See the menu</x-site.button>
                </div>
            @else
                <form wire:submit="book" class="grid max-w-2xl gap-8">
                    <div class="grid items-start gap-6 sm:grid-cols-2">
                        <flux:input wire:model.live="date" type="date" label="Day" min="{{ $schedule->now()->toDateString() }}" max="{{ $schedule->now()->addDays(TableAvailability::DAYS_AHEAD)->toDateString() }}" required />
                        <flux:input wire:model.live.debounce.400ms="party_size" type="number" min="1" inputmode="numeric" label="People" required />
                    </div>

                    @if ($this->times === [])
                        <p role="status" class="text-lg font-semibold">
                            No table is free on this day for this many people. Try another day{{ $restaurant->phone ? ', or call '.$restaurant->phone : '' }}.
                        </p>
                    @else
                        <flux:select wire:model="time" label="Time" required>
                            <flux:select.option value="">Choose a time</flux:select.option>
                            @foreach ($this->times as $value => $start)
                                <flux:select.option value="{{ $value }}">{{ OpeningSchedule::formatTime($start) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endif

                    <div class="grid items-start gap-6 sm:grid-cols-2">
                        <flux:input wire:model="name" label="Name" maxlength="100" autocomplete="name" required />
                        <flux:input wire:model="phone" type="tel" label="Phone" maxlength="21" autocomplete="tel" required />
                    </div>
                    <flux:textarea wire:model="note" label="Anything we should know? (optional)" rows="2" maxlength="250" />
                    <div>
                        <flux:button type="submit" variant="primary" class="h-14! px-7! text-lg!" :disabled="$this->times === []">Ask for this table</flux:button>
                        <p class="mt-4 text-ash-on-parchment">{{ $restaurant->name }} is fictional and nobody will call, so please do not enter real personal details.</p>
                    </div>
                </form>
            @endif
        </div>
    </div>
</div>
