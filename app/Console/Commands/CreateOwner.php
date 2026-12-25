<?php

namespace App\Console\Commands;

use App\Actions\Fortify\CreateNewUser;
use App\Enums\Role;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only way to get a first account, because public registration is closed.
 */
#[Signature('owner:create')]
#[Description('Create an owner account')]
class CreateOwner extends Command
{
    public function handle(CreateNewUser $createNewUser): int
    {
        try {
            $user = $createNewUser->create([
                'name' => (string) $this->ask('Name'),
                'email' => Str::lower((string) $this->ask('Email')),
                'password' => (string) $this->secret('Password'),
                'password_confirmation' => (string) $this->secret('Repeat the password'),
            ]);
        } catch (ValidationException $exception) {
            $this->error($exception->validator->errors()->first());

            return self::FAILURE;
        }

        $user->forceFill(['role' => Role::Owner, 'email_verified_at' => now()])->save();
        $this->info("{$user->email} can now sign in as an owner.");

        return self::SUCCESS;
    }
}
