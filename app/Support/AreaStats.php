<?php

namespace App\Support;

use App\Enums\ActivityStatus;
use App\Enums\PledgeStatus;
use App\Enums\ResultStatus;
use App\Enums\Role;
use App\Models\CampaignActivity;
use App\Models\Pu;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every figure the situation-room dashboards show, computed inside one Area.
 *
 * Methods ending in "ByChild" return arrays keyed by the id of the next level down
 * (state -> zones, zone -> LGAs, LGA -> wards, ward -> polling units), so the dashboards
 * can put registered voters, targets, pledges, people, activities and results side by side.
 *
 * Nothing here trusts the request: the Area is fixed by App\Support\Area::forUser().
 */
final class AreaStats
{
    /** Column of the polling-unit geography query for each level. */
    private const GEO_COLUMN = [
        'state' => 'z.state_id', 'zone' => 'z.id', 'lga' => 'l.id', 'ward' => 'w.id', 'pu' => 'p.id',
    ];

    private array $memo = [];

    public function __construct(public readonly Area $area) {}

    public static function for(Area $area): self
    {
        return new self($area);
    }

    /* ------------------------------------------------------------------ */
    /* Registered voters and targets (from pus.registered_voters)         */
    /* ------------------------------------------------------------------ */

    /** @return array{registered:int, target:int, pus:int} */
    public function voters(): array
    {
        return $this->memo['voters'] ??= (function () {
            $row = $this->geo()->selectRaw($this->voterColumns())->first();

            return $this->voterRow($row);
        })();
    }

    /** @return array<string, array{registered:int, target:int, pus:int}> */
    public function votersByChild(): array
    {
        $child = $this->area->childLevel();
        if (! $child) {
            return [];
        }
        $col = self::GEO_COLUMN[$child];

        return $this->geo()
            ->groupBy($col)
            ->selectRaw("{$col} as k, ".$this->voterColumns())
            ->get()
            ->mapWithKeys(fn ($r) => [$r->k => $this->voterRow($r)])
            ->all();
    }

    /* ------------------------------------------------------------------ */
    /* Mobilization (pledges)                                             */
    /* ------------------------------------------------------------------ */

    /** @return array{pledged:int, verified:int, voted:int, pending:int, rejected:int, records:int, withPvc:int} */
    public function pledges(): array
    {
        return $this->memo['pledges'] ??= $this->pledgeRow(
            $this->records()->selectRaw($this->pledgeColumns())->first()
        );
    }

    public function pledgesByChild(): array
    {
        $child = $this->area->childLevel();
        if (! $child) {
            return [];
        }

        return $this->records()
            ->groupBy("{$child}_id")
            ->selectRaw("{$child}_id as k, ".$this->pledgeColumns())
            ->get()
            ->mapWithKeys(fn ($r) => [$r->k => $this->pledgeRow($r)])
            ->all();
    }

    /** Headcount pledged since a date (for "this week" figures). */
    public function pledgedSince(CarbonImmutable $from): int
    {
        return (int) $this->records()
            ->whereIn('status', PledgeStatus::counted())
            ->where('created_at', '>=', $from)
            ->sum('headcount');
    }

    /**
     * Weekly pledges next to weekly activities held, for the correlation chart.
     *
     * @return array{labels: string[], pledged: int[], verified: int[], activities: int[]}
     */
    public function weeklyTrend(int $weeks = 12): array
    {
        $start = CarbonImmutable::now()->startOfWeek()->subWeeks($weeks - 1);
        $buckets = [];
        for ($i = 0; $i < $weeks; $i++) {
            $buckets[$start->addWeeks($i)->toDateString()] = ['pledged' => 0, 'verified' => 0, 'activities' => 0];
        }
        $weekOf = fn (string $date) => CarbonImmutable::parse($date)->startOfWeek()->toDateString();

        $this->records()
            ->where('created_at', '>=', $start)
            ->whereIn('status', PledgeStatus::counted())
            ->groupByRaw('DATE(created_at)')
            ->selectRaw("DATE(created_at) as d, SUM(headcount) as total, SUM(CASE WHEN status IN ('verified','voted') THEN headcount ELSE 0 END) as verified")
            ->get()
            ->each(function ($r) use (&$buckets, $weekOf) {
                $w = $weekOf($r->d);
                if (isset($buckets[$w])) {
                    $buckets[$w]['pledged'] += (int) $r->total;
                    $buckets[$w]['verified'] += (int) $r->verified;
                }
            });

        $this->activitiesQuery()
            ->where('starts_at', '>=', $start)
            ->where('status', ActivityStatus::DONE->value)
            ->groupByRaw('DATE(starts_at)')
            ->selectRaw('DATE(starts_at) as d, COUNT(*) as c')
            ->get()
            ->each(function ($r) use (&$buckets, $weekOf) {
                $w = $weekOf($r->d);
                if (isset($buckets[$w])) {
                    $buckets[$w]['activities'] += (int) $r->c;
                }
            });

        return [
            'labels' => array_map(fn ($d) => CarbonImmutable::parse($d)->format('j M'), array_keys($buckets)),
            'pledged' => array_column($buckets, 'pledged'),
            'verified' => array_column($buckets, 'verified'),
            'activities' => array_column($buckets, 'activities'),
        ];
    }

