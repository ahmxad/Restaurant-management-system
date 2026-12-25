<?php

use App\Actions\AssignRider;
use App\Actions\ChangeOrderStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\Role;
use App\Models\Order;
use App\Models\User;
use Flux\Flux;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Deliveries')] class extends Component {
    public function boot(): void
    {
        $this->authorize('manage-deliveries');
    }

    /**
     * Being called is enough, because every call reads the orders again.
     */
    #[On('echo-private:orders,OrdersChanged')]
    public function refreshBoard(): void {}

    public function assign(int $id, string $riderId, AssignRider $assignRider): void
    {
        $this->resetErrorBag();
        $rider = $riderId === '' ? null : User::query()->findOrFail((int) $riderId);
        $order = $assignRider->handle(Order::query()->findOrFail($id), $rider);

        Flux::toast(variant: 'success', text: "Order {$order->number()}: ".($rider === null ? 'no rider.' : "{$rider->name}."));
    }

    /**
     * Send out or complete a delivery for a rider who has no phone at hand.
     */
    public function moveOn(int $id, string $status, ChangeOrderStatus $changeStatus, #[CurrentUser] User $user): void
    {
        $this->resetErrorBag();
        $target = OrderStatus::tryFrom($status);
        abort_unless(in_array($target, [OrderStatus::OutForDelivery, OrderStatus::Completed], true), 404);

        $order = Order::query()->where('type', OrderType::Delivery)->findOrFail($id);
        $changeStatus->handle($order, $target, $user);

        Flux::toast(variant: 'success', text: "Order {$order->number()}: {$target->label()}.");
    }

    /**
     * @return Collection<int, Order>
     */
    #[Computed]
    public function orders(): Collection
    {
        return Order::query()
            ->with('payments')
            ->where('type', OrderType::Delivery)
            ->whereNotIn('status', OrderStatus::finals())
            ->orderByRaw('coalesce(scheduled_for, created_at), id')
            ->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function riders(): Collection
    {
        return User::query()->where('role', Role::Delivery)->where('is_active', true)->orderBy('name')->get();
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section wire:poll.30s>
    <x-admin.heading title="Deliveries" description="Give each order to a rider. The rider changes when the food has not left yet." />
    <flux:error name="rider" class="mb-4" />
    <flux:error name="status" class="mb-4" />

    @if ($this->riders->isEmpty())
        <flux:callout class="mb-6" icon="exclamation-triangle" heading="No account has the delivery role, so no order can be assigned yet." />
    @endif

    @if ($this->orders->isEmpty())
        <flux:text class="text-base">There are no open deliveries.</flux:text>
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Order</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column>Due</flux:table.column>
                <flux:table.column>To</flux:table.column>
                <flux:table.column align="end">To collect</flux:table.column>
                <flux:table.column>Rider</flux:table.column>
                <flux:table.column align="end">Actions</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->orders as $order)
                    <flux:table.row wire:key="delivery-{{ $order->id }}">
                        <flux:table.cell variant="strong"><a href="{{ route('admin.orders.show', $order) }}" wire:navigate class="inline-block py-2 underline underline-offset-4">{{ $order->number() }}</a></flux:table.cell>
                        <flux:table.cell><flux:badge size="sm" :color="$order->status->color()">{{ $order->status->label() }}</flux:badge></flux:table.cell>
                        <flux:table.cell><span @class(['font-semibold text-red-600 dark:text-red-400' => $order->isLate()])>{{ $order->timer() }}</span></flux:table.cell>
                        <flux:table.cell class="min-w-48 whitespace-normal">{{ $order->delivery_zone_name }}: {{ $order->delivery_address }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $order->due() > 0 ? $restaurant->formatMoney($order->due()) : 'Paid' }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($order->status === OrderStatus::OutForDelivery)
                                {{ $order->rider_name ?? 'No rider' }}
                            @else
                                <flux:select size="sm" class="min-w-36" wire:key="rider-{{ $order->id }}-{{ $order->rider_id }}" wire:change="assign({{ $order->id }}, $event.target.value)" aria-label="Rider for order {{ $order->number() }}">
                                    <flux:select.option value="">No rider</flux:select.option>
                                    @foreach ($this->riders as $rider)
                                        <flux:select.option value="{{ $rider->id }}" :selected="$rider->id === $order->rider_id">{{ $rider->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            @if ($order->status === OrderStatus::Ready)
                                <flux:button size="sm" wire:click="moveOn({{ $order->id }}, 'out_for_delivery')">Sent out</flux:button>
                            @elseif ($order->status === OrderStatus::OutForDelivery)
                                <flux:button size="sm" wire:click="moveOn({{ $order->id }}, 'completed')" wire:confirm="Has order {{ $order->number() }} arrived?">Arrived</flux:button>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
