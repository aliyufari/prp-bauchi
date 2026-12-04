<?php

namespace App\Http\Middleware;

use App\Support\Jurisdiction;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every web request.
 *
 *  - Starts each request with a clean access cache, so role, permission or location changes
 *    apply on the very next click.
 *  - Signs out an account that was suspended while it was signed in. Login already refuses
 *    inactive accounts; this closes the gap for sessions that were open at the time.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        Jurisdiction::flush();

        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = 'Your account has been suspended. Contact an administrator.';

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $message], 401);
            }

            $request->session()->flash('status', $message);

            // Inertia requests need a full page visit so the client drops the old page state.
            return $request->header('X-Inertia')
                ? Inertia::location(route('login'))
                : redirect()->route('login');
        }

        return $next($request);
    }
}
