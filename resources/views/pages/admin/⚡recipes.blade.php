<?php

use App\Concerns\EditsLists;
use App\Concerns\NormalizesInput;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Recipes')] class extends Component {
    use EditsLists, NormalizesInput, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    /** @var list<array{ingredient_id: string, quantity: string}> */
    public array $rows = [];

    public function boot(): void
    {
        $this->authorize('manage-inventory');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function edit(int $variantId): void
    {
        $variant = MenuItemVariant::query()->with('ingredients')->findOrFail($variantId);

        $this->resetErrorBag();
        $this->editingId = $variant->id;
        $this->rows = array_values($variant->ingredients->map(fn (Ingredient $ingredient) => [
            'ingredient_id' => (string) $ingredient->id,
            'quantity' => (string) $ingredient->pivot->quantity,
        ])->all());
        $this->showForm = true;

        if ($this->rows === []) {
            $this->addRow();
        }
    }

    public function addRow(): void
    {
        $this->rows[] = ['ingredient_id' => '', 'quantity' => ''];
    }

    public function save(): void
    {
        $data = $this->validate([
            'rows' => ['array', 'max:50'],
            'rows.*.ingredient_id' => ['required', 'integer', 'distinct', 'exists:ingredients,id'],
            'rows.*.quantity' => ['required', 'integer', 'between:1,1000000'],
        ], [
            'rows.*.ingredient_id.required' => 'Choose an ingredient.',
            'rows.*.ingredient_id.distinct' => 'This ingredient is already in the recipe.',
            'rows.*.quantity.*' => 'Enter a whole number.',
        ]);

        $recipe = [];

        foreach ($data['rows'] ?? [] as $row) {
            $recipe[(int) $row['ingredient_id']] = ['quantity' => (int) $row['quantity']];
        }

        MenuItemVariant::query()->findOrFail($this->editingId)->ingredients()->sync($recipe);

        $this->showForm = false;
        Flux::toast(variant: 'success', text: 'Recipe saved. It counts from the next order.');
    }

    /**
     * @return LengthAwarePaginator<int, MenuItem>
     */
    #[Computed]
    public function dishes(): LengthAwarePaginator
    {
        return MenuItem::query()
            ->with('variants.ingredients')
            ->when(trim($this->search) !== '', fn ($query) => $query->whereLike('name', '%'.addcslashes(trim($this->search), '%_\\').'%'))
            ->orderBy('name')
            ->paginate(15);
    }

    /**
     * @return Collection<int, Ingredient>
     */
    #[Computed]
    public function ingredients(): Collection
    {
        return Ingredient::query()->orderBy('name')->get();
    }

    #[Computed]
    public function editing(): ?MenuItemVariant
    {
        return MenuItemVariant::query()->with('item')->find($this->editingId);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Recipes" description="What one portion of each size uses. Extras are not counted. A size without a recipe takes nothing from stock." />

    <flux:input wire:model.live.debounce.300ms="search" label="Find a dish" icon="magnifying-glass" class="mb-6 max-w-xs" />

    @if ($this->dishes->isEmpty())
        <flux:text class="text-base">No dish matches.</flux:text>
    @else
        <flux:table :paginate="$this->dishes">
            <flux:table.columns>
                <flux:table.column>Dish and size</flux:table.column>
                <flux:table.column>One portion uses</flux:table.column>
                <flux:table.column align="end">Ingredient cost</flux:table.column>
                <flux:table.column align="end">Price</flux:table.column>
                <flux:table.column align="end">Actions</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->dishes as $dish)
                    @foreach ($dish->variants as $variant)
                        <flux:table.row wire:key="variant-{{ $variant->id }}">
                            <flux:table.cell variant="strong" class="min-w-44 whitespace-normal">{{ $dish->name }}, {{ $variant->name }}</flux:table.cell>
                            <flux:table.cell class="min-w-64 whitespace-normal">{{ $variant->ingredients->map(fn ($ingredient) => $ingredient->name.' '.$ingredient->unit->format($ingredient->pivot->quantity))->join(', ') ?: 'No recipe' }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $variant->ingredients->isEmpty() ? '' : $restaurant->formatMoney($variant->ingredients->sum(fn ($ingredient) => $ingredient->costOf($ingredient->pivot->quantity))) }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $restaurant->formatMoney($variant->price) }}</flux:table.cell>
                            <flux:table.cell align="end"><flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $variant->id }})" aria-label="Edit the recipe of {{ $dish->name }}, {{ $variant->name }}" /></flux:table.cell>
                        </flux:table.row>
                    @endforeach
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal wire:model.live="showForm" variant="flyout" class="w-full md:w-lg">
        @if ($showForm && $this->editing)
            <form wire:submit="save" class="grid gap-6">
                <flux:heading size="lg">{{ $this->editing->item->name }}, {{ $this->editing->name }}</flux:heading>
                <flux:text>Quantities are in grams, millilitres or pieces, for one portion.</flux:text>
                <x-admin.ingredient-rows :$rows :ingredients="$this->ingredients" />
                <flux:button type="submit" variant="primary">Save recipe</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
