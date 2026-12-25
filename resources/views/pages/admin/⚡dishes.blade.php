<?php

use App\Actions\MoveRecord;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Dishes')] class extends Component {
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    public function boot(): void
    {
        $this->authorize('manage-content');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function setSoldOut(int $id, bool $soldOut): void
    {
        MenuItem::query()->findOrFail($id)->update(['is_sold_out' => $soldOut]);
    }

    public function move(int $id, bool $up, MoveRecord $moveRecord): void
    {
        $item = MenuItem::query()->with('category')->findOrFail($id);

        $moveRecord->handle($item->category->items()->getQuery(), $id, $up);
    }

    /**
     * @return LengthAwarePaginator<int, MenuItem>
     */
    #[Computed]
    public function dishes(): LengthAwarePaginator
    {
        return MenuItem::query()
            ->search(Str::limit($this->search, 80, ''))
            ->when((int) $this->category, fn ($query, int $id) => $query->where('menu_category_id', $id))
            ->with(['category', 'variants'])
            ->orderBy(MenuCategory::query()->select('position')->whereColumn('menu_categories.id', 'menu_items.menu_category_id'))
            ->orderBy('menu_category_id')
            ->orderBy('position')
            ->orderBy('name')
            ->paginate(25);
    }

    /**
     * @return Collection<int, MenuCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return MenuCategory::query()->orderBy('position')->orderBy('name')->get();
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Dishes" description="Everything on the menu, with sizes and prices.">
        @if ($this->categories->isNotEmpty())
            <flux:button variant="primary" icon="plus" :href="route('admin.dishes.create')" wire:navigate>Add dish</flux:button>
        @endif
    </x-admin.heading>

    @if ($this->categories->isEmpty())
        <flux:text class="text-base">Every dish belongs to a category. <flux:link :href="route('admin.categories')" wire:navigate>Add a category</flux:link> first.</flux:text>
    @else
        <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:max-w-3xl">
            <flux:input wire:model.live.debounce.300ms="search" type="search" maxlength="80" icon="magnifying-glass" label="Search" />
            <flux:select wire:model.live="category" label="Category">
                <flux:select.option value="">All categories</flux:select.option>
                @foreach ($this->categories as $option)
                    <flux:select.option value="{{ $option->id }}">{{ $option->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        @if ($this->dishes->isEmpty())
            <flux:text class="text-base">No dish matches.</flux:text>
        @else
            <flux:table :paginate="$this->dishes">
                <flux:table.columns>
                    <flux:table.column>Dish</flux:table.column>
                    <flux:table.column>Category</flux:table.column>
                    <flux:table.column>Price from</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                    @if ($search === '')
                        <flux:table.column>Order</flux:table.column>
                    @endif
                    <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->dishes as $dish)
                        <flux:table.row wire:key="dish-{{ $dish->id }}">
                            <flux:table.cell variant="strong">
                                <a href="{{ route('admin.dishes.edit', $dish) }}" wire:navigate class="flex items-center gap-3 underline-offset-4 hover:underline">
                                    <x-site.menu-photo :item="$dish" thumbnail class="size-10 shrink-0 rounded-lg" />
                                    {{ $dish->name }}
                                </a>
                            </flux:table.cell>
                            <flux:table.cell>{{ $dish->category->name }}</flux:table.cell>
                            <flux:table.cell>{{ $dish->variants->isEmpty() ? 'No price' : $restaurant->formatMoney($dish->startingPrice()) }}</flux:table.cell>
                            <flux:table.cell>
                                @if (! $dish->is_active || $dish->variants->isEmpty())
                                    <flux:badge size="sm">Hidden</flux:badge>
                                @elseif ($dish->is_sold_out)
                                    <flux:badge size="sm" color="red">Sold out</flux:badge>
                                @else
                                    On sale
                                @endif
                            </flux:table.cell>
                            @if ($search === '')
                                <flux:table.cell>
                                    <x-admin.move-buttons :id="$dish->id" :name="$dish->name" />
                                </flux:table.cell>
                            @endif
                            <flux:table.cell align="end">
                                <div class="flex justify-end">
                                    <flux:button size="sm" wire:click="setSoldOut({{ $dish->id }}, {{ $dish->is_sold_out ? 'false' : 'true' }})" aria-label="{{ $dish->is_sold_out ? 'Put '.$dish->name.' back on sale' : 'Mark '.$dish->name.' sold out' }}">
                                        {{ $dish->is_sold_out ? 'Back on sale' : 'Mark sold out' }}
                                    </flux:button>
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    @endif
</section>
