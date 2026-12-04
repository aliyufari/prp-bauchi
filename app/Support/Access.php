<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * The single place that decides which dashboard a signed-in user gets.
 *
 * Every user resolves to exactly ONE dashboard. Nothing the browser sends (URL, query string,
 * props) can change it: the dashboard route, the layout, the sidebar and the area middleware
 * all read from here. When in doubt the answer is NONE (fail closed).
 *
 * Precedence when a user holds several roles:
 *   admin  >  field manager (coordinator / supervisory agent / returning officer, with a location)
 *          >  aspirant  >  portal (party agent, mobilizer, member, ...)  >  none
 */
final class Access
{
    public const ADMIN = 'admin';       // super admin / admin: whole state, every module
    public const SCOPED = 'scoped';     // field managers: only their own state/zone/LGA/ward/PU
    public const ASPIRANT = 'aspirant'; // aspirants: read-only campaign dashboard for their constituency
    public const PORTAL = 'portal';     // field users: mobile-first portal
    public const NONE = 'none';         // suspended, or nothing assigned yet

    /** Roles that run part of the map from the management dashboard. */
    public const FIELD_MANAGER_ROLES = [
        Role::COORDINATOR, Role::SUPERVISORY_AGENT, Role::RETURNING_OFFICER,
    ];

    public static function dashboardFor(User $user): string
    {
        // Request-scoped memo (shared with Jurisdiction, cleared by Jurisdiction::flush()).
        $cache = app('jurisdiction.cache');

        return $cache['access:'.$user->getKey()] ??= self::resolve($user);
    }

    private static function resolve(User $user): string
    {
        if (! $user->is_active) {
            return self::NONE;
        }

        if ($user->hasRole(Role::SUPER_ADMIN->value)) {
            return self::ADMIN;
        }

        // Admins (support admins) get the admin dashboard for the area they were given; none without one.
        if ($user->hasRole(Role::ADMIN->value)) {
            return Jurisdiction::for($user)->hasAccess() ? self::ADMIN : self::NONE;
        }

        if ($user->checkPermissionTo('dashboard.view')) {
            $isFieldManager = $user->hasAnyRole(array_map(fn (Role $r) => $r->value, self::FIELD_MANAGER_ROLES));

            // A field manager without a valid location sees nothing rather than a guessed area.
            if ($isFieldManager && Jurisdiction::for($user)->hasAccess()) {
                return self::SCOPED;
            }

            if (AspirantScope::is($user) && $user->aspirant()->exists()) {
                return self::ASPIRANT;
            }
        }

        if ($user->checkPermissionTo('portal.access')) {
            return self::PORTAL;
        }

        return self::NONE;
    }

    /**
     * Super admins, and admins given the whole state. Campaign-wide setup (elections, aspirants)
     * is reserved for them; an LGA or ward admin only works inside his area.
     */
    public static function isStateWide(User $user): bool
    {
        $j = Jurisdiction::for($user);

        return $j->unrestricted || $j->level === 'state';
    }

    /** 'app' (management layout), 'portal' or 'none'. */
    public static function layoutFor(User $user): string
    {
        return match (self::dashboardFor($user)) {
            self::ADMIN, self::SCOPED, self::ASPIRANT => 'app',
            self::PORTAL => 'portal',
            default => 'none',
        };
    }

    public static function homeFor(User $user): string
    {
        $name = match (self::layoutFor($user)) {
            'app' => 'dashboard',
            'portal' => 'portal.home',
            default => 'dashboard', // renders the "no access assigned" page
        };

        return Route::has($name) ? route($name, [], false) : '/';
    }
}
