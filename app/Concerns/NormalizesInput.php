<?php

namespace App\Concerns;

/**
 * Trims text and turns empty text into null before validation.
 * Laravel does this for ordinary forms, but Livewire requests skip that middleware.
 */
trait NormalizesInput
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function prepareForValidation($attributes): array
    {
        array_walk_recursive($attributes, function (mixed &$value): void {
            if (is_string($value)) {
                $value = trim($value) === '' ? null : trim($value);
            }
        });

        return $attributes;
    }
}
