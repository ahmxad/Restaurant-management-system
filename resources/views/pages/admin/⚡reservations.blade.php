<?php

use App\Actions\BookTable;
use App\Actions\ChangeReservation;
use App\Concerns\ChoosesTableTime;
use App\Enums\ReservationStatus;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\User;
use App\Services\OpeningSchedule;
use Flux\Flux;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Reservations')] class extends Component {
    use ChoosesTableTime, WithPagination;

    /** "coming", "past" or one status */
    #[Url(except: 'coming')]
    public string $show = 'coming';

    public bool $showForm = false;

    public function boot(): void
    {
        $this->authorize('manage-floor');
    }

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    public function create(OpeningSchedule $schedule): void
    {
        $this->resetExcept('show', 'paginators');
        $this->resetErrorBag();
        $this->date = $schedule->now()->toDateString();
        $this->showForm = true;
    }

    public function save(BookTable $bookTable, #[CurrentUser] User $user): void
    {
        $data = $this->validate($this->reservationRules(), $this->reservationMessages());

        $reservation = $bookTable->handle([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'party_size' => (int) $data['party_size'],
            'note' => $data['note'],
        ], $this->day() ?? abort(422), (int) $data['time'], $user);

        $this->showForm = false;
        Flux::toast(variant: 'success', text: "Table booked for {$reservation->name}.");
    }

    public function change(int $id, string $status, ChangeReservation $changeReservation): void
    {
        $this->resetErrorBag();
        $target = ReservationStatus::tryFrom($status) ?? abort(404);
        $reservation = $changeReservation->status(Reservation::query()->findOrFail($id), $target);

        Flux::toast(variant: 'success', text: "{$reservation->name}: {$target->label()}.");
    }

    public function moveToTable(int $id, int $tableId, ChangeReservation $changeReservation): void
    {
        $this->resetErrorBag();
        $changeReservation->table(Reservation::query()->findOrFail($id), $tableId);

        Flux::toast(variant: 'success', text: 'Table changed.');
    }

    /**
     * @return LengthAwarePaginator<int, Reservation>
     */
    #[Computed]
    public function reservations(): LengthAwarePaginator
    {
        $query = Reservation::query()->with('table');

        $filtered = match ($this->show) {
            'coming' => $query->whereIn('status', ReservationStatus::holding())->orderBy('starts_at'),
            'past' => $query->whereNotIn('status', ReservationStatus::holding())->orderByDesc('starts_at'),
            default => $query->where('status', ReservationStatus::tryFrom($this->show))->orderByDesc('starts_at'),
        };

        return $filtered->orderBy('id')->paginate(25);
    }

    /**
     * @return Collection<int, DiningTable>
     */
    #[Computed]
    public function tables(): Collection
    {
        return DiningTable::query()->active()->get();
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section wire:poll.60s>
    <x-admin.heading title="Reservations" description="Every request keeps a table until you reject it. Call the guest before you confirm.">
        <flux:button variant="primary" icon="plus" wire:click="create">Add reservation</flux:button>
    </x-admin.heading>

    <div class="mb-6 max-w-xs">
        <flux:select wire:model.live="show" label="Show">
            <flux:select.option value="coming">Coming and here now</flux:select.option>
            <flux:select.option value="past">Finished and cancelled</flux:select.option>
            @foreach (ReservationStatus::cases() as $option)
                <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:error name="reservation" class="mb-4" />

    @if ($this->reservations->isEmpty())
        <flux:text class="text-base">No reservations here.</flux:text>
    @else
        <flux:table :paginate="$this->reservations">
            <flux:table.columns>
                <flux:table.column>When</flux:table.column>
                <flux:table.column>Guest</flux:table.column>
                <flux:table.column>People</flux:table.column>
                <flux:table.column>Table</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column align="end">Actions</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->reservations as $reservation)
                    <flux:table.row wire:key="reservation-{{ $reservation->id }}">
                        <flux:table.cell variant="strong">{{ $restaurant->formatDateTime($reservation->starts_at) }}</flux:table.cell>
                        <flux:table.cell class="min-w-48 whitespace-normal">
                            {{ $reservation->name }}, <flux:link href="tel:{{ preg_replace('/[^\d+]/', '', $reservation->phone) }}">{{ $reservation->phone }}</flux:link>
                            @if ($reservation->note)
                                <flux:text>{{ $reservation->note }}</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $reservation->party_size }}</flux:table.cell>
                        <flux:table.cell>
                            @if (in_array($reservation->status, ReservationStatus::holding(), true))
                                <flux:select size="sm" class="min-w-32" wire:key="table-{{ $reservation->id }}-{{ $reservation->dining_table_id }}" wire:change="moveToTable({{ $reservation->id }}, $event.target.value)" aria-label="Table for {{ $reservation->name }}">
                                    @foreach ($this->tables->where('seats', '>=', $reservation->party_size)->push($reservation->table)->unique('id')->sortBy('position') as $table)
                                        <flux:select.option value="{{ $table->id }}" :selected="$table->id === $reservation->dining_table_id">{{ $table->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            @else
                                {{ $reservation->table->name }}
                            @endif
                        </flux:table.cell>
                        <flux:table.cell><flux:badge size="sm" :color="$reservation->status->color()">{{ $reservation->status->label() }}</flux:badge></flux:table.cell>
                        <flux:table.cell align="end">
                            <div class="flex justify-end gap-2">
                                @foreach ($reservation->status->next() as $next)
                                    @if (in_array($next, [ReservationStatus::Rejected, ReservationStatus::Cancelled], true))
                                        <flux:button size="sm" variant="ghost" wire:click="change({{ $reservation->id }}, '{{ $next->value }}')" wire:confirm="{{ $next->action() }} the reservation of {{ $reservation->name }}?">{{ $next->action() }}</flux:button>
                                    @else
                                        <flux:button size="sm" wire:click="change({{ $reservation->id }}, '{{ $next->value }}')">{{ $next->action() }}</flux:button>
                                    @endif
                                @endforeach
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal wire:model.live="showForm" variant="flyout" class="w-full md:w-lg">
        @if ($showForm)
            <form wire:submit="save" class="grid gap-6">
                <flux:heading size="lg">Add reservation</flux:heading>
                <flux:text>It is confirmed at once and gets the smallest table that fits.</flux:text>
                <div class="grid grid-cols-2 items-start gap-4">
                    <flux:input wire:model.live="date" type="date" label="Day" required />
                    <flux:input wire:model.live.debounce.400ms="party_size" type="number" min="1" label="People" required />
                </div>
                <flux:select wire:model="time" label="Time" required>
                    <flux:select.option value="">{{ $this->times === [] ? 'No table is free' : 'Choose a time' }}</flux:select.option>
                    @foreach ($this->times as $value => $start)
                        <flux:select.option value="{{ $value }}">{{ OpeningSchedule::formatTime($start) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="name" label="Name" maxlength="100" required />
                <flux:input wire:model="phone" type="tel" label="Phone" maxlength="21" required />
                <flux:input wire:model="note" label="Note (optional)" maxlength="250" />
                <flux:button type="submit" variant="primary">Book table</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
