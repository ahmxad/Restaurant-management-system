<?php

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Orders')] class extends Component {
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** "open", "all" or one status */
    #[Url(except: 'open')]
    public string $status = 'open';

    #[Url(except: '')]
    public string $type = '';

    public function boot(): void
    {
        $this->authorize('manage-orders');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    /**
     * Being called is enough, because every call renders the list again.
     */
    #[On('echo-private:orders,OrdersChanged')]
    public function refreshOrders(): void {}

    /**
     * @return LengthAwarePaginator<int, Order>
     */
    #[Computed]
    public function orders(): LengthAwarePaginator
    {
        return Order::query()
            ->search(Str::limit($this->search, 80, ''))
            ->when($this->status === 'open', fn ($query) => $query->whereNotIn('status', OrderStatus::finals()))
            ->when(OrderStatus::tryFrom($this->status), fn ($query, OrderStatus $status) => $query->where('status', $status))
            ->when(OrderType::tryFrom($this->type), fn ($query, OrderType $type) => $query->where('type', $type))
            ->with('payments')
            ->orderByDesc('id')
            ->paginate(25);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Orders" description="The newest order is first." />

    <div class="mb-6 grid gap-4 sm:grid-cols-3 lg:max-w-4xl">
        <flux:input wire:model.live.debounce.300ms="search" type="search" maxlength="80" icon="magnifying-glass" label="Order number, name or phone" />
        <flux:select wire:model.live="status" label="Status">
            <flux:select.option value="open">Open orders</flux:select.option>
            <flux:select.option value="all">All orders</flux:select.option>
            @foreach (OrderStatus::cases() as $option)
                <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="type" label="Type">
            <flux:select.option value="">All types</flux:select.option>
            @foreach (OrderType::cases() as $option)
                <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($this->orders->isEmpty())
        <flux:text class="text-base">
            {{ $search === '' && $type === '' && $status === 'open' ? 'There are no open orders.' : 'No order matches.' }}
            @if ($status !== 'all')
                <flux:link as="button" wire:click="$set('status', 'all')">Look in all orders</flux:link>
            @endif
        </flux:text>
    @else
        <flux:table :paginate="$this->orders">
            <flux:table.columns>
                <flux:table.column>Order</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column>Type</flux:table.column>
                <flux:table.column>Wanted</flux:table.column>
                <flux:table.column>Guest</flux:table.column>
                <flux:table.column>Placed</flux:table.column>
                <flux:table.column align="end">Total</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->orders as $order)
                    <flux:table.row wire:key="order-{{ $order->id }}">
                        <flux:table.cell variant="strong">
                            <a href="{{ route('admin.orders.show', $order) }}" wire:navigate class="inline-block py-2 underline underline-offset-4">{{ $order->number() }}</a>
                        </flux:table.cell>
                        <flux:table.cell><flux:badge size="sm" :color="$order->status->color()">{{ $order->status->label() }}</flux:badge></flux:table.cell>
                        <flux:table.cell>{{ $order->dining_table_name ?? $order->type->label() }}</flux:table.cell>
                        <flux:table.cell>{{ $order->scheduled_for ? $restaurant->formatDateTime($order->scheduled_for) : 'Now' }}</flux:table.cell>
                        <flux:table.cell>{{ $order->customer_name }}</flux:table.cell>
                        <flux:table.cell>{{ $restaurant->formatDateTime($order->created_at) }}</flux:table.cell>
                        <flux:table.cell align="end">
                            {{ $restaurant->formatMoney($order->total) }}
                            @if ($order->due() > 0)
                                <flux:badge size="sm" class="ms-1">Unpaid</flux:badge>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
