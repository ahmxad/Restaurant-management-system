<?php

use App\Concerns\NormalizesInput;
use App\Enums\Tender;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\RestaurantSettings;
use App\Models\User;
use App\Services\OpeningSchedule;
use Flux\Flux;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Expenses')] class extends Component {
    use NormalizesInput, WithPagination;

    public bool $showForm = false;

    #[Locked]
    public ?int $voidingId = null;

    public bool $showVoid = false;

    public string $expense_category_id = '';

    public string $newCategory = '';

    public string $spent_on = '';

    public string $amount = '';

    public string $tender = 'cash';

    public string $description = '';

    public string $void_reason = '';

    public function boot(): void
    {
        $this->authorize('view-finance');
    }

    public function create(OpeningSchedule $schedule): void
    {
        $this->resetExcept('paginators');
        $this->resetErrorBag();
        $this->spent_on = $schedule->now()->toDateString();
        $this->showForm = true;
    }

    public function save(RestaurantSettings $settings, OpeningSchedule $schedule, #[CurrentUser] User $user): void
    {
        $data = $this->validate([
            'expense_category_id' => ['nullable', 'required_without:newCategory', 'integer', 'exists:expense_categories,id'],
            'newCategory' => ['nullable', 'string', 'max:60'],
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$schedule->now()->toDateString()],
            'amount' => ['required', 'regex:'.$settings->pricePattern(), 'numeric', 'gt:0'],
            'tender' => ['required', Rule::enum(Tender::class)],
            'description' => ['required', 'string', 'max:200'],
        ], [
            'expense_category_id.required_without' => 'Choose a category, or enter a new one.',
            'spent_on.before_or_equal' => 'This day is in the future.',
            'amount.*' => 'Enter an amount such as 2500.',
        ]);

        Expense::query()->create([
            'expense_category_id' => $data['newCategory'] === null
                ? (int) $data['expense_category_id']
                : ExpenseCategory::query()->createOrFirst(['name' => $data['newCategory']])->id,
            'spent_on' => $data['spent_on'],
            'amount' => $settings->parseMoney($data['amount']),
            'tender' => $data['tender'],
            'description' => $data['description'],
            'user_id' => $user->id,
            'user_name' => $user->name,
        ]);

        $this->showForm = false;
        Flux::toast(variant: 'success', text: 'Expense saved.');
    }

    public function askVoid(int $id): void
    {
        $this->resetErrorBag();
        $this->voidingId = Expense::query()->whereNull('voided_at')->findOrFail($id)->id;
        $this->void_reason = '';
        $this->showVoid = true;
    }

    public function void(#[CurrentUser] User $user): void
    {
        $data = $this->validate(['void_reason' => ['required', 'string', 'max:200']], ['void_reason.required' => 'Enter what is wrong.']);

        // The condition makes a second click, or a second person, change nothing.
        Expense::query()->whereNull('voided_at')->whereKey($this->voidingId)
            ->update(['voided_at' => now(), 'voided_by_name' => $user->name, 'void_reason' => $data['void_reason']]);

        $this->showVoid = false;
        Flux::toast(variant: 'success', text: 'Expense voided.');
    }

    /**
     * @return LengthAwarePaginator<int, Expense>
     */
    #[Computed]
    public function expenses(): LengthAwarePaginator
    {
        return Expense::query()->with('category')->latest('spent_on')->latest('id')->paginate(25);
    }

    /**
     * @return Collection<int, ExpenseCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return ExpenseCategory::query()->orderBy('name')->get();
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Expenses" description="Rent, bills and other costs. Ingredients belong in purchases. Cash from the till also needs an entry on the till page.">
        <flux:button variant="primary" icon="plus" wire:click="create">Add expense</flux:button>
    </x-admin.heading>

    @if ($this->expenses->isEmpty())
        <flux:text class="text-base">There are no expenses yet.</flux:text>
    @else
        <flux:table :paginate="$this->expenses">
            <flux:table.columns>
                <flux:table.column>Day</flux:table.column>
                <flux:table.column>Category</flux:table.column>
                <flux:table.column>What</flux:table.column>
                <flux:table.column>Entered by</flux:table.column>
                <flux:table.column align="end">Amount</flux:table.column>
                <flux:table.column align="end">Actions</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->expenses as $expense)
                    <flux:table.row wire:key="expense-{{ $expense->id }}">
                        <flux:table.cell>{{ $expense->spent_on->format('j F Y') }}</flux:table.cell>
                        <flux:table.cell>{{ $expense->category->name }}</flux:table.cell>
                        <flux:table.cell class="min-w-56 whitespace-normal">
                            {{ $expense->description }}, {{ Str::lower($expense->tender->label()) }}
                            @if ($expense->voided_at)
                                <flux:text>Voided by {{ $expense->voided_by_name }}: {{ $expense->void_reason }}</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $expense->user_name }}</flux:table.cell>
                        <flux:table.cell align="end" variant="strong"><span @class(['line-through' => $expense->voided_at])>{{ $restaurant->formatMoney($expense->amount) }}</span></flux:table.cell>
                        <flux:table.cell align="end">
                            @if (! $expense->voided_at)
                                <flux:button size="sm" variant="ghost" wire:click="askVoid({{ $expense->id }})" aria-label="Void {{ $expense->description }}">Void</flux:button>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal wire:model.live="showForm" variant="flyout" class="w-full md:w-lg">
        @if ($showForm)
            <form wire:submit="save" class="grid gap-6">
                <flux:heading size="lg">Add expense</flux:heading>
                <flux:select wire:model="expense_category_id" label="Category">
                    <flux:select.option value="">{{ $this->categories->isEmpty() ? 'None yet' : 'Choose' }}</flux:select.option>
                    @foreach ($this->categories as $category)
                        <flux:select.option value="{{ $category->id }}">{{ $category->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="newCategory" label="Or a new category" maxlength="60" />
                <flux:input wire:model="description" label="What was it for" maxlength="200" required />
                <div class="grid grid-cols-2 items-start gap-4">
                    <flux:input wire:model="amount" label="Amount ({{ $restaurant->currency_symbol }})" inputmode="decimal" autocomplete="off" required />
                    <flux:input wire:model="spent_on" type="date" label="Day" required />
                </div>
                <flux:select wire:model="tender" label="Paid with">
                    @foreach (Tender::cases() as $option)
                        <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:button type="submit" variant="primary">Save expense</flux:button>
            </form>
        @endif
    </flux:modal>

    <flux:modal wire:model.live="showVoid" class="w-full md:w-lg">
        @if ($showVoid)
            <form wire:submit="void" class="grid gap-6">
                <flux:heading size="lg">Void this expense</flux:heading>
                <flux:input wire:model="void_reason" label="What is wrong" description="It stays in the list and leaves the reports." maxlength="200" required />
                <flux:button type="submit" variant="danger">Void expense</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
