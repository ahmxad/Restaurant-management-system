<?php

namespace App\Http\Controllers;

use App\Models\DiningTable;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PrintTableCodesController extends Controller
{
    /**
     * Show the codes of all tables, or of one table, ready to print.
     */
    public function __invoke(Request $request): View
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd));

        $tables = DiningTable::query()
            ->active()
            ->whereNotNull('qr_token')
            ->when($request->integer('table'), fn ($query, int $id) => $query->whereKey($id))
            ->get();

        return view('pages.print-table-codes', [
            'codes' => $tables->map(fn (DiningTable $table) => [
                'name' => $table->name,
                'svg' => preg_replace('/^<\?xml.*?\?>\s*/', '', $writer->writeString(route('table', $table->qr_token))),
            ]),
        ]);
    }
}
