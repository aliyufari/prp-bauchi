<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\AspirantOffice;
use App\Enums\ResultStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Result;
use App\Models\User;
use App\Support\Access;
use App\Support\Area;
use App\Support\AspirantDashboard;
use App\Support\ElectionOffices;
use App\Support\Jurisdiction;
use App\Support\SituationReport;
use App\Support\LocationChain;
use App\Support\ScopedLocations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();

        // One user, one dashboard. The kind comes from the server only; nothing in the request can switch it.
        return match (Access::dashboardFor($user)) {
            Access::ADMIN => Inertia::render('dashboard/Index', [
                'view' => 'admin',
                'data' => $this->adminData($request, $user),
            ]),
            Access::ASPIRANT => Inertia::render('dashboard/Index', [
                'view' => 'aspirant',
                'data' => AspirantDashboard::for($user)->data(),
            ]),
            Access::SCOPED => Inertia::render('dashboard/Index', [
                'view' => Jurisdiction::for($user)->level,
                'data' => $this->scopedData($user, Jurisdiction::for($user)),
            ]),
            Access::PORTAL => redirect()->route('portal.home'),
            default => abort(403, 'Your account has no access assigned yet. Contact an administrator.'),
        };
    }

    /* ------------------------------------------------------------------ */
    /* Admin / super admin: the full dashboard                             */
    /* ------------------------------------------------------------------ */

    private function adminData(Request $request, User $user): array
    {
        $locations = ScopedLocations::options($user);
        $filters = $request->validate(['lga' => ['nullable', 'uuid'], 'ward' => ['nullable', 'uuid']]);
        $lgaId = $filters['lga'] ?? null;
        $wardId = $filters['ward'] ?? null;

        // Super admin: the state. Admin: the area he was given. Filters only narrow it.
        $own = Area::forUser($user);
        abort_unless($own, 403, 'No area has been assigned to your account yet.');
        $area = Area::narrowedFor($user, $lgaId, $wardId);

        return [
            'situation' => SituationReport::build($area, ElectionOffices::default()->value),
            'membershipByLga' => $this->membershipByLga($user, $lgaId, $wardId),
            'agentDeployment' => $this->agentDeployment($user, $lgaId, $wardId),
            'aspirant' => $this->governor(),
            'lgas' => $locations['lgas']->map(fn ($lga) => ['id' => $lga->id, 'name' => $lga->name])->values(),
            'wards' => $locations['wards']->map(fn ($ward) => ['id' => $ward->id, 'name' => $ward->name, 'lga_id' => $ward->lga_id])->values(),
            'selectedLga' => (string) ($lgaId ?? ''),
            'selectedWard' => (string) ($wardId ?? ''),
            'filterLevels' => $own->filterLevels(),
            'scope' => $own->level === 'state' ? null : ['level' => $own->level, 'name' => $own->name()],
        ];
    }

    private function peopleQuery(User $viewer, Role $role, ?string $lgaId = null, ?string $wardId = null)
    {
        $base = User::role($role->value)->visibleTo($viewer);

        return $base
            ->when($lgaId, fn ($q) => $q->whereHas('profile', fn ($p) => $p->where('lga_id', $lgaId)))
            ->when($wardId, fn ($q) => $q->whereHas('profile', fn ($p) => $p->where('ward_id', $wardId)));
    }




    /** @return array<int, array{lga: string, count: int}> */
    private function membershipByLga(User $viewer, ?string $lgaId = null, ?string $wardId = null): array
    {
        return DB::table('user_profiles as p')
            ->join('lgas as l', 'l.id', '=', 'p.lga_id')
            ->whereIn('p.user_id', $this->peopleQuery($viewer, Role::MEMBER, $lgaId, $wardId)->select('users.id'))
            ->when($lgaId, fn ($q) => $q->where('p.lga_id', $lgaId))
            ->when($wardId, fn ($q) => $q->where('p.ward_id', $wardId))
            ->groupBy('l.id', 'l.name')
            ->selectRaw('l.name as lga, count(*) as count')
            ->orderByDesc('count')
            ->limit(20)
            ->get()
            ->map(fn ($r) => ['lga' => $r->lga, 'count' => (int) $r->count])
            ->all();
    }

    private function agentDeployment(User $viewer, ?string $lgaId = null, ?string $wardId = null): array
    {
        $agents = fn () => $this->peopleQuery($viewer, Role::PARTY_AGENT, $lgaId, $wardId);

        // Three mutually exclusive buckets, so they always add up to the total (a donut needs that):
        // not yet trained / trained and placed at a polling unit / trained but not placed.
        $total = $agents()->count();
        $trained = fn () => $agents()->whereHas('profile', fn ($q) => $q->where('training_status', true));
        $awaiting = $total - $trained()->count();
        $deployed = $trained()->whereHas('profile', fn ($q) => $q->whereNotNull('pu_id'))->count();
        $unassigned = $total - $awaiting - $deployed;
        $pct = fn (int $n) => $total ? (int) round(($n / $total) * 100) : 0;

        return [
            'deployed' => $deployed,
            'deployedPct' => $pct($deployed),
            'unassigned' => $unassigned,
            'unassignedPct' => $pct($unassigned),
            'awaitingTraining' => $awaiting,
            'awaitingTrainingPct' => $pct($awaiting),
            'total' => $total,
        ];
    }

    /** The party's governorship candidate, or null when none is set up yet. */
    private function governor(): ?array
    {
        $user = User::query()
            ->whereHas('aspirant', fn ($q) => $q->where('office', AspirantOffice::GOVERNOR->value)->whereHas('constituency', fn ($c) => $c->where('state_id', LocationChain::bauchiStateId())))
            ->with(['profile.state', 'aspirant'])
            ->first();

        if (!$user) {
            return null;
        }

        $a = $user->aspirant;

        return [
            'name' => trim("{$user->first_name} {$user->last_name}"),
            'title' => $a->title ?? 'Governorship Candidate',
            'state' => $user->profile?->state?->name,
            'vision' => $a->vision,
            'mission' => $a->mission,
            'imageUrl' => $a->picture ?? $a->avatar ?? $user->avatar_url, // null -> have the card fall back to your bundled governor image
            'overallProgress' => $a->overall_progress,
            'totalSupporters' => $a->total_supporters,
            'supportersGrowthThisWeek' => $a->supporters_growth_this_week,
            'campaignTeamMembers' => $a->campaignTeams()->count(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Coordinators, supervisors, returning officers: their own area only  */
    /* ------------------------------------------------------------------ */

    private function scopedData(User $user, Jurisdiction $j): array
    {
        $area = Area::fromJurisdiction($j);
        abort_unless($area, 403, 'No location has been assigned to your account yet. Contact an administrator.');

        $results = fn () => Result::query()->visibleTo($user);

        return [
            'scope' => ['level' => $j->level, 'name' => $j->name()],
            'situation' => SituationReport::build($area, ElectionOffices::default()->value),
            'resultStatus' => [
                'total' => $results()->count(),
                'verified' => $results()->where('results.status', ResultStatus::VERIFIED->value)->count(),
                'pending' => $results()->where('results.status', ResultStatus::PENDING->value)->count(),
                'disputed' => $results()->where('results.status', ResultStatus::DISPUTED->value)->count(),
            ],
            // What this user may open from the dashboard (the pages enforce it again).
            'can' => [
                'mobilizers' => $user->checkPermissionTo('mobilizers.view'),
                'createMobilizer' => $user->checkPermissionTo('mobilizers.create'),
                'mobilization' => $user->checkPermissionTo('mobilization.view'),
                'verify' => $user->checkPermissionTo('mobilization.verify'),
                'activities' => $user->checkPermissionTo('activities.view'),
                'manageActivities' => $user->checkPermissionTo('activities.manage'),
                'results' => $user->checkPermissionTo('results.view'),
            ],
        ];
    }
}
