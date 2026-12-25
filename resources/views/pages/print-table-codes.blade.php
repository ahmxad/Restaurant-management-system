@inject('restaurant', 'App\Models\RestaurantSettings')

{{-- Standalone and black on white. Each card stays on one page, with a line to cut along. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['fullTitle' => 'Table codes', 'appearance' => false])
    </head>
    <body class="bg-white p-6 text-base text-black print:p-0">
        <main>
            <h1 class="sr-only">Table codes</h1>
            @if ($codes->isEmpty())
                <p>No table has a working code. Create one on the Tables screen.</p>
            @else
                <button type="button" onclick="window.print()" class="mb-6 min-h-11 rounded-lg border-2 border-black px-5 font-semibold print:hidden">Print</button>
            @endif
            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 print:grid-cols-2">
                @foreach ($codes as $code)
                    <section class="grid break-inside-avoid justify-items-center border-2 border-dashed border-black p-6 text-center">
                        <p>{{ $restaurant->name }}</p>
                        <h2 class="text-3xl font-bold">{{ $code['name'] }}</h2>
                        <div role="img" aria-label="Code for {{ $code['name'] }}">{!! $code['svg'] !!}</div>
                        <p class="font-semibold">Scan to order to this table</p>
                    </section>
                @endforeach
            </div>
        </main>
    </body>
</html>
