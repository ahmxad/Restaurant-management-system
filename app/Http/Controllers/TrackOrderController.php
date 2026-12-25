<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Response;

class TrackOrderController extends Controller
{
    /**
     * Show an order to anyone who has its link, so the page leaves out names, addresses, notes and full phone numbers.
     */
    public function __invoke(string $token): Response
    {
        $order = Order::query()->withToken($token)->with(['items.addOns', 'statusChanges', 'discounts'])->firstOrFail();

        // The address of this page is a secret, so it must not reach search engines or other websites.
        return response()->view('pages.track-order', ['order' => $order])->withHeaders([
            'X-Robots-Tag' => 'noindex',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
