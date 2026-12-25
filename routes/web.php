<?php

use App\Http\Controllers\MenuItemController;
use App\Http\Controllers\PageController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('home');
Route::livewire('menu', 'pages::menu')->name('menu');
Route::livewire('menu/{category}', 'pages::menu')->name('menu.category');
Route::get('menu/{category}/{item}', MenuItemController::class)->name('menu.item');
Route::view('about', 'pages.about')->name('about');
Route::get('gallery', [PageController::class, 'gallery'])->name('gallery');
Route::view('contact', 'pages.contact')->name('contact');
Route::get('questions', [PageController::class, 'faq'])->name('faq');
Route::view('privacy', 'pages.privacy')->name('privacy');
Route::view('terms', 'pages.terms')->name('terms');

Route::get('design-system', function () {
    abort_if(app()->isProduction(), 404);

    return view('pages.design-system');
})->name('design-system');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
