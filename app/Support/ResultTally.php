<?php

namespace App\Support;

use App\Enums\AspirantOffice;
use App\Models\Election;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Collation for one election + office inside one area, the way a situation room counts:
 *
 *   polling units (EC8A) -> wards (EC8B) -> LGAs (EC8C) -> state (EC8D)
 *
 * One engine feeds the analysis page, the printed report, the image, the Excel and the CSV,
 * so every output shows the same numbers.
 *
 * Basis:
 *   received  every result in, except disputed ones (live, provisional picture)
 *   verified  verified results only (what you would announce)
 *
 * Registered voters come from the polling-unit register (INEC figures), not from what the
 * agent typed, so turnout and "votes still outstanding" cannot be inflated by a typing error.
 */
final class ResultTally
{
    public const RECEIVED = 'received';

    public const VERIFIED = 'verified';

    /** Turnout at or above this share of registered voters is flagged for a second look. */
    public const HIGH_TURNOUT = 0.8;

    /** Constitutional spread for governorship: 25% of votes in two thirds of the LGAs. */
    public const SPREAD_SHARE = 25.0;

    public const FLAGS = [
        'over_voting' => ['label' => 'Votes cast exceed accredited voters', 'severity' => 'critical'],
        'over_accreditation' => ['label' => 'Accredited voters exceed the register', 'severity' => 'critical'],
        'disputed' => ['label' => 'Result disputed', 'severity' => 'critical'],
        'high_turnout' => ['label' => 'Turnout of 80% or more', 'severity' => 'warning'],
        'no_votes' => ['label' => 'No valid votes recorded', 'severity' => 'warning'],
        'no_evidence' => ['label' => 'No result-sheet photo', 'severity' => 'warning'],
    ];

    private ?array $cache = null;

    public readonly string $ours;

    public function __construct(
        public readonly Election $election,
        public readonly string $office,
        public readonly Area $area,
        public readonly string $basis = self::RECEIVED,
    ) {
        $this->ours = (string) config('elections.our_party', 'PRP');
    }

    /** The level the breakdown table is grouped by. */
    public function groupLevel(): ?string
    {
        return match ($this->area->level) {
            'state', 'zone' => 'lga',
            'lga' => 'ward',
            'ward' => 'pu',
            default => null,
        };
    }

    public function officeLabel(): string
    {
        return ElectionOffices::labelFor($this->office);
    }

    public function basisLabel(): string
    {
        return $this->basis === self::VERIFIED
            ? 'Verified results only'
            : 'All results received (disputed results left out)';
    }

    /** Everything at once. Computed once per instance. */
    public function report(): array
    {
        return $this->cache ??= $this->compute();
    }

    /* ------------------------------------------------------------------ */

