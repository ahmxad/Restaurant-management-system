<?php

use App\Concerns\NormalizesInput;
use App\Enums\CouponKind;
use App\Models\Coupon;
use App\Models\RestaurantSettings;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Coupons')] class extends Component {
    use NormalizesInput, WithPagination;

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $code = '';

    public string $kind = 'percent';

    public string $value = '';

    public string $maximum_discount = '';

    public string $minimum_order = '0';

    public string $starts_on = '';

    public string $ends_on = '';

    public string $total_limit = '';

    public string $customer_limit = '1';

    public bool $is_active = true;

    public function boot(): void
    {
        $this->authorize('manage-coupons');
    }

    public function create(): void
    {
        $this->resetExcept('paginators');
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id, RestaurantSettings $settings): void
    {
        $coupon = Coupon::query()->findOrFail($id);

        $this->create();
        $this->editingId = $coupon->id;
        $this->code = $coupon->code;
        $this->kind = $coupon->kind->value;
        $this->value = $coupon->kind === CouponKind::Percent ? (string) $coupon->value : $settings->moneyInput($coupon->value);
        $this->maximum_discount = $coupon->maximum_discount === null ? '' : $settings->moneyInput($coupon->maximum_discount);
        $this->minimum_order = $settings->moneyInput($coupon->minimum_order);
        $this->starts_on = (string) $coupon->starts_on?->toDateString();
        $this->ends_on = (string) $coupon->ends_on?->toDateString();
        $this->total_limit = (string) $coupon->total_limit;
        $this->customer_limit = (string) $coupon->customer_limit;
        $this->is_active = $coupon->is_active;
    }

    public function save(RestaurantSettings $settings): void
    {
        $this->code = Coupon::normalize($this->code);
        $money = 'regex:'.$settings->pricePattern();

        $data = $this->validate([
            'code' => ['required', 'regex:/^[A-Z0-9-]{3,30}$/D', Rule::unique(Coupon::class)->ignore($this->editingId)],
            'kind' => ['required', Rule::enum(CouponKind::class)],
            'value' => ['required', ...($this->kind === CouponKind::Percent->value ? ['integer', 'between:1,100'] : [$money, 'numeric', 'gt:0'])],
            'maximum_discount' => ['nullable', $money, 'numeric', 'gt:0'],
            'minimum_order' => ['required', $money],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', ...($this->starts_on === '' ? [] : ['after_or_equal:starts_on'])],
            'total_limit' => ['nullable', 'integer', 'between:1,1000000'],
            'customer_limit' => ['nullable', 'integer', 'between:1,1000000'],
            'is_active' => ['boolean'],
        ], [
            'code.regex' => 'Use 3 to 30 letters, digits or dashes.',
            'value.*' => $this->kind === CouponKind::Percent->value ? 'Enter a whole percentage from 1 to 100.' : 'Enter an amount such as 250.',
            'maximum_discount.*' => 'Enter an amount such as 500, or leave it empty.',
            'minimum_order.*' => 'Enter an amount such as 1000, or 0.',
        ]);

        $coupon = Coupon::query()->findOrNew($this->editingId);
        $coupon->fill([
            ...$data,
            'value' => $data['kind'] === CouponKind::Percent->value ? (int) $data['value'] : $settings->parseMoney($data['value']),
            'maximum_discount' => $data['maximum_discount'] === null ? null : $settings->parseMoney($data['maximum_discount']),
            'minimum_order' => $settings->parseMoney($data['minimum_order']),
        ])->save();

        $this->showForm = false;
        Flux::toast(variant: 'success', text: "{$coupon->code} saved.");
    }

    /**
     * @return LengthAwarePaginator<int, Coupon>
     */
    #[Computed]
    public function coupons(): LengthAwarePaginator
    {
        return Coupon::query()->withCount('uses')->orderByDesc('is_active')->orderBy('code')->paginate(25);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Coupons" description="Codes that guests enter at checkout. They lower the price of the food, not the delivery fee.">
        <flux:button variant="primary" icon="plus" wire:click="create">Add coupon</flux:button>
    </x-admin.heading>

    @if ($this->coupons->isEmpty())
        <flux:text class="text-base">There are no coupons yet.</flux:text>
    @else
        <flux:table :paginate="$this->coupons">
            <flux:table.columns>
                <flux:table.column>Code</flux:table.column>
                <flux:table.column>Discount</flux:table.column>
                <flux:table.column>Rules</flux:table.column>
                <flux:table.column align="end">Used</flux:table.column>
                <flux:table.column align="end">Actions</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->coupons as $coupon)
                    <flux:table.row wire:key="coupon-{{ $coupon->id }}">
                        <flux:table.cell variant="strong">
                            {{ $coupon->code }}
                            @if (! $coupon->is_active)
                                <flux:badge size="sm" class="ms-2">Off</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $coupon->kind === CouponKind::Percent ? $coupon->value.'%' : $restaurant->formatMoney($coupon->value) }}{{ $coupon->maximum_discount ? ', at most '.$restaurant->formatMoney($coupon->maximum_discount) : '' }}</flux:table.cell>
                        <flux:table.cell class="min-w-56 whitespace-normal">{{ collect([
                            $coupon->minimum_order > 0 ? 'from '.$restaurant->formatMoney($coupon->minimum_order) : null,
                            $coupon->starts_on ? 'starts '.$coupon->starts_on->format('j F Y') : null,
                            $coupon->ends_on ? 'ends '.$coupon->ends_on->format('j F Y') : null,
                            $coupon->customer_limit ? $coupon->customer_limit.' per guest' : null,
                        ])->filter()->join(', ') ?: 'None' }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $coupon->uses_count }}{{ $coupon->total_limit ? ' of '.$coupon->total_limit : '' }}</flux:table.cell>
                        <flux:table.cell align="end"><flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $coupon->id }})" aria-label="Edit {{ $coupon->code }}" /></flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal wire:model.live="showForm" variant="flyout" class="w-full md:w-lg">
        @if ($showForm)
            <form wire:submit="save" class="grid gap-6">
                <flux:heading size="lg">{{ $editingId ? 'Edit coupon' : 'Add coupon' }}</flux:heading>
                <flux:input wire:model="code" label="Code" maxlength="30" class:input="uppercase" autocomplete="off" required />
                <flux:select wire:model.live="kind" label="Discount">
                    @foreach (CouponKind::cases() as $option)
                        <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="grid grid-cols-2 items-start gap-4">
                    <flux:input wire:model="value" label="{{ $kind === 'percent' ? 'Percent' : 'Amount ('.$restaurant->currency_symbol.')' }}" inputmode="decimal" autocomplete="off" required />
                    <flux:input wire:model="maximum_discount" label="At most ({{ $restaurant->currency_symbol }})" placeholder="No limit" inputmode="decimal" autocomplete="off" />
                    <flux:input wire:model="starts_on" type="date" label="First day" />
                    <flux:input wire:model="ends_on" type="date" label="Last day" />
                    <flux:input wire:model="total_limit" type="number" min="1" label="Uses in total" placeholder="No limit" />
                    <flux:input wire:model="customer_limit" type="number" min="1" label="Uses per guest" placeholder="No limit" />
                </div>
                <flux:input wire:model="minimum_order" label="Smallest food order ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" required />
                <flux:switch wire:model="is_active" align="left" label="Guests can use it" />
                <flux:button type="submit" variant="primary">Save coupon</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
