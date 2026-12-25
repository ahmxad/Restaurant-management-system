<?php

use App\Actions\MoveRecord;
use App\Concerns\NormalizesInput;
use App\Concerns\UploadsImage;
use App\Models\MenuCategory;
use App\Services\ImageStore;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Categories')] class extends Component {
    use NormalizesInput, UploadsImage;

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name = '';

    public string $description = '';

    public bool $is_active = true;

    public bool $is_featured = false;

    public function boot(): void
    {
        $this->authorize('manage-content');
    }

    public function create(): void
    {
        $this->reset();
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $category = MenuCategory::query()->findOrFail($id);

        $this->create();
        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->description = (string) $category->description;
        $this->is_active = $category->is_active;
        $this->is_featured = $category->is_featured;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:300'],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'image' => ImageStore::rules(),
        ]);
        unset($data['image']);

        $category = $this->editingId === null
            ? new MenuCategory([
                'slug' => MenuCategory::uniqueSlug($data['name']),
                'position' => (int) MenuCategory::query()->max('position') + 1,
            ])
            : MenuCategory::query()->findOrFail($this->editingId);

        $this->saveWithImage($category->image_path, 'menu', fn (?string $path) => $category->fill([...$data, 'image_path' => $path])->save());

        $this->showForm = false;
        Flux::toast(variant: 'success', text: "{$category->name} saved.");
    }

    public function move(int $id, bool $up, MoveRecord $moveRecord): void
    {
        $moveRecord->handle($this->ordered(), $id, $up);
    }

    public function delete(int $id, ImageStore $images): void
    {
        $category = MenuCategory::query()->findOrFail($id);

        if ($category->items()->exists()) {
            Flux::toast(variant: 'danger', text: "{$category->name} still has dishes. Move or delete them first.");

            return;
        }

        $category->delete();
        $images->delete($category->image_path);

        Flux::toast(variant: 'success', text: "{$category->name} deleted.");
    }

    /**
     * @return Collection<int, MenuCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return $this->ordered()->withCount('items')->get();
    }

    /**
     * @return Builder<MenuCategory>
     */
    private function ordered(): Builder
    {
        return MenuCategory::query()->orderBy('position')->orderBy('name');
    }
}; ?>

<section>
    <x-admin.heading title="Categories" description="Menu sections, in the order guests see them. A section without a visible dish stays off the website.">
        <flux:button variant="primary" icon="plus" wire:click="create">Add category</flux:button>
    </x-admin.heading>

    @if ($this->categories->isEmpty())
        <flux:text class="text-base">There are no categories yet. Add one before you add dishes.</flux:text>
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Name</flux:table.column>
                <flux:table.column>Dishes</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column>Order</flux:table.column>
                <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->categories as $category)
                    <flux:table.row wire:key="category-{{ $category->id }}">
                        <flux:table.cell variant="strong">{{ $category->name }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:link :href="route('admin.dishes', ['category' => $category->id])" wire:navigate>{{ $category->items_count }}</flux:link>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if (! $category->is_active)
                                <flux:badge size="sm">Hidden</flux:badge>
                            @elseif ($category->is_featured)
                                <flux:badge size="sm" color="amber">On home page</flux:badge>
                            @else
                                Shown
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <x-admin.move-buttons :id="$category->id" :name="$category->name" :first="$loop->first" :last="$loop->last" />
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <div class="flex justify-end">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $category->id }})" aria-label="Edit {{ $category->name }}" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $category->id }})" wire:confirm="Delete {{ $category->name }}?" aria-label="Delete {{ $category->name }}" />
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
                <flux:heading size="lg">{{ $editingId ? 'Edit category' : 'Add category' }}</flux:heading>
                <flux:input wire:model="name" label="Name" maxlength="100" required />
                <flux:textarea wire:model="description" label="Description" maxlength="300" rows="3" />
                <x-admin.image-field :$image :current="$this->categories->find($editingId)?->thumbnailUrl()" :removing="$removeImage" />
                <flux:switch wire:model="is_active" align="left" label="Show on the website" />
                <flux:switch wire:model="is_featured" align="left" label="Feature on the home page" />
                <flux:button type="submit" variant="primary">Save category</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
