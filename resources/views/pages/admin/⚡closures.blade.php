<?php

use App\Concerns\NormalizesInput;
use App\Models\HolidayClosure;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Closures')] class extends Component {
    use NormalizesInput, WithPagination;

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $reason = '';

    public string $starts_on = '';

    public string $ends_on = '';

    public function boot(): void
    {
        $this->authorize('manage-content');
    }

    public function create(): void
    {
        $this->resetExcept('paginators');
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $closure = HolidayClosure::query()->findOrFail($id);

        $this->create();
        $this->editingId = $closure->id;
        $this->reason = $closure->reason;
        $this->starts_on = $closure->starts_on->toDateString();
        $this->ends_on = $closure->ends_on->toDateString();
    }

    public function save(): void
    {
        $data = $this->validate([
            'reason' => ['required', 'string', 'max:100'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ], ['ends_on.after_or_equal' => 'The last day cannot be before the first day.'], [
            'starts_on' => 'first day',
            'ends_on' => 'last day',
        ]);

        HolidayClosure::query()->findOrNew($this->editingId)->fill($data)->save();

        $this->showForm = false;
        Flux::toast(variant: 'success', text: "{$data['reason']} saved.");
    }

    public function delete(int $id): void
    {
        HolidayClosure::query()->findOrFail($id)->delete();

        Flux::toast(variant: 'success', text: 'Closure deleted.');
    }

    /**
     * @return LengthAwarePaginator<int, HolidayClosure>
     */
    #[Computed]
    public function closures(): LengthAwarePaginator
    {
        return HolidayClosure::query()->orderByDesc('starts_on')->orderByDesc('id')->paginate(20);
    }
}; ?>

<section>
    <x-admin.heading title="Closures" description="Whole days when the restaurant stays shut, such as public holidays. Guests see them up to 60 days ahead.">
        <flux:button variant="primary" icon="plus" wire:click="create">Add closure</flux:button>
    </x-admin.heading>

    @if ($this->closures->isEmpty())
        <flux:text class="text-base">No closures are planned.</flux:text>
    @else
        <flux:table :paginate="$this->closures">
            <flux:table.columns>
                <flux:table.column>Reason</flux:table.column>
                <flux:table.column>First day</flux:table.column>
                <flux:table.column>Last day</flux:table.column>
                <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->closures as $closure)
                    <flux:table.row wire:key="closure-{{ $closure->id }}">
                        <flux:table.cell variant="strong">{{ $closure->reason }}</flux:table.cell>
                        <flux:table.cell>{{ $closure->starts_on->format('j F Y') }}</flux:table.cell>
                        <flux:table.cell>{{ $closure->ends_on->format('j F Y') }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <div class="flex justify-end">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $closure->id }})" aria-label="Edit {{ $closure->reason }}" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $closure->id }})" wire:confirm="Delete {{ $closure->reason }}?" aria-label="Delete {{ $closure->reason }}" />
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
                <flux:heading size="lg">{{ $editingId ? 'Edit closure' : 'Add closure' }}</flux:heading>
                <flux:input wire:model="reason" label="Reason" description:trailing="Guests see this, for example Eid holiday." maxlength="100" required />
                <flux:input wire:model="starts_on" type="date" label="First day closed" required />
                <flux:input wire:model="ends_on" type="date" label="Last day closed" required />
                <flux:button type="submit" variant="primary">Save closure</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
