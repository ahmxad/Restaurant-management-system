<?php

use App\Concerns\ReadsReportPeriod;
use App\Services\Report;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Reports')] class extends Component {
    use ReadsReportPeriod;

    #[Url]
    public string $kind = 'sales';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function boot(): void
    {
        $this->authorize('view-finance');
    }

    public function mount(): void
    {
        $this->from = $this->from ?: $this->today()->startOfMonth()->toDateString();
        $this->to = $this->to ?: $this->today()->toDateString();
    }

    public function period(string $name): void
    {
        $today = $this->today();

        [$from, $to] = match ($name) {
            'today' => [$today, $today],
            'yesterday' => [$today->subDay(), $today->subDay()],
            'week' => [$today->subDays(6), $today],
            'month' => [$today->startOfMonth(), $today],
            'last-month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            default => abort(404),
        };

        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    /**
     * @return array{report: Report|null, problem: string|null}
     */
    public function with(): array
    {
        try {
            return ['report' => $this->report(['kind' => $this->kind, 'from' => $this->from, 'to' => $this->to]), 'problem' => null];
        } catch (ValidationException $exception) {
            return ['report' => null, 'problem' => $exception->validator->errors()->first()];
        }
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Reports" description="Every figure is worked out from the records. These are working figures, not accounts, and no tax is worked out.">
        @if ($report)
            <flux:button icon="arrow-down-tray" :href="route('admin.reports.export', ['kind' => $kind, 'from' => $from, 'to' => $to])">Download CSV</flux:button>
        @endif
    </x-admin.heading>

    <div class="mb-4 grid max-w-3xl items-start gap-4 sm:grid-cols-3">
        <flux:select wire:model.live="kind" label="Report">
            @foreach (['sales' => 'Sales by day', 'products' => 'Dishes', 'categories' => 'Menu categories', 'payments' => 'Payments', 'deliveries' => 'Deliveries', 'inventory' => 'Stock', 'purchases' => 'Purchases', 'expenses' => 'Expenses', 'customers' => 'Customers'] as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:input wire:model.live="from" type="date" label="First day" />
        <flux:input wire:model.live="to" type="date" label="Last day" />
    </div>
    <div class="mb-8 flex flex-wrap gap-2">
        @foreach (['today' => 'Today', 'yesterday' => 'Yesterday', 'week' => 'Last 7 days', 'month' => 'This month', 'last-month' => 'Last month'] as $name => $label)
            <flux:button size="sm" wire:click="period('{{ $name }}')">{{ $label }}</flux:button>
        @endforeach
    </div>

    @if ($report === null)
        <flux:callout variant="danger" icon="exclamation-triangle" role="alert" :heading="$problem" />
    @else
        <flux:heading size="lg" level="2">{{ $report->title }}</flux:heading>
        <flux:text class="mt-1 mb-4 max-w-[70ch] text-base">{{ $report->note }}</flux:text>

        @if ($report->rows === [])
            <flux:text class="text-base">There is nothing in this period.</flux:text>
        @else
            @php($cell = fn (array $row, string $key, string $type) => match (true) {
                ! isset($row[$key]) => '',
                $type === 'money' => $restaurant->formatMoney($row[$key]),
                $type === 'number' => number_format($row[$key]),
                default => $row[$key],
            })
            <flux:table>
                <flux:table.columns>
                    @foreach ($report->columns as $key => [$label, $type])
                        <flux:table.column wire:key="column-{{ $key }}" :align="$type === 'text' ? 'start' : 'end'">{{ $label }}</flux:table.column>
                    @endforeach
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($report->rows as $index => $row)
                        <flux:table.row wire:key="row-{{ $kind }}-{{ $index }}">
                            @foreach ($report->columns as $key => [$label, $type])
                                <flux:table.cell :align="$type === 'text' ? 'start' : 'end'" :variant="$loop->first ? 'strong' : null">{{ $cell($row, $key, $type) }}</flux:table.cell>
                            @endforeach
                        </flux:table.row>
                    @endforeach
                    @if ($report->totals() !== [])
                        <flux:table.row wire:key="totals">
                            @foreach ($report->columns as $key => [$label, $type])
                                <flux:table.cell :align="$type === 'text' ? 'start' : 'end'" variant="strong">{{ $loop->first ? 'Total' : $cell($report->totals(), $key, $type) }}</flux:table.cell>
                            @endforeach
                        </flux:table.row>
                    @endif
                </flux:table.rows>
            </flux:table>
        @endif
    @endif
</section>
