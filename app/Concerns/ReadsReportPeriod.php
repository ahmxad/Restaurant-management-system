<?php

namespace App\Concerns;

use App\Enums\ReportKind;
use App\Models\RestaurantSettings;
use App\Services\Report;
use App\Services\Reports;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Reads a report request in one way for the screen and for the file, so both show the same period.
 */
trait ReadsReportPeriod
{
    /**
     * @param  array<string, mixed>  $input
     */
    protected function report(array $input): Report
    {
        $data = Validator::make($input, [
            'kind' => ['required', Rule::enum(ReportKind::class)],
            'from' => ['required', 'date_format:Y-m-d', 'after:2000-01-01'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before:2100-01-01'],
        ], ['to.after_or_equal' => 'The last day is before the first day.', 'from.*' => 'Enter the first day.', 'to.*' => 'Enter the last day.'])
            ->after(function ($validator) use ($input): void {
                if ($validator->errors()->isEmpty() && CarbonImmutable::parse($input['from'])->addYear()->toDateString() < $input['to']) {
                    $validator->errors()->add('to', 'Choose a year at most.');
                }
            })->validate();

        return app(Reports::class)->make(ReportKind::from($data['kind']), CarbonImmutable::parse($data['from']), CarbonImmutable::parse($data['to']));
    }

    protected function today(): CarbonImmutable
    {
        return CarbonImmutable::now(app(RestaurantSettings::class)->timezone);
    }
}
