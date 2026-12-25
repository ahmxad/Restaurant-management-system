<?php

namespace App\Concerns;

use App\Services\ImageStore;
use Illuminate\Support\Facades\Storage;

/**
 * An optional image on the public disk.
 *
 * @property string|null $image_path
 */
trait HasPublicImage
{
    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    public function thumbnailUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url(ImageStore::thumbnail($this->image_path)) : null;
    }
}
