<?php

use App\Actions\ChangeOrderStatus;
use App\Actions\RecordPayment;
use App\Actions\ReturnPayment;
use App\Concerns\NormalizesInput;
use App\Enums\OrderStatus;
use App\Enums\PaymentKind;
use App\Enums\Tender;
use App\Models\Order;
use App\Models\RestaurantSettings;
use App\Models\User;
use Flux\Flux;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use NormalizesInput;

    #[Locked]
    public Order $order;

    public bool $showCancel = false;

    public string $reason = '';

    public string $tender = 'cash';

    public string $amount = '';

    public bool $showReturn = false;

    public string $returnKind = 'refund';

    public string $returnTender = 'cash';

    public string $returnAmount = '';

    public string $returnReason = '';

    public function boot(): void
    {
        $this->authorize('manage-orders');
    }

    public function mount(RestaurantSettings $settings): void
    {
        $this->amount = $settings->moneyInput($this->order->due());
    }

    /**
     * Move the order. The button names its target, so a click on an old page cannot skip a step.
     */
    public function moveTo(string $status, ChangeOrderStatus $changeStatus, #[CurrentUser] User $user): void
    {
        $this->resetErrorBag();
        $target = OrderStatus::tryFrom($status) ?? abort(404);

        if ($target === OrderStatus::Cancelled) {
            $this->authorize('approve-exceptions');
        }

        $this->order = $changeStatus->handle($this->order, $target, $user);

        Flux::toast(variant: 'success', text: "Order {$this->order->number()}: {$target->label()}.");
    }

    public function askCancel(): void
    {
        $this->authorize('approve-exceptions');
        $this->resetErrorBag();
        $this->reason = '';
        $this->showCancel = true;
    }

    public function cancel(ChangeOrderStatus $changeStatus, #[CurrentUser] User $user): void
    {
        $this->authorize('approve-exceptions');
        $data = $this->validate(
            ['reason' => ['required', 'string', 'max:250']],
            ['reason.required' => 'Enter why the order is cancelled.'],
        );

        $this->order = $changeStatus->handle($this->order, OrderStatus::Cancelled, $user, $data['reason']);

        $this->showCancel = false;
        Flux::toast(variant: 'success', text: "Order {$this->order->number()} is cancelled.");
    }

    public function pay(RecordPayment $recordPayment, RestaurantSettings $settings, #[CurrentUser] User $user): void
    {
        $data = $this->validate([
            'tender' => ['required', Rule::enum(Tender::class)],
            'amount' => ['required', 'regex:'.$settings->pricePattern()],
        ], ['amount.regex' => 'Enter an amount such as 1250.']);

        $payment = $recordPayment->handle($this->order, Tender::from($data['tender']), $settings->parseMoney($data['amount']), $user);
        $this->amount = $settings->moneyInput($this->order->load('payments')->due());

        Flux::toast(variant: 'success', text: "{$settings->formatMoney($payment->amount)} received.");
    }

    public function askReturn(RestaurantSettings $settings): void
    {
        $this->authorize('approve-exceptions');
        $this->reset('returnKind', 'returnTender', 'returnReason');
        $this->resetErrorBag();
        $this->returnAmount = $settings->moneyInput($this->order->paid());
        $this->showReturn = true;
    }

    public function returnMoney(ReturnPayment $returnPayment, RestaurantSettings $settings, #[CurrentUser] User $user): void
    {
        $this->authorize('approve-exceptions');
        $data = $this->validate([
            'returnKind' => ['required', Rule::in([PaymentKind::Refund->value, PaymentKind::Correction->value])],
            'returnTender' => ['required', Rule::enum(Tender::class)],
            'returnAmount' => ['required', 'regex:'.$settings->pricePattern()],
            'returnReason' => ['required', 'string', 'max:250'],
        ], ['returnAmount.*' => 'Enter an amount such as 1250.', 'returnReason.required' => 'Enter the reason.']);

        $kind = PaymentKind::from($data['returnKind']);
        $payment = $returnPayment->handle($this->order, $kind, Tender::from($data['returnTender']), $settings->parseMoney($data['returnAmount']), $data['returnReason'], $user);
        $this->amount = $settings->moneyInput($this->order->load('payments')->due());

        $this->showReturn = false;
        Flux::toast(variant: 'success', text: "{$kind->label()} of {$settings->formatMoney($payment->amount)} saved.");
    }

    public function rendering(View $view): void
    {
        $this->order->load(['items.addOns', 'statusChanges', 'discounts', 'payments']);

        $view->title("Order {$this->order->number()}");
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

@php($forward = $order->status->forward($order->type))

<section>
    <flux:link :href="route('admin.orders')" wire:navigate class="mb-4 inline-block py-2">All orders</flux:link>

    <x-admin.heading title="Order {{ $order->number() }}">
        <flux:button icon="printer" :href="route('admin.orders.print', $order)" target="_blank">Print</flux:button>
    </x-admin.heading>

    <div class="grid max-w-5xl items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="grid gap-6">
            <flux:card>
                <flux:heading size="lg" level="2">Dishes</flux:heading>
                <ul class="mt-4 grid gap-4 text-zinc-800 dark:text-white">
                    @foreach ($order->items as $item)
                        <li class="flex justify-between gap-6">
                            <div>
                                <p class="font-medium">{{ $item->quantity }} × {{ $item->name }}</p>
                                <flux:text class="text-base">{{ $item->variant_name }}</flux:text>
                                @foreach ($item->addOns as $addOn)
                                    <flux:text class="text-base">{{ $addOn->group_name }}: {{ $addOn->name }}</flux:text>
                                @endforeach
                            </div>
                            <p class="tabular-nums">{{ $restaurant->formatMoney($item->total) }}</p>
                        </li>
                    @endforeach
                </ul>
                <flux:separator class="my-4" />
                <dl class="grid gap-2 text-zinc-800 dark:text-white">
                    @if ($order->delivery_address)
                        <div class="flex justify-between gap-6"><dt>Delivery</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($order->delivery_fee) }}</dd></div>
                    @endif
                    @foreach ($order->discounts as $discount)
                        <div class="flex justify-between gap-6"><dt>{{ $discount->kind->label() }}: {{ $discount->label }}{{ $discount->user_name ? ' ('.$discount->user_name.')' : '' }}</dt><dd class="tabular-nums">{{ $restaurant->formatMoney(-$discount->amount) }}</dd></div>
                    @endforeach
                    <div class="flex justify-between gap-6 text-lg font-semibold"><dt>Total</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($order->total) }}</dd></div>
                </dl>
            </flux:card>

            <flux:card>
                <flux:heading size="lg" level="2">History</flux:heading>
                <ol class="mt-4 grid gap-4 text-zinc-800 dark:text-white">
                    <li>
                        <p class="font-medium">{{ OrderStatus::Placed->label() }}</p>
                        <flux:text class="text-base">{{ $restaurant->formatDateTime($order->created_at) }}, {{ $order->placed_by_name ? 'by '.$order->placed_by_name.', '.Str::lower($order->channel->label()) : 'by the guest on the website' }}</flux:text>
                    </li>
                    @foreach ($order->statusChanges as $change)
                        <li>
                            <p class="font-medium">{{ $change->status->label() }}</p>
                            <flux:text class="text-base">{{ $restaurant->formatDateTime($change->created_at) }}, by {{ $change->user_name }}</flux:text>
                            @if ($change->reason)
                                <flux:text class="text-base">Reason: {{ $change->reason }}</flux:text>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </flux:card>
        </div>

        <div class="grid gap-6 max-lg:row-start-1">
            <flux:card>
                <flux:heading size="lg" level="2">Status</flux:heading>
                <flux:badge class="mt-3" :color="$order->status->color()">{{ $order->status->label() }}</flux:badge>
                <flux:error name="status" />
                @if ($forward)
                    <div class="mt-5 grid gap-3">
                        <flux:button variant="primary" wire:click="moveTo('{{ $forward->value }}')">Mark as {{ Str::lower($forward->label()) }}</flux:button>
                        @can('approve-exceptions')
                            <flux:button variant="ghost" wire:click="askCancel">Cancel order</flux:button>
                        @endcan
                    </div>
                @endif
            </flux:card>

            <flux:card>
                <flux:heading size="lg" level="2">Payment</flux:heading>
                <ul class="mt-3 grid gap-3 text-zinc-800 dark:text-white">
                    @foreach ($order->payments as $payment)
                        <li>
                            <p class="flex justify-between gap-4 font-medium"><span>{{ $payment->kind->label() }}, {{ Str::lower($payment->tender->label()) }}</span><span class="tabular-nums">{{ $restaurant->formatMoney($payment->signedAmount()) }}</span></p>
                            <flux:text>{{ $restaurant->formatDateTime($payment->created_at) }}, by {{ $payment->user_name }}{{ $payment->reason ? '. Reason: '.$payment->reason : '' }}</flux:text>
                        </li>
                    @endforeach
                </ul>
                @if ($order->due() > 0)
                    <p class="mt-3 text-lg font-semibold text-zinc-800 dark:text-white">To pay: {{ $restaurant->formatMoney($order->due()) }}</p>
                    <form wire:submit="pay" class="mt-4 grid gap-4">
                        <flux:radio.group wire:model="tender" label="Paid with">
                            @foreach (Tender::cases() as $option)
                                <flux:radio value="{{ $option->value }}" label="{{ $option->label() }}" />
                            @endforeach
                        </flux:radio.group>
                        <flux:input wire:model="amount" label="Amount ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" required />
                        <flux:error name="payment" />
                        <flux:button type="submit">Record payment</flux:button>
                    </form>
                @else
                    <flux:text class="mt-3 text-base">{{ match (true) {
                        $order->status === OrderStatus::Cancelled => 'Nothing to pay, because the order is cancelled.',
                        $order->refunded() > 0 => 'Nothing left to pay.',
                        default => 'Paid in full.',
                    } }}</flux:text>
                @endif
                @if ($order->paid() > 0)
                    @if ($order->status === OrderStatus::Cancelled)
                        <p class="mt-3 font-semibold text-red-600 dark:text-red-400">{{ $restaurant->formatMoney($order->paid()) }} still has to go back to the guest.</p>
                    @endif
                    @can('approve-exceptions')
                        <flux:button variant="ghost" class="mt-3" wire:click="askReturn">Refund or correct</flux:button>
                    @endcan
                @endif
            </flux:card>

            <flux:card>
                <flux:heading size="lg" level="2">Guest</flux:heading>
                <dl class="mt-4 grid gap-4 text-zinc-800 dark:text-white">
                    @foreach (array_filter([
                        'Name' => $order->customer_name,
                        'Type' => $order->type->label(),
                        'Table' => $order->dining_table_name,
                        'Address' => implode(', ', array_filter([$order->delivery_address, $order->delivery_zone_name])),
                        'Rider' => $order->rider_name,
                        'Wanted' => $order->scheduled_for ? $restaurant->formatDateTime($order->scheduled_for) : 'As soon as possible',
                        'Payment' => $order->payment_method->label(),
                        'Note' => $order->note,
                    ]) as $term => $detail)
                        <div>
                            <dt class="text-sm text-zinc-500 dark:text-zinc-300">{{ $term }}</dt>
                            <dd class="break-words">{{ $detail }}</dd>
                        </div>
                    @endforeach
                    @if ($order->customer_phone)
                    <div>
                        <dt class="text-sm text-zinc-500 dark:text-zinc-300">Phone</dt>
                        <dd><flux:link href="tel:{{ preg_replace('/[^\d+]/', '', $order->customer_phone) }}">{{ $order->customer_phone }}</flux:link></dd>
                    </div>
                    @endif
                </dl>
            </flux:card>
        </div>
    </div>

    <flux:modal wire:model.live="showReturn" class="w-full md:w-lg">
        @if ($showReturn)
            <form wire:submit="returnMoney" class="grid gap-6">
                <flux:heading size="lg">Refund or correct a payment</flux:heading>
                <flux:radio.group wire:model="returnKind" label="What happened?">
                    <flux:radio value="refund" label="The guest gets money back" />
                    <flux:radio value="correction" label="The payment was entered wrong" description="The guest owes the amount again, so you can enter it right." />
                </flux:radio.group>
                <flux:radio.group wire:model="returnTender" label="Cash or card">
                    @foreach (Tender::cases() as $option)
                        <flux:radio value="{{ $option->value }}" label="{{ $option->label() }}" />
                    @endforeach
                </flux:radio.group>
                <flux:input wire:model="returnAmount" label="Amount ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" required />
                <flux:input wire:model="returnReason" label="Reason" maxlength="250" required />
                <flux:error name="return" />
                <flux:button type="submit" variant="danger">Save</flux:button>
            </form>
        @endif
    </flux:modal>

    <flux:modal wire:model.live="showCancel" class="w-full md:w-lg">
        @if ($showCancel)
            <form wire:submit="cancel" class="grid gap-6">
                <flux:heading size="lg">Cancel order {{ $order->number() }}</flux:heading>
                <flux:textarea wire:model="reason" label="Reason" description="Only staff can see it. A cancelled order cannot be opened again." rows="3" maxlength="250" required />
                <flux:error name="status" />
                <flux:button type="submit" variant="danger">Cancel this order</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
