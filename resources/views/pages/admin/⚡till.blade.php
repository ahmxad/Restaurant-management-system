<?php

use App\Actions\ManageCashSession;
use App\Concerns\NormalizesInput;
use App\Models\CashSession;
use App\Models\RestaurantSettings;
use App\Models\User;
use Flux\Flux;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Till')] class extends Component {
    use NormalizesInput, WithPagination;

    public string $float = '';

    /** "in" or "out" */
    public string $direction = 'out';

    public string $amount = '';

    public string $reason = '';

    public string $counted = '';

    public string $note = '';

    public function boot(): void
    {
        $this->authorize('use-pos');
    }

    public function open(ManageCashSession $manageSession, RestaurantSettings $settings, #[CurrentUser] User $user): void
    {
        $data = $this->validate(['float' => ['required', 'regex:'.$settings->pricePattern()]], ['float.*' => 'Enter the cash in the till, such as 5000, or 0.']);
        $manageSession->open($settings->parseMoney($data['float']), $user);

        $this->reset();
        Flux::toast(variant: 'success', text: 'The till is open.');
    }

    public function move(ManageCashSession $manageSession, RestaurantSettings $settings, #[CurrentUser] User $user): void
    {
        $data = $this->validate([
            'direction' => ['required', 'in:in,out'],
            'amount' => ['required', 'regex:'.$settings->pricePattern(), 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:200'],
        ], ['amount.*' => 'Enter an amount such as 500.', 'reason.required' => 'Enter what it was for.']);
        $amount = $settings->parseMoney($data['amount']);
        $manageSession->move($data['direction'] === 'out' ? -$amount : $amount, $data['reason'], $user);

        $this->reset('amount', 'reason');
        Flux::toast(variant: 'success', text: 'Saved.');
    }

    public function close(ManageCashSession $manageSession, RestaurantSettings $settings, #[CurrentUser] User $user): void
    {
        $data = $this->validate([
            'counted' => ['required', 'regex:'.$settings->pricePattern()],
            'note' => ['nullable', 'string', 'max:250'],
        ], ['counted.*' => 'Enter the cash you counted, such as 18250.']);
        $manageSession->close($settings->parseMoney($data['counted']), $data['note'], $user);

        $this->reset();
        Flux::toast(variant: 'success', text: 'The till is closed.');
    }

    #[Computed]
    public function session(): ?CashSession
    {
        return CashSession::query()->open()->with('movements')->first();
    }

    /**
     * @return LengthAwarePaginator<int, CashSession>
     */
    #[Computed]
    public function closed(): LengthAwarePaginator
    {
        return CashSession::query()->whereNotNull('closed_at')->latest('closed_at')->paginate(15);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Till" description="Cash payments count while the till is open. Riders hand in their cash before it is closed." />
    <flux:error name="till" class="mb-4" />

    @if ($this->session === null)
        <flux:card class="max-w-md">
            <form wire:submit="open" class="grid gap-5">
                <flux:heading size="lg" level="2">The till is closed</flux:heading>
                <flux:input wire:model="float" label="Cash in the till now ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" required />
                <flux:button type="submit" variant="primary">Open the till</flux:button>
            </form>
        </flux:card>
    @else
        <div class="grid items-start gap-6 lg:grid-cols-3">
            <flux:card>
                <flux:heading size="lg" level="2">Open now</flux:heading>
                <flux:text class="mt-1">Opened by {{ $this->session->opened_by_name }}, {{ $restaurant->formatDateTime($this->session->opened_at) }}</flux:text>
                <dl class="mt-4 grid gap-2 text-zinc-800 dark:text-white">
                    <div class="flex justify-between gap-6"><dt>At opening</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($this->session->opening_float) }}</dd></div>
                    <div class="flex justify-between gap-6"><dt>From orders</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($this->session->cashFromOrders()) }}</dd></div>
                    @foreach ($this->session->movements as $movement)
                        <div class="flex justify-between gap-6"><dt>{{ $movement->reason }} ({{ $movement->user_name }})</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($movement->amount) }}</dd></div>
                    @endforeach
                    <div class="flex justify-between gap-6 text-lg font-semibold"><dt>Should be there</dt><dd class="tabular-nums">{{ $restaurant->formatMoney($this->session->balance()) }}</dd></div>
                </dl>
            </flux:card>

            <flux:card>
                <form wire:submit="move" class="grid gap-5">
                    <flux:heading size="lg" level="2">Cash in or out</flux:heading>
                    <flux:radio.group wire:model="direction" label="Direction">
                        <flux:radio value="out" label="Taken out" />
                        <flux:radio value="in" label="Put in" />
                    </flux:radio.group>
                    <flux:input wire:model="amount" label="Amount ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" required />
                    <flux:input wire:model="reason" label="What for" maxlength="200" required />
                    <flux:button type="submit">Save</flux:button>
                </form>
            </flux:card>

            <flux:card>
                <form wire:submit="close" class="grid gap-5">
                    <flux:heading size="lg" level="2">Close the till</flux:heading>
                    <flux:input wire:model="counted" label="Cash you counted ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" required />
                    <flux:input wire:model="note" label="Note, needed for a difference" maxlength="250" />
                    <flux:button type="submit" variant="primary">Close the till</flux:button>
                </form>
            </flux:card>
        </div>
    @endif

    @if ($this->closed->isNotEmpty())
        <flux:heading size="lg" level="2" class="mt-10 mb-3">Closed tills</flux:heading>
        <flux:table :paginate="$this->closed">
            <flux:table.columns>
                <flux:table.column>Opened</flux:table.column>
                <flux:table.column>Closed</flux:table.column>
                <flux:table.column align="end">Expected</flux:table.column>
                <flux:table.column align="end">Counted</flux:table.column>
                <flux:table.column align="end">Difference</flux:table.column>
                <flux:table.column>Note</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->closed as $session)
                    <flux:table.row wire:key="session-{{ $session->id }}">
                        <flux:table.cell>{{ $restaurant->formatDateTime($session->opened_at) }}, {{ $session->opened_by_name }}</flux:table.cell>
                        <flux:table.cell>{{ $restaurant->formatDateTime($session->closed_at) }}, {{ $session->closed_by_name }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $restaurant->formatMoney($session->expected) }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $restaurant->formatMoney($session->counted) }}</flux:table.cell>
                        <flux:table.cell align="end" variant="strong">{{ $restaurant->formatMoney($session->counted - $session->expected) }}</flux:table.cell>
                        <flux:table.cell class="min-w-48 whitespace-normal">{{ $session->note }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
