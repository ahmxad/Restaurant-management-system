<?php

use App\Concerns\NormalizesInput;
use App\Models\Customer;
use App\Models\Order;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use NormalizesInput, WithPagination;

    #[Locked]
    public Customer $customer;

    public string $name = '';

    public string $note = '';

    public function boot(): void
    {
        $this->authorize('view-customers');
    }

    public function mount(): void
    {
        $this->name = $this->customer->name;
        $this->note = (string) $this->customer->note;
    }

    public function save(): void
    {
        $this->customer->update($this->validate([
            'name' => ['required', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]));

        Flux::toast(variant: 'success', text: 'Customer saved.');
    }

    /**
     * @return LengthAwarePaginator<int, Order>
     */
    #[Computed]
    public function orders(): LengthAwarePaginator
    {
        return $this->customer->orders()->latest('id')->paginate(15);
    }

    public function rendering(View $view): void
    {
        $view->title($this->customer->name);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading :title="$customer->name" description="{{ $customer->phone }}, known since {{ $restaurant->formatDateTime($customer->created_at) }}.">
        <flux:button :href="route('admin.customers')" icon="arrow-left" wire:navigate>All customers</flux:button>
    </x-admin.heading>

    <div class="grid grid-cols-1 items-start gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div>
            <flux:heading size="lg" level="2" class="mb-3">Orders</flux:heading>
            <flux:table :paginate="$this->orders">
                <flux:table.columns>
                    <flux:table.column>Number</flux:table.column>
                    <flux:table.column>When</flux:table.column>
                    <flux:table.column>Type</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                    <flux:table.column align="end">Total</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->orders as $order)
                        <flux:table.row wire:key="order-{{ $order->id }}">
                            <flux:table.cell variant="strong"><a href="{{ route('admin.orders.show', $order) }}" wire:navigate class="inline-block py-2 underline underline-offset-4">{{ $order->number() }}</a></flux:table.cell>
                            <flux:table.cell>{{ $restaurant->formatDateTime($order->created_at) }}</flux:table.cell>
                            <flux:table.cell>{{ $order->type->label() }}</flux:table.cell>
                            <flux:table.cell><flux:badge size="sm" :color="$order->status->color()">{{ $order->status->label() }}</flux:badge></flux:table.cell>
                            <flux:table.cell align="end">{{ $restaurant->formatMoney($order->total) }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>

        <div class="grid gap-6">
            <flux:card>
                <form wire:submit="save" class="grid gap-5">
                    <flux:heading size="lg" level="2">Details</flux:heading>
                    <flux:input wire:model="name" label="Name" maxlength="100" required />
                    <flux:textarea wire:model="note" label="Note for staff" rows="3" maxlength="500" />
                    <flux:button type="submit">Save details</flux:button>
                </form>
            </flux:card>

            @php($entries = $customer->loyaltyEntries()->with('order')->latest('id')->limit(20)->get())
            @if ($entries->isNotEmpty() || $restaurant->loyalty_spend_per_point > 0)
                <flux:card>
                    <flux:heading size="lg" level="2">Loyalty points: {{ number_format($customer->points()) }}</flux:heading>
                    <ul class="mt-4 grid gap-3 text-zinc-800 dark:text-white">
                        @forelse ($entries as $entry)
                            <li wire:key="entry-{{ $entry->id }}">
                                <p class="flex justify-between gap-4 font-medium"><span>{{ $entry->kind->label() }}{{ $entry->order ? ', order '.$entry->order->number() : '' }}</span><span class="tabular-nums">{{ $entry->points > 0 ? '+' : '' }}{{ number_format($entry->points) }}</span></p>
                                <flux:text>{{ $restaurant->formatDateTime($entry->created_at) }}{{ $entry->remaining > 0 && $entry->expires_at ? '. '.number_format($entry->remaining).' left until '.$entry->expires_at->timezone($restaurant->timezone)->format('j F Y') : '' }}</flux:text>
                            </li>
                        @empty
                            <li><flux:text class="text-base">No points yet.</flux:text></li>
                        @endforelse
                    </ul>
                </flux:card>
            @endif
        </div>
    </div>
</section>
