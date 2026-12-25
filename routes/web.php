<?php

use App\Http\Controllers\ExportReportController;
use App\Http\Controllers\MenuItemController;
use App\Http\Controllers\OrderAtTableController;
use App\Http\Controllers\OrderPlacedController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PrintOrderController;
use App\Http\Controllers\PrintTableCodesController;
use App\Http\Controllers\TrackOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('home');
Route::livewire('menu', 'pages::menu')->name('menu');
Route::livewire('menu/{category}', 'pages::menu')->name('menu.category');
Route::get('menu/{category}/{item}', MenuItemController::class)->name('menu.item');
Route::livewire('cart', 'pages::cart')->name('cart');
Route::livewire('checkout', 'pages::checkout')->name('checkout');
Route::get('order-received', OrderPlacedController::class)->name('order.placed');
Route::get('track/{token}', TrackOrderController::class)->whereUuid('token')->middleware('throttle:tracking')->name('order.track');
Route::livewire('reserve', 'pages::reserve')->name('reserve');
Route::get('table/{token}', OrderAtTableController::class)->middleware('throttle:tracking')->name('table');
Route::view('about', 'pages.about')->name('about');
Route::get('gallery', [PageController::class, 'gallery'])->name('gallery');
Route::view('contact', 'pages.contact')->name('contact');
Route::get('questions', [PageController::class, 'faq'])->name('faq');
Route::view('privacy', 'pages.privacy')->name('privacy');
Route::view('terms', 'pages.terms')->name('terms');
Route::view('project', 'pages.project')->name('project');

Route::get('design-system', function () {
    abort_if(app()->isProduction(), 404);

    return view('pages.design-system');
})->name('design-system');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('can:manage-content')->group(function () {
        Route::livewire('categories', 'pages::admin.categories')->name('categories');
        Route::livewire('dishes', 'pages::admin.dishes')->name('dishes');
        Route::livewire('dishes/create', 'pages::admin.dish-form')->name('dishes.create');
        Route::livewire('dishes/{item:id}/edit', 'pages::admin.dish-form')->name('dishes.edit');
        Route::livewire('extras', 'pages::admin.extras')->name('extras');
        Route::livewire('hours', 'pages::admin.hours')->name('hours');
        Route::livewire('closures', 'pages::admin.closures')->name('closures');
        Route::livewire('questions', 'pages::admin.questions')->name('questions');
    });

    Route::middleware('can:manage-orders')->group(function () {
        Route::livewire('orders', 'pages::admin.orders')->name('orders');
        Route::livewire('orders/{order}', 'pages::admin.order')->whereNumber('order')->name('orders.show');
        Route::get('orders/{order}/print', PrintOrderController::class)->whereNumber('order')->name('orders.print');
    });

    Route::middleware('can:manage-floor')->group(function () {
        Route::livewire('tables', 'pages::admin.tables')->name('tables');
        Route::get('tables/codes', PrintTableCodesController::class)->name('tables.codes');
        Route::livewire('reservations', 'pages::admin.reservations')->name('reservations');
    });

    Route::middleware('can:manage-deliveries')->group(function () {
        Route::livewire('dispatch', 'pages::admin.dispatch')->name('dispatch');
        Route::livewire('zones', 'pages::admin.zones')->name('zones');
    });
    Route::livewire('my-deliveries', 'pages::admin.my-deliveries')->middleware('can:deliver-orders')->name('my-deliveries');

    Route::middleware('can:manage-inventory')->group(function () {
        Route::livewire('ingredients', 'pages::admin.ingredients')->name('ingredients');
        Route::livewire('ingredients/{ingredient}', 'pages::admin.ingredient')->whereNumber('ingredient')->name('ingredients.show');
        Route::livewire('recipes', 'pages::admin.recipes')->name('recipes');
        Route::livewire('suppliers', 'pages::admin.suppliers')->name('suppliers');
        Route::livewire('purchases', 'pages::admin.purchases')->name('purchases');
        Route::livewire('purchases/create', 'pages::admin.purchase')->name('purchases.create');
        Route::livewire('purchases/{purchase}', 'pages::admin.purchase')->whereNumber('purchase')->name('purchases.show');
    });

    Route::middleware('can:view-customers')->group(function () {
        Route::livewire('customers', 'pages::admin.customers')->name('customers');
        Route::livewire('customers/{customer}', 'pages::admin.customer')->whereNumber('customer')->name('customers.show');
    });
    Route::livewire('coupons', 'pages::admin.coupons')->middleware('can:manage-coupons')->name('coupons');

    Route::middleware('can:manage-staff')->group(function () {
        Route::livewire('staff', 'pages::admin.staff')->name('staff');
        Route::livewire('attendance', 'pages::admin.attendance')->name('attendance');
    });

    Route::middleware('can:view-finance')->group(function () {
        Route::livewire('expenses', 'pages::admin.expenses')->name('expenses');
        Route::livewire('reports', 'pages::admin.reports')->name('reports');
        Route::get('reports/export', ExportReportController::class)->name('reports.export');
    });

    Route::livewire('till', 'pages::admin.till')->middleware('can:use-pos')->name('till');
    Route::livewire('pos', 'pages::admin.pos')->middleware('can:use-pos')->name('pos');
    Route::livewire('kitchen', 'pages::admin.kitchen')->middleware('can:work-kitchen')->name('kitchen');
    Route::livewire('settings', 'pages::admin.settings')->middleware('can:manage-settings')->name('settings');
});

require __DIR__.'/settings.php';
