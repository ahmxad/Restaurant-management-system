<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

/**
 * Follows the links of the public website and saves every page, for hosts without PHP such as GitHub Pages.
 * Views read "app.static_site" to leave out what needs the server.
 */
#[Signature('site:export {directory : A new or empty directory for the files}')]
#[Description('Save the public website as static files under APP_URL')]
class ExportSite extends Command
{
    public function handle(Kernel $kernel): int
    {
        $directory = rtrim((string) $this->argument('directory'), '/');

        if (File::isDirectory($directory) && ! File::isEmptyDirectory($directory)) {
            $this->error("{$directory} is not empty.");

            return self::FAILURE;
        }

        $root = rtrim(config()->string('app.url'), '/');
        config(['app.static_site' => true, 'session.driver' => 'array']);
        URL::forceRootUrl($root);
        URL::forceScheme(Str::before($root, '://'));
        Vite::useHotFile('');

        $queue = ['/'];
        $found = ['/' => true];

        while (($path = array_shift($queue)) !== null) {
            $response = $this->fetch($kernel, $path);

            if ($response->getStatusCode() !== 200) {
                $this->error("{$path} answered {$response->getStatusCode()}.");

                return self::FAILURE;
            }

            if (! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
                $this->write($directory.$path, $this->body($response));

                continue;
            }

            $html = $this->makeStatic($this->body($response), $root);
            $this->write($directory.rtrim($path, '/').'/index.html', $html);

            preg_match_all('~(?:<a [^>]*?href|<script [^>]*?src)="'.preg_quote($root, '~').'(/[^"#?]*)?~', $html, $links);

            foreach ($links[1] as $link) {
                $link = $link === '' ? '/' : $link;

                if (! isset($found[$link]) && ! File::isFile(public_path($link))) {
                    $found[$link] = true;
                    $queue[] = $link;
                }
            }
        }

        $this->write($directory.'/404.html', $this->makeStatic($this->body($this->fetch($kernel, '/not-a-page')), $root));

        foreach (['build', 'images'] as $folder) {
            File::copyDirectory(public_path($folder), "{$directory}/{$folder}");
        }
        foreach (['favicon.ico', 'favicon.svg', 'apple-touch-icon.png'] as $file) {
            File::copy(public_path($file), "{$directory}/{$file}");
        }
        File::copyDirectory(Storage::disk('public')->path(''), "{$directory}/storage");

        $this->info(count($found).' files saved in '.$directory);

        return self::SUCCESS;
    }

    private function fetch(Kernel $kernel, string $path): Response
    {
        // One process renders every page here, so nothing may stay from the page before. Livewire would leave out its script.
        app()->forgetScopedInstances();
        Livewire::flushState();

        return $kernel->handle(Request::create($path));
    }

    /**
     * Files are sent as streams, which only have a body while they are sent.
     */
    private function body(Response $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    /**
     * Livewire would call a server that is not there, so its attributes go. Its script stays, because it carries Alpine.
     */
    private function makeStatic(string $html, string $root): string
    {
        return Str::of($html)
            ->replaceMatches('~\s(?:wire:[\w:.\-]+|data-csrf|data-update-uri|data-module-url)="[^"]*"~', '')
            ->replaceMatches('~(<script [^>]*?src=")(?=/[^/])~', '$1'.$root)
            ->toString();
    }

    private function write(string $path, string $content): void
    {
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $content);
    }
}
