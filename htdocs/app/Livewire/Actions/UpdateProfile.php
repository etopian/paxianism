<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\User;

/**
 * Update the ACCOUNT settings of the signed-in user.
 *
 * The account is the private half of the identity: the name the
 * platform shows to the people you message, the email address and
 * the password. Everything the PUBLIC sees -- display name, link,
 * bio, location, avatar, banner -- belongs to a persona and is
 * edited by `App\Livewire\Actions\UpdatePersona`.
 *
 * The action detects a no-diff and skips the DB write, so
 * `updated_at` does not move on a no-op save (this is what
 * `test_no_changes_does_not_write` covers).
 */
class UpdateProfile
{
    /**
     * @param  array{
     *     name?: string,
     *     email?: string,
     * }  $data
     */
    public function update(User $user, array $data): User
    {
        $touched = [];

        if (array_key_exists('name', $data) && $data['name'] !== $user->name) {
            $user->name = $data['name'];
            $touched[] = 'name';
        }

        if (array_key_exists('email', $data) && $data['email'] !== $user->email) {
            $user->email = $data['email'];
            $user->email_verified_at = null;
            $touched[] = 'email';
        }

        if ($touched !== []) {
            $user->save();
        }

        return $user->refresh();
    }
}
