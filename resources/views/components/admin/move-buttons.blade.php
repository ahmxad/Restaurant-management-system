@props(['id', 'name', 'first' => false, 'last' => false])

<div class="flex">
    <flux:button size="sm" variant="ghost" icon="chevron-up" wire:click="move({{ $id }}, true)" :disabled="$first" aria-label="Move {{ $name }} up" />
    <flux:button size="sm" variant="ghost" icon="chevron-down" wire:click="move({{ $id }}, false)" :disabled="$last" aria-label="Move {{ $name }} down" />
</div>
