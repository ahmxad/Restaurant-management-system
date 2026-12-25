<?php

use App\Services\ImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => Storage::fake('public'));

test('an upload is stored as WebP in two widths', function () {
    $path = app(ImageStore::class)->store(UploadedFile::fake()->image('dish.png', 2400, 1200), 'menu');

    [$width, $height, $type] = getimagesize(Storage::disk('public')->path($path));
    [$smallWidth] = getimagesize(Storage::disk('public')->path(ImageStore::thumbnail($path)));

    expect([$width, $height, $type, $smallWidth])->toBe([1600, 800, IMAGETYPE_WEBP, 480]);
});

test('a small upload is never enlarged', function () {
    $path = app(ImageStore::class)->store(UploadedFile::fake()->image('dish.jpg', 300, 200), 'menu');

    expect(getimagesize(Storage::disk('public')->path($path))[0])->toBe(300);
});

test('a sideways phone photo is turned upright', function () {
    $jpeg = UploadedFile::fake()->image('phone.jpg', 400, 200)->getContent();
    $exif = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
    $turned = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

    $path = app(ImageStore::class)->store(UploadedFile::fake()->createWithContent('phone.jpg', $turned), 'menu');

    [$width, $height] = getimagesize(Storage::disk('public')->path($path));
    expect([$width, $height])->toBe([200, 400]);
});

test('a damaged image is refused with a message', function () {
    $broken = substr(UploadedFile::fake()->image('dish.png', 400, 400)->getContent(), 0, 60);

    app(ImageStore::class)->store(UploadedFile::fake()->createWithContent('dish.png', $broken), 'menu');
})->throws(ValidationException::class, 'could not be read');

test('deleting removes both sizes of an upload but keeps demo photos', function () {
    $path = app(ImageStore::class)->store(UploadedFile::fake()->image('dish.png', 600, 400), 'menu');
    Storage::disk('public')->put('menu/seekh-kebab.webp', 'demo');

    app(ImageStore::class)->delete($path);
    app(ImageStore::class)->delete('menu/seekh-kebab.webp');
    app(ImageStore::class)->delete(null);

    expect(Storage::disk('public')->allFiles())->toBe(['menu/seekh-kebab.webp']);
});
