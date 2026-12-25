<?php

use App\Actions\MoveRecord;
use App\Concerns\NormalizesInput;
use App\Models\Faq;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Questions')] class extends Component {
    use NormalizesInput;

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $question = '';

    public string $answer = '';

    public bool $is_published = true;

    public function boot(): void
    {
        $this->authorize('manage-content');
    }

    public function create(): void
    {
        $this->reset();
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $faq = Faq::query()->findOrFail($id);

        $this->create();
        $this->editingId = $faq->id;
        $this->question = $faq->question;
        $this->answer = $faq->answer;
        $this->is_published = $faq->is_published;
    }

    public function save(): void
    {
        $data = $this->validate([
            'question' => ['required', 'string', 'max:200'],
            'answer' => ['required', 'string', 'max:2000'],
            'is_published' => ['boolean'],
        ]);

        $faq = $this->editingId === null
            ? new Faq(['position' => (int) Faq::query()->max('position') + 1])
            : Faq::query()->findOrFail($this->editingId);

        $faq->fill($data)->save();

        $this->showForm = false;
        Flux::toast(variant: 'success', text: 'Question saved.');
    }

    public function move(int $id, bool $up, MoveRecord $moveRecord): void
    {
        $moveRecord->handle($this->ordered(), $id, $up);
    }

    public function delete(int $id): void
    {
        Faq::query()->findOrFail($id)->delete();

        Flux::toast(variant: 'success', text: 'Question deleted.');
    }

    /**
     * @return Collection<int, Faq>
     */
    #[Computed]
    public function faqs(): Collection
    {
        return $this->ordered()->get();
    }

    /**
     * @return Builder<Faq>
     */
    private function ordered(): Builder
    {
        return Faq::query()->orderBy('position')->orderBy('id');
    }
}; ?>

<section>
    <x-admin.heading title="Questions" description="Questions and answers for guests. The first four also appear on the home page.">
        <flux:button variant="primary" icon="plus" wire:click="create">Add question</flux:button>
    </x-admin.heading>

    @if ($this->faqs->isEmpty())
        <flux:text class="text-base">There are no questions yet.</flux:text>
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Question</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column>Order</flux:table.column>
                <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->faqs as $faq)
                    <flux:table.row wire:key="faq-{{ $faq->id }}">
                        <flux:table.cell variant="strong" class="min-w-56 whitespace-normal">{{ $faq->question }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($faq->is_published)
                                Shown
                            @else
                                <flux:badge size="sm">Hidden</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <x-admin.move-buttons :id="$faq->id" :name="$faq->question" :first="$loop->first" :last="$loop->last" />
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <div class="flex justify-end">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $faq->id }})" aria-label="Edit {{ $faq->question }}" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $faq->id }})" wire:confirm="Delete this question?" aria-label="Delete {{ $faq->question }}" />
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal wire:model.live="showForm" variant="flyout" class="w-full md:w-lg">
        @if ($showForm)
            <form wire:submit="save" class="grid gap-6">
                <flux:heading size="lg">{{ $editingId ? 'Edit question' : 'Add question' }}</flux:heading>
                <flux:input wire:model="question" label="Question" maxlength="200" required />
                <flux:textarea wire:model="answer" label="Answer" maxlength="2000" rows="6" required />
                <flux:switch wire:model="is_published" align="left" label="Show on the website" />
                <flux:button type="submit" variant="primary">Save question</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
