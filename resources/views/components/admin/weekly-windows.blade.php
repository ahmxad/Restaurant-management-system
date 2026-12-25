@props(['windows', 'legend', 'description'])

{{-- For components that use the EditsWeeklyWindows concern. --}}
<flux:fieldset>
    <flux:legend>{{ $legend }}</flux:legend>
    <flux:description>{{ $description }}</flux:description>

    <div class="mt-4 grid gap-6">
        @foreach ($windows as $index => $window)
            <div wire:key="window-{{ $index }}" class="grid gap-4 border-b border-zinc-200 pb-6 dark:border-white/10">
                <flux:checkbox.group wire:model="windows.{{ $index }}.days" label="Days">
                    <div class="flex flex-wrap gap-x-5 gap-y-3">
                        @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                            <flux:checkbox value="{{ $weekday }}" label="{{ Carbon\CarbonImmutable::getDays()[$weekday] }}" />
                        @endforeach
                    </div>
                </flux:checkbox.group>

                <div class="flex flex-wrap items-end gap-3">
                    <flux:input type="time" wire:model="windows.{{ $index }}.starts_at" label="From" class="w-36" />
                    <flux:input type="time" wire:model="windows.{{ $index }}.ends_at" label="Until" class="w-36" />
                    <flux:button variant="ghost" icon="trash" wire:click="removeRow('windows', {{ $index }})">Remove</flux:button>
                </div>
            </div>
        @endforeach
    </div>

    <flux:error name="windows" />
    <flux:button size="sm" icon="plus" wire:click="addWindow" class="mt-4">Add hours</flux:button>
</flux:fieldset>
