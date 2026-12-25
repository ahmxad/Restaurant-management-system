@props(['rows', 'ingredients', 'price' => false])

@inject('restaurant', 'App\Models\RestaurantSettings')

{{-- Rows of ingredient and quantity, with a price for purchases. The component has addRow() and the EditsLists concern. --}}
<div class="grid gap-4">
    @foreach ($rows as $index => $row)
        @php($unit = $ingredients->find((int) $row['ingredient_id'])?->unit)
        <div wire:key="row-{{ $index }}" class="grid gap-3 border-b border-zinc-200 pb-4 dark:border-white/10">
            <flux:select wire:model.live="rows.{{ $index }}.ingredient_id" label="Ingredient {{ $loop->iteration }}">
                <flux:select.option value="">Choose</flux:select.option>
                @foreach ($ingredients as $ingredient)
                    <flux:select.option value="{{ $ingredient->id }}">{{ $ingredient->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="flex items-start gap-3">
                <flux:input wire:model="rows.{{ $index }}.quantity" type="number" min="1" label="Quantity{{ $unit ? ' ('.Str::lower($unit->label()).')' : '' }}" />
                @if ($price)
                    <flux:input wire:model="rows.{{ $index }}.price" label="Price{{ $unit ? ' '.$unit->priceLabel() : '' }} ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" />
                @endif
                <flux:button variant="ghost" icon="trash" class="mt-7" wire:click="removeRow('rows', {{ $index }})" aria-label="Remove ingredient {{ $loop->iteration }}" />
            </div>
        </div>
    @endforeach
    <flux:error name="rows" />
    <div><flux:button size="sm" icon="plus" wire:click="addRow">Add ingredient</flux:button></div>
</div>
