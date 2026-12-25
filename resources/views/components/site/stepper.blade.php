@props(['quantity', 'name', 'down', 'up', 'min' => 1])

{{-- Plus and minus for a quantity. The two actions are Livewire calls. --}}
<div {{ $attributes->class('inline-flex items-center rounded-lg border-2 border-coal-950') }}>
    <button type="button" wire:click="{{ $down }}" @disabled($quantity <= $min) aria-label="One less {{ $name }}" class="grid size-12 place-items-center hover:bg-coal-950/10 disabled:opacity-40">
        <flux:icon.minus variant="mini" />
    </button>
    <span class="min-w-8 text-center text-lg font-semibold tabular-nums"><span class="sr-only">Quantity </span>{{ $quantity }}</span>
    <button type="button" wire:click="{{ $up }}" @disabled($quantity >= App\Services\Cart::MAX_QUANTITY) aria-label="One more {{ $name }}" class="grid size-12 place-items-center hover:bg-coal-950/10 disabled:opacity-40">
        <flux:icon.plus variant="mini" />
    </button>
</div>
