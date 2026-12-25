<?php

use App\Services\Cart;
use App\Services\OpeningSchedule;
use App\Services\OrderLine;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public function setQuantity(string $line, int $quantity, Cart $cart): void
    {
        $cart->setQuantity($line, $quantity);
        $this->dispatch('cart-updated', count: $cart->count());
    }

    /**
     * @return Collection<string, OrderLine>
     */
    #[Computed]
    public function lines(): Collection
    {
        return app(Cart::class)->lines();
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function problems(): array
    {
        $now = app(OpeningSchedule::class)->now();

        return $this->lines()->map(fn (OrderLine $line) => $line->problem($now))->filter()->all();
    }

    public function rendering(View $view): void
    {
        $view->layout('layouts::public', ['title' => 'Your order']);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<div>
    <x-site.page-header title="Your order" />

    <div class="ground-parchment pt-12 pb-20 lg:pt-16 lg:pb-32">
        <div class="shell">
            @if ($this->lines->isEmpty())
                <h2 class="font-display text-display-sm">Nothing here yet</h2>
                <p class="mt-3 max-w-[48ch] text-lg text-ash-on-parchment">Open a dish, choose a size and add it to your order.</p>
                <x-site.button :href="route('menu')" variant="coal" class="mt-6">See the menu</x-site.button>
            @else
                <div class="grid gap-12 lg:grid-cols-[minmax(0,1fr)_22rem] lg:gap-16">
                    <ul>
                        @foreach ($this->lines as $id => $line)
                            <li wire:key="line-{{ $id }}" class="grid grid-cols-[5rem_minmax(0,1fr)] gap-x-5 border-b border-coal-950/20 py-6 first:pt-0 sm:grid-cols-[7rem_minmax(0,1fr)]">
                                <x-site.menu-photo :item="$line->item" thumbnail class="aspect-square w-full rounded-lg" />
                                <div>
                                    <div class="flex flex-wrap items-baseline justify-between gap-x-6">
                                        <h2 class="font-display text-3xl leading-none">
                                            <a href="{{ route('menu.item', [$line->item->category, $line->item]) }}">{{ $line->item->name }}</a>
                                        </h2>
                                        <p class="text-lg font-semibold tabular-nums">{{ $restaurant->formatMoney($line->total()) }}</p>
                                    </div>
                                    <p class="mt-2 text-lg">{{ $line->variant->name }}</p>
                                    @if ($line->addOns->isNotEmpty())
                                        <p class="text-ash-on-parchment">{{ $line->addOns->pluck('name')->join(', ') }}</p>
                                    @endif
                                    @if ($problem = $this->problems[$id] ?? null)
                                        <p class="mt-2 font-semibold text-chilli-700">{{ $problem }} Remove it to go on.</p>
                                    @endif
                                    <div class="mt-4 flex items-center gap-5">
                                        <x-site.stepper :quantity="$line->quantity" :name="$line->item->name" down="setQuantity('{{ $id }}', {{ $line->quantity - 1 }})" up="setQuantity('{{ $id }}', {{ $line->quantity + 1 }})" />
                                        <button type="button" wire:click="setQuantity('{{ $id }}', 0)" aria-label="Remove {{ $line->item->name }}" class="link-draw min-h-11 py-2 font-medium">Remove</button>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <section aria-label="Summary" class="self-start rounded-lg bg-parchment-200 p-6 lg:sticky lg:top-28">
                        <x-site.totals :subtotal="$this->lines->sum(fn ($line) => $line->total())" />
                        <p class="mt-3 text-ash-on-parchment">A delivery fee may be added at checkout.</p>
                        @if ($this->problems === [])
                            <x-site.button :href="route('checkout')" class="mt-6 w-full">Go to checkout</x-site.button>
                        @else
                            <p role="alert" class="mt-6 font-semibold text-chilli-700">Fix the marked dishes before checkout.</p>
                        @endif
                        <a href="{{ route('menu') }}" class="link-draw mt-4 inline-block py-2 text-lg font-medium">Add more dishes</a>
                    </section>
                </div>
            @endif
        </div>
    </div>
</div>
