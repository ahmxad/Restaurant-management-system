@inject('schedule', 'App\Services\OpeningSchedule')

@php($closures = $schedule->upcomingClosures())
@php($showToday = ! config('app.static_site'))

{{-- Weekly hours and upcoming closures from the database. --}}
<div {{ $attributes }}>
    <dl class="text-xl">
        @foreach ($schedule->week() as $day)
            <div @class(['flex items-baseline justify-between gap-6 border-b border-current/20 py-3', 'font-bold' => $showToday && $day['isToday']])>
                <dt>{{ $day['day'] }}@if ($showToday && $day['isToday'])<span class="font-normal">, today</span>@endif</dt>
                <dd class="text-end tabular-nums">{{ $day['hours'] ? implode(', ', $day['hours']) : 'Closed' }}</dd>
            </div>
        @endforeach
    </dl>

    @if ($closures->isNotEmpty())
        <h3 class="mt-8 text-xl font-bold">Holiday closures</h3>
        <ul class="mt-2 grid gap-1 text-lg">
            @foreach ($closures as $closure)
                <li>
                    {{ $closure->reason }}:
                    {{ $closure->starts_on->format('j F') }}@unless ($closure->starts_on->isSameDay($closure->ends_on)) to {{ $closure->ends_on->format('j F') }}@endunless
                </li>
            @endforeach
        </ul>
    @endif
</div>
