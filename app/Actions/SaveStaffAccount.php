<?php

namespace App\Actions;

use App\Actions\Fortify\CreateNewUser;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates and changes staff accounts. Nobody can change their own role or switch themselves off, so an owner always remains.
 */
class SaveStaffAccount
{
    public function __construct(private readonly CreateNewUser $createNewUser) {}

    /**
     * Create an account that nobody knows the password of. The person chooses one through the emailed link.
     *
     * @throws ValidationException
     */
    public function create(string $name, string $email, ?string $phone, Role $role): User
    {
        // Long and mixed enough for the production password rules.
        $password = Str::password(40);

        $user = DB::transaction(function () use ($name, $email, $phone, $role, $password): User {
            $user = $this->createNewUser->create(['name' => $name, 'email' => Str::lower($email), 'password' => $password, 'password_confirmation' => $password]);
            // Only someone who reads this mailbox can choose the password, so the address needs no second check.
            $user->forceFill(['phone' => $phone, 'role' => $role, 'email_verified_at' => now()])->save();

            return $user;
        });

        $this->sendPasswordLink($user);

        return $user;
    }

    /**
     * @throws ValidationException
     */
    public function update(User $user, string $name, ?string $phone, Role $role, bool $isActive, User $by): User
    {
        if ($user->is($by) && ($role !== $user->role || ! $isActive)) {
            throw ValidationException::withMessages(['role' => 'You cannot change your own role or switch off your own account. Ask another owner.']);
        }

        $user->forceFill(['name' => $name, 'phone' => $phone, 'role' => $role, 'is_active' => $isActive])->save();

        return $user;
    }

    /**
     * @return bool Whether a link was sent. Laravel sends one link per minute to an address.
     */
    public function sendPasswordLink(User $user): bool
    {
        return Password::sendResetLink(['email' => $user->email]) === Password::ResetLinkSent;
    }
}
