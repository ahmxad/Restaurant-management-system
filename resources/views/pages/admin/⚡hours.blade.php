<?php

use App\Concerns\EditsWeeklyWindows;
use App\Concerns\NormalizesInput;
use App\Models\OpeningHour;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Opening hours')] class extends Component {
    use EditsWeeklyWindows, NormalizesInput;

    public function boot(): void
    {
        $this->authorize('manage-content');
    }

    public function mount(): void
    {
        // Monday first, so the first row usually describes the start of the week.
        $this->fillWindows(OpeningHour::query()->orderByRaw('(weekday + 6) % 7')->orderBy('starts_at')->get());
    }

    public function save(): void
    {
        $data = $this->validate($this->windowRules(), $this->windowMessages());
        $records = $this->windowRecords($data['windows']);

        DB::transaction(function () use ($records): void {
            OpeningHour::query()->delete();

            foreach ($records as $record) {
                OpeningHour::query()->create($record);
            }
        });

        Flux::toast(variant: 'success', text: 'Opening hours saved.');
    }
}; ?>

<section>
    <x-admin.heading title="Opening hours" description="The weekly hours guests see on the website." />

    <form wire:submit="save" class="grid max-w-2xl gap-8">
        <x-admin.weekly-windows :$windows legend="Weekly hours" description="A day without hours is closed. An end time at or before the start time means the next day, so 13:00 until 01:30 closes after midnight." />
        <div>
            <flux:button type="submit" variant="primary">Save hours</flux:button>
        </div>
    </form>
</section>
