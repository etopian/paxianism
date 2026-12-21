<?php

namespace App\Providers;

use App\Actions\Teams\EnsureCurrentTeam;
use App\Events\UserNotificationReceived;
use App\Http\Middleware\EnsureUserIsEnabled;
use App\Models\Role;
use App\Models\User;
use App\Policies\NotificationPolicy;
use App\Support\Csp;
use App\Support\GeoIp;
use App\Support\PlayOrigin;
use App\Support\Research\Ai\AiClientFactory;
use App\Support\Research\Ai\AiClientInterface;
use App\Support\SeoContext;
use App\Support\Vite as ResilientVite;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Vite as BaseVite;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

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

        // The AI client of the research journal.
        //
        // The client is resolved from the configuration, so a
        // deployment chooses one with `RESEARCH_AI_DRIVER` -- and
        // a deployment that binds the contract in a service
        // provider of its own OVERRIDES this binding.
        //
        // WITHOUT a usable client the factory falls back to the
        // null client: the engine still runs, the peer review
        // simply waits for a reviewer.
        $this->app->bind(AiClientInterface::class, function (): AiClientInterface {
            return AiClientFactory::make();
        });

        // The Content Security Policy nonce.
        //
        // The policy (the middleware) and the markup (the views)
        // must agree on the nonce, so it is generated once per
        // request and shared by both.
        //
        // The binding is SCOPED, not a plain singleton: under
        // Octane the application instance outlives the request, and
        // a nonce that survived from the previous request would be
        // a nonce the attacker could have read.
        $this->app->scoped(Csp::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthenticatedRedirects();
        $this->configureAuthorizationGates();
        $this->configurePolicies();
        $this->configureLivewireMiddleware();
        $this->configureNotificationBroadcasts();
        $this->configureAudioRateLimits();
    }

    /**
     * The per-IP budgets of the audio endpoints.
     *
     * `GET /audio/{stream_key}` and `GET /audio/{slug}/peaks` are HTTP
     * routes, so the `throttle` middleware finally applies to them --
     * unlike the Livewire actions, which need `App\Support\Throttle`
     * inside the action itself.
     *
     * The key is the account when there is one and the IP otherwise:
     * a scraper that stays anonymous is limited per address, a signed
     * in listener per account (so one office behind a NAT does not
     * share a bucket).
     *
     * The limits live in `config/media.php` (`media.stream.*`) so the
     * deployment can loosen them without touching code. The download
     * budget (`?download=1`) is NOT a route middleware: the flag
     * travels in the query string of the same route, so
     * `AudioStreamController::show()` enforces it.
     */
    protected function configureAudioRateLimits(): void
    {
        RateLimiter::for('audio-stream', function (Request $request): Limit {
            return Limit::perMinute((int) config('media.stream.stream_per_minute', 120))
                ->by($this->audioRateLimitKey($request));
        });

        RateLimiter::for('audio-peaks', function (Request $request): Limit {
            return Limit::perMinute((int) config('media.stream.peaks_per_minute', 300))
                ->by($this->audioRateLimitKey($request));
        });
    }

    /**
     * The bucket key of an audio request: the account id, or the
     * client address for a guest.
     */
    private function audioRateLimitKey(Request $request): string
    {
        $user = $request->user();

        return $user !== null
            ? 'user:'.$user->getAuthIdentifier()
            : 'ip:'.$request->ip();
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
        // Both gates delegate to a policy -- the permission is read
        // THERE and nowhere else (`UserPolicy::viewAdmin` and
        // `RolePolicy::create`).
        Gate::define('view-admin', function (?User $user): bool {
            return $user !== null && Gate::forUser($user)->allows('viewAdmin', User::class);
        });

        Gate::define('viewLaratrust', function (?User $user): bool {
            return $user !== null && Gate::forUser($user)->allows('create', Role::class);
        });
    }

    /**
     * Register the policies whose model does not follow the
     * `App\Models\X` -> `App\Policies\XPolicy` convention.
     *
     * Everything else is found by Laravel's auto-discovery (the
     * policy name is the model's short class name plus "Policy"), so
     * `TrackPolicy`, `PersonaPolicy`, `CommunityPolicy` and the
     * rest need no registration.
     */
    protected function configurePolicies(): void
    {
        // The notifications live in Laravel's own table, so the
        // stored model is `DatabaseNotification` and the policy name
        // would not match.
        Gate::policy(DatabaseNotification::class, NotificationPolicy::class);
    }

    /**
     * Re-apply the application's own middleware to the Livewire
     * update requests.
     *
     * Livewire persists its DEFAULT middleware (the authentication,
     * the authorization and the bindings), so a route's `can:` gate
     * and its middleware keep working on every update. The
     * application's OWN middleware is not in that list, which left a
     * hole:
     *
     *  - a SUSPENDED account kept posting from an already-open page
     *    (`EnsureUserIsEnabled` runs in the `web` group, and the
     *    update request does not go through it).
     *
     * Only `EnsureUserIsEnabled` is persisted. The other two cannot
     * be: `EnsureUserCanAccessAdmin` aborts with a 403 for every
     * account without the `view-admin` permission, and
     * `EnsureTeamMembership` aborts when the request carries no team
     * -- a persisted middleware runs on EVERY update, including the
     * ones of the components that have nothing to do with the admin
     * panel or with a team.
     *
     * The admin panel guards itself instead: every admin component
     * asks for the `view-admin` gate in its `mount()` (see
     * `App\Concerns\RequiresAdminAccess`), and every admin action
     * re-checks its own permission.
     */
    protected function configureLivewireMiddleware(): void
    {
        Livewire::addPersistentMiddleware([
            EnsureUserIsEnabled::class,
        ]);
    }

    /**
     * Announce every new notification on the account's own channel.
     *
     * The hook sits on the `DatabaseNotification` model, so it
     * covers EVERY notification the app sends (the likes, the
     * comments, the reposts, the event announcements, the community
     * moderation, the messages) -- the sender does not have to
     * remember to announce anything.
     *
     * The broadcast is a MARKER: the browser's listener asks the
     * server for the fresh count, so the numbers on the screen can
     * never disagree with the database.
     *
     * A failure must not break the action that triggered the
     * notification (a like, a comment, a message): the
     * notification itself is already stored, so the error is logged
     * and the person who clicked the button never sees it.
     */
    protected function configureNotificationBroadcasts(): void
    {
        DatabaseNotification::created(function (DatabaseNotification $notification): void {
            // Only accounts are notified in this app.
            if ($notification->notifiable_type !== User::class) {
                return;
            }

            try {
                UserNotificationReceived::dispatch((int) $notification->notifiable_id);
            } catch (\Throwable $exception) {
                report($exception);
            }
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
