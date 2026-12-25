<?php

namespace App\Concerns;

use Illuminate\Support\Str;

/**
 * A public address made from the name. It is set once, so links keep working after a rename.
 */
trait HasSlug
{
    public static function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 100, '') ?: 'item';
        $slug = $base;

        for ($number = 2; static::query()->where('slug', $slug)->exists(); $number++) {
            $slug = "{$base}-{$number}";
        }

        return $slug;
    }
}
