<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class OrderPlacedController extends Controller
{
    /**
     * Confirm the order this browser just placed. It comes from the session, so nobody can open another guest's order.
     */
    public function __invoke(): View|RedirectResponse
    {
        $order = Order::query()->with(['items.addOns', 'discounts'])->withToken((string) session('placed_order_token'))->first();

        return $order === null
            ? redirect()->route('menu')
            : view('pages.order-placed', ['order' => $order, 'token' => session('placed_order_token')]);
    }
}
