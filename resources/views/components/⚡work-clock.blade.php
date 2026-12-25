<?php

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public function boot(): void
    {
        abort_if(auth()->user()?->role === null, 403);
    }

    public function start(#[CurrentUser] User $user): void
    {
        // Ignored when already started, for example in another tab.
        Attendance::query()->insertOrIgnore(['user_id' => $user->id, 'user_name' => $user->name, 'started_at' => now()]);
        unset($this->current);
    }

    public function end(): void
    {
        $this->current()?->update(['ended_at' => now()]);
        unset($this->current);
    }

    #[Computed]
    public function current(): ?Attendance
    {
        return Attendance::query()->where('user_id', auth()->id())->whereNull('ended_at')->first();
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<div class="mb-8 flex flex-wrap items-center gap-4">
    @if ($this->current)
        <flux:text class="text-base">At work since {{ $restaurant->formatDateTime($this->current->started_at) }}.</flux:text>
        <flux:button icon="stop" wire:click="end" wire:confirm="End your work for now?">End work</flux:button>
    @else
        <flux:text class="text-base">You have not started work.</flux:text>
        <flux:button icon="play" wire:click="start">Start work</flux:button>
    @endif
</div>
