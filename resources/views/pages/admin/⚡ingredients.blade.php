<?php

use App\Actions\MoveStock;
use App\Concerns\NormalizesInput;
use App\Enums\IngredientUnit;
use App\Enums\StockMovementKind;
use App\Models\Ingredient;
use App\Models\User;
use Flux\Flux;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Ingredients')] class extends Component {
    use NormalizesInput, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: false)]
    public bool $low = false;

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    public bool $showStock = false;

    public string $name = '';

    public string $unit = 'g';

    public string $low_stock_level = '0';

    /** "wasted" or "counted" */
    public string $change = 'counted';

    public string $quantity = '';

    public string $note = '';

    public function boot(): void
    {
        $this->authorize('manage-inventory');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'low'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->resetExcept('search', 'low', 'paginators');
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $ingredient = Ingredient::query()->findOrFail($id);

        $this->create();
        $this->editingId = $ingredient->id;
        $this->name = $ingredient->name;
        $this->unit = $ingredient->unit->value;
        $this->low_stock_level = (string) $ingredient->low_stock_level;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique(Ingredient::class)->ignore($this->editingId)],
            'unit' => ['required', Rule::enum(IngredientUnit::class)],
            'low_stock_level' => ['required', 'integer', 'between:0,100000000'],
        ]);

        $ingredient = $this->editingId === null ? new Ingredient : Ingredient::query()->findOrFail($this->editingId);

        // 500 grams must not silently become 500 pieces.
        if ($ingredient->exists && $ingredient->unit->value !== $data['unit'] && ($ingredient->movements()->exists() || $ingredient->variants()->exists())) {
            $this->addError('unit', 'The unit cannot change, because recipes or stock entries already use it.');

            return;
        }

        $ingredient->fill($data)->save();

        $this->showForm = false;
        Flux::toast(variant: 'success', text: "{$ingredient->name} saved.");
    }

    public function changeStock(int $id): void
    {
        $this->create();
        $this->showForm = false;
        $this->editingId = Ingredient::query()->findOrFail($id)->id;
        $this->showStock = true;
    }

    public function saveStock(MoveStock $moveStock, #[CurrentUser] User $user): void
    {
        $data = $this->validate([
            'change' => ['required', 'in:wasted,counted'],
            'quantity' => ['required', 'integer', 'between:'.($this->change === 'wasted' ? '1' : '0').',100000000'],
            'note' => [$this->change === 'wasted' ? 'required' : 'nullable', 'string', 'max:200'],
        ], ['note.required' => 'Enter why it was thrown away.']);

        $data['change'] === 'wasted'
            ? $moveStock->handle((int) $this->editingId, StockMovementKind::Wasted, -(int) $data['quantity'], $user, ['note' => $data['note']])
            : $moveStock->count((int) $this->editingId, (int) $data['quantity'], $user, $data['note']);

        $this->showStock = false;
        Flux::toast(variant: 'success', text: 'Stock saved.');
    }

    /**
     * @return LengthAwarePaginator<int, Ingredient>
     */
    #[Computed]
    public function ingredients(): LengthAwarePaginator
    {
        return Ingredient::query()
            ->when(trim($this->search) !== '', fn ($query) => $query->whereLike('name', '%'.addcslashes(trim($this->search), '%_\\').'%'))
            ->when($this->low, fn ($query) => $query->low())
            ->orderBy('name')
            ->paginate(25);
    }

    #[Computed]
    public function lowCount(): int
    {
        return Ingredient::query()->low()->count();
    }

    #[Computed]
    public function editing(): ?Ingredient
    {
        return Ingredient::query()->find($this->editingId);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Ingredients" description="Stock goes down by recipe when the kitchen starts an order, and up when a purchase is received.">
        <flux:button variant="primary" icon="plus" wire:click="create">Add ingredient</flux:button>
    </x-admin.heading>

    <div class="mb-6 flex flex-wrap items-end gap-6">
        <flux:input wire:model.live.debounce.300ms="search" label="Find an ingredient" icon="magnifying-glass" class="max-w-xs" />
        <flux:checkbox wire:model.live="low" label="Only low stock ({{ $this->lowCount }})" class="pb-2.5" />
    </div>

    @if ($this->ingredients->isEmpty())
        <flux:text class="text-base">{{ $low || $search !== '' ? 'Nothing matches.' : 'There are no ingredients yet.' }}</flux:text>
    @else
        <flux:table :paginate="$this->ingredients">
            <flux:table.columns>
                <flux:table.column>Ingredient</flux:table.column>
                <flux:table.column align="end">In stock</flux:table.column>
                <flux:table.column align="end">Low at</flux:table.column>
                <flux:table.column align="end">Average cost</flux:table.column>
                <flux:table.column align="end">Actions</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->ingredients as $ingredient)
                    <flux:table.row wire:key="ingredient-{{ $ingredient->id }}">
                        <flux:table.cell variant="strong"><a href="{{ route('admin.ingredients.show', $ingredient) }}" wire:navigate class="inline-block py-2 underline underline-offset-4">{{ $ingredient->name }}</a></flux:table.cell>
                        <flux:table.cell align="end">
                            {{ $ingredient->unit->format($ingredient->stock) }}
                            @if ($ingredient->isLow())
                                <flux:badge size="sm" color="{{ $ingredient->stock <= 0 ? 'red' : 'amber' }}" class="ms-2">{{ $ingredient->stock <= 0 ? 'Out' : 'Low' }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end">{{ $ingredient->unit->format($ingredient->low_stock_level) }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $restaurant->formatMoney($ingredient->unitCost()) }} {{ $ingredient->unit->priceLabel() }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <div class="flex justify-end gap-2">
                                <flux:button size="sm" wire:click="changeStock({{ $ingredient->id }})" aria-label="Correct the stock of {{ $ingredient->name }}">Correct stock</flux:button>
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $ingredient->id }})" aria-label="Edit {{ $ingredient->name }}" />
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
                <flux:heading size="lg">{{ $editingId ? 'Edit ingredient' : 'Add ingredient' }}</flux:heading>
                <flux:input wire:model="name" label="Name" maxlength="100" required />
                <flux:select wire:model="unit" label="Counted in">
                    @foreach (IngredientUnit::cases() as $option)
                        <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="low_stock_level" type="number" min="0" label="Warn when stock is at or below" description="In grams, millilitres or pieces. 1000 grams is one kilogram." required />
                <flux:button type="submit" variant="primary">Save ingredient</flux:button>
            </form>
        @endif
    </flux:modal>

    <flux:modal wire:model.live="showStock" variant="flyout" class="w-full md:w-lg">
        @if ($showStock && $this->editing)
            <form wire:submit="saveStock" class="grid gap-6">
                <flux:heading size="lg">Correct {{ $this->editing->name }}</flux:heading>
                <flux:text class="text-base">The books say {{ $this->editing->unit->format($this->editing->stock) }}.</flux:text>
                <flux:radio.group wire:model.live="change" label="What happened?">
                    <flux:radio value="counted" label="I counted what is on the shelf" />
                    <flux:radio value="wasted" label="Some was thrown away" />
                </flux:radio.group>
                <flux:input wire:model="quantity" type="number" min="0" label="{{ $change === 'wasted' ? 'Thrown away' : 'Counted' }} ({{ Str::lower($this->editing->unit->label()) }})" required />
                <flux:input wire:model="note" label="{{ $change === 'wasted' ? 'Reason' : 'Note (optional)' }}" maxlength="200" />
                <flux:button type="submit" variant="primary">Save stock</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
