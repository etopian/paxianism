<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for the admin panel.
 *
 * The panel is not open to "anybody with the admin role" -- it is
 * open to anybody who holds the `view-admin` PERMISSION, which is
 * what the role/permission matrix in the admin panel edits. The
 * check is a permission check and not a role check on purpose: a
 * custom role with the same capabilities gets access too.
 *
 * The route group also carries the `auth` and `verified`
 * middleware, so by the time this runs there IS a signed-in user.
 * A guest is refused with a 403 rather than a redirect -- the
 * `auth` middleware has already dealt with the "not signed in"
 * case.
 */
class EnsureUserCanAccessAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(Response::HTTP_FORBIDDEN);
        }

        // The rule lives in the policy (`UserPolicy::viewAdmin`).
        if (! Gate::forUser($user)->allows('viewAdmin', User::class)) {
            abort(Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
