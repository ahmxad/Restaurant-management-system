<?php

use App\Actions\ManagePurchase;
use App\Concerns\EditsLists;
use App\Concerns\NormalizesInput;
use App\Enums\PurchaseStatus;
use App\Models\Ingredient;
use App\Models\PurchaseOrder;
use App\Models\RestaurantSettings;
use App\Models\Supplier;
use App\Models\User;
use Flux\Flux;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use EditsLists, NormalizesInput;

    #[Locked]
    public ?PurchaseOrder $purchase = null;

    public string $supplier_id = '';

    public string $note = '';

    /** @var list<array{ingredient_id: string, quantity: string, price: string}> */
    public array $rows = [];

    /** @var array<int, string> What has arrived now, by line ID */
    public array $received = [];

    public function boot(): void
    {
        $this->authorize('manage-inventory');
    }

    public function mount(RestaurantSettings $settings): void
    {
        if ($this->purchase === null) {
            $this->addRow();

            return;
        }

        $this->supplier_id = (string) $this->purchase->supplier_id;
        $this->note = (string) $this->purchase->note;

        foreach ($this->purchase->lines()->with('ingredient')->get() as $line) {
            $this->rows[] = [
                'ingredient_id' => (string) $line->ingredient_id,
                'quantity' => (string) $line->quantity,
                'price' => $settings->moneyInput(Ingredient::cost($line->ingredient->unit->priceBasis(), $line->cost_per_thousand)),
            ];
        }
    }

    public function addRow(): void
    {
        $this->rows[] = ['ingredient_id' => '', 'quantity' => '', 'price' => ''];
    }

    public function save(ManagePurchase $managePurchase, RestaurantSettings $settings, #[CurrentUser] User $user): void
    {
        $data = $this->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'note' => ['nullable', 'string', 'max:250'],
            'rows' => ['required', 'array', 'max:50'],
            'rows.*.ingredient_id' => ['required', 'integer', 'distinct', 'exists:ingredients,id'],
            'rows.*.quantity' => ['required', 'integer', 'between:1,100000000'],
            'rows.*.price' => ['required', 'regex:'.$settings->pricePattern()],
        ], [
            'supplier_id.required' => 'Choose a supplier.',
            'rows.required' => 'Add at least one ingredient.',
            'rows.*.ingredient_id.required' => 'Choose an ingredient.',
            'rows.*.ingredient_id.distinct' => 'This ingredient is already in the list.',
            'rows.*.quantity.*' => 'Enter a whole number.',
            'rows.*.price.*' => 'Enter a price such as 850.',
        ]);

        $units = Ingredient::query()->findMany(array_column($data['rows'], 'ingredient_id'))->pluck('unit', 'id');
        $lines = array_map(fn (array $row) => [
            'ingredient_id' => (int) $row['ingredient_id'],
            'quantity' => (int) $row['quantity'],
            'cost_per_thousand' => intdiv($settings->parseMoney($row['price']) * 1000, $units[(int) $row['ingredient_id']]->priceBasis()),
        ], array_values($data['rows']));

        $purchase = $managePurchase->save($this->purchase, (int) $data['supplier_id'], $data['note'], $lines, $user);

        Flux::toast(variant: 'success', text: "{$purchase->number()} saved.");
        $this->redirectRoute('admin.purchases.show', $purchase, navigate: true);
    }

    public function send(ManagePurchase $managePurchase): void
    {
        $this->resetErrorBag();
        $this->purchase = $managePurchase->send($this->saved());
        Flux::toast(variant: 'success', text: "{$this->purchase->number()} is marked as ordered. Tell the supplier yourself.");
    }

    public function cancel(ManagePurchase $managePurchase): void
    {
        $this->resetErrorBag();
        $this->purchase = $managePurchase->cancel($this->saved());
        Flux::toast(variant: 'success', text: "{$this->purchase->number()} is cancelled.");
    }

    public function receive(ManagePurchase $managePurchase, #[CurrentUser] User $user): void
    {
        $data = $this->validate(['received.*' => ['nullable', 'integer', 'between:0,100000000']], ['received.*' => 'Enter a whole number.']);

        $this->purchase = $managePurchase->receive($this->saved(), array_map(intval(...), $data['received'] ?? []), $user);
        $this->received = [];
        Flux::toast(variant: 'success', text: 'The goods are in stock.');
    }

    private function saved(): PurchaseOrder
    {
        return $this->purchase ?? abort(404);
    }

    /**
     * @return Collection<int, Ingredient>
     */
    #[Computed]
    public function ingredients(): Collection
    {
        return Ingredient::query()->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Supplier>
     */
    #[Computed]
    public function suppliers(): Collection
    {
        return Supplier::query()->orderBy('name')->get();
    }

    public function rendering(View $view): void
    {
        $this->purchase?->loadMissing(['supplier', 'lines.ingredient']);
        $view->title($this->purchase ? "Purchase {$this->purchase->number()}" : 'New purchase');
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section class="max-w-3xl">
    <x-admin.heading :title="$purchase ? 'Purchase '.$purchase->number() : 'New purchase'">
        <div class="flex flex-wrap items-center gap-3">
            @if ($purchase)
                <flux:badge :color="$purchase->status->color()">{{ $purchase->status->label() }}</flux:badge>
            @endif
            <flux:button :href="route('admin.purchases')" icon="arrow-left" wire:navigate>All purchases</flux:button>
        </div>
    </x-admin.heading>

    <flux:error name="purchase" class="mb-4" />

    @if ($purchase === null || $purchase->status === PurchaseStatus::Draft)
        <form wire:submit="save" class="grid gap-6">
            <flux:select wire:model="supplier_id" label="Supplier">
                <flux:select.option value="">{{ $this->suppliers->isEmpty() ? 'Add a supplier first' : 'Choose' }}</flux:select.option>
                @foreach ($this->suppliers as $supplier)
                    <flux:select.option value="{{ $supplier->id }}">{{ $supplier->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <x-admin.ingredient-rows :$rows :ingredients="$this->ingredients" price />
            <flux:input wire:model="note" label="Note (optional)" maxlength="250" />
            <div class="flex flex-wrap gap-3">
                <flux:button type="submit" variant="primary">Save draft</flux:button>
                @if ($purchase)
                    <flux:button wire:click="send" wire:confirm="Mark this purchase as ordered? The saved lines can no longer change.">Mark as ordered</flux:button>
                    <flux:button variant="ghost" wire:click="cancel" wire:confirm="Cancel this purchase?">Cancel purchase</flux:button>
                @endif
            </div>
        </form>
    @else
        <flux:text class="mb-6 text-base">
            {{ $purchase->supplier->name }}{{ $purchase->ordered_at ? ', ordered '.$restaurant->formatDateTime($purchase->ordered_at) : '' }}{{ $purchase->note ? '. '.$purchase->note : '' }}
        </flux:text>
        <form wire:submit="receive">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Ingredient</flux:table.column>
                    <flux:table.column align="end">Ordered</flux:table.column>
                    <flux:table.column align="end">Received</flux:table.column>
                    <flux:table.column align="end">Price</flux:table.column>
                    @if ($purchase->status->canReceive())
                        <flux:table.column>Arrived now</flux:table.column>
                    @endif
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($purchase->lines as $line)
                        <flux:table.row wire:key="line-{{ $line->id }}">
                            <flux:table.cell variant="strong">{{ $line->ingredient->name }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $line->ingredient->unit->format($line->quantity) }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $line->ingredient->unit->format($line->received) }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $restaurant->formatMoney(App\Models\Ingredient::cost($line->ingredient->unit->priceBasis(), $line->cost_per_thousand)) }} {{ $line->ingredient->unit->priceLabel() }}</flux:table.cell>
                            @if ($purchase->status->canReceive())
                                <flux:table.cell class="min-w-44">
                                    @if ($line->missing() > 0)
                                        <flux:input wire:model="received.{{ $line->id }}" type="number" min="0" max="{{ $line->missing() }}" placeholder="{{ $line->missing() }}" aria-label="Arrived now, {{ $line->ingredient->name }}, in {{ Str::lower($line->ingredient->unit->label()) }}" />
                                        <flux:error name="received.{{ $line->id }}" />
                                    @else
                                        Complete
                                    @endif
                                </flux:table.cell>
                            @endif
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
            <p class="mt-4 text-lg font-semibold text-zinc-800 dark:text-white">Total {{ $restaurant->formatMoney($purchase->total()) }}</p>
            <div class="mt-6 flex flex-wrap gap-3">
                @if ($purchase->status->canReceive())
                    <flux:button type="submit" variant="primary">Put in stock</flux:button>
                @endif
                @if ($purchase->status->canCancel())
                    <flux:button variant="ghost" wire:click="cancel" wire:confirm="Cancel what has not arrived? Received goods stay in stock.">Cancel the rest</flux:button>
                @endif
            </div>
        </form>
    @endif
</section>
