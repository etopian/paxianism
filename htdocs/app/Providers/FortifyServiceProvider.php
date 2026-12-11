<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Controllers\Auth\SendPasswordResetLink;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\PasskeyLoginResponse;
use App\Http\Responses\RegisterResponse;
use App\Http\Responses\TwoFactorLoginResponse;
use App\Http\Responses\VerifyEmailResponse;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Support\Turnstile;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Contracts\VerifyEmailResponse as VerifyEmailResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(PasskeyLoginResponseContract::class, PasskeyLoginResponse::class);
        $this->app->singleton(RegisterResponseContract::class, RegisterResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
        $this->app->singleton(VerifyEmailResponseContract::class, VerifyEmailResponse::class);

        // The reset-link controller is subclassed so the human check
        // runs BEFORE Cloudflare gets asked to send the email -- a
        // bot must not be able to burn the mailer. Fortify's own
        // routes resolve the controller through the container, so
        // this binding is the whole swap.
        $this->app->singleton(
            PasswordResetLinkController::class,
            SendPasswordResetLink::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configureSuspendedAccountGuard();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Refuse the sign-in of a SUSPENDED account.
     *
     * An administrator can suspend an account from the admin panel
     * (`/admin/users`). The account keeps its data but must not be
     * able to sign in -- neither with its password nor with a
     * passkey.
     *
     * The password login is intercepted with
     * `Fortify::authenticateUsing()`: the callback only VALIDATES
     * the credentials and hands the user back to Fortify (which does
     * the actual `login()` call). It must not log anybody in --
     * Fortify calls it twice (once in the two-factor middleware,
     * once when it authenticates) and a side effect would sign the
     * user in before the two-factor challenge.
     *
     * Only a SUCCESSFUL sign-in of a suspended account is refused. A
     * wrong password still produces the usual "these credentials do
     * not match" error, so the check does not leak which email
     * addresses exist.
     */
    private function configureSuspendedAccountGuard(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            // The Turnstile gate (docs/TURNSTILE.md): the token rides
            // the same POST as the credentials. The verdict is
            // stashed in the SESSION on purpose -- Fortify calls
            // this callback TWICE per login (the two-factor
            // middleware, then the actual authentication) and the
            // token is single-use, so the second call must read the
            // flag instead of double-spending it. The error is keyed
            // by the username field, which is what Flux's email
            // input renders its own error for.
            if (Turnstile::enabled() && ! Turnstile::sessionPassed()) {
                if (! Turnstile::verifyRequest($request)) {
                    throw ValidationException::withMessages([
                        Fortify::username() => [__('The human check failed. Please try again.')],
                    ]);
                }

                Turnstile::markSessionPassed();
            }

            $guard = Auth::guard(config('fortify.guard', 'web'));

            $provider = $guard->getProvider();

            $user = $provider->retrieveByCredentials(
                $request->only(Fortify::username(), 'password')
            );

            if (! $user instanceof User || ! $provider->validateCredentials($user, ['password' => $request->password])) {
                // Let Fortify handle the failure: it increments the
                // login rate limiter and shows the standard error.
                return null;
            }

            if ($user->isDisabled()) {
                throw ValidationException::withMessages([
                    Fortify::username() => [__('Your account has been suspended. Please contact an administrator.')],
                ]);
            }

            // Keep Fortify's default behaviour: a password hashed with
            // an outdated algorithm is rehashed on the sign-in.
            if (config('hashing.rehash_on_login', true)) {
                $provider->rehashPasswordIfRequired($user, ['password' => $request->password]);
            }

            return $user;
        });

        // The passkey sign-in goes through the package's own hook.
        Passkeys::authorizeLoginUsing(function (Request $request, PasskeyUser $user, Passkey $passkey): bool {
            return ! ($user instanceof User) || ! $user->isDisabled();
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => view('pages::auth.login', [
            'teamInvitation' => $this->teamInvitation($request),
        ]));
        Fortify::verifyEmailView(fn () => view('pages::auth.verify-email'));
        Fortify::twoFactorChallengeView(fn () => view('pages::auth.two-factor-challenge'));
        Fortify::confirmPasswordView(fn () => view('pages::auth.confirm-password'));
        Fortify::registerView(fn (Request $request) => view('pages::auth.register', [
            'teamInvitation' => $this->teamInvitation($request),
        ]));
        Fortify::resetPasswordView(fn () => view('pages::auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn () => view('pages::auth.forgot-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }

    /**
     * Get the pending team invitation context for auth pages.
     *
     * @return array{code: string, teamName: string}|null
     */
    private function teamInvitation(Request $request): ?array
    {
        $invitationCode = $request->query('invitation');

        if (! is_string($invitationCode)) {
            return null;
        }

        $invitation = TeamInvitation::query()
            ->with('team')
            ->where('code', $invitationCode)
            ->whereNull('accepted_at')
            ->where(fn ($query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>=', now()))
            ->first();

        if (! $invitation) {
            return null;
        }

        return [
            'code' => $invitation->code,
            'teamName' => $invitation->team->name,
        ];
    }
}
