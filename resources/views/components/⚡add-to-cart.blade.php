<?php

use App\Models\AddOnGroup;
use App\Models\MenuItem;
use App\Services\Cart;
use App\Services\OrderPricing;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public MenuItem $item;

    public string $variantId = '';

    /** @var array<int, mixed> Chosen extras by group: one ID for a single choice, otherwise a list */
    public array $choices = [];

    public int $quantity = 1;

    public bool $added = false;

    public function mount(): void
    {
        $this->variantId = (string) $this->item->variants->firstWhere('is_available', true)?->id;
        $this->choices = $this->item->addOnGroups
            ->mapWithKeys(fn (AddOnGroup $group) => [$group->id => $group->isSingleChoice() ? '' : []])
            ->all();
    }

    public function updated(): void
    {
        $this->added = false;
        $this->resetErrorBag();
    }

    public function changeQuantity(int $change): void
    {
        $this->quantity = max(1, min(Cart::MAX_QUANTITY, $this->quantity + $change));
        $this->added = false;
    }

    public function add(Cart $cart): void
    {
        $this->added = false;

        // The size must be one of this dish, although any size on the menu could be ordered from its own page.
        abort_unless($this->item->variants()->whereKey((int) $this->variantId)->exists(), 404);

        $cart->add((int) $this->variantId, $this->addOnIds(), $this->quantity);

        $this->added = true;
        $this->quantity = 1;
        $this->dispatch('cart-updated', count: $cart->count());
    }

    public function total(): int
    {
        return (int) app(OrderPricing::class)->lines([[
            'variant_id' => (int) $this->variantId,
            'add_on_ids' => $this->addOnIds(),
            'quantity' => $this->quantity,
        ]])->first()?->total();
    }

    /**
     * @return list<int>
     */
    private function addOnIds(): array
    {
        return array_values(collect($this->choices)->flatten()->filter()->map(fn (mixed $id) => (int) $id)->unique()->all());
    }

    public function rendering(): void
    {
        $this->item->loadMissing(['category', 'variants', 'schedules', 'addOnGroups.addOns']);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')
@inject('schedule', 'App\Services\OpeningSchedule')

@php
    $availability = $item->availabilityAt($schedule->now());
    $soldOut = $availability === App\Enums\ItemAvailability::SoldOut;
    $row = 'flex min-h-12 items-center justify-between gap-6 border-b border-coal-950/20 py-2.5';
    $input = 'size-5 shrink-0 accent-chilli-700';
@endphp

<form wire:submit="add" class="mt-10">
    <fieldset @disabled($soldOut)>
        <legend class="font-display text-display-sm">Sizes and prices</legend>
        <div class="mt-3 text-xl">
            @foreach ($item->variants as $variant)
                <label wire:key="variant-{{ $variant->id }}" class="{{ $row }}">
                    <span class="flex items-center gap-3">
                        @unless (config('app.static_site'))
                            <input type="radio" wire:model.live="variantId" name="variant" value="{{ $variant->id }}" @disabled(! $variant->is_available) class="{{ $input }}">
                        @endunless
                        <span>
                            {{ $variant->name }}
                            @unless ($variant->is_available)<span class="ms-2 text-base font-semibold text-chilli-700">Sold out</span>@endunless
                        </span>
                    </span>
                    <span class="font-semibold whitespace-nowrap tabular-nums">{{ $restaurant->formatMoney($variant->price) }}</span>
                </label>
            @endforeach
        </div>
    </fieldset>

    @foreach ($item->addOnGroups as $group)
        <fieldset wire:key="group-{{ $group->id }}" @disabled($soldOut) aria-describedby="rule-{{ $group->id }}" class="mt-10">
            <legend class="font-display text-display-sm">{{ $group->name }}</legend>
            <p id="rule-{{ $group->id }}" class="text-ash-on-parchment">{{ $group->rule() }}</p>
            <div class="mt-3 text-lg">
                @foreach ($group->addOns as $addOn)
                    <label wire:key="add-on-{{ $addOn->id }}" class="{{ $row }}">
                        <span class="flex items-center gap-3">
                            @unless (config('app.static_site'))
                                <input type="{{ $group->isSingleChoice() ? 'radio' : 'checkbox' }}" wire:model.live="choices.{{ $group->id }}" name="choices-{{ $group->id }}" value="{{ $addOn->id }}" @disabled(! $addOn->is_available) class="{{ $input }}">
                            @endunless
                            <span>
                                {{ $addOn->name }}
                                @unless ($addOn->is_available)<span class="ms-2 text-base font-semibold text-chilli-700">Sold out</span>@endunless
                            </span>
                        </span>
                        <span class="whitespace-nowrap tabular-nums">{{ $addOn->price > 0 ? '+ '.$restaurant->formatMoney($addOn->price) : 'No extra charge' }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endforeach

    <section aria-label="Ordering" class="mt-10 rounded-lg bg-parchment-200 p-6">
        @if (config('app.static_site'))
            <p class="text-lg font-semibold">Ordering is switched off in this preview</p>
            <p class="mt-1 text-lg">It needs the server. <a href="{{ route('project') }}" class="font-semibold underline underline-offset-4">See how an order works</a></p>
        @elseif ($soldOut)
            <p class="text-lg font-semibold">{{ $availability->label() }}</p>
            <p class="mt-1 text-lg">This dish cannot be ordered until it is back.</p>
        @else
            @if ($availability === App\Enums\ItemAvailability::OutsideSchedule)
                <p class="text-lg font-semibold">{{ $availability->label() }}</p>
                <p class="mt-1 mb-5 text-lg">You can order it now for a later time. Choose a time when it is served at checkout.</p>
            @endif

            <div class="flex flex-wrap items-center gap-4">
                <x-site.stepper :$quantity :name="$item->name" down="changeQuantity(-1)" up="changeQuantity(1)" />
                <flux:button type="submit" variant="primary" class="h-14! grow px-7! text-lg!">Add to order, {{ $restaurant->formatMoney($this->total()) }}</flux:button>
            </div>

            <div role="status" class="text-lg">
                @if ($added)
                    <p class="mt-4 font-semibold">Added. <a href="{{ route('cart') }}" class="underline underline-offset-4">See your order</a></p>
                @endif
            </div>
            @error('cart')
                <p role="alert" class="mt-4 text-lg font-semibold text-chilli-700">{{ $message }}</p>
            @enderror

            @if ($availability === App\Enums\ItemAvailability::Available)
                <x-site.status class="mt-5 text-lg" />
                @if ($restaurant->phone)
                    <a href="{{ $restaurant->phoneUri() }}" class="link-draw mt-2 inline-block py-2 text-lg font-medium">Call to order</a>
                @endif
            @endif
        @endif
    </section>
</form>
