<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\LocationChain;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * "My profile" for everyone who uses the management dashboard. Field managers (coordinators,
 * supervisory agents, returning officers) see their details read-only, because an admin manages
 * their identity; they can still change their password. Others also get an "Edit" button.
 */
class MyProfileController extends Controller
{
    /** Roles whose name, email and picture are managed by an administrator. */
    public const LOCKED_ROLES = ['party_agent', 'super_party_agent', 'coordinator', 'supervisory_agent', 'returning_officer', 'stakeholder', 'campaign_team_member'];

    public function __invoke(Request $request)
    {
        $user = $request->user()->loadMissing('profile');
        $p = $user->profile;

        return Inertia::render('dashboard/MyProfile', [
            'me' => [
                'name' => trim("{$user->first_name} {$user->last_name}"),
                'application_id' => $p?->application_id,
                'email' => $user->email,
                'phone' => $p?->phone,
                'gender' => $p?->gender,
                'occupation' => $p?->occupation,
                'education' => $p?->education_status,
                'avatar_url' => $user->avatar_url,
                'location' => collect(LocationChain::LEVELS)
                    ->mapWithKeys(fn ($l) => [$l => LocationChain::name($l, $p?->{"{$l}_id"})])
                    ->filter(),
                'last_login_at' => $user->last_login_at?->toISOString(),
                'last_login_ip' => $user->last_login_ip,
                'last_login_browser' => $user->last_login_browser,
                'last_login_device' => $user->last_login_device,
            ],
            'canEdit' => ! $user->hasAnyRole(self::LOCKED_ROLES),
        ]);
    }
}