    private function compute(): array
    {
        $units = $this->pollingUnits();
        $results = $this->results();
        $evidence = $this->evidence();
        $group = $this->groupLevel();

        $parties = [];
        $groups = [];
        $flags = [];
        $timeline = [];
        $s = [
            'pus_total' => 0, 'registered_total' => 0, 'received' => 0, 'counted' => 0,
            'verified' => 0, 'pending' => 0, 'disputed' => 0,
            'registered_counted' => 0, 'accredited' => 0, 'valid' => 0, 'rejected' => 0,
        ];
        $puRows = [];

        foreach ($units as $u) {
            $registered = (int) $u->registered_voters;
            $s['pus_total']++;
            $s['registered_total'] += $registered;

            $key = $group ? ($group === 'pu' ? $u->id : $u->{"{$group}_id"}) : $this->area->id;
            $groups[$key] ??= [
                'id' => $key,
                'name' => $group === 'pu' ? $u->name : ($group ? $u->{$group} : $this->area->name()),
                'code' => $group === 'pu' ? $u->code : null,
                'pus' => 0, 'received' => 0, 'counted' => 0, 'registered' => 0, 'registered_counted' => 0,
                'accredited' => 0, 'valid' => 0, 'rejected' => 0, 'flags' => 0, 'parties' => [],
                'status' => null, 'result_id' => null,
            ];
            $g = &$groups[$key];
            $g['pus']++;
            $g['registered'] += $registered;

            $r = $results->get($u->id);
            $row = [
                'pu_id' => $u->id, 'code' => $u->code, 'name' => $u->name, 'ward' => $u->ward, 'lga' => $u->lga,
                'registered' => $registered, 'status' => $r?->status ?? 'missing', 'result_id' => $r?->id,
                'accredited' => 0, 'valid' => 0, 'rejected' => 0, 'turnout' => null, 'votes' => [],
                'leader' => null, 'counted' => false, 'flags' => [], 'evidence' => $evidence[$u->id] ?? 0,
                'submitted_at' => $r?->created_at,
            ];

            if ($group === 'pu') {
                $g['status'] = $row['status'];
                $g['result_id'] = $row['result_id'];
            }

            if ($r) {
                $votes = array_filter(array_map('intval', json_decode((string) $r->party_votes, true) ?: []));
                $valid = array_sum($votes);
                $accredited = (int) $r->accredited_voters;
                $rejected = (int) $r->rejected_votes;
                $counted = $this->basis === self::VERIFIED ? $r->status === 'verified' : $r->status !== 'disputed';

                $s['received']++;
                $s[$r->status] = ($s[$r->status] ?? 0) + 1;
                $g['received']++;
                $hour = substr((string) $r->created_at, 0, 13);
                $timeline[$hour] = ($timeline[$hour] ?? 0) + 1;

                $row = array_merge($row, [
                    'accredited' => $accredited, 'valid' => $valid, 'rejected' => $rejected, 'votes' => $votes,
                    'turnout' => $registered ? round($accredited / $registered * 100, 1) : null,
                    'leader' => self::leaderOf($votes)['party'], 'counted' => $counted,
                ]);
                $row['flags'] = $this->flagsFor($row, $r, (int) ($evidence[$u->id] ?? 0));
                $g['flags'] += count(array_filter($row['flags'], fn ($f) => self::FLAGS[$f]['severity'] === 'critical'));

                foreach ($row['flags'] as $f) {
                    $flags[] = ['type' => $f] + self::FLAGS[$f] + [
                        'pu_id' => $u->id, 'pu' => $u->name, 'code' => $u->code, 'ward' => $u->ward, 'lga' => $u->lga,
                        'result_id' => $r->id, 'status' => $r->status,
                    ];
                }

                if ($counted) {
                    $s['counted']++;
                    $s['registered_counted'] += $registered;
                    $s['accredited'] += $accredited;
                    $s['valid'] += $valid;
                    $s['rejected'] += $rejected;
                    $g['counted']++;
                    $g['registered_counted'] += $registered;
                    $g['accredited'] += $accredited;
                    $g['valid'] += $valid;
                    $g['rejected'] += $rejected;
                    foreach ($votes as $p => $n) {
                        $parties[$p] = ($parties[$p] ?? 0) + $n;
                        $g['parties'][$p] = ($g['parties'][$p] ?? 0) + $n;
                    }
                }
            }

            unset($g);
            $puRows[] = $row;
        }

        arsort($parties);
        $valid = $s['valid'];
        $partyList = collect($parties)->map(fn ($v, $p) => [
            'party' => (string) $p, 'votes' => $v, 'share' => self::pct($v, $valid), 'ours' => (string) $p === $this->ours,
        ])->values();

        $lead = self::leaderOf($parties);
        $outstanding = max(0, $s['registered_total'] - $s['registered_counted']);
        $oursVotes = (int) ($parties[$this->ours] ?? 0);
        $oursRank = $oursVotes ? array_search($this->ours, array_keys($parties), true) + 1 : null;
        $topParties = array_slice(array_keys($parties), 0, 5);

        $rows = collect($groups)->map(function (array $g) use ($topParties) {
            arsort($g['parties']);
            $lead = self::leaderOf($g['parties']);

            return [
                'id' => $g['id'], 'name' => $g['name'], 'code' => $g['code'],
                'pus' => $g['pus'], 'received' => $g['received'], 'counted' => $g['counted'],
                'reported_pct' => self::pct($g['counted'], $g['pus']),
                'registered' => $g['registered'], 'accredited' => $g['accredited'],
                'turnout' => self::pct($g['accredited'], $g['registered_counted']),
                'valid' => $g['valid'], 'rejected' => $g['rejected'],
                'leader' => $lead['party'], 'leader_votes' => $lead['votes'], 'leader_share' => self::pct($lead['votes'], $g['valid']),
                'runner_up' => $lead['runner_up'], 'margin' => $lead['margin'], 'tie' => $lead['tie'],
                'ours_votes' => (int) ($g['parties'][$this->ours] ?? 0),
                'ours_share' => self::pct($g['parties'][$this->ours] ?? 0, $g['valid']),
                'top' => collect($topParties)->mapWithKeys(fn ($p) => [$p => (int) ($g['parties'][$p] ?? 0)])->all(),
                'shares' => collect($g['parties'])->map(fn ($v) => self::pct($v, $g['valid']))->all(),
                'flags' => $g['flags'], 'status' => $g['status'], 'result_id' => $g['result_id'],
            ];
        })->sortBy('name', SORT_NATURAL)->values();

        ksort($timeline);
        $running = 0;

        return [
            'meta' => [
                'election' => ['id' => $this->election->id, 'name' => $this->election->name, 'type' => $this->election->type?->label(), 'date' => $this->election->date?->toDateString()],
                'office' => $this->office, 'office_label' => $this->officeLabel(),
                'basis' => $this->basis, 'basis_label' => $this->basisLabel(),
                'area' => $this->area->toArray(), 'trail' => $this->trail(), 'group' => $this->groupLevel(),
                'our_party' => $this->ours, 'generated_at' => now()->toIso8601String(),
            ],
            'summary' => $s + [
                'reported_pct' => self::pct($s['counted'], $s['pus_total']),
                'turnout' => self::pct($s['accredited'], $s['registered_counted']),
                'cast' => $s['valid'] + $s['rejected'],
                'rejected_pct' => self::pct($s['rejected'], $s['valid'] + $s['rejected']),
                'outstanding' => $outstanding,
                'complete' => $s['pus_total'] > 0 && $s['verified'] === $s['pus_total'],
                // Serious problems (over-voting, disputes) vs. things worth a look.
                'flags' => collect($flags)->where('severity', 'critical')->count(),
                'warnings' => collect($flags)->where('severity', 'warning')->count(),
            ],
            'parties' => $partyList->all(),
            'top_parties' => $topParties,
            'leader' => $lead['party'] ? [
                'party' => $lead['party'], 'votes' => $lead['votes'], 'share' => self::pct($lead['votes'], $valid),
                'runner_up' => $lead['runner_up'], 'runner_up_votes' => $lead['runner_up_votes'],
                'margin' => $lead['margin'], 'margin_pct' => self::pct($lead['margin'], $valid), 'tie' => $lead['tie'],
                // The lead is bigger than every vote the missing units could still add.
                'decided' => ! $lead['tie'] && $lead['margin'] > $outstanding,
            ] : null,
            'ours' => [
                'party' => $this->ours, 'votes' => $oursVotes, 'share' => self::pct($oursVotes, $valid), 'rank' => $oursRank,
                'gap' => $lead['party'] && $lead['party'] !== $this->ours ? $lead['votes'] - $oursVotes : 0,
                'leading' => $lead['party'] === $this->ours && ! $lead['tie'],
            ],
            'spread' => $this->spread($rows, $partyList),
            'rows' => $rows->all(),
            'pus' => $puRows,
            'flags' => collect($flags)->sortBy(fn ($f) => [$f['severity'] === 'critical' ? 0 : 1, $f['lga'], $f['ward'], $f['code']])->values()->all(),
            'flag_counts' => collect($flags)->countBy('type')->all(),
            'timeline' => collect($timeline)->map(function ($n, $hour) use (&$running) {
                $running += $n;

                return ['hour' => $hour.':00', 'received' => $n, 'total' => $running];
            })->values()->all(),
        ];
    }

