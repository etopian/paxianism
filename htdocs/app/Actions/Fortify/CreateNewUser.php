<?php

namespace App\Actions\Fortify;

use App\Actions\Personas\CreatePersona;
use App\Actions\Roles\AssignRole;
use App\Actions\Teams\CreateTeam;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\UserRole;
use App\Models\User;
use App\Rules\TurnstileToken;
use App\Support\Turnstile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(
        private CreateTeam $createTeam,
        private AssignRole $assignRole,
        private CreatePersona $createPersona,
    ) {
        //
    }

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $rules = [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            // The Terms of Service and the Privacy Policy are not
            // optional: the checkbox on the registration form has to
            // be ticked. `accepted` is the rule that knows about a
            // checkbox ("1", "on", "yes", "true").
            'terms' => ['accepted', 'required'],
        ];

        // The human check (docs/TURNSTILE.md): the widget injects the
        // token as the hidden `cf-turnstile-response` input of the
        // form. Only required when the check is on -- the tests and
        // a fresh clone never see the field.
        if (Turnstile::enabled()) {
            $rules['cf-turnstile-response'] = ['required', 'string', new TurnstileToken];
        }

        Validator::make($input, $rules)->validate();

        return DB::transaction(function () use ($input) {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
                // When the terms were accepted -- the audit trail.
                'terms_accepted_at' => now(),
            ]);

            $this->createTeam->handle($user, $user->name."'s Team", isPersonal: true);

            // Every new account starts as an `artist` AND a
            // `listener`: anybody who signs up may publish (the
            // `artist` role carries `manage-personas` and
            // `reupload-tracks`) and is of course a listener. The
            // administrative roles (admin, super admin) are handed
            // out from the admin panel.
            $this->assignRole->handle($user, UserRole::Artist);
            $this->assignRole->handle($user, UserRole::Listener);

            // Every account gets a DEFAULT PERSONA: the public
            // identity it acts as until it switches. The account
            // itself never appears on the site -- the persona does.
            $this->createPersona->handle($user, ['name' => $user->name], makeDefault: true);

            return $user;
        });
    }
}
