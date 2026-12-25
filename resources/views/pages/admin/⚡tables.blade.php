<?php

use App\Actions\MoveRecord;
use App\Concerns\NormalizesInput;
use App\Enums\ReservationStatus;
use App\Models\DiningTable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Tables')] class extends Component {
    use NormalizesInput;

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name = '';

    public string $seats = '4';

    public bool $is_active = true;

    public function boot(): void
    {
        $this->authorize('manage-floor');
    }

    public function create(): void
    {
        $this->reset();
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $table = DiningTable::query()->findOrFail($id);

        $this->create();
        $this->editingId = $table->id;
        $this->name = $table->name;
        $this->seats = (string) $table->seats;
        $this->is_active = $table->is_active;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique(DiningTable::class)->ignore($this->editingId)],
            'seats' => ['required', 'integer', 'between:1,100'],
            'is_active' => ['boolean'],
        ]);

        $table = $this->editingId === null
            ? new DiningTable(['position' => (int) DiningTable::query()->max('position') + 1])
            : DiningTable::query()->findOrFail($this->editingId);

        if ($table->exists && ! $data['is_active'] && $this->isInUse($table)) {
            $this->addError('is_active', 'This table has guests or coming reservations. Finish or move them first.');

            return;
        }

        $table->fill($data)->save();

        $this->showForm = false;
        Flux::toast(variant: 'success', text: "{$table->name} saved.");
    }

    public function delete(int $id): void
    {
        $table = DiningTable::query()->findOrFail($id);

        if ($this->isInUse($table) || $table->reservations()->exists()) {
            Flux::toast(variant: 'danger', text: "{$table->name} has orders or reservations. Close it instead of deleting it.");

            return;
        }

        $table->delete();
        Flux::toast(variant: 'success', text: "{$table->name} deleted.");
    }

    private function isInUse(DiningTable $table): bool
    {
        return $table->openOrders()->exists()
            || $table->reservations()->whereIn('status', ReservationStatus::holding())->exists();
    }

    public function move(int $id, bool $up, MoveRecord $moveRecord): void
    {
        $moveRecord->handle(DiningTable::query()->orderBy('position')->orderBy('id'), $id, $up);
    }

    /**
     * Give the table a new code. The old one stops working at once.
     */
    public function renewCode(int $id): void
    {
        $table = DiningTable::query()->findOrFail($id);
        $table->forceFill(['qr_token' => Str::random(40)])->save();

        Flux::toast(variant: 'success', text: "{$table->name} has a new code. Print it and remove the old one.");
    }

    public function removeCode(int $id): void
    {
        $table = DiningTable::query()->findOrFail($id);
        $table->forceFill(['qr_token' => null])->save();

        Flux::toast(variant: 'success', text: "The code of {$table->name} no longer works.");
    }

    /**
     * @return Collection<int, DiningTable>
     */
    #[Computed]
    public function tables(): Collection
    {
        // Guests who are here stay in view, even after their time is over.
        return DiningTable::query()
            ->with(['openOrders', 'reservations' => fn ($query) => $query
                ->whereIn('status', ReservationStatus::holding())
                ->where('starts_at', '<', now()->addHours(12))
                ->where(fn (Builder $current) => $current->where('status', ReservationStatus::Arrived)->orWhere('ends_at', '>', now()))])
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section wire:poll.30s>
    <x-admin.heading title="Tables" description="A table is taken while it has an open order or guests with a reservation. It becomes free when the order is completed.">
        <div class="flex flex-wrap gap-3">
            <flux:button icon="printer" :href="route('admin.tables.codes')" target="_blank">Print codes</flux:button>
            <flux:button variant="primary" icon="plus" wire:click="create">Add table</flux:button>
        </div>
    </x-admin.heading>

    @if ($this->tables->isEmpty())
        <flux:text class="text-base">There are no tables yet.</flux:text>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($this->tables as $table)
            <flux:card wire:key="table-{{ $table->id }}" class="flex flex-col gap-3 p-4! text-zinc-800 dark:text-white">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <flux:heading size="lg" level="2">{{ $table->name }}</flux:heading>
                        <flux:text>{{ $table->seats }} {{ Str::plural('seat', $table->seats) }}</flux:text>
                    </div>
                    @if (! $table->is_active)
                        <flux:badge>Closed</flux:badge>
                    @elseif ($table->isOccupied())
                        <flux:badge color="amber">Taken</flux:badge>
                    @else
                        <flux:badge color="green">Free</flux:badge>
                    @endif
                </div>

                <ul class="grid gap-1 text-base">
                    @foreach ($table->openOrders as $order)
                        <li>
                            @can('manage-orders')
                                <flux:link :href="route('admin.orders.show', $order)" wire:navigate>Order {{ $order->number() }}</flux:link>: {{ Str::lower($order->status->label()) }}
                            @else
                                Order {{ $order->number() }}: {{ Str::lower($order->status->label()) }}
                            @endcan
                        </li>
                    @endforeach
                    @foreach ($table->reservations as $reservation)
                        <li>{{ $reservation->status === ReservationStatus::Arrived ? 'Here now' : $restaurant->formatDateTime($reservation->starts_at) }}: {{ $reservation->name }}, {{ $reservation->party_size }}{{ $reservation->status === ReservationStatus::Pending ? ' (not confirmed)' : '' }}</li>
                    @endforeach
                </ul>

                <div class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    <x-admin.move-buttons :id="$table->id" :name="$table->name" :first="$loop->first" :last="$loop->last" />
                    <div class="flex">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $table->id }})" aria-label="Edit {{ $table->name }}" />
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $table->id }})" wire:confirm="Delete {{ $table->name }}?" aria-label="Delete {{ $table->name }}" />
                    </div>
                    <div class="flex w-full flex-wrap gap-2">
                        @if ($table->qr_token)
                            <flux:button size="sm" icon="qr-code" :href="route('admin.tables.codes', ['table' => $table->id])" target="_blank">Print code</flux:button>
                            <flux:button size="sm" variant="ghost" wire:click="renewCode({{ $table->id }})" wire:confirm="Replace the code of {{ $table->name }}? The printed one stops working.">New code</flux:button>
                            <flux:button size="sm" variant="ghost" wire:click="removeCode({{ $table->id }})" wire:confirm="Switch off the code of {{ $table->name }}?">Switch off</flux:button>
                        @else
                            <flux:button size="sm" icon="qr-code" wire:click="renewCode({{ $table->id }})">Create code</flux:button>
                        @endif
                    </div>
                </div>
            </flux:card>
        @endforeach
    </div>

    <flux:modal wire:model.live="showForm" variant="flyout" class="w-full md:w-lg">
        @if ($showForm)
            <form wire:submit="save" class="grid gap-6">
                <flux:heading size="lg">{{ $editingId ? 'Edit table' : 'Add table' }}</flux:heading>
                <flux:input wire:model="name" label="Name" maxlength="50" required />
                <flux:input wire:model="seats" type="number" min="1" max="100" label="Seats" required />
                <flux:switch wire:model="is_active" align="left" label="Open for guests" />
                <flux:error name="is_active" />
                <flux:button type="submit" variant="primary">Save table</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
