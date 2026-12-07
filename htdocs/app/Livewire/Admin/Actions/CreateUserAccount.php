<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Actions\Personas\CreatePersona;
use App\Actions\Roles\AssignRole;
use App\Actions\Teams\CreateTeam;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Create an account from the admin panel.
 *
 * The account an administrator creates is a FULL account: it gets
 * the personal team, the default persona (the public identity it
 * acts as) and the roles -- exactly like an account that registers
 * itself, except that the administrator picks the roles and the
 * password.
 *
 * The guards:
 *
 *  1. The actor needs the `manage-users` permission.
 *  2. Handing out ROLES needs the `assign-roles` permission. A
 *     request that carries roles without that permission is
 *     REFUSED (not silently ignored): a hand-crafted request must
 *     not be able to create an administrator.
 *  3. Only a `super_admin` may create an account that holds the
 *     `super_admin` role -- the same rule the role editor uses.
 */
class CreateUserAccount
{
    public function __construct(
        private CreateTeam $createTeam,
        private AssignRole $assignRole,
        private CreatePersona $createPersona,
    ) {
        //
    }

    /**
     * The validation rules of the fields.
     *
     * They live here (and not in the calling component) so the
     * action cannot be called with garbage -- and so the component
     * and the action can never disagree about what is valid.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'max:255',
                'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique(User::class, 'username'),
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class, 'email'),
            ],
            'password' => ['required', 'string', 'min:8'],
            'password_confirmation' => ['required', 'same:password'],
        ];
    }

    /**
     * The custom messages of the validation rules, keyed by the
     * field name and the rule.
     *
     * @return array<string, array<string, string>>
     */
    public static function messages(): array
    {
        return [
            'username' => [
                'regex' => __('The username may only contain letters, numbers, dots, dashes and underscores.'),
            ],
            'password' => [
                'min' => __('The password must be at least 8 characters long.'),
            ],
        ];
    }

    /**
     * The messages in the flat shape a validator expects
     * (`field.rule`).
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
     * Create the account.
     *
     * @param  array{
     *     name?: string,
     *     username?: string,
     *     email?: string,
     *     password?: string,
     *     password_confirmation?: string,
     *     email_verified?: bool,
     *     roles?: array<int, string>
     * }  $data
     *
     * @throws AuthorizationException when the actor is not allowed to do this.
     * @throws ValidationException when the details are not usable.
     */
    public function handle(User $actor, array $data): User
    {
        // The rule lives in the policy (`UserPolicy::create`): the
        // `manage-users` permission.
        $refusal = app(UserPolicy::class)->createRefusal($actor);

        if ($refusal !== null) {
            throw new AuthorizationException($refusal);
        }

        $roles = array_values(array_filter(
            array_map('strval', (array) ($data['roles'] ?? [])),
            fn (string $role): bool => $role !== '',
        ));

        if ($roles !== []) {
            $refusal = app(UserPolicy::class)->assignRolesCapabilityRefusal($actor);

            if ($refusal !== null) {
                throw new AuthorizationException($refusal);
            }
        }

        // Only a super admin may hand out the root role
        // (`UserPolicy::grantSuperAdmin`).
        if (in_array(UserRole::SuperAdmin->value, $roles, true)) {
            $refusal = app(UserPolicy::class)->grantSuperAdminRefusal($actor);

            if ($refusal !== null) {
                throw new AuthorizationException(__('Only a super admin can create a super admin.'));
            }
        }

        $validated = validator([
            'name' => (string) ($data['name'] ?? ''),
            'username' => trim((string) ($data['username'] ?? '')),
            'email' => trim((string) ($data['email'] ?? '')),
            'password' => (string) ($data['password'] ?? ''),
            'password_confirmation' => (string) ($data['password_confirmation'] ?? $data['password'] ?? ''),
        ], self::rules(), self::flattenMessages())->validate();

        return DB::transaction(function () use ($validated, $roles, $data): User {
            $user = User::create([
                'name' => trim((string) $validated['name']),
                'username' => trim((string) $validated['username']),
                'email' => trim((string) $validated['email']),
                'password' => (string) $validated['password'],
            ]);

            // The administrator vouches for the address when they
            // tick the box -- an account that never receives the
            // verification mail would otherwise be stuck.
            if ((bool) ($data['email_verified'] ?? false)) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            // The personal team, exactly like a self-registered
            // account gets.
            $this->createTeam->handle($user, $user->name."'s Team", isPersonal: true);

            // Every new account starts as a `listener`; the
            // administrator may hand out more roles.
            $this->assignRole->handle($user, UserRole::Listener);

            foreach ($roles as $name) {
                $role = Role::query()->where('name', $name)->first();

                if ($role !== null) {
                    $this->assignRole->handle($user, UserRole::tryFrom($name) ?? UserRole::Listener);
                }
            }

            // Every account gets a DEFAULT PERSONA: the public
            // identity it acts as until it switches.
            $this->createPersona->handle($user, ['name' => $user->name], makeDefault: true);

            return $user->refresh();
        });
    }
}
