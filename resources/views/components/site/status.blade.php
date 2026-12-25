@inject('schedule', 'App\Services\OpeningSchedule')

{{-- Whether the restaurant is open now. Shows nothing when no hours are set. --}}
@if ($status = $schedule->status())
    <p {{ $attributes->class('flex items-center gap-3 font-medium') }}>
        <span aria-hidden="true" @class(['size-2.5 shrink-0 rounded-full', 'bg-current' => str_starts_with($status, 'Open'), 'border-2 border-current' => ! str_starts_with($status, 'Open')])></span>
        {{ $status }}
    </p>
@endif
