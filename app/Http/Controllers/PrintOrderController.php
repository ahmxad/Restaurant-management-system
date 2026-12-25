<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Contracts\View\View;

class PrintOrderController extends Controller
{
    public function __invoke(Order $order): View
    {
        return view('pages.print-order', ['order' => $order->load(['items.addOns', 'discounts', 'payments'])]);
    }
}
