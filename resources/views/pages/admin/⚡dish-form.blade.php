<?php

use App\Actions\SaveMenuItem;
use App\Concerns\EditsPricedRows;
use App\Concerns\EditsWeeklyWindows;
use App\Concerns\NormalizesInput;
use App\Concerns\UploadsImage;
use App\Enums\Allergen;
use App\Enums\DietaryLabel;
use App\Enums\SpiceLevel;
use App\Models\AddOnGroup;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Services\ImageStore;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use EditsPricedRows, EditsWeeklyWindows, NormalizesInput, UploadsImage;

    #[Locked]
    public ?MenuItem $item = null;

    public string $name = '';

    public string $menu_category_id = '';

    public string $description = '';

    public string $spice_level = '';

    public string $preparation_minutes = '';

    /** @var list<string> */
    public array $dietary_labels = [];

    /** @var list<string> */
    public array $allergens = [];

    public bool $is_active = true;

    public bool $is_sold_out = false;

    public bool $is_featured = false;

    /** @var list<int> */
    public array $groupIds = [];

    public string $groupToAdd = '';

    public function boot(): void
    {
        $this->authorize('manage-content');
    }

    public function mount(?MenuItem $item = null): void
    {
        if (! $item?->exists) {
            $this->addRow();

            return;
        }

        $this->item = $item;
        $this->name = $item->name;
        $this->menu_category_id = (string) $item->menu_category_id;
        $this->description = (string) $item->description;
        $this->spice_level = (string) $item->spice_level?->value;
        $this->preparation_minutes = (string) $item->preparation_minutes;
        $this->dietary_labels = array_values($item->dietary_labels->map(fn (DietaryLabel $label) => $label->value)->all());
        $this->allergens = array_values($item->allergens->map(fn (Allergen $allergen) => $allergen->value)->all());
        $this->is_active = $item->is_active;
        $this->is_sold_out = $item->is_sold_out;
        $this->is_featured = $item->is_featured;
        $this->groupIds = array_values($item->addOnGroups()->pluck('add_on_groups.id')->all());
        $this->fillRows($item->variants()->get());
        $this->fillWindows($item->schedules()->get());
    }

    public function updatedGroupToAdd(): void
    {
        $id = (int) $this->groupToAdd;

        if ($this->groups()->contains($id) && ! in_array($id, $this->groupIds, true)) {
            $this->groupIds[] = $id;
        }

        $this->groupToAdd = '';
    }

    public function save(SaveMenuItem $saveMenuItem): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'menu_category_id' => ['required', 'integer', Rule::exists(MenuCategory::class, 'id')],
            'description' => ['nullable', 'string', 'max:500'],
            'spice_level' => ['nullable', Rule::enum(SpiceLevel::class)],
            'preparation_minutes' => ['nullable', 'integer', 'between:1,600'],
            'dietary_labels' => ['array'],
            'dietary_labels.*' => ['distinct', Rule::enum(DietaryLabel::class)],
            'allergens' => ['array'],
            'allergens.*' => ['distinct', Rule::enum(Allergen::class)],
            'is_active' => ['boolean'],
            'is_sold_out' => ['boolean'],
            'is_featured' => ['boolean'],
            'groupIds' => ['array'],
            'groupIds.*' => ['integer', 'distinct', Rule::exists(AddOnGroup::class, 'id')],
            'image' => ImageStore::rules(),
            ...$this->rowRules(),
            ...$this->windowRules(),
        ], [
            ...$this->rowMessages(),
            ...$this->windowMessages(),
            'groupIds.*.exists' => 'One of these groups was deleted. Remove it from the list.',
        ], ['menu_category_id' => 'category']);

        $schedules = $this->windowRecords($data['windows']);
        $item = $this->item ?? new MenuItem;

        $this->saveWithImage($item->image_path, 'menu', fn (?string $path) => $saveMenuItem->handle(
            $item,
            [...Arr::except($data, ['rows', 'windows', 'groupIds', 'image']), 'image_path' => $path],
            $this->pricedRows($data['rows']),
            array_map(intval(...), array_values($data['groupIds'])),
            $schedules,
        ));

        Flux::toast(variant: 'success', text: "{$item->name} saved.");
        $this->redirectRoute('admin.dishes', ['category' => $item->menu_category_id], navigate: true);
    }

    public function delete(ImageStore $images): void
    {
        abort_if($this->item === null, 404);

        $this->item->delete();
        $images->delete($this->item->image_path);

        Flux::toast(variant: 'success', text: "{$this->item->name} deleted.");
        $this->redirectRoute('admin.dishes', navigate: true);
    }

    /**
     * @return Collection<int, MenuCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return MenuCategory::query()->orderBy('position')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, AddOnGroup>
     */
    #[Computed]
    public function groups(): Collection
    {
        return AddOnGroup::query()->with('addOns')->orderBy('name')->get();
    }

    public function rendering(View $view): void
    {
        $view->title($this->item === null ? 'Add dish' : 'Edit '.$this->item->name);
    }
}; ?>

