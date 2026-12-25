<?php

use App\Actions\MoveRecord;
use App\Concerns\NormalizesInput;
use App\Models\DeliveryZone;
use App\Models\RestaurantSettings;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Delivery areas')] class extends Component {
    use NormalizesInput;

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name = '';

    public string $fee = '';

    public string $minimum_order = '0';

    public bool $is_active = true;

    public function boot(): void
    {
        $this->authorize('manage-deliveries');
    }

    public function create(): void
    {
        $this->reset();
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id, RestaurantSettings $settings): void
    {
        $zone = DeliveryZone::query()->findOrFail($id);

        $this->create();
        $this->editingId = $zone->id;
        $this->name = $zone->name;
        $this->fee = $settings->moneyInput($zone->fee);
        $this->minimum_order = $settings->moneyInput($zone->minimum_order);
        $this->is_active = $zone->is_active;
    }

    public function save(RestaurantSettings $settings): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique(DeliveryZone::class)->ignore($this->editingId)],
            'fee' => ['required', 'regex:'.$settings->pricePattern()],
            'minimum_order' => ['required', 'regex:'.$settings->pricePattern()],
            'is_active' => ['boolean'],
        ], ['fee.regex' => 'Enter an amount such as 150.', 'minimum_order.regex' => 'Enter an amount such as 800, or 0.']);

        $zone = $this->editingId === null
            ? new DeliveryZone(['position' => (int) DeliveryZone::query()->max('position') + 1])
            : DeliveryZone::query()->findOrFail($this->editingId);

        $zone->fill([
            ...$data,
            'fee' => $settings->parseMoney($data['fee']),
            'minimum_order' => $settings->parseMoney($data['minimum_order']),
        ])->save();

        $this->showForm = false;
        Flux::toast(variant: 'success', text: "{$zone->name} saved.");
    }

    public function move(int $id, bool $up, MoveRecord $moveRecord): void
    {
        $moveRecord->handle($this->ordered(), $id, $up);
    }

    public function delete(int $id): void
    {
        $zone = DeliveryZone::query()->findOrFail($id);
        $zone->delete();

        Flux::toast(variant: 'success', text: "{$zone->name} deleted.");
    }

    /**
     * @return Collection<int, DeliveryZone>
     */
    #[Computed]
    public function zones(): Collection
    {
        return $this->ordered()->get();
    }

    /**
     * @return Builder<DeliveryZone>
     */
    private function ordered(): Builder
    {
        return DeliveryZone::query()->orderBy('position')->orderBy('id');
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Delivery areas" description="Where you deliver, for how much, and from which order value. Placed orders keep their old fee.">
        <flux:button variant="primary" icon="plus" wire:click="create">Add area</flux:button>
    </x-admin.heading>

    @if ($this->zones->isEmpty())
        <flux:text class="text-base">There are no areas, so guests cannot choose delivery.</flux:text>
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Area</flux:table.column>
                <flux:table.column align="end">Fee</flux:table.column>
                <flux:table.column align="end">Minimum order</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column>Order</flux:table.column>
                <flux:table.column align="end">Actions</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->zones as $zone)
                    <flux:table.row wire:key="zone-{{ $zone->id }}">
                        <flux:table.cell variant="strong">{{ $zone->name }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $restaurant->formatMoney($zone->fee) }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $zone->minimum_order > 0 ? $restaurant->formatMoney($zone->minimum_order) : 'None' }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($zone->is_active)
                                Open
                            @else
                                <flux:badge size="sm">Closed</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell><x-admin.move-buttons :id="$zone->id" :name="$zone->name" :first="$loop->first" :last="$loop->last" /></flux:table.cell>
                        <flux:table.cell align="end">
                            <div class="flex justify-end">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $zone->id }})" aria-label="Edit {{ $zone->name }}" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $zone->id }})" wire:confirm="Delete {{ $zone->name }}?" aria-label="Delete {{ $zone->name }}" />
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
                <flux:heading size="lg">{{ $editingId ? 'Edit area' : 'Add area' }}</flux:heading>
                <flux:input wire:model="name" label="Name" maxlength="100" required />
                <flux:input wire:model="fee" label="Delivery fee ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" required />
                <flux:input wire:model="minimum_order" label="Minimum order ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" required />
                <flux:switch wire:model="is_active" align="left" label="Deliver to this area" />
                <flux:button type="submit" variant="primary">Save area</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
