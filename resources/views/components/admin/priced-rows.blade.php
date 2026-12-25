@props(['rows', 'legend', 'description', 'add', 'example'])

@inject('restaurant', 'App\Models\RestaurantSettings')

{{-- For components that use the EditsPricedRows concern. --}}
<flux:fieldset>
    <flux:legend>{{ $legend }}</flux:legend>
    <flux:description>{{ $description }}</flux:description>

    <div class="mt-4 grid gap-4">
        @foreach ($rows as $index => $row)
            <div wire:key="row-{{ $index }}" class="grid grid-cols-[minmax(0,1fr)_7rem] items-start gap-3 border-b border-zinc-200 pb-4 dark:border-white/10">
                <flux:input wire:model="rows.{{ $index }}.name" label="Name" maxlength="100" placeholder="{{ $example }}" />
                <flux:input wire:model="rows.{{ $index }}.price" label="Price ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" />
                <flux:checkbox wire:model="rows.{{ $index }}.is_available" label="Available" class="self-center" />
                <div class="flex justify-end">
                    <flux:button size="sm" variant="ghost" icon="chevron-up" wire:click="moveRowUp('rows', {{ $index }})" :disabled="$loop->first" aria-label="Move row {{ $loop->iteration }} up" />
                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeRow('rows', {{ $index }})" aria-label="Remove row {{ $loop->iteration }}" />
                </div>
            </div>
        @endforeach
    </div>

    <flux:error name="rows" />
    <flux:button size="sm" icon="plus" wire:click="addRow" class="mt-4">{{ $add }}</flux:button>
</flux:fieldset>
