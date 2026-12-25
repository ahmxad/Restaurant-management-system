@props(['title', 'description' => null])

{{-- The title of a staff page, with its main action in the slot. --}}
<div class="mb-8 flex flex-wrap items-start justify-between gap-4">
    <div>
        <flux:heading size="xl" level="1">{{ $title }}</flux:heading>
        @if ($description)
            <flux:text class="mt-2 max-w-[60ch] text-base">{{ $description }}</flux:text>
        @endif
    </div>
    {{ $slot }}
</div>
