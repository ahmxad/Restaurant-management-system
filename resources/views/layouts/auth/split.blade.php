<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-parchment-50 antialiased dark:bg-coal-950">
        <div class="grid min-h-dvh lg:grid-cols-2">
            <header class="ground-coal relative isolate hidden overflow-hidden lg:block">
                <x-site.photo name="skewer-beside-embers" alt="" sizes="50vw" class="absolute inset-0 -z-10 size-full" />
                <div class="absolute inset-0 -z-10 bg-linear-to-b from-coal-950/90 to-transparent to-40%"></div>
                <x-site.logo class="m-10" />
            </header>

            <main class="flex flex-col items-center justify-center gap-10 px-6 py-12 text-coal-950 dark:text-parchment-100">
                <x-site.logo class="lg:hidden" />
                <div class="w-full max-w-sm">
                    {{ $slot }}
                </div>
            </main>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