    /** Governorship only, at state level: how many LGAs each party has 25% or more in. */
    private function spread(Collection $rows, Collection $parties): ?array
    {
        if ($this->office !== AspirantOffice::GOVERNOR->value || $this->area->level !== 'state' || $rows->isEmpty()) {
            return null;
        }

        $total = $rows->count();
        $required = (int) ceil($total * 2 / 3);
        $names = $parties->take(3)->pluck('party')->push($this->ours)->unique()->values();

        return [
            'lgas' => $total,
            'required' => $required,
            'parties' => $names->map(function ($p) use ($rows, $required) {
                $met = $rows->filter(fn ($r) => ($r['shares'][$p] ?? 0) >= self::SPREAD_SHARE)->count();

                return ['party' => $p, 'lgas' => $met, 'met' => $met >= $required, 'ours' => $p === $this->ours];
            })->all(),
        ];
    }

    private function flagsFor(array $row, object $r, int $evidence): array
    {
        return self::checks($row['registered'], $row['accredited'], $row['valid'], $row['rejected'], (string) $r->status, $evidence > 0 || (bool) $r->result_sheet_url);
    }

    /**
     * The checks a situation room runs on every polling-unit result (codes from FLAGS).
     * Used here and on the results list, so both always agree.
     */
    public static function checks(int $registered, int $accredited, int $valid, int $rejected, string $status, bool $evidence): array
    {
        $f = [];
        if ($valid + $rejected > $accredited) {
            $f[] = 'over_voting';
        }
        if ($registered > 0 && $accredited > $registered) {
            $f[] = 'over_accreditation';
        } elseif ($registered > 0 && $accredited >= $registered * self::HIGH_TURNOUT) {
            $f[] = 'high_turnout';
        }
        if ($status === 'disputed') {
            $f[] = 'disputed';
        }
        if ($valid === 0) {
            $f[] = 'no_votes';
        }
        if (! $evidence) {
            $f[] = 'no_evidence';
        }

        return $f;
    }

