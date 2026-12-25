<?php

use App\Enums\PurchaseStatus;
use App\Models\PurchaseOrder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Purchases')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    public function boot(): void
    {
        $this->authorize('manage-inventory');
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, PurchaseOrder>
     */
    #[Computed]
    public function purchases(): LengthAwarePaginator
    {
        return PurchaseOrder::query()
            ->with(['supplier', 'lines'])
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->latest('id')
            ->paginate(25);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Purchases" description="What you ordered from suppliers, and what is still to come.">
        <flux:button variant="primary" icon="plus" :href="route('admin.purchases.create')" wire:navigate>New purchase</flux:button>
    </x-admin.heading>

    <div class="mb-6 max-w-xs">
        <flux:select wire:model.live="status" label="Status">
            <flux:select.option value="">All</flux:select.option>
            @foreach (PurchaseStatus::cases() as $option)
                <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($this->purchases->isEmpty())
        <flux:text class="text-base">No purchases here.</flux:text>
    @else
        <flux:table :paginate="$this->purchases">
            <flux:table.columns>
                <flux:table.column>Number</flux:table.column>
                <flux:table.column>Supplier</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column>Written</flux:table.column>
                <flux:table.column align="end">Total</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->purchases as $purchase)
                    <flux:table.row wire:key="purchase-{{ $purchase->id }}">
                        <flux:table.cell variant="strong"><a href="{{ route('admin.purchases.show', $purchase) }}" wire:navigate class="inline-block py-2 underline underline-offset-4">{{ $purchase->number() }}</a></flux:table.cell>
                        <flux:table.cell>{{ $purchase->supplier->name }}</flux:table.cell>
                        <flux:table.cell><flux:badge size="sm" :color="$purchase->status->color()">{{ $purchase->status->label() }}</flux:badge></flux:table.cell>
                        <flux:table.cell>{{ $restaurant->formatDateTime($purchase->created_at) }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $restaurant->formatMoney($purchase->total()) }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
