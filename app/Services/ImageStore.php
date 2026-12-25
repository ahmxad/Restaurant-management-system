<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Keeps uploaded images on the public disk. Each one is redrawn as WebP in two widths,
 * which drops hidden metadata and anything in the file that is not a picture.
 */
class ImageStore
{
    private const string FULL = '-1600.webp';

    private const string THUMBNAIL = '-480.webp';

    /**
     * Get the rules for an optional upload. The largest size still decodes within PHP's default memory limit.
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['bail', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=200,max_width=4096,max_height=4096'];
    }

    /**
     * Get the small version of a stored image. Demo photos have one size, so their path stays the same.
     */
    public static function thumbnail(string $path): string
    {
        return Str::replaceEnd(self::FULL, self::THUMBNAIL, $path);
    }

    /**
     * Store both sizes of a validated upload and return the path of the large one.
     *
     * @throws ValidationException
     */
    public function store(UploadedFile $file, string $directory, string $field = 'image'): string
    {
        $source = @imagecreatefromstring((string) $file->get());

        if ($source === false) {
            throw ValidationException::withMessages([$field => 'This image could not be read. Try saving it again as JPG or PNG.']);
        }

        imagepalettetotruecolor($source);

        // Phones save photos sideways and note the turn in EXIF, which the new file does not carry.
        $exif = $file->getMimeType() === 'image/jpeg' ? @exif_read_data($file->getRealPath()) : false;
        $turn = match ($exif['Orientation'] ?? 1) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        $path = $directory.'/'.Str::random(32);

        foreach ([self::FULL => 1600, self::THUMBNAIL => 480] as $suffix => $width) {
            $image = imagescale($source, min($width, imagesx($source)));
            $image = $image !== false ? imagerotate($image, $turn, 0) : false;

            if ($image === false) {
                throw new RuntimeException('The image could not be resized.');
            }

            imagesavealpha($image, true);
            ob_start();
            imagewebp($image, quality: 82);

            if (! Storage::disk('public')->put($path.$suffix, (string) ob_get_clean())) {
                throw new RuntimeException('The image could not be saved.');
            }
        }

        return $path.self::FULL;
    }

    /**
     * Delete both sizes of an upload. Demo photos are left alone, because several records share them.
     */
    public function delete(?string $path): void
    {
        if ($path !== null && str_ends_with($path, self::FULL)) {
            Storage::disk('public')->delete([$path, self::thumbnail($path)]);
        }
    }
}
