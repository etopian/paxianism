<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\StorageQuota;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Edit the details of an account from the admin panel.
 *
 * Editable fields:
 *   - name      the display name
 *   - username  the internal login handle -- the admin may repair
 *               it, the account owner may not
 *   - email     the email address (a change resets
 *               `email_verified_at`, so the new address has to be
 *               verified again)
 *   - storage_limit_seconds
 *               the audio storage allowance of the account, in
 *               seconds of audio (`0` means unlimited). The
 *               default is three hours -- see
 *               `App\Support\StorageQuota`.
 *
 * NOT editable here: the roles (see `SetUserRoles`), the account
 * status (see `SetUserDisabled`), the password, and anything the
 * PUBLIC sees (name on the profile, bio, avatar, banner) -- those
 * belong to the account's personas.

 * The guards:
 *
 *  1. The actor needs the `manage-users` permission.
 *  2. The EMAIL ADDRESS of a `super_admin` may only be changed by a
 *     `super_admin`. Changing the address of somebody else is a
 *     takeover: the actor would receive the password-reset mail and
 *     own the account.
 *
 * The guards:
 *
 *  1. The actor needs the `manage-users` permission.
 *  2. The EMAIL ADDRESS of a `super_admin` may only be changed by a
 *     `super_admin`. Changing the address of somebody else is a
 *     takeover: the actor would receive the password-reset mail and
 *     own the account. The other fields of a super admin (the bio,
 *     the location) are harmless and stay editable for everybody.
 */
class UpdateUserAccount
{
    /**
     * The validation rules of the editable fields.
     *
     * The rules live here (and not in the calling component) so the
     * action cannot be called with garbage -- and so the component
     * and the action can never disagree about what is valid.
     *
     * @param  int|null  $userId  The account being edited (its own id
     *                            is ignored by the unique rules).
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?int $userId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'max:255',
                'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique(User::class, 'username')->ignore($userId),
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class, 'email')->ignore($userId),
            ],
            // Ten years of audio, in seconds. The field is a quota,
            // not a number of files -- anything beyond that is a
            // typo.
            'storage_limit_seconds' => ['required', 'integer', 'min:0', 'max:315360000'],
            // How many personas the account may own. 0 means
            // UNLIMITED (the same convention as the audio storage
            // limit above).
            'personas_limit' => ['required', 'integer', 'min:0', 'max:100'],
        ];
    }

    /**
     * The custom messages of the validation rules, keyed by the field
     * name and the rule.
     *
     * @return array<string, array<string, string>>
     */
    public static function messages(): array
    {
        return [
            'username' => [
                'regex' => __('The username may only contain letters, numbers, dots, dashes and underscores.'),
            ],
            'storage_limit_seconds' => [
                'integer' => __('The storage limit must be a whole number of seconds.'),
                'min' => __('The storage limit cannot be negative.'),
                'max' => __('The storage limit cannot be more than ten years.'),
            ],
            'personas_limit' => [
                'integer' => __('The persona limit must be a whole number.'),
                'min' => __('The persona limit cannot be negative.'),
                'max' => __('The persona limit cannot be more than a hundred personas.'),
            ],
        ];
    }

    /**
     * The messages in the flat shape a validator expects
     * (`field.rule`).
     *
     * The `$prefixes` map renames a field: a component that
     * validates the username under the name `editUsername` passes
     * `['username' => 'editUsername']` so the message lands on the
     * right key.
     *
     * @param  array<string, string>  $prefixes
     * @return array<string, string>
     */
    public static function flattenMessages(array $prefixes = []): array
    {
        $flat = [];

        foreach (self::messages() as $field => $rules) {
            $name = $prefixes[$field] ?? $field;

            foreach ($rules as $rule => $message) {
                $flat[$name.'.'.$rule] = $message;
            }
        }

        return $flat;
    }

    /**
     * Apply the given details to the account.
     *
     * @param  array{name?: string, username?: string, email?: string, storage_limit_seconds?: int, personas_limit?: int}  $data
     *
     * @throws AuthorizationException when the actor is not allowed to do this.
     * @throws ValidationException when the details are not usable.
     */
    public function handle(User $actor, User $target, array $data): User
    {
        if (! $actor->hasUserPermission(UserPermission::ManageUsers)) {
            throw new AuthorizationException(__('You are not allowed to edit the accounts.'));
        }

        $email = trim((string) ($data['email'] ?? $target->email));

        if ($email !== $target->email && $this->isSuperAdmin($target) && ! $actor->hasUserRole(UserRole::SuperAdmin)) {
            throw new AuthorizationException(__('Only a super admin can change the email address of a super admin.'));
        }

        $validated = validator(
            array_merge([
                'name' => $target->name,
                'username' => $target->username,
                'email' => $target->email,
                'storage_limit_seconds' => (new StorageQuota)->limitSeconds($target),
                'personas_limit' => $target->personaLimit(),
            ], $data),
            self::rules($target->id),
            self::flattenMessages(),
        )->validate();

        $target->name = trim((string) $validated['name']);
        $target->username = trim((string) $validated['username']);
        $target->storage_limit_seconds = (int) $validated['storage_limit_seconds'];
        // The persona allowance of the account (0 = unlimited).
        $target->personas_limit = (int) $validated['personas_limit'];

        if ($email !== $target->email) {
            $target->email = $email;
            // The new address has not been verified yet.
            $target->email_verified_at = null;
        }

        $target->save();

        return $target->refresh();
    }

    /**
     * Whether the account holds the root role.
     */
    private function isSuperAdmin(User $target): bool
    {
        return $target->roles()
            ->where('name', UserRole::SuperAdmin->value)
            ->exists();
    }
}
