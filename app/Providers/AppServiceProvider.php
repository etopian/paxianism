<?php

namespace App\Providers;

use App\Actions\Teams\EnsureCurrentTeam;
use App\Enums\UserPermission;
use App\Models\User;
use App\Support\GeoIp;
use App\Support\PlayOrigin;
use App\Support\SeoContext;
use App\Support\Vite as ResilientVite;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Foundation\Vite as BaseVite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Swap Laravel's Vite for a subclass that probes the dev
        // server before trusting `public/hot`.
        //
        // The framework only checks that the hot file EXISTS, so an
        // orphaned file (left behind by an abruptly killed dev
        // server) makes every page point its stylesheet and script
        // tags at a port nobody is listening on. The browser then
        // loads no CSS and no JS at all and the app renders as
        // unstyled markup. `App\Support\Vite` falls back to the
        // built manifest in that case.
        //
        // The binding replaces the singleton registered by
        // `FoundationServiceProvider`; the framework provider is
        // registered before the application providers, so this
        // binding wins.
        $this->app->singleton(BaseVite::class, ResilientVite::class);

        // The SEO metadata of the page that is being rendered.
        //
        // The payload itself lives in the REQUEST's attributes (see
        // `App\Support\SeoContext`), so the binding is only a
        // convenience: the state is per request whatever the
        // container does.
        $this->app->scoped(SeoContext::class);

        // The audience analytics.
        //
        // The geocoder holds the MaxMind reader, and opening the
        // database costs a file read -- so it is shared for the
        // request. The resolver uses it to turn the address of a
        // listener into a country.
        $this->app->singleton(GeoIp::class);
        $this->app->singleton(PlayOrigin::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthenticatedRedirects();
        $this->configureAuthorizationGates();
    }

    /**
     * Define the gates of the admin plane.
     *
     * `view-admin` opens the panel at `/admin`. It is a PERMISSION
     * and not a role, so a custom role with the same capabilities
     * gets access too.
     *
     * `viewLaratrust` is the gate the Laratrust package uses for its
     * own panel (mounted at `/admin/laratrust`). The package defines
     * it as "the local environment only" -- we replace it with the
     * `manage-roles` permission, which only the super admin holds.
     *
     * NOTE: `laratrust.permissions_as_gates` is OFF on purpose. With
     * it ON, Laratrust installs a `Gate::before` hook that returns
     * `true` for anybody holding the permission, which would silently
     * BYPASS the application's policies (e.g. `TrackPolicy::delete`).
     */
    protected function configureAuthorizationGates(): void
    {
        Gate::define('view-admin', function (?User $user): bool {
            return $user !== null && $user->hasUserPermission(UserPermission::ViewAdmin);
        });

        Gate::define('viewLaratrust', function (?User $user): bool {
            return $user !== null && $user->hasUserPermission(UserPermission::ManageRoles);
        });
    }

    /**
     * Configure where an already-authenticated user is sent when they hit
     * a guest-only route (e.g. POST /login with a live session cookie).
     *
     * Laravel's default implementation calls `route('dashboard')`, but the
     * dashboard lives behind the team-scoped `{current_team}` prefix. When
     * no team is active there is no parameter to fill in and the call
     * throws a UrlGenerationException -- which turned a double-submitted
     * login form into a 500. Resolve the user's team explicitly instead.
     */
    protected function configureAuthenticatedRedirects(): void
    {
        RedirectIfAuthenticated::redirectUsing(function (Request $request): string {
            $user = $request->user();

            $team = $user ? app(EnsureCurrentTeam::class)->handle($user) : null;

            return $team
                ? route('dashboard', ['current_team' => $team->slug])
                : route('home');
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
