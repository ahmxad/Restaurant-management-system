<?php

use App\Models\Ingredient;
use App\Models\StockMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    #[Locked]
    public Ingredient $ingredient;

    public function boot(): void
    {
        $this->authorize('manage-inventory');
    }

    /**
     * @return LengthAwarePaginator<int, StockMovement>
     */
    #[Computed]
    public function movements(): LengthAwarePaginator
    {
        return $this->ingredient->movements()->with('order')->latest('id')->paginate(25);
    }

    public function rendering(View $view): void
    {
        $view->title($this->ingredient->name);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading :title="$ingredient->name" description="In stock: {{ $ingredient->unit->format($ingredient->stock) }}. Average cost: {{ $restaurant->formatMoney($ingredient->unitCost()) }} {{ $ingredient->unit->priceLabel() }}.">
        <flux:button :href="route('admin.ingredients')" icon="arrow-left" wire:navigate>All ingredients</flux:button>
    </x-admin.heading>

    @if ($this->movements->isEmpty())
        <flux:text class="text-base">Nothing has come in or gone out yet.</flux:text>
    @else
        <flux:table :paginate="$this->movements">
            <flux:table.columns>
                <flux:table.column>When</flux:table.column>
                <flux:table.column>What</flux:table.column>
                <flux:table.column align="end">Change</flux:table.column>
                <flux:table.column align="end">Stock after</flux:table.column>
                <flux:table.column>By</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->movements as $movement)
                    <flux:table.row wire:key="movement-{{ $movement->id }}">
                        <flux:table.cell>{{ $restaurant->formatDateTime($movement->created_at) }}</flux:table.cell>
                        <flux:table.cell class="min-w-56 whitespace-normal">
                            {{ $movement->kind->label() }}{{ $movement->order ? ' '.$movement->order->number() : '' }}{{ $movement->note ? ': '.$movement->note : '' }}
                            @if ($movement->purchase_order_id)
                                <flux:link :href="route('admin.purchases.show', $movement->purchase_order_id)" wire:navigate>See the purchase</flux:link>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end" variant="strong">{{ $movement->quantity > 0 ? '+' : '' }}{{ $ingredient->unit->format($movement->quantity) }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $ingredient->unit->format($movement->balance) }}</flux:table.cell>
                        <flux:table.cell>{{ $movement->user_name }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
