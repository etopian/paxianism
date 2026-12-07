<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Lab404\Impersonate\Services\ImpersonateManager;

/**
 * Signing in AS another account.
 *
 * The `lab404/laravel-impersonate` package does the session
 * juggling (it swaps the authenticated user and remembers the
 * original one); this controller is the authorization layer in
 * front of it.
 *
 * ONLY a super admin may impersonate:
 *   - the check is on the server (`$actor->canImpersonate()`),
 *     not just on the button in the admin panel,
 *   - an account that is ALREADY impersonating somebody may not
 *     impersonate again -- otherwise an impersonated account that
 *     happens to hold the role could hop from account to account,
 *   - the routes are POST routes: impersonation changes the
 *     session, so it must not be a GET (a link an attacker could
 *     make an administrator click).
 */
class ImpersonateController extends Controller
{
    public function __construct(private readonly ImpersonateManager $manager) {}

    /**
     * Start impersonating an account.
     */
    public function take(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        if ($actor === null || ! $actor->canImpersonate()) {
            abort(403);
        }

        // The account must be able to be impersonated (a suspended
        // account is out: the `EnsureUserIsEnabled` middleware
        // terminates its session on the next request).
        if (! $user->canBeImpersonated()) {
            abort(403);
        }

        // Nobody impersonates themselves.
        if ($actor->is($user)) {
            abort(403);
        }

        if (! $this->manager->take($actor, $user, 'web')) {
            abort(500);
        }

        // The redirect goes to the HOME page: the impersonated
        // account usually does NOT hold the `view-admin`
        // permission, so the admin panel would answer 403. The
        // banner in the app header tells the administrator what
        // is going on (and offers the way back).
        return redirect()->route('home');
    }

    /**
     * Stop impersonating and go back to the original account.
     */
    public function leave(Request $request): RedirectResponse
    {
        if (! $this->manager->isImpersonating()) {
            abort(403);
        }

        $this->manager->leave();

        // Back to the admin panel: the original account is a super
        // admin, so it can see it.
        return redirect()->route('admin.users');
    }

    /**
     * The accounts that may be impersonated: everything that is
     * not suspended. The list is used by the admin panel's view.
     */
    public static function impersonatable(User $actor): bool
    {
        // The rule lives in the policy (`UserPolicy::impersonate`).
        return Gate::forUser($actor)->allows('impersonate', User::class);
    }
}
