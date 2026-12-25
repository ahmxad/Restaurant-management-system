@props(['image', 'current' => null, 'removing' => false, 'label' => 'Photo'])

{{-- For components that use the UploadsImage concern. --}}
<div class="grid gap-3">
    @if ($image && ! $errors->has('image') && $image->isPreviewable())
        <img src="{{ $image->temporaryUrl() }}" alt="New {{ strtolower($label) }}" class="max-h-40 justify-self-start rounded-lg bg-coal-800 object-contain">
    @elseif ($current && ! $removing)
        <img src="{{ $current }}" alt="Current {{ strtolower($label) }}" class="max-h-40 justify-self-start rounded-lg bg-coal-800 object-contain">
    @endif

    <flux:input type="file" wire:model="image" :$label accept="image/jpeg,image/png,image/webp" description="JPG, PNG or WebP. Up to 2 MB, and at least 200 pixels wide." />
    <flux:text wire:loading wire:target="image" role="status">Uploading</flux:text>

    @if ($current && ! $image)
        <flux:checkbox wire:model.live="removeImage" label="Remove the current {{ strtolower($label) }}" />
    @endif
</div>
