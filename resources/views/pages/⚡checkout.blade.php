<?php

use App\Actions\PlaceOrder;
use App\Concerns\NormalizesInput;
use App\Enums\DiscountKind;
use App\Enums\OrderType;
use App\Models\Coupon;
use App\Models\DeliveryZone;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderDiscount;
use App\Models\RestaurantSettings;
use App\Services\Cart;
use App\Services\OpeningSchedule;
use App\Services\OrderLine;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use NormalizesInput;

    #[Locked]
    public string $key = '';

    /** The total on the guest's screen, so a price change is never charged without being seen. */
    #[Locked]
    public int $shownTotal = 0;

    public string $type = 'pickup';

    public string $customer_name = '';

    public string $customer_phone = '';

    public string $delivery_zone_id = '';

    public string $delivery_address = '';

    public string $dining_table_id = '';

    public string $slot = '';

    public string $note = '';

    public string $couponCode = '';

    /** The code that lowers the shown total */
    #[Locked]
    public string $usedCoupon = '';

    public function mount(Cart $cart): void
    {
        if ($cart->count() === 0) {
            $this->redirectRoute('cart');

            return;
        }

        // A guest who scanned the code on a table orders to that table.
        $table = DiningTable::forCode(session('table.token'));

        if ($table !== null && $this->isOpen()) {
            $this->type = OrderType::DineIn->value;
            $this->dining_table_id = (string) $table->id;
        }

        // A late request can bring an ordered cart back. A new key makes sure that the next order is not mistaken for the old one.
        $this->key = Order::query()->withToken($cart->key())->exists() ? $cart->renewKey() : $cart->key();
    }

    public function useCoupon(): void
    {
        $this->resetErrorBag('coupon');
        $code = Coupon::normalize($this->couponCode);

        // Slow enough that codes cannot be guessed.
        if (! RateLimiter::attempt('coupon:'.request()->ip(), 20, fn () => true, 600)) {
            $this->addError('coupon', 'Too many tries. Wait a few minutes.');

            return;
        }

        $coupon = Coupon::query()->where('code', $code)->first();
        $problem = $coupon === null ? Coupon::UNKNOWN : $coupon->problem($this->subtotal());

        if ($problem !== null) {
            $this->addError('coupon', $problem);

            return;
        }

        $this->usedCoupon = $code;
        $this->couponCode = '';
    }

    public function removeCoupon(): void
    {
        $this->resetErrorBag('coupon');
        $this->usedCoupon = '';
    }

    public function place(Cart $cart, PlaceOrder $placeOrder): void
    {
        $this->resetErrorBag();

        $data = $this->validate([
            'type' => ['required', Rule::enum(OrderType::class)],
            'customer_name' => ['required', 'string', 'max:100'],
            'customer_phone' => ['required', 'regex:'.RestaurantSettings::PHONE_PATTERN],
            'delivery_zone_id' => ['nullable', 'required_if:type,delivery', 'integer'],
            'delivery_address' => ['nullable', 'required_if:type,delivery', 'string', 'max:250'],
            'dining_table_id' => ['nullable', 'required_if:type,dine_in', 'integer'],
            'slot' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'customer_name.required' => 'Enter your name.',
            'customer_phone.required' => 'Enter a phone number, so we can reach you about the order.',
            'customer_phone.regex' => 'Enter a phone number such as 0300 0000000.',
            'delivery_zone_id.required_if' => 'Choose your area.',
            'delivery_address.required_if' => 'Enter the address for the delivery.',
            'dining_table_id.required_if' => 'Choose your table.',
        ]);

        // A typed code that was not used yet changes the total, so the guest looks at it first.
        if (trim($this->couponCode) !== '') {
            $this->useCoupon();
            throw_if($this->usedCoupon !== '' && $this->couponCode === '', ValidationException::withMessages(['cart' => 'Your code is used. Check the new total and place the order.']));

            return;
        }

        // Generous, because everyone in the dining room shares one address.
        if (! RateLimiter::attempt('checkout:'.request()->ip(), 30, fn () => true, 600)) {
            throw ValidationException::withMessages(['cart' => 'Too many orders from this connection. Wait a few minutes, or call us.']);
        }

        $placeOrder->handle($this->key, [
            'type' => OrderType::from($data['type']),
            'customer_name' => $data['customer_name'],
            'customer_phone' => $data['customer_phone'],
            'delivery_zone_id' => $data['delivery_zone_id'] === null ? null : (int) $data['delivery_zone_id'],
            'delivery_address' => $data['delivery_address'],
            'dining_table_id' => $data['dining_table_id'] === null ? null : (int) $data['dining_table_id'],
            'slot' => $data['slot'] === null ? null : (int) $data['slot'],
            'note' => $data['note'],
            'coupon' => $this->usedCoupon,
        ], $cart->selections(), $this->shownTotal);

        // Another tab may have started a new cart since this one was sent.
        if ($cart->key() === $this->key) {
            $cart->clear();
        }

        session(['placed_order_token' => $this->key]);
        $this->redirectRoute('order.placed');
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
     * @return EloquentCollection<int, DeliveryZone>
     */
    #[Computed]
    public function zones(): EloquentCollection
    {
        return DeliveryZone::query()->active()->get();
    }

    /**
     * @return EloquentCollection<int, DiningTable>
     */
    #[Computed]
    public function tables(): EloquentCollection
    {
        return DiningTable::query()->active()->get();
    }

    #[Computed]
    public function isOpen(): bool
    {
        $schedule = app(OpeningSchedule::class);

        return $schedule->isOpenAt($schedule->now());
    }

    /**
     * Times to choose from, grouped by day. Livewire already uses the name "slots" for its own property.
     *
     * @return array<string, array<int, CarbonImmutable>>
     */
    #[Computed]
    public function times(): array
    {
        $schedule = app(OpeningSchedule::class);
        $today = $schedule->now();
        $days = [];

        foreach ($schedule->slots() as $key => $slot) {
            $day = match (true) {
                $slot->isSameDay($today) => 'Today',
                $slot->isSameDay($today->addDay()) => 'Tomorrow',
                default => $slot->format('l j F'),
            };
            $days[$day][$key] = $slot;
        }

        return $days;
    }

    public function subtotal(): int
    {
        return (int) $this->lines()->sum(fn (OrderLine $line) => $line->total());
    }

    /**
     * Get the delivery fee, or nothing until an area is chosen.
     */
    public function fee(): ?int
    {
        return $this->type === OrderType::Delivery->value ? $this->zones()->find((int) $this->delivery_zone_id)?->fee : null;
    }

    /**
     * @return list<OrderDiscount>
     */
    public function discounts(): array
    {
        $coupon = $this->usedCoupon === '' ? null : Coupon::query()->where('code', $this->usedCoupon)->first();

        return $coupon === null ? [] : [new OrderDiscount(['kind' => DiscountKind::Coupon, 'label' => $coupon->code, 'amount' => $coupon->amountFor($this->subtotal())])];
    }

    public function rendering(View $view): void
    {
        $this->shownTotal = $this->subtotal() + (int) $this->fee() - array_sum(array_column($this->discounts(), 'amount'));
        $view->layout('layouts::public', ['title' => 'Checkout']);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<div>
    <x-site.page-header title="Checkout">
        <x-site.status class="text-saffron-300" />
    </x-site.page-header>

    <div class="ground-parchment pt-12 pb-20 lg:pt-16 lg:pb-32">
        <form wire:submit="place" class="shell grid gap-12 lg:grid-cols-[minmax(0,1fr)_24rem] lg:gap-16">
            <div class="grid max-w-2xl content-start gap-10">
                <flux:radio.group wire:model.live="type" label="How would you like it?">
                    @if ($this->zones->isNotEmpty())
                        <flux:radio value="delivery" label="Delivery" description="Brought to your address." />
                    @endif
                    <flux:radio value="pickup" label="Pickup" :description="$restaurant->fullAddress() ? 'Collect it at '.$restaurant->fullAddress().'.' : 'Collect it at the restaurant.'" />
                    @if ($this->isOpen && $this->tables->isNotEmpty())
                        <flux:radio value="dine_in" label="At my table" description="You are already in the restaurant." />
                    @endif
                </flux:radio.group>

                @if ($type === OrderType::Delivery->value)
                    <div wire:key="delivery" class="grid gap-6">
                        <flux:select wire:model.live="delivery_zone_id" label="Area" required>
                            <flux:select.option value="">Choose your area</flux:select.option>
                            @foreach ($this->zones as $zone)
                                <flux:select.option value="{{ $zone->id }}">{{ $zone->name }}: delivery {{ $restaurant->formatMoney($zone->fee) }}{{ $zone->minimum_order > 0 ? ', orders from '.$restaurant->formatMoney($zone->minimum_order) : '' }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:textarea wire:model="delivery_address" label="Address" rows="2" maxlength="250" autocomplete="street-address" placeholder="House, street and a landmark" required />
                    </div>
                @elseif ($type === OrderType::DineIn->value)
                    <flux:select wire:key="table" wire:model="dining_table_id" label="Table" required>
                        <flux:select.option value="">Choose your table</flux:select.option>
                        @foreach ($this->tables as $table)
                            <flux:select.option value="{{ $table->id }}">{{ $table->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif

                @if ($type === OrderType::DineIn->value)
                    <flux:error name="slot" />
                @elseif (! $this->isOpen && $this->times === [])
                    <p class="text-lg font-semibold">We are not taking orders at the moment.</p>
                @else
                    <flux:select wire:key="slot" wire:model="slot" label="When" :required="! $this->isOpen">
                        <flux:select.option value="">{{ $this->isOpen ? 'As soon as possible' : 'Choose a time' }}</flux:select.option>
                        @foreach ($this->times as $day => $times)
                            <optgroup label="{{ $day }}">
                                @foreach ($times as $value => $time)
                                    <flux:select.option value="{{ $value }}">{{ $day }}, {{ App\Services\OpeningSchedule::formatTime($time) }}</flux:select.option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </flux:select>
                @endif

                <div class="grid items-start gap-6 sm:grid-cols-2">
                    <flux:input wire:model="customer_name" label="Name" maxlength="100" autocomplete="name" required />
                    <flux:input wire:model="customer_phone" type="tel" label="Phone" maxlength="21" autocomplete="tel" required />
                </div>
                <flux:textarea wire:model="note" label="Note for the kitchen (optional)" rows="2" maxlength="500" />
            </div>

            <section aria-labelledby="summary" class="self-start rounded-lg bg-parchment-200 p-6 lg:sticky lg:top-28">
                <h2 id="summary" class="font-display text-display-sm">Your order</h2>
                <ul class="mt-5 grid gap-3 border-b border-coal-950/20 pb-5">
                    @foreach ($this->lines as $id => $line)
                        <li wire:key="line-{{ $id }}" class="flex justify-between gap-6">
                            <div>
                                <p class="text-lg font-medium">{{ $line->quantity }} × {{ $line->item->name }}</p>
                                <p class="text-ash-on-parchment">{{ collect([$line->variant->name])->concat($line->addOns->pluck('name'))->join(', ') }}</p>
                            </div>
                            <p class="text-lg tabular-nums">{{ $restaurant->formatMoney($line->total()) }}</p>
                        </li>
                    @endforeach
                </ul>
                <x-site.totals :subtotal="$this->subtotal()" :fee="$this->fee()" :discounts="$this->discounts()" :total="$this->shownTotal" class="mt-5" />
                @if ($usedCoupon)
                    <button type="button" wire:click="removeCoupon" class="link-draw mt-2 py-2 font-medium">Remove the code {{ $usedCoupon }}</button>
                @else
                    <div class="mt-5 flex items-end gap-3">
                        <flux:input wire:model="couponCode" wire:keydown.enter.prevent="useCoupon" label="Coupon code (optional)" maxlength="30" autocomplete="off" />
                        <flux:button wire:click="useCoupon">Use</flux:button>
                    </div>
                @endif
                <flux:error name="coupon" />
                <p class="mt-4">Payment: {{ Str::lower(App\Enums\PaymentMethod::for(OrderType::tryFrom($type) ?? OrderType::Pickup)->label()) }}.</p>

                @error('cart')
                    <p role="alert" class="mt-4 text-lg font-semibold text-chilli-700">{{ $message }}</p>
                @else
                    @if ($errors->any())
                        <p role="alert" class="mt-4 text-lg font-semibold text-chilli-700">Some details need your attention. Check the marked fields.</p>
                    @endif
                @enderror
                <flux:button type="submit" variant="primary" class="mt-6 h-14! w-full text-lg!">Place order</flux:button>
                <p class="mt-4 text-ash-on-parchment">{{ $restaurant->name }} is fictional. No food will be cooked, so please do not enter real personal details.</p>
                <a href="{{ route('cart') }}" class="link-draw mt-2 inline-block py-2 text-lg font-medium">Change your order</a>
            </section>
        </form>
    </div>
</div>
