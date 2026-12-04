<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level wall between the two halves of the app:
 *
 *   area:management  -> /dashboard/*  only for users whose dashboard is admin, scoped or aspirant
 *   area:portal      -> /portal/*     only for users whose dashboard is the portal
 *
 * Controllers still check permissions and jurisdiction; this is the outer wall, so a user can
 * never even open the other side's pages by typing the URL. A browser that lands on the wrong
 * side is sent to its own home; anything else (form posts, API calls) gets a 403.
 */
class EnsureArea
{
    public function handle(Request $request, Closure $next, string $area): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request); // the auth middleware deals with guests
        }

        $layout = Access::layoutFor($user);

        $allowed = match ($area) {
            'management' => $layout === 'app',
            'portal' => $layout === 'portal',
            default => false,
        };

        if ($allowed) {
            return $next($request);
        }

        if ($request->isMethod('GET') && ! $request->expectsJson()) {
            return redirect()->to(Access::homeFor($user));
        }

        abort(403, 'This page is not part of your dashboard.');
    }
}
