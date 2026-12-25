@props([
    'title',
    'description',
])

<div class="flex w-full flex-col text-center">
    <h1 class="font-display text-4xl">{{ $title }}</h1>
    <flux:subheading class="mt-2 text-base">{{ $description }}</flux:subheading>
</div>
