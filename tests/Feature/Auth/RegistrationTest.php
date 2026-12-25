<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('public registration is closed', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
    expect(User::count())->toBe(0);
});

test('the command creates an owner who can sign in', function () {
    $this->artisan('owner:create')
        ->expectsQuestion('Name', 'Sana')
        ->expectsQuestion('Email', 'Sana@Example.com')
        ->expectsQuestion('Password', 'a-long-password')
        ->expectsQuestion('Repeat the password', 'a-long-password')
        ->assertSuccessful();

    expect(User::query()->sole())
        ->role->toBe(Role::Owner)
        ->email->toBe('sana@example.com')
        ->hasVerifiedEmail()->toBeTrue()
        ->and(Hash::check('a-long-password', User::query()->sole()->password))->toBeTrue();
});

test('the command refuses an email that is already in use', function () {
    User::factory()->create(['email' => 'sana@example.com']);

    $this->artisan('owner:create')
        ->expectsQuestion('Name', 'Sana')
        ->expectsQuestion('Email', 'sana@example.com')
        ->expectsQuestion('Password', 'a-long-password')
        ->expectsQuestion('Repeat the password', 'a-long-password')
        ->assertFailed();

    expect(User::count())->toBe(1);
});
