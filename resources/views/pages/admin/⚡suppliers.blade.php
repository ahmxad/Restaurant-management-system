<?php

use App\Concerns\NormalizesInput;
use App\Models\Supplier;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Suppliers')] class extends Component {
    use NormalizesInput, WithPagination;

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $note = '';

    public function boot(): void
    {
        $this->authorize('manage-inventory');
    }

    public function create(): void
    {
        $this->resetExcept('paginators');
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $supplier = Supplier::query()->findOrFail($id);

        $this->create();
        $this->editingId = $supplier->id;
        $this->name = $supplier->name;
        $this->phone = (string) $supplier->phone;
        $this->email = (string) $supplier->email;
        $this->note = (string) $supplier->note;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique(Supplier::class)->ignore($this->editingId)],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:200'],
            'note' => ['nullable', 'string', 'max:250'],
        ]);

        $supplier = Supplier::query()->findOrNew($this->editingId);
        $supplier->fill($data)->save();

        $this->showForm = false;
        Flux::toast(variant: 'success', text: "{$supplier->name} saved.");
    }

    public function delete(int $id): void
    {
        $supplier = Supplier::query()->findOrFail($id);

        if ($supplier->purchaseOrders()->exists()) {
            Flux::toast(variant: 'danger', text: "{$supplier->name} has purchase orders, so it stays.");

            return;
        }

        $supplier->delete();
        Flux::toast(variant: 'success', text: "{$supplier->name} deleted.");
    }

    /**
     * @return LengthAwarePaginator<int, Supplier>
     */
    #[Computed]
    public function suppliers(): LengthAwarePaginator
    {
        return Supplier::query()->orderBy('name')->paginate(25);
    }
}; ?>

<section>
    <x-admin.heading title="Suppliers" description="Who you buy ingredients from.">
        <flux:button variant="primary" icon="plus" wire:click="create">Add supplier</flux:button>
    </x-admin.heading>

    @if ($this->suppliers->isEmpty())
        <flux:text class="text-base">There are no suppliers yet.</flux:text>
    @else
        <flux:table :paginate="$this->suppliers">
            <flux:table.columns>
                <flux:table.column>Supplier</flux:table.column>
                <flux:table.column>Phone</flux:table.column>
                <flux:table.column>Email</flux:table.column>
                <flux:table.column>Note</flux:table.column>
                <flux:table.column align="end">Actions</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->suppliers as $supplier)
                    <flux:table.row wire:key="supplier-{{ $supplier->id }}">
                        <flux:table.cell variant="strong">{{ $supplier->name }}</flux:table.cell>
                        <flux:table.cell>{{ $supplier->phone }}</flux:table.cell>
                        <flux:table.cell>{{ $supplier->email }}</flux:table.cell>
                        <flux:table.cell class="min-w-48 whitespace-normal">{{ $supplier->note }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <div class="flex justify-end">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $supplier->id }})" aria-label="Edit {{ $supplier->name }}" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $supplier->id }})" wire:confirm="Delete {{ $supplier->name }}?" aria-label="Delete {{ $supplier->name }}" />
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
                <flux:heading size="lg">{{ $editingId ? 'Edit supplier' : 'Add supplier' }}</flux:heading>
                <flux:input wire:model="name" label="Name" maxlength="100" required />
                <flux:input wire:model="phone" type="tel" label="Phone (optional)" maxlength="30" />
                <flux:input wire:model="email" type="email" label="Email (optional)" maxlength="200" />
                <flux:input wire:model="note" label="Note (optional)" maxlength="250" />
                <flux:button type="submit" variant="primary">Save supplier</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
