<?php

namespace App\Support;

use App\Enums\Role;
use Carbon\CarbonImmutable;

/**
 * The situation-room picture of one Area, shared by the admin, coordinator and aspirant dashboards.
 *
 * It lines up, for the area and for each area one level down:
 *
 *   registered voters -> pledge target -> pledged -> verified -> voted (GOTV) -> our votes (results)
 *
 * next to the effort that should move those numbers: mobilizers, party agents, members and
 * campaign activities. That is the correlation the campaign is managed by: where effort is
 * high but pledges are low, or pledges are high but votes are low, something needs attention.
 */
final class SituationReport
{
    public static function build(Area $area, ?string $office = null): array
    {
        $s = AreaStats::for($area);

        $voters = $s->voters();
        $pledges = $s->pledges();
        $mobilizers = $s->mobilizerSummary();
        $results = $s->results($office);
        $activities = $s->activities();
        $puWithAgents = $s->puWithAgents();
        $breakdown = self::breakdown($s, $results);

        return [
            'area' => $area->toArray(),
            'office' => $office,
            'generatedAt' => now()->toIso8601String(),
            'kpis' => [
                'registered' => $voters['registered'],
                'pollingUnits' => $voters['pus'],
                'target' => $voters['target'],
                'pledged' => $pledges['pledged'],
                'pledgedThisWeek' => $s->pledgedSince(CarbonImmutable::now()->startOfWeek()),
                'pledgedPct' => AreaStats::pct($pledges['pledged'], $voters['target']),
                'verified' => $pledges['verified'],
                'verifiedPct' => AreaStats::pct($pledges['verified'], $pledges['pledged']),
                'pendingVerification' => $pledges['pending'],
                'withPvc' => $pledges['withPvc'],
                'mobilizers' => $mobilizers,
                'members' => $s->peopleCount(Role::MEMBER),
                'partyAgents' => $s->peopleCount(Role::PARTY_AGENT),
                'coordinators' => $s->peopleCount(Role::COORDINATOR),
                'puWithAgents' => $puWithAgents,
                'agentCoveragePct' => AreaStats::pct($puWithAgents, $voters['pus']),
                'activitiesPlanned' => $activities['counts']['planned'],
                'activitiesHeldLast30' => $activities['counts']['heldLast30'],
                'activitiesThisWeek' => $activities['counts']['thisWeek'],
            ],
            'funnel' => [
                ['key' => 'registered', 'label' => 'Registered voters', 'value' => $voters['registered']],
                ['key' => 'target', 'label' => 'Pledge target', 'value' => $voters['target']],
                ['key' => 'pledged', 'label' => 'Pledged', 'value' => $pledges['pledged']],
                ['key' => 'verified', 'label' => 'Verified', 'value' => $pledges['verified']],
                ['key' => 'voted', 'label' => 'Turned out (GOTV)', 'value' => $pledges['voted']],
                ['key' => 'ourVotes', 'label' => 'Our votes', 'value' => $results['ourVotes']],
            ],
            'trend' => $s->weeklyTrend(),
            'mix' => $s->supporterMix(),
            'mobilizerBoard' => $s->mobilizers(15)->all(),
            'activities' => $activities,
            'activityEffect' => $s->activityEffect(),
            'results' => collect($results)->except('byChild')->all(),
            'breakdown' => $breakdown,
            'attention' => self::attention($breakdown, $pledges, $mobilizers, $voters['pus'] - $puWithAgents, $area),
        ];
    }

