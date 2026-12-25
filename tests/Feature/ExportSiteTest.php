<?php

use App\Models\MenuCategory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/site-export-'.Str::random(12);
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

test('the exported website works without a server', function () {
    Storage::fake('public', ['url' => 'https://someone.example/angaar/storage']);
    $this->seed(DatabaseSeeder::class);
    // One category is enough to see every kind of page.
    MenuCategory::query()->where('slug', '!=', 'bbq')->update(['is_active' => false]);
    config(['app.url' => 'https://someone.example/angaar']);

    $this->artisan('site:export', ['directory' => $this->directory])->assertSuccessful();

    $html = collect(File::allFiles($this->directory))->filter(fn ($file) => $file->getExtension() === 'html');

    expect($this->directory.'/project/index.html')->toBeFile()
        ->and($this->directory.'/menu/bbq/seekh-kebab/index.html')->toBeFile()
        ->and($this->directory.'/404.html')->toBeFile()
        ->and($this->directory.'/cart')->not->toBeDirectory()
        ->and($this->directory.'/reserve')->not->toBeDirectory()
        ->and($this->directory.'/login')->not->toBeDirectory();

    foreach ($html as $file) {
        $content = $file->getContents();

        // The time of the export says nothing about the time of a visit.
        expect(preg_match('/.{0,60}(?:\swire:|Open now|Closed now|, today<|Not served right now<)/', $content, $stale))->toBe(0, $stale[0] ?? '')
            ->and(preg_match('~(?:href|src)="/[^/][^"]*~', $content, $local))->toBe(0, $local[0] ?? '');

        if ($file->getFilename() !== '404.html') {
            expect($content)->toMatch('~<script src="https://someone\.example/angaar/livewire-~');
        }

        preg_match_all('~(?:href|src)="https://someone\.example/angaar([^"#?]*)~', $content, $links);

        foreach (array_unique($links[1]) as $path) {
            $target = $this->directory.$path;

            expect(is_file($target) || is_file("{$target}/index.html"))->toBeTrue("{$path} in {$file->getRelativePathname()} is missing");
        }
    }
});

test('an export never writes over existing files', function () {
    File::ensureDirectoryExists($this->directory);
    File::put($this->directory.'/keep.txt', 'mine');

    $this->artisan('site:export', ['directory' => $this->directory])->assertFailed();

    expect(File::files($this->directory))->toHaveCount(1);
});