<section>
    <x-admin.heading :title="$item ? 'Edit '.$item->name : 'Add dish'">
        <flux:button :href="route('admin.dishes')" icon="arrow-left" wire:navigate>All dishes</flux:button>
    </x-admin.heading>

    <form wire:submit="save" class="grid max-w-2xl gap-10">
        <div class="grid gap-6">
            <flux:input wire:model="name" label="Name" maxlength="100" required />
            <flux:select wire:model="menu_category_id" label="Category" required>
                <flux:select.option value="">Choose a category</flux:select.option>
                @foreach ($this->categories as $category)
                    <flux:select.option value="{{ $category->id }}">{{ $category->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:textarea wire:model="description" label="Description" maxlength="500" rows="3" />
            <x-admin.image-field :$image :current="$item?->thumbnailUrl()" :removing="$removeImage" />
        </div>

        <x-admin.priced-rows :$rows legend="Sizes and prices" description="Every dish needs at least one size. Use one row when there is only one." add="Add size" example="Half plate" />

        <flux:fieldset>
            <flux:legend>Extras</flux:legend>
            <flux:description>Groups of extras guests can choose from, in this order.</flux:description>

            <ul class="mt-4 grid gap-2">
                @foreach ($groupIds as $index => $id)
                    @if ($group = $this->groups->find($id))
                        <li wire:key="group-{{ $id }}" class="flex items-center justify-between gap-3 border-b border-zinc-200 pb-2 dark:border-white/10">
                            <div>
                                <p class="font-medium">{{ $group->name }}</p>
                                <flux:text>{{ $group->rule() }}: {{ $group->addOns->pluck('name')->join(', ') }}</flux:text>
                            </div>
                            <div class="flex shrink-0">
                                <flux:button size="sm" variant="ghost" icon="chevron-up" wire:click="moveRowUp('groupIds', {{ $index }})" :disabled="$loop->first" aria-label="Move {{ $group->name }} up" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeRow('groupIds', {{ $index }})" aria-label="Remove {{ $group->name }}" />
                            </div>
                        </li>
                    @endif
                @endforeach
            </ul>

            <flux:error name="groupIds" />
            @if ($this->groups->except($groupIds)->isNotEmpty())
                <flux:select wire:model.live="groupToAdd" label="Add a group" :field:class="'mt-4'">
                    <flux:select.option value="">Choose a group</flux:select.option>
                    @foreach ($this->groups->except($groupIds) as $group)
                        <flux:select.option value="{{ $group->id }}">{{ $group->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
        </flux:fieldset>

        <div class="grid gap-6">
            <flux:heading size="lg" level="2">Details for guests</flux:heading>
            <div class="grid gap-6 sm:grid-cols-2">
                <flux:select wire:model="spice_level" label="Heat">
                    <flux:select.option value="">Not shown</flux:select.option>
                    @foreach (App\Enums\SpiceLevel::cases() as $level)
                        <flux:select.option value="{{ $level->value }}">{{ $level->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="preparation_minutes" type="number" min="1" max="600" label="Preparation time (minutes)" />
            </div>
            <flux:checkbox.group wire:model="dietary_labels" label="Diet">
                <div class="flex flex-wrap gap-x-5 gap-y-3">
                    @foreach (App\Enums\DietaryLabel::cases() as $label)
                        <flux:checkbox value="{{ $label->value }}" label="{{ $label->label() }}" />
                    @endforeach
                </div>
            </flux:checkbox.group>
            <flux:checkbox.group wire:model="allergens" label="Allergens">
                <div class="flex flex-wrap gap-x-5 gap-y-3">
                    @foreach (App\Enums\Allergen::cases() as $allergen)
                        <flux:checkbox value="{{ $allergen->value }}" label="{{ $allergen->label() }}" />
                    @endforeach
                </div>
            </flux:checkbox.group>
        </div>

        <x-admin.weekly-windows :$windows legend="Serving times" description="Leave this empty to serve the dish whenever the restaurant is open. An end time at or before the start time means the next day." />

        <div class="grid gap-6">
            <flux:heading size="lg" level="2">Visibility</flux:heading>
            <flux:switch wire:model="is_active" align="left" label="Show on the website" />
            <flux:switch wire:model="is_sold_out" align="left" label="Sold out" />
            <flux:switch wire:model="is_featured" align="left" label="Feature on the menu and home page" />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-4">
            <flux:button type="submit" variant="primary">Save dish</flux:button>
            @if ($item)
                <flux:button variant="danger" wire:click="delete" wire:confirm="Delete {{ $item->name }}? This cannot be undone.">Delete dish</flux:button>
            @endif
        </div>
    </form>
</section>