    /** One row per area one level down, with every figure side by side. */
    private static function breakdown(AreaStats $s, array $results): array
    {
        $child = $s->area->childLevel();
        if (! $child) {
            return ['level' => null, 'rows' => []];
        }

        $voters = $s->votersByChild();
        $pledges = $s->pledgesByChild();
        $mobilizers = $s->peopleByChild(Role::MOBILIZERS);
        $agents = $s->peopleByChild(Role::PARTY_AGENT);
        $members = $s->peopleByChild(Role::MEMBER);
        $covered = $s->puWithAgentsByChild();
        $activities = $s->activitiesByChild();
        $res = $results['byChild'] ?? [];

        $rows = $s->area->children()->map(function ($c) use ($voters, $pledges, $mobilizers, $agents, $members, $covered, $activities, $res) {
            $v = $voters[$c->id] ?? ['registered' => 0, 'target' => 0, 'pus' => 0];
            $p = $pledges[$c->id] ?? ['pledged' => 0, 'verified' => 0, 'voted' => 0, 'pending' => 0];
            $r = $res[$c->id] ?? ['ourVotes' => 0, 'leader' => null, 'totalVotes' => 0, 'reportedPus' => 0];

            return [
                'id' => $c->id,
                'name' => $c->name,
                'registered' => $v['registered'],
                'target' => $v['target'],
                'pollingUnits' => $v['pus'],
                'pledged' => $p['pledged'],
                'verified' => $p['verified'],
                'pending' => $p['pending'],
                'pledgedPct' => AreaStats::pct($p['pledged'], $v['target']),
                'gap' => max(0, $v['target'] - $p['pledged']),
                'mobilizers' => $mobilizers[$c->id] ?? 0,
                'agents' => $agents[$c->id] ?? 0,
                'members' => $members[$c->id] ?? 0,
                'agentCoveragePct' => AreaStats::pct($covered[$c->id] ?? 0, $v['pus']),
                'activities' => $activities[$c->id] ?? 0,
                'reportedPus' => $r['reportedPus'],
                'ourVotes' => $r['ourVotes'],
                'leader' => $r['leader'],
                // How many pledges turned into votes. Above 100% = votes beyond our list; below = leakage.
                'conversionPct' => $p['pledged'] > 0 && $r['reportedPus'] > 0 ? AreaStats::pct($r['ourVotes'], $p['pledged'], cap: false) : null,
            ];
        })->values()->all();

        return ['level' => $child, 'rows' => $rows];
    }

    /** Short, ranked to-do list for whoever runs this area. */
    private static function attention(array $breakdown, array $pledges, array $mobilizers, int $pusWithoutAgent, Area $area): array
    {
        $items = [];
        $label = ['zone' => 'zone', 'lga' => 'LGA', 'ward' => 'ward', 'pu' => 'polling unit'][$breakdown['level'] ?? ''] ?? 'area';
        $rows = collect($breakdown['rows']);

        $noMobilizer = $rows->where('mobilizers', 0)->where('registered', '>', 0)->sortByDesc('registered');
        if ($noMobilizer->isNotEmpty()) {
            $items[] = [
                'level' => 'high',
                'title' => $noMobilizer->count().' '.$label.($noMobilizer->count() === 1 ? '' : 's').' with no mobilizer',
                'detail' => $noMobilizer->take(3)->map(fn ($r) => $r['name'].' ('.number_format($r['registered']).' voters)')->join(', '),
            ];
        }

        $lagging = $rows->where('target', '>', 0)->where('mobilizers', '>', 0)->filter(fn ($r) => $r['pledgedPct'] < 25)->sortBy('pledgedPct');
        if ($lagging->isNotEmpty()) {
            $items[] = [
                'level' => 'medium',
                'title' => $lagging->count().' '.$label.($lagging->count() === 1 ? ' is' : 's are').' below 25% of target',
                'detail' => $lagging->take(3)->map(fn ($r) => "{$r['name']} ({$r['pledgedPct']}%)")->join(', '),
            ];
        }

        if ($mobilizers['inactive'] > 0) {
            $items[] = [
                'level' => 'medium',
                'title' => $mobilizers['inactive'].' mobilizer'.($mobilizers['inactive'] === 1 ? ' has' : 's have').' recorded nothing in '.config('mobilization.inactive_after_days', 7).' days',
                'detail' => 'Call or reassign.',
            ];
        }

        if ($pledges['pending'] > 0) {
            $items[] = [
                'level' => 'info',
                'title' => number_format($pledges['pending']).' record'.($pledges['pending'] === 1 ? '' : 's').' waiting for verification',
                'detail' => 'Verify before counting.',
            ];
        }

        if ($pusWithoutAgent > 0) {
            $items[] = [
                'level' => $pusWithoutAgent > 0 && $area->level !== 'pu' ? 'medium' : 'info',
                'title' => number_format($pusWithoutAgent).' polling unit'.($pusWithoutAgent === 1 ? '' : 's').' with no party agent',
                'detail' => 'Needed on election day.',
            ];
        }

        return $items;
    }
}
