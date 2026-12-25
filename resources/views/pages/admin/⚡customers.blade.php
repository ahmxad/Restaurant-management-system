<?php

use App\Enums\OrderStatus;
use App\Models\Customer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Customers')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public function boot(): void
    {
        $this->authorize('view-customers');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Customer>
     */
    #[Computed]
    public function customers(): LengthAwarePaginator
    {
        $terms = trim($this->search);
        $digits = (string) preg_replace('/\D/', '', $terms);
        $notCancelled = fn (Builder $orders) => $orders->where('status', '!=', OrderStatus::Cancelled);

        return Customer::query()
            ->when($terms !== '', fn ($query) => $query->where(fn (Builder $match) => $match
                ->whereLike('name', '%'.addcslashes($terms, '\\%_').'%')
                ->when($digits !== '', fn (Builder $query) => $query->orWhereLike('phone_key', '%'.ltrim(substr($digits, -10), '0').'%'))))
            ->withCount(['orders' => $notCancelled])
            ->withSum(['orders' => $notCancelled], 'total')
            ->withMax('orders', 'created_at')
            ->withCasts(['orders_max_created_at' => 'immutable_datetime'])
            ->orderByDesc('orders_max_created_at')
            ->orderByDesc('id')
            ->paginate(25);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Customers" description="Guests who left a phone number with an order. Cancelled orders are not counted." />

    <flux:input wire:model.live.debounce.300ms="search" label="Find a name or phone number" icon="magnifying-glass" maxlength="80" class="mb-6 max-w-sm" />

    @if ($this->customers->isEmpty())
        <flux:text class="text-base">{{ $search === '' ? 'There are no customers yet.' : 'Nobody matches.' }}</flux:text>
    @else
        <flux:table :paginate="$this->customers">
            <flux:table.columns>
                <flux:table.column>Name</flux:table.column>
                <flux:table.column>Phone</flux:table.column>
                <flux:table.column align="end">Orders</flux:table.column>
                <flux:table.column align="end">Order value</flux:table.column>
                <flux:table.column>Last order</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->customers as $customer)
                    <flux:table.row wire:key="customer-{{ $customer->id }}">
                        <flux:table.cell variant="strong"><a href="{{ route('admin.customers.show', $customer) }}" wire:navigate class="inline-block py-2 underline underline-offset-4">{{ $customer->name }}</a></flux:table.cell>
                        <flux:table.cell>{{ $customer->phone }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $customer->orders_count }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $restaurant->formatMoney((int) $customer->orders_sum_total) }}</flux:table.cell>
                        <flux:table.cell>{{ $customer->orders_max_created_at ? $restaurant->formatDateTime($customer->orders_max_created_at) : '' }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
