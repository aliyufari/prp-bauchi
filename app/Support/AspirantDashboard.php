<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\CampaignTeam;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Read-only dashboard of an aspirant.
 *
 *  - Area figures (voters, mobilization, coverage, activities, results) are limited to the
 *    aspirant's constituency and only ever shown as totals: no names of people outside his teams.
 *  - Names and lists are limited to his own campaign teams (AspirantScope).
 *  - Results are for his own office in the active election.
 */
final class AspirantDashboard
{
    private function __construct(private readonly User $user) {}

    public static function for(User $user): self
    {
        abort_unless(AspirantScope::is($user), 403);

        return new self($user);
    }

    public function data(): array
    {
        $this->user->loadMissing(['aspirant.constituency', 'profile']);
        $aspirant = $this->user->aspirant;
        $office = $aspirant?->office?->value;
        $area = Area::forAspirant($this->user);
        $situation = $area ? SituationReport::build($area, $office) : null;

        // Aspirants see the constituency as totals only: no names of field staff outside his teams.
        if ($situation) {
            $situation['mobilizerBoard'] = [];
        }

        return [
            'profile' => [
                'name' => trim("{$this->user->first_name} {$this->user->last_name}"),
                'title' => $aspirant?->title,
                'office' => $office ? ElectionOffices::labelFor($office) : null,
                'constituency' => $aspirant?->constituency?->name,
                'vision' => $aspirant?->vision,
                'mission' => $aspirant?->mission,
                'imageUrl' => $this->imageUrl(),
            ],
            'notice' => $area ? null : 'Your constituency has no location on the map yet. Ask an administrator to complete it.',
            'situation' => $situation,
            'tasks' => $area && $office ? AreaStats::for($area)->puTasks($office) : null,
            'momentum' => $area ? $this->momentum($area) : null,
            'team' => $this->team(),
        ];
    }

    /** Weekly sign-ups of members, agents and mobilizers in the constituency. */
    private function momentum(Area $area): array
    {
        $s = AreaStats::for($area);
        $weeks = 12;
        $start = CarbonImmutable::now()->startOfWeek()->subWeeks($weeks - 1);

        return [
            'labels' => array_map(fn ($i) => $start->addWeeks($i)->format('j M'), range(0, $weeks - 1)),
            'members' => $s->signupTrend(Role::MEMBER, $weeks),
            'agents' => $s->signupTrend(Role::PARTY_AGENT, $weeks),
            'mobilizers' => $s->signupTrend(Role::MOBILIZERS, $weeks),
        ];
    }

    /** His own campaign teams: the only place an aspirant sees names. */
    private function team(): array
    {
        $teams = CampaignTeam::query()
            ->whereHas('aspirant', fn ($q) => $q->where('user_id', $this->user->id))
            ->with('teamLead:id,first_name,last_name')
            ->withCount('members')
            ->orderBy('name')
            ->get();

        $ids = AspirantScope::peopleIds($this->user);
        $people = User::query()->whereIn('users.id', $ids);

        return [
            'teams' => $teams->map(fn (CampaignTeam $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'lead' => $t->teamLead ? trim("{$t->teamLead->first_name} {$t->teamLead->last_name}") : null,
                'members' => (int) $t->members_count,
                'active' => (bool) $t->is_active,
            ])->values()->all(),
            'people' => count($ids),
            'active' => (clone $people)->where('is_active', true)->count(),
            'joinedLast30' => (clone $people)->where('created_at', '>=', now()->subDays(30))->count(),
            'recent' => (clone $people)->latest()->limit(6)->get(['id', 'first_name', 'last_name', 'created_at'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => trim("{$u->first_name} {$u->last_name}"), 'joinedAt' => $u->created_at?->toIso8601String()])
                ->all(),
        ];
    }

    private function imageUrl(): ?string
    {
        $a = $this->user->aspirant;

        // Same order as AspirantResource: the picture URL set by the admin, else the account photo.
        return $a?->picture ?? $a?->avatar ?? $this->user->avatar_url;
    }
}