    /** @param array<string,int> $votes  sorted or not */
    public static function leaderOf(array $votes): array
    {
        arsort($votes);
        $keys = array_keys($votes);
        $first = $keys[0] ?? null;
        $second = $keys[1] ?? null;
        $top = $first !== null ? (int) $votes[$first] : 0;
        $next = $second !== null ? (int) $votes[$second] : 0;

        if ($top <= 0) {
            return ['party' => null, 'votes' => 0, 'runner_up' => null, 'runner_up_votes' => 0, 'margin' => 0, 'tie' => false];
        }

        return [
            'party' => (string) $first, 'votes' => $top,
            'runner_up' => $second !== null ? (string) $second : null, 'runner_up_votes' => $next,
            'margin' => $top - $next, 'tie' => $next === $top,
        ];
    }

    public static function pct(int|float $part, int|float $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
    }

    /* ------------------------------------------------------------------ */

    private function pollingUnits(): Collection
    {
        return DB::table('pus as p')
            ->join('wards as w', 'w.id', '=', 'p.ward_id')
            ->join('lgas as l', 'l.id', '=', 'w.lga_id')
            ->whereIn('p.id', $this->area->puIds())
            ->orderBy('l.name')->orderBy('w.name')->orderBy('p.code')
            ->get(['p.id', 'p.name', 'p.code', 'p.registered_voters', 'w.id as ward_id', 'w.name as ward', 'l.id as lga_id', 'l.name as lga']);
    }

    private function results(): Collection
    {
        return DB::table('results')
            ->where('election_id', $this->election->id)
            ->where('office', $this->office)
            ->whereIn('pu_id', $this->area->puIds())
            ->get(['id', 'pu_id', 'status', 'party_votes', 'accredited_voters', 'rejected_votes', 'result_sheet_url', 'created_at'])
            ->keyBy('pu_id');
    }

    /** Number of result-sheet photos per polling unit for this office. */
    private function evidence(): array
    {
        return DB::table('pu_result_submissions')
            ->where('office', $this->office)
            ->whereIn('pu_id', $this->area->puIds())
            ->get(['pu_id', 'sheets'])
            ->mapWithKeys(fn ($s) => [$s->pu_id => count(json_decode((string) $s->sheets, true) ?: [])])
            ->all();
    }

    /** Breadcrumb from the state down to this area. */
    private function trail(): array
    {
        $ids = LocationChain::complete([$this->area->column() => $this->area->id]);
        $trail = [];
        foreach (LocationChain::LEVELS as $level) {
            if ($id = $ids["{$level}_id"] ?? null) {
                $trail[] = ['level' => $level, 'id' => $id, 'name' => LocationChain::name($level, $id)];
            }
            if ($level === $this->area->level) {
                break;
            }
        }

        return $trail;
    }
}
