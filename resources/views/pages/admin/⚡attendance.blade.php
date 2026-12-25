<?php

use App\Models\Attendance;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Attendance')] class extends Component {
    use WithPagination;

    public function boot(): void
    {
        $this->authorize('manage-staff');
    }

    /**
     * @return LengthAwarePaginator<int, Attendance>
     */
    #[Computed]
    public function attendances(): LengthAwarePaginator
    {
        return Attendance::query()->latest('started_at')->latest('id')->paginate(25);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Attendance" description="Staff start and end their work on the dashboard.">
        <flux:button :href="route('admin.staff')" icon="arrow-left" wire:navigate>Staff</flux:button>
    </x-admin.heading>

    @if ($this->attendances->isEmpty())
        <flux:text class="text-base">Nobody has started work yet.</flux:text>
    @else
        <flux:table :paginate="$this->attendances">
            <flux:table.columns>
                <flux:table.column>Name</flux:table.column>
                <flux:table.column>Started</flux:table.column>
                <flux:table.column>Ended</flux:table.column>
                <flux:table.column align="end">Length</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->attendances as $attendance)
                    <flux:table.row wire:key="attendance-{{ $attendance->id }}">
                        <flux:table.cell variant="strong">{{ $attendance->user_name }}</flux:table.cell>
                        <flux:table.cell>{{ $restaurant->formatDateTime($attendance->started_at) }}</flux:table.cell>
                        <flux:table.cell>{{ $attendance->ended_at ? $restaurant->formatDateTime($attendance->ended_at) : 'At work' }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $attendance->length() }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
