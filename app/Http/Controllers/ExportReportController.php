<?php

namespace App\Http\Controllers;

use App\Concerns\ReadsReportPeriod;
use App\Models\RestaurantSettings;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportReportController extends Controller
{
    use ReadsReportPeriod;

    public function __invoke(Request $request, RestaurantSettings $settings): StreamedResponse
    {
        $input = $request->only(['kind', 'from', 'to']);
        $lines = $this->report($input)->csv($settings);

        return response()->streamDownload(function () use ($lines): void {
            $file = fopen('php://output', 'w') ?: throw new \RuntimeException('The file cannot be written.');
            // Excel reads the file as UTF-8 only with this mark.
            fwrite($file, "\u{FEFF}");

            foreach ($lines as $line) {
                fputcsv($file, $line, escape: '');
            }

            fclose($file);
        }, "{$input['kind']}-{$input['from']}-to-{$input['to']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
