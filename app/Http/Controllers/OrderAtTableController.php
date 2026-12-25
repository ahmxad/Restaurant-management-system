<?php

namespace App\Http\Controllers;

use App\Models\DiningTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class OrderAtTableController extends Controller
{
    /**
     * Open the menu for a guest who scanned the code on a table, and remember the table for checkout.
     */
    public function __invoke(string $token): RedirectResponse|Response
    {
        $table = DiningTable::forCode($token);

        if ($table === null) {
            session()->forget('table');

            return response()->view('pages.table-code-invalid', status: 404);
        }

        session(['table' => ['token' => $token, 'name' => $table->name]]);

        return redirect()->route('menu');
    }
}
