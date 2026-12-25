<?php

use App\Actions\AssignRider;
use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Order;
use App\Models\RestaurantSettings;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    RestaurantSettings::factory()->create();
    $this->owner = User::factory()->create(['name' => 'Owner One', 'role' => Role::Owner]);
});

test('only the owner manages staff', function () {
    foreach ([null, ...Role::cases()] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]));

        foreach (['staff', 'attendance'] as $screen) {
            $this->get(route("admin.{$screen}"))->assertStatus($role === Role::Owner ? 200 : 403);
        }
    }

    Livewire::actingAs(User::factory()->create(['role' => Role::Manager]))->test('pages::admin.staff')->assertForbidden();
});

test('every role can do exactly its own work', function () {
    $all = ['manage-content', 'manage-orders', 'use-pos', 'approve-exceptions', 'manage-floor', 'manage-deliveries', 'work-kitchen', 'manage-inventory', 'view-customers', 'manage-coupons', 'view-finance'];
    $expected = [
        'owner' => [...$all, 'manage-staff', 'manage-settings'],
        'manager' => $all,
        'kitchen' => ['work-kitchen'],
        'cashier' => ['manage-orders', 'use-pos'],
        'front_desk' => ['manage-floor'],
        'delivery' => ['deliver-orders'],
        'inventory' => ['manage-inventory'],
    ];

    foreach ([null, ...Role::cases()] as $role) {
        $user = User::factory()->create(['role' => $role]);
        $can = array_keys(array_filter(Gate::abilities(), fn (Closure $ability, string $name) => $user->can($name), ARRAY_FILTER_USE_BOTH));

        expect($can)->toEqualCanonicalizing($expected[$role?->value] ?? [], $role->value ?? 'no role');
    }
});

test('a new person gets a role and chooses a password from the email', function () {
    Notification::fake();
    $page = Livewire::actingAs($this->owner)->test('pages::admin.staff')
        ->call('create')->set('name', 'Bilal')->set('email', $this->owner->email)->set('role', 'chef')->call('save')->assertHasErrors('role')
        ->set('role', 'kitchen')->call('save')->assertHasErrors(['email' => 'unique'])
        ->set('email', 'Bilal@angaar.example')->call('save')->assertHasNoErrors()->assertSee('Bilal');

    $person = User::query()->where('email', 'bilal@angaar.example')->sole();
    expect($person)->role->toBe(Role::Kitchen)->is_active->toBeTrue()->hasVerifiedEmail()->toBeTrue();
    Notification::assertSentTo($person, ResetPassword::class);

    // A second link within a minute is refused.
    $page->call('sendPasswordLink', $person->id);
    Notification::assertSentToTimes($person, ResetPassword::class, 1);
});

test('the owner changes a role, but not their own', function () {
    $person = User::factory()->create(['role' => Role::Kitchen]);

    Livewire::actingAs($this->owner)->test('pages::admin.staff')
        ->call('edit', $person->id)->set('role', 'cashier')->set('email', 'other@angaar.example')->call('save')->assertHasNoErrors()
        ->call('edit', $this->owner->id)->set('role', 'manager')->call('save')->assertHasErrors('role')
        ->set('role', 'owner')->set('is_active', false)->call('save')->assertHasErrors('role');

    expect($person->fresh())->role->toBe(Role::Cashier)->email->toBe($person->email)
        ->and($this->owner->fresh())->role->toBe(Role::Owner)->is_active->toBeTrue();
});

test('a deactivated person loses access at the next request and cannot sign in', function () {
    $person = User::factory()->create(['role' => Role::Manager]);
    $this->actingAs($person)->get(route('admin.orders'))->assertOk();

    Livewire::actingAs($this->owner)->test('pages::admin.staff')->call('edit', $person->id)->set('is_active', false)->call('save')->assertHasNoErrors();

    $this->actingAs($person->fresh())->get(route('admin.orders'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->post(route('login.store'), ['email' => $person->email, 'password' => 'password']);
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
    expect($person->fresh()->can('manage-orders'))->toBeFalse();
});

test('an inactive rider gets no deliveries', function () {
    $rider = User::factory()->create(['role' => Role::Delivery]);
    $rider->forceFill(['is_active' => false])->save();

    app(AssignRider::class)->handle(Order::factory()->delivery()->create(), $rider);
})->throws('does not deliver');

test('a person starts and ends work once', function () {
    $this->actingAs($person = User::factory()->create(['name' => 'Bilal', 'role' => Role::Kitchen]));
    $this->freezeTime();

    $clock = Livewire::test('work-clock')->assertSee('You have not started work')->call('start')->assertSee('At work since')->call('start');
    $this->travel(450)->minutes();
    $clock->call('end')->assertSee('You have not started work')->call('end');

    expect(Attendance::query()->sole())->user_id->toBe($person->id)->length()->toBe('7h 30m');
    $this->actingAs($this->owner)->get(route('admin.attendance'))->assertSee(['Bilal', '7h 30m']);
});

test('the database keeps one open time per person', function () {
    $start = ['user_id' => $this->owner->id, 'user_name' => 'Owner One', 'started_at' => now()];
    Attendance::query()->create($start);
    Attendance::query()->create($start);
})->throws(QueryException::class, 'attendances_one_open');
