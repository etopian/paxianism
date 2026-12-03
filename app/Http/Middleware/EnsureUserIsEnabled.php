<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session of a suspended account.
 *
 * An administrator can suspend a user from the admin panel
 * (`/admin/users`). A suspended account must not be able to keep
 * using an already-open session, so this middleware checks the
 * `disabled_at` column of the signed-in user on EVERY web request:
 * when the account is suspended it is logged out, the session is
 * invalidated and the visitor is sent back to the login screen with
 * an explanation.
 *
 * The check reads an attribute that is already on the user model, so
 * it costs no extra query.
 *
 * The middleware is appended to the `web` group (see
 * `bootstrap/app.php`), which means it covers every cookie-based
 * page -- including the ones that are not behind the `auth`
 * middleware.
 */
class EnsureUserIsEnabled
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isDisabled()) {
            return $next($request);
        }

        // The session is dropped BEFORE the redirect: the login page
        // is behind the `guest` middleware, and `RedirectIfAuthenticated`
        // would bounce a still-authenticated visitor straight back into
        // the app.
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($request->expectsJson()) {
            abort(Response::HTTP_FORBIDDEN, __('This account has been suspended.'));
        }

        return redirect()
            ->route('login')
            ->with('error', __('Your account has been suspended. Please contact an administrator.'));
    }
}