    /** Who brought supporters in: gender, age and PVC mix of individual records. */
    public function supporterMix(): array
    {
        $base = fn () => $this->records()->whereIn('status', PledgeStatus::counted());

        $group = fn (string $col) => $base()->groupBy($col)->selectRaw("{$col} as k, SUM(headcount) as c")
            ->pluck('c', 'k')->mapWithKeys(fn ($c, $k) => [($k === null || $k === '') ? 'unknown' : (string) $k => (int) $c])->all();

        return [
            'gender' => $group('gender'),
            'age' => $group('age_group'),
            'pvc' => [
                'yes' => (int) $base()->where('has_pvc', true)->sum('headcount'),
                'no' => (int) $base()->where('has_pvc', false)->sum('headcount'),
                'unknown' => (int) $base()->whereNull('has_pvc')->sum('headcount'),
            ],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Mobilizers                                                         */
    /* ------------------------------------------------------------------ */

    /**
     * Each mobilizer in the area with his quota and what he has brought in.
     *
     * @return Collection<int, array>
     */
    public function mobilizers(int $limit = 50): Collection
    {
        $inactiveAfter = CarbonImmutable::now()->subDays((int) config('mobilization.inactive_after_days', 7));

        $rows = $this->peopleQuery(Role::MOBILIZERS)
            ->leftJoin('mobilizers as mb', 'mb.user_id', '=', 'u.id')
            ->leftJoin('wards as pw', 'pw.id', '=', 'up.ward_id')
            ->leftJoin('pus as pp', 'pp.id', '=', 'up.pu_id')
            ->select('u.id', 'u.first_name', 'u.last_name', 'u.is_active', 'mb.target', 'pw.name as ward', 'pp.name as pu')
            ->get();

        $stats = DB::table('mobilization_records')
            ->whereIn('mobilizer_id', $rows->pluck('id'))
            ->groupBy('mobilizer_id')
            ->selectRaw("mobilizer_id as k,
                SUM(CASE WHEN status IN ('pledged','verified','voted') THEN headcount ELSE 0 END) as pledged,
                SUM(CASE WHEN status IN ('verified','voted') THEN headcount ELSE 0 END) as verified,
                SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
                COUNT(*) as records,
                MAX(created_at) as last_at")
            ->get()->keyBy('k');

        return $rows->map(function ($r) use ($stats, $inactiveAfter) {
            $s = $stats[$r->id] ?? null;
            $pledged = (int) ($s->pledged ?? 0);
            $target = (int) ($r->target ?? 0);
            $last = $s?->last_at ? CarbonImmutable::parse($s->last_at) : null;

            return [
                'id' => $r->id,
                'name' => trim("{$r->first_name} {$r->last_name}"),
                'place' => $r->pu ?? $r->ward,
                'target' => $target,
                'pledged' => $pledged,
                'verified' => (int) ($s->verified ?? 0),
                'rejected' => (int) ($s->rejected ?? 0),
                'records' => (int) ($s->records ?? 0),
                'progress' => $target > 0 ? (int) min(100, round($pledged / $target * 100)) : null,
                'lastActivityAt' => $last?->toIso8601String(),
                'inactive' => (bool) $r->is_active && (! $last || $last->lt($inactiveAfter)),
                'suspended' => ! $r->is_active,
            ];
        })->sortByDesc('pledged')->values()->take($limit);
    }

    /** @return array{total:int, active:int, inactive:int, quota:int} */
    public function mobilizerSummary(): array
    {
        $all = $this->mobilizers(PHP_INT_MAX);

        return [
            'total' => $all->count(),
            'active' => $all->where('suspended', false)->where('inactive', false)->count(),
            'inactive' => $all->where('inactive', true)->count(),
            'quota' => (int) $all->sum('target'),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* People and field coverage                                          */
    /* ------------------------------------------------------------------ */

    public function peopleCount(Role $role): int
    {
        return $this->peopleQuery($role)->count();
    }

    /** @return array<string, int> */
    public function peopleByChild(Role $role): array
    {
        $child = $this->area->childLevel();
        if (! $child) {
            return [];
        }

        return $this->peopleQuery($role)
            ->groupBy("up.{$child}_id")
            ->selectRaw("up.{$child}_id as k, COUNT(*) as c")
            ->pluck('c', 'k')->map(fn ($c) => (int) $c)->all();
    }

    /** Polling units with at least one party agent posted to them. */
    public function puWithAgents(): int
    {
        return (int) $this->peopleQuery(Role::PARTY_AGENT)->whereNotNull('up.pu_id')->distinct()->count('up.pu_id');
    }

    public function puWithAgentsByChild(): array
    {
        $child = $this->area->childLevel();
        if (! $child) {
            return [];
        }

        return $this->peopleQuery(Role::PARTY_AGENT)
            ->whereNotNull('up.pu_id')
            ->groupBy("up.{$child}_id")
            ->selectRaw("up.{$child}_id as k, COUNT(DISTINCT up.pu_id) as c")
            ->pluck('c', 'k')->map(fn ($c) => (int) $c)->all();
    }

    /** Members who signed up per week (momentum line). */
    public function signupTrend(Role $role, int $weeks = 12): array
    {
        $start = CarbonImmutable::now()->startOfWeek()->subWeeks($weeks - 1);
        $buckets = array_fill_keys(array_map(fn ($i) => $start->addWeeks($i)->toDateString(), range(0, $weeks - 1)), 0);

        $this->peopleQuery($role)
            ->where('u.created_at', '>=', $start)
            ->groupByRaw('DATE(u.created_at)')
            ->selectRaw('DATE(u.created_at) as d, COUNT(*) as c')
            ->get()
            ->each(function ($r) use (&$buckets) {
                $w = CarbonImmutable::parse($r->d)->startOfWeek()->toDateString();
                if (isset($buckets[$w])) {
                    $buckets[$w] += (int) $r->c;
                }
            });

        return array_values($buckets);
    }

    /* ------------------------------------------------------------------ */
    /* Campaign activities                                                */
    /* ------------------------------------------------------------------ */

    /** Upcoming (planned, from today) and recent (held) activities with the supporters each brought in. */
    public function activities(int $limit = 6): array
    {
        $now = now();
        $load = fn ($q) => $q->with(['lga:id,name', 'ward:id,name', 'pu:id,name'])->limit($limit)->get();

        $upcoming = $load(CampaignActivity::query()->whereIn('id', $this->activitiesQuery()->select('id'))
            ->where('status', ActivityStatus::PLANNED->value)->where('starts_at', '>=', $now->copy()->startOfDay())->orderBy('starts_at'));
        $recent = $load(CampaignActivity::query()->whereIn('id', $this->activitiesQuery()->select('id'))
            ->where('status', ActivityStatus::DONE->value)->orderByDesc('starts_at'));

        $yield = DB::table('mobilization_records')
            ->whereIn('activity_id', $upcoming->pluck('id')->merge($recent->pluck('id')))
            ->whereIn('status', PledgeStatus::counted())
            ->groupBy('activity_id')
            ->selectRaw('activity_id as k, SUM(headcount) as c')
            ->pluck('c', 'k');

        $shape = fn (CampaignActivity $a) => [
            'id' => $a->id,
            'title' => $a->title,
            'type' => $a->type?->label(),
            'status' => $a->status?->value,
            'startsAt' => $a->starts_at?->toIso8601String(),
            'place' => $a->placeName(),
            'venue' => $a->venue,
            'expected' => $a->expected_attendance,
            'attended' => $a->actual_attendance,
            'pledges' => (int) ($yield[$a->id] ?? 0),
        ];

        return [
            'upcoming' => $upcoming->map($shape)->values()->all(),
            'recent' => $recent->map($shape)->values()->all(),
            'counts' => [
                'planned' => $this->activitiesQuery()->where('status', ActivityStatus::PLANNED->value)->where('starts_at', '>=', $now->copy()->startOfDay())->count(),
                'heldLast30' => $this->activitiesQuery()->where('status', ActivityStatus::DONE->value)->where('starts_at', '>=', $now->copy()->subDays(30))->count(),
                'thisWeek' => $this->activitiesQuery()->whereBetween('starts_at', [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()])->where('status', '!=', ActivityStatus::CANCELLED->value)->count(),
            ],
        ];
    }

    /** Activities held per child area (to set against pledges). */
    public function activitiesByChild(): array
    {
        $child = $this->area->childLevel();
        if (! $child) {
            return [];
        }

        return $this->activitiesQuery()
            ->where('status', ActivityStatus::DONE->value)
            ->whereNotNull("{$child}_id")
            ->groupBy("{$child}_id")
            ->selectRaw("{$child}_id as k, COUNT(*) as c")
            ->pluck('c', 'k')->map(fn ($c) => (int) $c)->all();
    }

    /** Which kind of activity brings the most supporters per event. */
    public function activityEffect(): array
    {
        $held = $this->activitiesQuery()->where('status', ActivityStatus::DONE->value);

        $events = (clone $held)->groupBy('type')->selectRaw('type as k, COUNT(*) as c')->pluck('c', 'k');
        $pledges = DB::table('mobilization_records as r')
            ->join('campaign_activities as a', 'a.id', '=', 'r.activity_id')
            ->whereIn('a.id', (clone $held)->select('id'))
            ->whereIn('r.status', PledgeStatus::counted())
            ->groupBy('a.type')
            ->selectRaw('a.type as k, SUM(r.headcount) as c')
            ->pluck('c', 'k');

        return $events->map(function ($count, $type) use ($pledges) {
            $p = (int) ($pledges[$type] ?? 0);

            return [
                'type' => \App\Enums\ActivityType::tryFrom($type)?->label() ?? $type,
                'events' => (int) $count,
                'pledges' => $p,
                'perEvent' => $count ? round($p / $count, 1) : 0,
            ];
        })->sortByDesc('perEvent')->values()->all();
    }

    /* ------------------------------------------------------------------ */
    /* Results (active election)                                          */
    /* ------------------------------------------------------------------ */

    /**
     * Party totals and our standing for one office in the active election(s).
     * Party votes are JSON per result, so they are summed here rather than in SQL.
     */
    public function results(?string $office): array
    {
        $ours = (string) config('elections.our_party', 'PRP');
        $child = $this->area->childLevel();

        $rows = DB::table('results as r')
            ->join('elections as e', 'e.id', '=', 'r.election_id')
            ->where('e.is_active', true)
            ->where("r.{$this->area->column()}", $this->area->id)
            ->when($office, fn ($q) => $q->where('r.office', $office))
            ->get(['r.pu_id', 'r.status', 'r.party_votes', 'r.accredited_voters', 'r.registered_voters', 'r.total_valid_votes', 'r.rejected_votes', $child ? "r.{$child}_id as child" : DB::raw('NULL as child')]);

        $parties = [];
        $byChild = [];
        $status = ['verified' => 0, 'pending' => 0, 'disputed' => 0];
        $accredited = 0;

        foreach ($rows as $r) {
            $status[$r->status] = ($status[$r->status] ?? 0) + 1;
            // Same rule as the result analysis: a disputed result is not counted.
            if ($r->status === ResultStatus::DISPUTED->value) {
                continue;
            }
            $votes = json_decode((string) $r->party_votes, true) ?: [];
            $accredited += (int) $r->accredited_voters;

            $c = $r->child;
            $byChild[$c] ??= ['parties' => [], 'reported' => []];
            $byChild[$c]['reported'][$r->pu_id] = true;

            foreach ($votes as $party => $n) {
                $parties[$party] = ($parties[$party] ?? 0) + (int) $n;
                $byChild[$c]['parties'][$party] = ($byChild[$c]['parties'][$party] ?? 0) + (int) $n;
            }
        }

        arsort($parties);
        $totalVotes = array_sum($parties);
        $leader = array_key_first($parties);

        return [
            'office' => $office,
            'ourParty' => $ours,
            'reportedPus' => $rows->where('status', '!=', ResultStatus::DISPUTED->value)->pluck('pu_id')->unique()->count(),
            'status' => $status,
            'accredited' => $accredited,
            'totalVotes' => $totalVotes,
            'ourVotes' => (int) ($parties[$ours] ?? 0),
            'ourShare' => $totalVotes ? round(($parties[$ours] ?? 0) / $totalVotes * 100, 1) : 0,
            'leader' => $leader,
            'parties' => collect($parties)->take(8)->map(fn ($v, $p) => ['party' => $p, 'votes' => $v])->values()->all(),
            'byChild' => collect($byChild)->map(function ($c) use ($ours) {
                arsort($c['parties']);

                return [
                    'ourVotes' => (int) ($c['parties'][$ours] ?? 0),
                    'leader' => array_key_first($c['parties']),
                    'totalVotes' => array_sum($c['parties']),
                    'reportedPus' => count($c['reported']),
                ];
            })->all(),
        ];
    }

    /** Election-day field tasks for an office: how many units have each piece of evidence in. */
    public function puTasks(string $office): array
    {
        $pus = fn () => Pu::query()->whereIn('pus.id', $this->area->puIds());
        $total = $this->voters()['pus'];

        return [
            'total' => $total,
            'officials' => $pus()->whereHas('official')->count(),
            'evidence' => $pus()->hasEvidence($office)->count(),
            'figures' => $pus()->hasPartyFigures($office)->count(),
            'done' => $pus()->taskDone($office)->count(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Internals                                                          */
    /* ------------------------------------------------------------------ */

    /** Polling units of the area with their full chain of parents. */
    private function geo(): Builder
    {
        return DB::table('pus as p')
            ->join('wards as w', 'w.id', '=', 'p.ward_id')
            ->join('lgas as l', 'l.id', '=', 'w.lga_id')
            ->join('zones as z', 'z.id', '=', 'l.zone_id')
            ->where(self::GEO_COLUMN[$this->area->level], $this->area->id);
    }

    private function voterColumns(): string
    {
        $share = max(0, min(1, (float) config('mobilization.target_share', 0.25)));

        return 'COALESCE(SUM(p.registered_voters), 0) as registered, '
            ."COALESCE(SUM(COALESCE(p.mobilization_target, ROUND(p.registered_voters * {$share}))), 0) as target, "
            .'COUNT(p.id) as pus';
    }

    private function voterRow($r): array
    {
        return ['registered' => (int) ($r->registered ?? 0), 'target' => (int) ($r->target ?? 0), 'pus' => (int) ($r->pus ?? 0)];
    }

    private function records(): Builder
    {
        return DB::table('mobilization_records')->where($this->area->column(), $this->area->id);
    }

    private function pledgeColumns(): string
    {
        return "COALESCE(SUM(CASE WHEN status IN ('pledged','verified','voted') THEN headcount ELSE 0 END), 0) as pledged,
            COALESCE(SUM(CASE WHEN status IN ('verified','voted') THEN headcount ELSE 0 END), 0) as verified,
            COALESCE(SUM(CASE WHEN status = 'voted' THEN headcount ELSE 0 END), 0) as voted,
            COALESCE(SUM(CASE WHEN status = 'pledged' THEN 1 ELSE 0 END), 0) as pending,
            COALESCE(SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END), 0) as rejected,
            COALESCE(SUM(CASE WHEN status IN ('pledged','verified','voted') AND has_pvc = 1 THEN headcount ELSE 0 END), 0) as with_pvc,
            COUNT(*) as records";
    }

    private function pledgeRow($r): array
    {
        return [
            'pledged' => (int) ($r->pledged ?? 0),
            'verified' => (int) ($r->verified ?? 0),
            'voted' => (int) ($r->voted ?? 0),
            'pending' => (int) ($r->pending ?? 0),
            'rejected' => (int) ($r->rejected ?? 0),
            'withPvc' => (int) ($r->with_pvc ?? 0),
            'records' => (int) ($r->records ?? 0),
        ];
    }

    /** Active users of a role whose profile sits inside the area. Aliases: u (users), up (user_profiles). */
    private function peopleQuery(Role $role): Builder
    {
        return DB::table('users as u')
            ->join('user_profiles as up', 'up.user_id', '=', 'u.id')
            ->join('model_has_roles as mr', function ($j) {
                $j->on('mr.model_id', '=', 'u.id')->where('mr.model_type', (new \App\Models\User)->getMorphClass());
            })
            ->join('roles as ro', 'ro.id', '=', 'mr.role_id')
            ->where('ro.name', $role->value)
            ->where("up.{$this->area->column()}", $this->area->id);
    }

    private function activitiesQuery(): Builder
    {
        return DB::table('campaign_activities')->where($this->area->column(), $this->area->id);
    }

    /** Small helper for dashboards: percentage, never above 100 unless asked. */
    public static function pct(int|float $part, int|float $whole, bool $cap = true): float
    {
        if ($whole <= 0) {
            return 0.0;
        }
        $v = round($part / $whole * 100, 1);

        return $cap ? min(100.0, $v) : $v;
    }
}
