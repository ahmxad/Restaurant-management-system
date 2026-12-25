<?php

namespace App\Concerns;

use App\Services\ImageStore;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * An optional image field in a Livewire form.
 */
trait UploadsImage
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $image = null;

    public bool $removeImage = false;

    /**
     * Check a chosen file at once, so a bad one is never previewed.
     */
    public function updatedImage(): void
    {
        $this->validateOnly('image', ['image' => ImageStore::rules()]);
        $this->removeImage = false;
    }

    /**
     * Run a save with the path the record should now have, then delete the file it replaced.
     *
     * @param  callable(string|null): mixed  $save
     */
    protected function saveWithImage(?string $currentPath, string $directory, callable $save): void
    {
        $store = app(ImageStore::class);

        $path = match (true) {
            $this->image !== null => $store->store($this->image, $directory),
            $this->removeImage => null,
            default => $currentPath,
        };

        $save($path);

        if ($path !== $currentPath) {
            $store->delete($currentPath);
        }

        $this->reset('image', 'removeImage');
    }
}
