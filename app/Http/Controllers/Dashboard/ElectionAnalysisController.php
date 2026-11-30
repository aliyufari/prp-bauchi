<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\ElectionParty;
use App\Enums\ElectionType;
use App\Enums\ResultStatus;
use App\Exports\ElectionAnalysisExport;
use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Models\Pu;
use App\Models\Result;
use App\Support\ElectionOffices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ElectionAnalysisController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAnalysis($request);

        $elections = Election::query()->orderByDesc('date')->orderBy('name')->get();
        $election = $elections->firstWhere('id', $request->query('election_id')) ?? $elections->first();
        $allOffices = collect(ElectionOffices::allOptions())
            ->map(fn (array $item) => ['value' => $item['value'], 'label' => $item['label']])
            ->values();
        $offices = $allOffices
            ->filter(fn (array $item) => ! $election || $election->type?->allowsOffice($item['value']))
            ->values();
        $officeGroups = collect(ElectionType::cases())
            ->mapWithKeys(fn (ElectionType $type) => [$type->value => $type->officeValues()]);
        $requestedOffice = (string) $request->query('office', $offices->first()['value'] ?? '');
        $office = $offices->contains('value', $requestedOffice)
            ? $requestedOffice
            : (string) ($offices->first()['value'] ?? '');
        $includePending = $request->boolean('include_pending');

        $allResults = ($election && $office !== '')
            ? Result::query()->with(['pu.ward.lga', 'uploader', 'verifier'])
                ->where('election_id', $election->id)
                ->where('office', $office)
                ->orderBy('created_at')
                ->get()
            : collect();

        $counted = $allResults->filter(fn (Result $result) => $includePending
            ? $result->status !== ResultStatus::DISPUTED
            : $result->status === ResultStatus::VERIFIED);

        $totals = collect(ElectionParty::cases())->mapWithKeys(fn (ElectionParty $party) => [$party->value => 0]);
        foreach ($counted as $result) {
            foreach (($result->party_votes ?? []) as $party => $votes) {
                if ($totals->has($party)) {
                    $totals[$party] += (int) $votes;
                }
            }
        }

        $totalPollingUnits = Pu::query()->count();
        $verifiedCount = $allResults->filter(fn (Result $result) => $result->status === ResultStatus::VERIFIED)->count();
        $allUnitsVerified = $totalPollingUnits > 0
            && $allResults->count() >= $totalPollingUnits
            && $verifiedCount >= $totalPollingUnits;
        $coverage = $totalPollingUnits > 0
            ? min(100, round(($allResults->count() / $totalPollingUnits) * 100, 1))
            : 0;

        $maxVotes = $totals->max() ?? 0;
        $leaders = $maxVotes > 0 ? $totals->filter(fn ($votes) => $votes === $maxVotes)->keys()->values() : collect();
        $winner = $leaders->isEmpty() ? null : [
            'label' => $leaders->count() > 1 ? 'Tie: '.$leaders->implode(', ') : $leaders->first(),
            'parties' => $leaders->all(),
            'votes' => $maxVotes,
            'is_final' => $allUnitsVerified,
            'status_label' => $allUnitsVerified ? 'Winning party' : 'Leading party',
        ];

        $validVotes = $totals->sum();
        $partyTotals = $totals->map(fn ($votes, $party) => [
            'party' => $party,
            'votes' => (int) $votes,
            'share' => $validVotes > 0 ? round(($votes / $validVotes) * 100, 2) : 0,
        ])->sortByDesc('votes')->values();

        $submittedByLga = $allResults->groupBy(fn (Result $result) => $result->pu?->ward?->lga?->name ?? 'Unassigned LGA');
        $countedByLga = $counted->groupBy(fn (Result $result) => $result->pu?->ward?->lga?->name ?? 'Unassigned LGA');
        $lgaUnitCounts = DB::table('pus as p')
            ->leftJoin('wards as w', 'w.id', '=', 'p.ward_id')
            ->leftJoin('lgas as l', 'l.id', '=', 'w.lga_id')
            ->groupBy('l.name')
            ->selectRaw("COALESCE(l.name, 'Unassigned LGA') as lga, COUNT(p.id) as polling_units")
            ->get();
        $lgaBreakdown = $lgaUnitCounts->map(function ($unitGroup) use ($submittedByLga, $countedByLga) {
            $submittedItems = $submittedByLga->get($unitGroup->lga, collect());
            $items = $countedByLga->get($unitGroup->lga, collect());
            $partyVotes = [];
            foreach ($items as $result) {
                foreach (($result->party_votes ?? []) as $party => $votes) {
                    $partyVotes[$party] = ($partyVotes[$party] ?? 0) + (int) $votes;
                }
            }
            arsort($partyVotes);
            $leading = array_key_first($partyVotes);
            $totalUnits = (int) $unitGroup->polling_units;

            return [
                'lga' => $unitGroup->lga,
                'polling_units' => $totalUnits,
                'results' => $submittedItems->count(),
                'counted_results' => $items->count(),
                'coverage' => $totalUnits > 0 ? round(($submittedItems->count() / $totalUnits) * 100, 1) : 0,
                'valid_votes' => array_sum($partyVotes),
                'leading_party' => $leading,
                'leading_votes' => $leading ? $partyVotes[$leading] : 0,
            ];
        })->sortByDesc('valid_votes')->values();

        return Inertia::render('dashboard/election-analysis/Index', [
            'elections' => $elections->map(fn (Election $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'type' => $item->type?->value ?? ElectionType::GENERAL->value,
                'type_label' => $item->type?->label() ?? ElectionType::GENERAL->label(),
                'date' => $item->date?->toDateString(),
                'is_active' => $item->is_active,
            ])->values(),
            'offices' => $offices->values(),
            'allOffices' => $allOffices,
            'officeGroups' => $officeGroups,
            'parties' => collect(ElectionParty::options()),
            'electionTypes' => collect(ElectionType::options()),
            'selectedElectionId' => $election?->id,
            'selectedOffice' => $office,
            'includePending' => $includePending,
            'summary' => [
                'submitted' => $allResults->count(),
                'verified' => $verifiedCount,
                'pending' => $allResults->filter(fn (Result $result) => $result->status === ResultStatus::PENDING)->count(),
                'disputed' => $allResults->filter(fn (Result $result) => $result->status === ResultStatus::DISPUTED)->count(),
                'counted' => $counted->count(),
                'polling_units' => $totalPollingUnits,
                'coverage' => $coverage,
                'complete' => $allUnitsVerified,
                'valid_votes' => $validVotes,
                'accredited_voters' => $counted->sum('accredited_voters'),
                'rejected_votes' => $counted->sum('rejected_votes'),
            ],
            'partyTotals' => $partyTotals,
            'winner' => $winner,
            'lgaBreakdown' => $lgaBreakdown,
            'rows' => $allResults->map(fn (Result $result) => [
                'id' => $result->id,
                'pu' => $result->pu?->name,
                'code' => $result->pu?->code,
                'ward' => $result->pu?->ward?->name,
                'lga' => $result->pu?->ward?->lga?->name,
                'status' => $result->status?->value,
                'party_votes' => $result->party_votes ?? [],
                'valid_votes' => $result->total_valid_votes,
                'accredited_voters' => $result->accredited_voters,
                'rejected_votes' => $result->rejected_votes,
            ])->values(),
        ]);
    }

    public function storeElection(Request $request)
    {
        $this->authorizeAnalysis($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160', 'unique:elections,name'],
            'type' => ['required', Rule::in(array_column(ElectionType::options(), 'value'))],
            'date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $election = Election::create($data + ['is_active' => true]);

        return redirect()->route('election-analysis.index', ['election_id' => $election->id])
            ->with('success', 'Election created. Agents can now submit party figures for it.');
    }

    public function toggleElection(Request $request, Election $election)
    {
        $this->authorizeAnalysis($request);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $election->update(['is_active' => (bool) $data['is_active']]);

        return back()->with('success', $election->is_active
            ? 'Election activated. Party agents can submit figures.'
            : 'Election closed for new party-figure submissions.');
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $this->authorizeAnalysis($request);
        $data = $request->validate([
            'election_id' => ['required', 'uuid', 'exists:elections,id'],
            'office' => ['required', 'string', 'max:40'],
            'include_pending' => ['nullable', 'boolean'],
        ]);
        $election = Election::findOrFail($data['election_id']);
        $this->authorizeOfficeForElection($election, $data['office']);
        $parties = array_column(ElectionParty::cases(), 'value');
        $officeLabel = collect(ElectionOffices::allOptions())->firstWhere('value', $data['office'])['label'] ?? $data['office'];
        $includePending = (bool) ($data['include_pending'] ?? false);

        return response()->streamDownload(function () use ($election, $data, $parties, $includePending, $officeLabel) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $headings = [
                'Polling Unit', 'Polling Unit Code', 'Ward', 'Local Government Area',
                'Election', 'Election Group', 'Election Date', 'Contested Office', 'Verification Status',
                'Included in Analysis', 'Registered Voters', 'Accredited Voters',
            ];
            foreach ($parties as $party) $headings[] = $party.' Votes';
            $headings = array_merge($headings, [
                'Total Valid Votes', 'Rejected Ballots', 'Uploaded By', 'Verified By', 'Submitted At',
            ]);
            fputcsv($out, $headings, ',', '"', '\\');

            Result::query()->with(['pu.ward.lga', 'uploader', 'verifier'])
                ->where('election_id', $election->id)->where('office', $data['office'])
                ->orderBy('id')->chunk(500, function ($results) use ($out, $election, $parties, $includePending) {
                    foreach ($results as $result) {
                        $votes = $result->party_votes ?? [];
                        $status = $result->status?->value ?? (string) $result->status;
                        $counted = $includePending ? $status !== ResultStatus::DISPUTED->value : $status === ResultStatus::VERIFIED->value;
                        $row = [
                            $result->pu?->name,
                            $result->pu?->code,
                            $result->pu?->ward?->name,
                            $result->pu?->ward?->lga?->name,
                            $election->name,
                            $election->type?->label(),
                            $election->date?->toDateString() ?? '',
                            $officeLabel,
                            ucfirst($status),
                            $counted ? 'Yes' : 'No',
                            $result->registered_voters,
                            $result->accredited_voters,
                        ];
                        foreach ($parties as $party) $row[] = (int) ($votes[$party] ?? 0);
                        $row[] = $result->total_valid_votes;
                        $row[] = $result->rejected_votes;
                        $row[] = $result->uploader ? trim($result->uploader->first_name.' '.$result->uploader->last_name) : '';
                        $row[] = $result->verifier ? trim($result->verifier->first_name.' '.$result->verifier->last_name) : '';
                        $row[] = $result->created_at?->toDateTimeString();
                        fputcsv($out, $row, ',', '"', '\\');
                    }
                });
            fclose($out);
        }, 'bauchi-election-results-'.Str::slug($election->name).'-'.Str::slug($data['office']).'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportExcel(Request $request)
    {
        $this->authorizeAnalysis($request);
        $data = $request->validate([
            'election_id' => ['required', 'uuid', 'exists:elections,id'],
            'office' => ['required', 'string', 'max:40'],
            'include_pending' => ['nullable', 'boolean'],
        ]);
        $election = Election::findOrFail($data['election_id']);
        $this->authorizeOfficeForElection($election, $data['office']);
        $includePending = (bool) ($data['include_pending'] ?? false);
        $results = Result::query()->with(['pu.ward.lga', 'uploader', 'verifier'])
            ->where('election_id', $election->id)->where('office', $data['office'])
            ->orderBy('created_at')->get();
        $counted = $results->filter(fn (Result $result) => $includePending
            ? $result->status !== ResultStatus::DISPUTED
            : $result->status === ResultStatus::VERIFIED);
        $partyTotals = collect(ElectionParty::cases())->mapWithKeys(fn (ElectionParty $party) => [$party->value => 0]);
        foreach ($counted as $result) {
            foreach (($result->party_votes ?? []) as $party => $votes) {
                if ($partyTotals->has($party)) $partyTotals[$party] += (int) $votes;
            }
        }

        $pollingUnits = Pu::query()->count();
        $verified = $results->filter(fn (Result $result) => $result->status === ResultStatus::VERIFIED)->count();
        $validVotes = (int) $partyTotals->sum();
        $maxVotes = $partyTotals->max() ?? 0;
        $leaders = $maxVotes > 0 ? $partyTotals->filter(fn ($votes) => $votes === $maxVotes)->keys()->values() : collect();
        $leader = $leaders->isEmpty() ? 'No leading party' : ($leaders->count() > 1 ? 'Tie: '.$leaders->implode(', ') : $leaders->first());
        $summary = [
            'submitted' => $results->count(),
            'verified' => $verified,
            'pending' => $results->filter(fn (Result $result) => $result->status === ResultStatus::PENDING)->count(),
            'disputed' => $results->filter(fn (Result $result) => $result->status === ResultStatus::DISPUTED)->count(),
            'counted' => $counted->count(),
            'polling_units' => $pollingUnits,
            'coverage' => $pollingUnits > 0 ? round(min(100, ($results->count() / $pollingUnits) * 100), 1) : 0,
            'valid_votes' => $validVotes,
            'accredited_voters' => (int) $counted->sum('accredited_voters'),
            'rejected_votes' => (int) $counted->sum('rejected_votes'),
            'leading_party' => $leader,
            'leading_votes' => (int) $maxVotes,
            'analysis_status' => $pollingUnits > 0 && $verified >= $pollingUnits ? 'Final — all polling units verified' : 'Provisional — verification ongoing',
            'analysis_basis' => $includePending ? 'Verified and pending results; disputed results excluded' : 'Verified results only; pending and disputed results excluded',
        ];

        $partyRows = $partyTotals->filter(fn ($votes) => $votes > 0)->map(fn ($votes, $party) => [
            'party' => $party,
            'votes' => (int) $votes,
            'share' => $validVotes > 0 ? round(($votes / $validVotes) * 100, 2) : 0,
        ])->sortByDesc('votes')->values()->all();

        $officeLabel = collect(ElectionOffices::allOptions())->firstWhere('value', $data['office'])['label'] ?? $data['office'];
        $details = $results->map(function (Result $result) use ($election, $data, $includePending, $officeLabel) {
            $status = $result->status?->value ?? (string) $result->status;
            $included = $includePending ? $status !== ResultStatus::DISPUTED->value : $status === ResultStatus::VERIFIED->value;
            $row = [
                'polling_unit' => $result->pu?->name,
                'pu_code' => $result->pu?->code,
                'ward' => $result->pu?->ward?->name,
                'lga' => $result->pu?->ward?->lga?->name,
                'election' => $election->name,
                'election_group' => $election->type?->label(),
                'election_date' => $election->date?->toDateString(),
                'office' => $officeLabel,
                'status' => ucfirst($status),
                'included_in_analysis' => $included ? 'Yes' : 'No',
                'registered_voters' => (int) $result->registered_voters,
                'accredited_voters' => (int) $result->accredited_voters,
            ];
            foreach (ElectionParty::cases() as $party) $row[$party->value] = (int) (($result->party_votes ?? [])[$party->value] ?? 0);
            $row['valid_votes'] = (int) $result->total_valid_votes;
            $row['rejected_votes'] = (int) $result->rejected_votes;
            $row['uploaded_by'] = $result->uploader ? trim($result->uploader->first_name.' '.$result->uploader->last_name) : '';
            $row['verified_by'] = $result->verifier ? trim($result->verifier->first_name.' '.$result->verifier->last_name) : '';
            $row['submitted_at'] = $result->created_at?->toDateTimeString();
            return $row;
        })->all();

        return Excel::download(
            new ElectionAnalysisExport($election, $data['office'], $officeLabel, $summary, $partyRows, $details),
            'bauchi-election-analysis-'.Str::slug($election->name).'-'.Str::slug($data['office']).'.xlsx',
        );
    }

    private function authorizeOfficeForElection(Election $election, string $office): void
    {
        abort_unless($election->type?->allowsOffice($office), 422, 'The selected office does not belong to this election group.');
    }

    private function authorizeAnalysis(Request $request): void
    {
        abort_unless($request->user()?->checkPermissionTo('results.analyse'), 403);
    }
}
