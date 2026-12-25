<?php

namespace App\Http\Controllers;

use App\Models\MenuItem;
use Illuminate\Contracts\View\View;

class MenuItemController extends Controller
{
    /**
     * Show a dish. Hidden dishes, and dishes under the wrong category, are not found.
     */
    public function __invoke(string $category, string $item): View
    {
        $item = MenuItem::query()
            ->visible()
            ->whereRelation('category', 'slug', $category)
            ->with(['category', 'variants', 'schedules', 'addOnGroups.addOns'])
            ->where('slug', $item)
            ->firstOrFail();

        $related = $item->category->items()
            ->visible()
            ->whereKeyNot($item->id)
            ->with(['category', 'variants', 'schedules'])
            ->limit(4)
            ->get();

        return view('pages.menu-item', ['item' => $item, 'related' => $related]);
    }
}
