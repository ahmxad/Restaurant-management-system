<?php

use App\Enums\Role;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use Livewire\Livewire;

$contentScreens = ['categories', 'dishes', 'dishes.create', 'extras', 'hours', 'closures', 'questions'];

test('guests are sent to the login page', function (string $screen) {
    $this->get(route("admin.{$screen}"))->assertRedirect(route('login'));
})->with([...$contentScreens, 'settings']);

test('owners can open every screen', function (string $screen) {
    $this->actingAs(User::factory()->create(['role' => Role::Owner]))->get(route("admin.{$screen}"))->assertOk();
})->with([...$contentScreens, 'settings']);

test('managers can open every screen except the restaurant details', function () use ($contentScreens) {
    $this->actingAs(User::factory()->create(['role' => Role::Manager]));

    foreach ($contentScreens as $screen) {
        $this->get(route("admin.{$screen}"))->assertOk();
    }

    $this->get(route('admin.settings'))->assertForbidden();
});

test('other accounts are refused by the page and by the component', function (?Role $role) use ($contentScreens) {
    $this->actingAs(User::factory()->create(['role' => $role]));

    foreach ([...$contentScreens, 'settings'] as $screen) {
        $this->get(route("admin.{$screen}"))->assertForbidden();
    }

    $this->get(route('admin.dishes.edit', MenuItem::factory()->create()))->assertForbidden();

    foreach (['categories', 'dishes', 'dish-form', 'extras', 'hours', 'closures', 'questions', 'settings'] as $component) {
        Livewire::test("pages::admin.{$component}")->assertForbidden();
    }

    $this->get(route('dashboard'))->assertOk()->assertDontSee(route('admin.dishes'));
})->with([null, Role::Kitchen, Role::Cashier, Role::FrontDesk, Role::Delivery, Role::Inventory]);

test('owner, manager and cashier open orders', function (Role $role) {
    $this->actingAs(User::factory()->create(['role' => $role]));

    $this->get(route('admin.orders'))->assertOk();
    $this->get(route('admin.orders.show', Order::factory()->create()))->assertOk();
})->with([Role::Owner, Role::Manager, Role::Cashier]);

test('other accounts cannot open orders', function (?Role $role) {
    $this->actingAs(User::factory()->create(['role' => $role]));
    $order = Order::factory()->create();

    $this->get(route('admin.orders'))->assertForbidden();
    $this->get(route('admin.orders.show', $order))->assertForbidden();
    $this->get(route('admin.orders.print', $order))->assertForbidden();
    Livewire::test('pages::admin.order', ['order' => $order])->assertForbidden();

    Livewire::test('pages::admin.orders')->assertForbidden();

    $this->get(route('dashboard'))->assertOk()->assertDontSee(route('admin.orders'));
})->with([null, Role::Kitchen, Role::FrontDesk, Role::Delivery, Role::Inventory]);

test('an account that loses its role cannot finish an action on an open page', function () {
    $user = User::factory()->create(['role' => Role::Manager]);
    $item = MenuItem::factory()->priced()->create();
    $page = Livewire::actingAs($user)->test('pages::admin.dishes');

    $user->forceFill(['role' => null])->save();

    $page->call('setSoldOut', $item->id, true)->assertForbidden();
    expect($item->fresh()->is_sold_out)->toBeFalse();
});

test('an unverified manager must verify the email first', function () {
    $this->actingAs(User::factory()->unverified()->create(['role' => Role::Manager]))
        ->get(route('admin.dishes'))
        ->assertRedirect(route('verification.notice'));
});

test('a role cannot be set by mass assignment', function () {
    expect((new User)->isFillable('role'))->toBeFalse();
});
