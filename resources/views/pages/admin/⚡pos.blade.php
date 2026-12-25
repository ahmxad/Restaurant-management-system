<?php

use App\Actions\PlaceOrder;
use App\Actions\RecordPayment;
use App\Concerns\NormalizesInput;
use App\Enums\ItemAvailability;
use App\Enums\OrderChannel;
use App\Enums\OrderType;
use App\Enums\Tender;
use App\Models\AddOnGroup;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantSettings;
use App\Models\User;
use App\Services\Cart;
use App\Services\OpeningSchedule;
use App\Services\OrderLine;
use App\Services\OrderPricing;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('New order')] class extends Component {
    use NormalizesInput;

    public string $search = '';

    public string $categoryId = '';

    /** The dish whose sizes and extras are being chosen */
    #[Locked]
    public ?int $itemId = null;

    public bool $showChoices = false;

    public string $variantId = '';

    /** @var array<int, mixed> Chosen extras by group: one ID for a single choice, otherwise a list */
    public array $choices = [];

    public string $type = 'pickup';

    public string $channel = 'counter';

    public string $customer_name = '';

    public string $customer_phone = '';

    public string $delivery_zone_id = '';

    public string $delivery_address = '';

    public string $dining_table_id = '';

    public string $slot = '';

    public string $note = '';

    public string $coupon = '';

    public string $points = '';

    public string $discount = '';

    public string $discount_reason = '';

    /** "later" or how the guest pays now */
    public string $payment = 'cash';

    public string $received = '';

    #[Locked]
    public int $shownTotal = 0;

    #[Locked]
    public ?int $placedId = null;

    public function boot(): void
    {
        $this->authorize('use-pos');
    }

    /**
     * The POS cart is in the session like a guest's, so a reload does not lose the order.
     */
    private function ticket(): Cart
    {
        return new Cart(app(OrderPricing::class), app(OpeningSchedule::class), 'pos', 200);
    }

    /**
     * Add a dish at once, or ask first when there is something to choose.
     */
    public function pick(int $itemId): void
    {
        $this->resetErrorBag();
        $this->placedId = null;
        $item = $this->menu()->find($itemId) ?? abort(404);

        if ($item->variants->count() === 1 && $item->addOnGroups->isEmpty()) {
            $this->ticket()->add($item->variants->sole()->id, [], 1);

            return;
        }

        $this->itemId = $item->id;
        $this->variantId = (string) $item->variants->firstWhere('is_available', true)?->id;
        $this->choices = $item->addOnGroups
            ->mapWithKeys(fn (AddOnGroup $group) => [$group->id => $group->isSingleChoice() ? '' : []])
            ->all();
        $this->showChoices = true;
    }

    public function addChosen(): void
    {
        $this->resetErrorBag();
        $item = $this->menu()->find($this->itemId) ?? abort(404);
        abort_unless($item->variants->contains('id', (int) $this->variantId), 404);

        $addOnIds = array_values(collect($this->choices)->flatten()->filter()->map(fn (mixed $id) => (int) $id)->unique()->all());
        $this->ticket()->add((int) $this->variantId, $addOnIds, 1);

        $this->showChoices = false;
    }

    public function setQuantity(string $id, int $quantity): void
    {
        $this->ticket()->setQuantity($id, $quantity);
    }

    public function startOver(): void
    {
        $this->ticket()->clear();
        $this->reset();
        $this->resetErrorBag();
    }

    public function place(PlaceOrder $placeOrder, RecordPayment $recordPayment, RestaurantSettings $settings, #[CurrentUser] User $user): void
    {
        $this->resetErrorBag();
        $money = ['nullable', 'regex:'.$settings->pricePattern()];

        $data = $this->validate([
            'type' => ['required', Rule::enum(OrderType::class)],
            'channel' => ['required', Rule::in([OrderChannel::Counter->value, OrderChannel::Phone->value])],
            'customer_name' => ['nullable', 'required_if:channel,phone', 'required_if:type,delivery', 'string', 'max:100'],
            'customer_phone' => ['nullable', 'required_if:channel,phone', 'required_if:type,delivery', 'regex:'.RestaurantSettings::PHONE_PATTERN],
            'delivery_zone_id' => ['nullable', 'required_if:type,delivery', 'integer'],
            'delivery_address' => ['nullable', 'required_if:type,delivery', 'string', 'max:250'],
            'dining_table_id' => ['nullable', 'required_if:type,dine_in', 'integer'],
            'slot' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'coupon' => ['nullable', 'string', 'max:30'],
            'points' => ['nullable', 'integer', 'between:0,1000000'],
            'discount' => $money,
            'discount_reason' => ['nullable', 'string', 'max:150'],
            'payment' => ['required', Rule::in(['later', ...array_column(Tender::cases(), 'value')])],
            'received' => $money,
        ], [
            'customer_name.required_if' => 'Enter the name of the guest.',
            'customer_phone.required_if' => 'Enter the phone number of the guest.',
            'customer_phone.regex' => 'Enter a phone number such as 0300 0000000.',
            'delivery_zone_id.required_if' => 'Choose the area.',
            'delivery_address.required_if' => 'Enter the address.',
            'dining_table_id.required_if' => 'Choose the table.',
            'points.*' => 'Enter a whole number of points.',
            'discount.regex' => 'Enter an amount such as 250.',
            'received.regex' => 'Enter an amount such as 5000.',
        ]);

        $cart = $this->ticket();

        // One transaction, so an order that should be paid now is never saved without its payment.
        $order = DB::transaction(function () use ($data, $cart, $placeOrder, $recordPayment, $settings, $user): Order {
            $order = $placeOrder->handle($cart->key(), [
                'type' => OrderType::from($data['type']),
                'channel' => OrderChannel::from($data['channel']),
                'customer_name' => $data['customer_name'] ?? 'Walk-in guest',
                'customer_phone' => $data['customer_phone'],
                'delivery_zone_id' => $data['delivery_zone_id'] === null ? null : (int) $data['delivery_zone_id'],
                'delivery_address' => $data['delivery_address'],
                'dining_table_id' => $data['dining_table_id'] === null ? null : (int) $data['dining_table_id'],
                'slot' => $data['slot'] === null ? null : (int) $data['slot'],
                'note' => $data['note'],
                'coupon' => $data['coupon'],
                'points' => (int) $data['points'],
                'discount' => $data['discount'] === null ? 0 : $settings->parseMoney($data['discount']),
                'discount_reason' => $data['discount_reason'],
            ], $cart->selections(), $this->shownTotal, $user);

            if ($data['payment'] !== 'later' && $order->due() > 0) {
                $received = $data['received'] === null ? null : $settings->parseMoney($data['received']);
                $recordPayment->handle($order, Tender::from($data['payment']), $order->due(), $user, $received);
            }

            return $order;
        });

        $cart->clear();
        $this->reset();
        $this->placedId = $order->id;
    }

    /**
     * @return EloquentCollection<int, MenuItem>
     */
    #[Computed]
    public function menu(): EloquentCollection
    {
        return MenuItem::query()
            ->visible()
            ->search(Str::limit($this->search, 80, ''))
            ->when((int) $this->categoryId, fn ($query, int $id) => $query->where('menu_category_id', $id))
            ->with(['category', 'variants', 'schedules', 'addOnGroups.addOns'])
            ->orderBy('menu_category_id')
            ->orderBy('position')
            ->get();
    }

    /**
     * @return Collection<string, OrderLine>
     */
    #[Computed]
    public function lines(): Collection
    {
        return $this->ticket()->lines();
    }

    /**
     * The discount as typed. PlaceOrder decides whether it is allowed.
     */
    private function typedDiscount(int $subtotal): int
    {
        $settings = app(RestaurantSettings::class);
        $typed = trim($this->discount);

        return preg_match($settings->pricePattern(), $typed) === 1 ? min($settings->parseMoney($typed), $subtotal) : 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function with(OpeningSchedule $schedule): array
    {
        $subtotal = (int) $this->lines()->sum(fn (OrderLine $line) => $line->total());
        $zones = DeliveryZone::query()->active()->get();
        $fee = $this->type === OrderType::Delivery->value ? (int) $zones->find((int) $this->delivery_zone_id)?->fee : 0;
        $customer = Customer::withPhone($this->customer_phone);
        $coupon = trim($this->coupon) === '' ? null : Coupon::query()->where('code', Coupon::normalize($this->coupon))->first();
        // The same sequence as in PlaceOrder, which has the last word.
        $couponAmount = $coupon !== null && $coupon->problem($subtotal, $customer) === null ? $coupon->amountFor($subtotal) : 0;
        $given = $this->typedDiscount($subtotal - $couponAmount);
        $worth = ctype_digit($this->points) ? (int) $this->points * app(RestaurantSettings::class)->loyalty_point_value : 0;
        $discount = min($subtotal, $couponAmount + $given + $worth);
        // The view reads this from the component, because its own copy was made before this method ran.
        $this->shownTotal = $subtotal + $fee - $discount;

        return [
            'subtotal' => $subtotal,
            'fee' => $fee,
            'discounted' => $discount,
            'usablePoints' => $customer?->points() ?? 0,
            'zones' => $zones,
            'tables' => DiningTable::query()->active()->get(),
            'categories' => MenuCategory::query()->visible()->get(),
            'times' => $schedule->slots(),
            'now' => $schedule->now(),
            'chosen' => $this->showChoices ? $this->menu()->find($this->itemId) : null,
            'placed' => $this->placedId === null ? null : Order::query()->with('payments')->find($this->placedId),
        ];
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="New order">
        @if ($this->lines->isNotEmpty())
            <flux:button wire:click="startOver" wire:confirm="Clear this order?">Clear order</flux:button>
        @endif
    </x-admin.heading>

    @if ($placed)
        <flux:callout variant="success" icon="check-circle" class="mb-6" role="status">
            <flux:callout.heading class="text-lg!">Order {{ $placed->number() }} is placed</flux:callout.heading>
            <flux:callout.text class="text-base!">
                @if ($placed->due() > 0)
                    To pay: {{ $restaurant->formatMoney($placed->due()) }}.
                @else
                    Paid, {{ $restaurant->formatMoney($placed->total) }}.
                    @if ($placed->payments->last()?->received > $placed->payments->last()?->amount)
                        <strong>Give {{ $restaurant->formatMoney($placed->payments->last()->received - $placed->payments->last()->amount) }} change.</strong>
                    @endif
                @endif
            </flux:callout.text>
            <x-slot name="actions">
                <flux:button :href="route('admin.orders.print', $placed)" target="_blank" icon="printer">Print receipt</flux:button>
                <flux:button :href="route('admin.orders.show', $placed)" wire:navigate variant="ghost">Open order</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <div class="grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_26rem]">
        <div>
            <div class="mb-4 grid gap-4 sm:grid-cols-2">
                <flux:input wire:model.live.debounce.300ms="search" type="search" icon="magnifying-glass" label="Find a dish" maxlength="80" />
                <flux:select wire:model.live="categoryId" label="Category">
                    <flux:select.option value="">All categories</flux:select.option>
                    @foreach ($categories as $category)
                        <flux:select.option value="{{ $category->id }}">{{ $category->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            @error('cart')
                <flux:callout variant="danger" icon="exclamation-triangle" class="mb-4" role="alert" :heading="$message" />
            @enderror

            <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
                @forelse ($this->menu as $item)
                    @php($availability = $item->availabilityAt($now))
                    <button
                        type="button"
                        wire:key="item-{{ $item->id }}"
                        wire:click="pick({{ $item->id }})"
                        @disabled($availability !== ItemAvailability::Available)
                        class="flex min-h-24 flex-col justify-between gap-2 rounded-lg border border-zinc-200 p-3 text-start text-zinc-800 hover:border-zinc-400 disabled:opacity-60 dark:border-zinc-600 dark:text-white dark:hover:border-zinc-400"
                    >
                        <span class="font-semibold">{{ $item->name }}</span>
                        <span class="text-sm tabular-nums">{{ $availability === ItemAvailability::Available ? $restaurant->formatMoney($item->startingPrice()) : $availability->label() }}</span>
                    </button>
                @empty
                    <flux:text class="col-span-full text-base">No dish matches.</flux:text>
                @endforelse
            </div>
        </div>

        <form wire:submit="place" class="grid gap-6 xl:sticky xl:top-6">
            <flux:card class="grid gap-5 p-5!">
                <flux:heading size="lg" level="2">This order</flux:heading>

                @if ($this->lines->isEmpty())
                    <flux:text class="text-base">Choose a dish to start.</flux:text>
                @endif
                <ul class="grid gap-4 text-zinc-800 dark:text-white">
                    @foreach ($this->lines as $id => $line)
                        <li wire:key="line-{{ $id }}" class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-2">
                            <div>
                                <p class="font-medium">{{ $line->item->name }}</p>
                                <flux:text>{{ collect([$line->variant->name])->concat($line->addOns->pluck('name'))->join(', ') }}</flux:text>
                            </div>
                            <p class="tabular-nums">{{ $restaurant->formatMoney($line->total()) }}</p>
                            <div class="flex items-center gap-2">
                                <flux:button icon="minus" size="sm" wire:click="setQuantity('{{ $id }}', {{ $line->quantity - 1 }})" aria-label="One less {{ $line->item->name }}" />
                                <span class="min-w-6 text-center font-semibold tabular-nums">{{ $line->quantity }}</span>
                                <flux:button icon="plus" size="sm" wire:click="setQuantity('{{ $id }}', {{ $line->quantity + 1 }})" aria-label="One more {{ $line->item->name }}" />
                            </div>
                        </li>
                    @endforeach
                </ul>

                <flux:separator />
                <div class="grid grid-cols-2 gap-4">
                    <flux:select wire:model.live="type" label="Type">
                        <flux:select.option value="pickup">Takeaway</flux:select.option>
                        <flux:select.option value="dine_in">Dine-in</flux:select.option>
                        <flux:select.option value="delivery">Delivery</flux:select.option>
                    </flux:select>
                    <flux:select wire:model.live="channel" label="Guest is">
                        <flux:select.option value="counter">At the counter</flux:select.option>
                        <flux:select.option value="phone">On the phone</flux:select.option>
                    </flux:select>
                </div>

                @if ($type === 'dine_in')
                    <flux:select wire:key="table" wire:model="dining_table_id" label="Table">
                        <flux:select.option value="">Choose the table</flux:select.option>
                        @foreach ($tables as $table)
                            <flux:select.option value="{{ $table->id }}">{{ $table->name }}, {{ $table->seats }} seats</flux:select.option>
                        @endforeach
                    </flux:select>
                @else
                    <flux:select wire:key="slot" wire:model="slot" label="When">
                        <flux:select.option value="">As soon as possible</flux:select.option>
                        @foreach ($times as $value => $time)
                            <flux:select.option value="{{ $value }}">{{ $restaurant->formatDateTime($time) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
                <flux:error name="slot" />

                @if ($type === 'delivery')
                    <flux:select wire:key="zone" wire:model.live="delivery_zone_id" label="Area">
                        <flux:select.option value="">Choose the area</flux:select.option>
                        @foreach ($zones as $zone)
                            <flux:select.option value="{{ $zone->id }}">{{ $zone->name }}, {{ $restaurant->formatMoney($zone->fee) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:textarea wire:key="address" wire:model="delivery_address" label="Address" rows="2" maxlength="250" />
                @endif

                @php($needsContact = $channel === 'phone' || $type === 'delivery')
                <div class="grid grid-cols-2 items-start gap-4">
                    <flux:input wire:model="customer_name" :label="$needsContact ? 'Name' : 'Name (optional)'" maxlength="100" autocomplete="off" />
                    <flux:input wire:model.live.blur="customer_phone" type="tel" :label="$needsContact ? 'Phone' : 'Phone (optional)'" maxlength="21" autocomplete="off" />
                </div>
                <flux:input wire:model.live.blur="coupon" label="Coupon code (optional)" maxlength="30" autocomplete="off" />
                @if ($usablePoints > 0 && $restaurant->loyalty_point_value > 0)
                    <flux:input wire:key="points" wire:model.live.blur="points" type="number" min="0" :max="$usablePoints" label="Use loyalty points" description="This guest has {{ number_format($usablePoints) }}, worth {{ $restaurant->formatMoney($usablePoints * $restaurant->loyalty_point_value) }}." />
                @else
                    <flux:error name="points" />
                @endif
                <flux:input wire:model="note" label="Note for the kitchen (optional)" maxlength="500" autocomplete="off" />

                @can('approve-exceptions')
                    <div class="grid grid-cols-2 items-start gap-4">
                        <flux:input wire:model.live.blur="discount" label="Discount ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" />
                        <flux:input wire:model="discount_reason" label="Reason" maxlength="150" autocomplete="off" />
                    </div>
                @endcan
                <flux:error name="discount" />
            </flux:card>

            <flux:card class="grid gap-5 p-5!">
                <dl class="grid gap-2 text-zinc-800 dark:text-white">
                    <div class="flex justify-between gap-6"><dt>Food and drink</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($subtotal) }}</dd></div>
                    @if ($type === 'delivery')
                        <div class="flex justify-between gap-6"><dt>Delivery</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($fee) }}</dd></div>
                    @endif
                    @if ($discounted > 0)
                        <div class="flex justify-between gap-6"><dt>Discount</dt><dd class="tabular-nums">{{ $restaurant->formatMoney(-$discounted) }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-6 text-xl font-semibold"><dt>Total</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($this->shownTotal) }}</dd></div>
                </dl>

                <div class="grid grid-cols-2 items-start gap-4">
                    <flux:select wire:model.live="payment" label="Payment">
                        @foreach (Tender::cases() as $tender)
                            <flux:select.option value="{{ $tender->value }}">{{ $tender->label() }}</flux:select.option>
                        @endforeach
                        <flux:select.option value="later">Pay later</flux:select.option>
                    </flux:select>
                    @if ($payment === 'cash')
                        <flux:input wire:key="received" wire:model="received" label="Cash received ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" placeholder="{{ $restaurant->moneyInput($this->shownTotal) }}" />
                    @endif
                </div>
                <flux:error name="payment" />
                <flux:button type="submit" variant="primary" class="h-14! w-full text-lg!" :disabled="$this->lines->isEmpty()">Place order</flux:button>
            </flux:card>
        </form>
    </div>

    <flux:modal wire:model.live="showChoices" class="w-full md:w-lg">
        @if ($chosen)
            <form wire:submit="addChosen" class="grid gap-6">
                <flux:heading size="lg">{{ $chosen->name }}</flux:heading>
                <flux:radio.group wire:model="variantId" label="Size">
                    @foreach ($chosen->variants as $variant)
                        <flux:radio value="{{ $variant->id }}" :disabled="! $variant->is_available" label="{{ $variant->name }}, {{ $restaurant->formatMoney($variant->price) }}" />
                    @endforeach
                </flux:radio.group>
                @foreach ($chosen->addOnGroups as $group)
                    @if ($group->isSingleChoice())
                        <flux:radio.group wire:key="group-{{ $group->id }}" wire:model="choices.{{ $group->id }}" label="{{ $group->name }}" description="{{ $group->rule() }}">
                            @foreach ($group->addOns as $addOn)
                                <flux:radio value="{{ $addOn->id }}" :disabled="! $addOn->is_available" label="{{ $addOn->name }}{{ $addOn->price > 0 ? ', + '.$restaurant->formatMoney($addOn->price) : '' }}" />
                            @endforeach
                        </flux:radio.group>
                    @else
                        <flux:checkbox.group wire:key="group-{{ $group->id }}" wire:model="choices.{{ $group->id }}" label="{{ $group->name }}" description="{{ $group->rule() }}">
                            @foreach ($group->addOns as $addOn)
                                <flux:checkbox value="{{ $addOn->id }}" :disabled="! $addOn->is_available" label="{{ $addOn->name }}{{ $addOn->price > 0 ? ', + '.$restaurant->formatMoney($addOn->price) : '' }}" />
                            @endforeach
                        </flux:checkbox.group>
                    @endif
                @endforeach
                <flux:error name="cart" />
                <flux:button type="submit" variant="primary">Add to order</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
