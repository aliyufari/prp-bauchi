<?php

namespace App\Observers;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ends a user's other sessions when their access changes underneath them:
 *  - the account is suspended, or
 *  - the password is changed (by a manager, or by the user themselves).
 *
 * The middleware EnsureAccountIsActive already blocks suspended users on their next request;
 * this also removes stored sessions and "remember me" tokens so nothing can be replayed.
 */
class UserSecurityObserver
{
    public function updating(User $user): void
    {
        $suspended = $user->isDirty('is_active') && ! $user->is_active;

        if ($suspended || $user->isDirty('password')) {
            // Invalidates every "remember me" cookie issued to this user.
            $user->setRememberToken(Str::random(60));
        }
    }

    public function updated(User $user): void
    {
        $suspended = $user->wasChanged('is_active') && ! $user->is_active;

        if ($suspended || $user->wasChanged('password')) {
            self::endSessions($user, keepCurrent: ! $suspended);
        }
    }

    public function deleted(User $user): void
    {
        self::endSessions($user, keepCurrent: false);
    }

    /** Remove stored sessions of $user. Keeps the current browser session when the user changed their own password. */
    public static function endSessions(User $user, bool $keepCurrent = true): void
    {
        if (config('session.driver') !== 'database') {
            return; // other drivers: EnsureAccountIsActive still blocks suspended users per request
        }

        $current = request()->hasSession() && request()->user()?->is($user)
            ? request()->session()->getId()
            : null;

        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->when($keepCurrent && $current, fn ($q) => $q->where('id', '!=', $current))
            ->delete();
    }
}
