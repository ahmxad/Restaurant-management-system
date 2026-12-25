<?php

use App\Actions\SaveAddOnGroup;
use App\Concerns\EditsPricedRows;
use App\Concerns\NormalizesInput;
use App\Models\AddOnGroup;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Extras')] class extends Component {
    use EditsPricedRows, NormalizesInput, WithPagination;

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name = '';

    public string $min_selections = '0';

    public string $max_selections = '';

    public function boot(): void
    {
        $this->authorize('manage-content');
    }

    public function create(): void
    {
        $this->resetExcept('paginators');
        $this->resetErrorBag();
        $this->addRow();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $group = AddOnGroup::query()->with('addOns')->findOrFail($id);

        $this->create();
        $this->editingId = $group->id;
        $this->name = $group->name;
        $this->min_selections = (string) $group->min_selections;
        $this->max_selections = (string) $group->max_selections;
        $this->fillRows($group->addOns);
    }

    public function save(SaveAddOnGroup $saveAddOnGroup): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'min_selections' => ['required', 'integer', 'between:0,30'],
            'max_selections' => ['nullable', 'integer', 'between:1,30', 'gte:min_selections'],
            ...$this->rowRules(),
        ], [
            ...$this->rowMessages(),
            'max_selections.gte' => 'The most cannot be below the fewest.',
        ], ['min_selections' => 'fewest choices', 'max_selections' => 'most choices']);

        $rows = $this->pricedRows($data['rows']);

        if (count(array_filter(array_column($rows, 'is_available'))) < $data['min_selections']) {
            throw ValidationException::withMessages([
                'min_selections' => 'Guests could not order: there are fewer available extras than they must choose.',
            ]);
        }

        $group = $saveAddOnGroup->handle(
            $this->editingId === null ? new AddOnGroup : AddOnGroup::query()->findOrFail($this->editingId),
            [
                'name' => $data['name'],
                'min_selections' => (int) $data['min_selections'],
                'max_selections' => $data['max_selections'] === null ? null : (int) $data['max_selections'],
            ],
            $rows,
        );

        $this->showForm = false;
        Flux::toast(variant: 'success', text: "{$group->name} saved.");
    }

    public function delete(int $id): void
    {
        $group = AddOnGroup::query()->findOrFail($id);
        $group->delete();

        Flux::toast(variant: 'success', text: "{$group->name} deleted.");
    }

    /**
     * @return LengthAwarePaginator<int, AddOnGroup>
     */
    #[Computed]
    public function groups(): LengthAwarePaginator
    {
        return AddOnGroup::query()->with('addOns')->withCount('items')->orderBy('name')->paginate(20);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Extras" description="Groups of choices such as heat or side dishes. One group can serve many dishes.">
        <flux:button variant="primary" icon="plus" wire:click="create">Add group</flux:button>
    </x-admin.heading>

    @if ($this->groups->isEmpty())
        <flux:text class="text-base">There are no extras yet.</flux:text>
    @else
        <flux:table :paginate="$this->groups">
            <flux:table.columns>
                <flux:table.column>Group</flux:table.column>
                <flux:table.column>Rule</flux:table.column>
                <flux:table.column>Extras</flux:table.column>
                <flux:table.column>Dishes</flux:table.column>
                <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->groups as $group)
                    <flux:table.row wire:key="group-{{ $group->id }}">
                        <flux:table.cell variant="strong">{{ $group->name }}</flux:table.cell>
                        <flux:table.cell>{{ $group->rule() }}</flux:table.cell>
                        <flux:table.cell class="min-w-64 whitespace-normal">
                            {{ $group->addOns->map(fn ($addOn) => $addOn->name.($addOn->price > 0 ? ' '.$restaurant->formatMoney($addOn->price) : '').($addOn->is_available ? '' : ' (unavailable)'))->join(', ') }}
                        </flux:table.cell>
                        <flux:table.cell>{{ $group->items_count }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <div class="flex justify-end">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $group->id }})" aria-label="Edit {{ $group->name }}" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $group->id }})" wire:confirm="Delete {{ $group->name }}? Dishes that use it: {{ $group->items_count }}." aria-label="Delete {{ $group->name }}" />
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
                <flux:heading size="lg">{{ $editingId ? 'Edit group' : 'Add group' }}</flux:heading>
                <flux:input wire:model="name" label="Name" maxlength="100" required />
                <div class="grid grid-cols-2 items-start gap-4">
                    <flux:input wire:model="min_selections" type="number" min="0" max="30" label="Fewest choices" description:trailing="0 makes the group optional." required />
                    <flux:input wire:model="max_selections" type="number" min="1" max="30" label="Most choices" description:trailing="Leave empty for no limit." />
                </div>
                <x-admin.priced-rows :$rows legend="Extras" description="Use a price of 0 when an extra is free." add="Add extra" example="Mint raita" />
                <flux:button type="submit" variant="primary">Save group</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
