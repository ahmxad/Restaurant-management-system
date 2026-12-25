<?php

use App\Actions\ChangeOrderStatus;
use App\Actions\RecordPayment;
use App\Enums\OrderStatus;
use App\Enums\Tender;
use App\Models\Order;
use App\Models\User;
use Flux\Flux;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('My deliveries')] class extends Component {
    /** The order whose delivery is being confirmed */
    #[Locked]
    public ?int $confirmingId = null;

    public bool $showConfirm = false;

    public bool $collected = false;

    public function boot(): void
    {
        $this->authorize('deliver-orders');
    }

    public function pickUp(int $id, ChangeOrderStatus $changeStatus, #[CurrentUser] User $user): void
    {
        $this->resetErrorBag();
        $order = $this->mine($id);
        $changeStatus->handle($order, OrderStatus::OutForDelivery, $user);

        Flux::toast(variant: 'success', text: "Order {$order->number()} is with you.");
    }

    public function askConfirm(int $id): void
    {
        $this->resetErrorBag();
        $this->confirmingId = $this->mine($id)->id;
        $this->collected = false;
        $this->showConfirm = true;
    }

    /**
     * Complete the delivery together with the cash, so neither is recorded alone.
     */
    public function deliver(ChangeOrderStatus $changeStatus, RecordPayment $recordPayment, #[CurrentUser] User $user): void
    {
        $this->resetErrorBag();
        $order = $this->mine((int) $this->confirmingId);

        if ($order->due() > 0 && ! $this->collected) {
            $this->addError('collected', 'Collect the money first, or call the restaurant if the guest cannot pay.');

            return;
        }

        DB::transaction(function () use ($order, $changeStatus, $recordPayment, $user): void {
            $changeStatus->handle($order, OrderStatus::Completed, $user);

            if ($order->due() > 0) {
                $recordPayment->handle($order, Tender::Cash, $order->due(), $user);
            }
        });

        $this->showConfirm = false;
        Flux::toast(variant: 'success', text: "Order {$order->number()} is delivered.");
    }

    /**
     * Find an order and make sure that it belongs to this rider.
     */
    private function mine(int $id): Order
    {
        $order = Order::query()->findOrFail($id);
        $this->authorize('deliver', $order);

        return $order;
    }

    /**
     * @return Collection<int, Order>
     */
    #[Computed]
    public function orders(): Collection
    {
        return Order::query()
            ->with(['items', 'payments'])
            ->where('rider_id', auth()->id())
            ->whereNotIn('status', OrderStatus::finals())
            ->orderByRaw('coalesce(scheduled_for, created_at), id')
            ->get();
    }

    #[Computed]
    public function confirming(): ?Order
    {
        return $this->orders()->find($this->confirmingId);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section wire:poll.20s class="max-w-xl">
    <x-admin.heading title="My deliveries" />
    <flux:error name="status" class="mb-4" />
    <flux:error name="payment" class="mb-4" />

    <div class="grid gap-5">
        @forelse ($this->orders as $order)
            <flux:card wire:key="delivery-{{ $order->id }}" class="grid gap-4 p-5! text-zinc-800 dark:text-white">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-2xl font-bold tabular-nums">{{ $order->number() }}</h2>
                        <p @class(['text-lg', 'font-semibold text-red-600 dark:text-red-400' => $order->isLate()])>{{ $order->timer() }}</p>
                    </div>
                    <flux:badge :color="$order->status->color()">{{ $order->status->label() }}</flux:badge>
                </div>
                <div class="text-lg">
                    <p class="font-semibold">{{ $order->customer_name }}</p>
                    <p class="break-words">{{ $order->delivery_address }}, {{ $order->delivery_zone_name }}</p>
                    @if ($order->note)
                        <p class="mt-1 break-words">Note: {{ $order->note }}</p>
                    @endif
                </div>
                <ul class="text-base">
                    @foreach ($order->items as $item)
                        <li>{{ $item->quantity }} × {{ $item->name }}, {{ $item->variant_name }}</li>
                    @endforeach
                </ul>
                <p class="text-xl font-bold">{{ $order->due() > 0 ? 'Collect '.$restaurant->formatMoney($order->due()) : 'Already paid' }}</p>
                <div class="grid gap-3">
                    <flux:button class="h-14! text-lg!" icon="phone" href="tel:{{ preg_replace('/[^\d+]/', '', (string) $order->customer_phone) }}">Call {{ $order->customer_name }}</flux:button>
                    @if ($order->status === OrderStatus::Ready)
                        <flux:button variant="primary" class="h-14! text-lg!" wire:click="pickUp({{ $order->id }})">I have the food</flux:button>
                    @elseif ($order->status === OrderStatus::OutForDelivery)
                        <flux:button variant="primary" class="h-14! text-lg!" wire:click="askConfirm({{ $order->id }})">Delivered</flux:button>
                    @else
                        <flux:text class="text-base">The kitchen is still cooking it.</flux:text>
                    @endif
                </div>
            </flux:card>
        @empty
            <flux:text class="text-base">You have no deliveries now. New ones appear here.</flux:text>
        @endforelse
    </div>

    <flux:modal wire:model.live="showConfirm" class="w-full md:w-lg">
        @if ($showConfirm && $this->confirming)
            <form wire:submit="deliver" class="grid gap-6">
                <flux:heading size="lg">Is order {{ $this->confirming->number() }} delivered?</flux:heading>
                @if ($this->confirming->due() > 0)
                    <flux:checkbox wire:model="collected" label="I collected {{ $restaurant->formatMoney($this->confirming->due()) }} in cash" />
                    <flux:error name="collected" />
                @endif
                <flux:button type="submit" variant="primary" class="h-14! text-lg!">Yes, it is delivered</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
