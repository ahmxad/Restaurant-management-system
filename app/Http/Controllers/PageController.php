<?php

namespace App\Http\Controllers;

use App\Models\Faq;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use Illuminate\Contracts\View\View;

class PageController extends Controller
{
    public function home(): View
    {
        return view('pages.home', [
            'dishes' => MenuItem::query()
                ->visible()
                ->where('is_featured', true)
                ->with(['category', 'variants', 'schedules'])
                ->orderBy('position')
                ->orderBy('id')
                ->limit(4)
                ->get(),
            'categories' => MenuCategory::query()->visible()->where('is_featured', true)->limit(4)->get(),
            'faqs' => Faq::query()->published()->limit(4)->get(),
        ]);
    }

    public function gallery(): View
    {
        return view('pages.gallery', [
            'items' => MenuItem::query()
                ->visible()
                ->whereNotNull('image_path')
                ->with('category')
                ->orderBy('menu_category_id')
                ->orderBy('position')
                ->limit(24)
                ->get(),
        ]);
    }

    public function faq(): View
    {
        return view('pages.faq', ['faqs' => Faq::query()->published()->get()]);
    }
}
