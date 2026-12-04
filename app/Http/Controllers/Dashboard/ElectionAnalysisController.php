<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\ElectionType;
use App\Exports\ResultAnalysisWorkbook;
use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Support\Access;
use App\Support\Area;
use App\Support\ElectionOffices;
use App\Support\LocationChain;
use App\Support\ResultTally;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Result analysis (collation room) for super admins and state-wide admins.
 *
 * Pick an election and office, then drill down state -> LGA -> ward -> polling unit.
 * Every figure, the printed report, the image, the Excel and the CSV come from ResultTally,
 * so they always agree.
 */
class ElectionAnalysisController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAnalysis($request);
        $sel = $this->selection($request);
        $report = $sel['tally']?->report();

        return Inertia::render('dashboard/election-analysis/Index', [
            'elections' => $sel['elections'],
            'electionTypes' => ElectionType::options(),
            'offices' => $sel['offices'],
            'selection' => Arr::only($sel, ['election_id', 'office', 'basis']) + ['area' => $sel['area']->toArray()],
            'zones' => DB::table('zones')->where('state_id', LocationChain::bauchiStateId())->orderBy('name')->get(['id', 'name']),
            'report' => $report ? Arr::except($report, ['pus']) + ['flags' => array_slice($report['flags'], 0, 150)] : null,
        ]);
    }

    /** Clean A4 page of the same analysis, for printing or "Save as PDF". */
    public function print(Request $request)
    {
        $this->authorizeAnalysis($request);
        $sel = $this->selection($request);
        abort_unless($sel['tally'], 404);
        $report = $sel['tally']->report();

        return Inertia::render('dashboard/election-analysis/Print', [
            'report' => Arr::except($report, ['pus']) + ['flags' => array_slice($report['flags'], 0, 60)],
        ]);
    }

    /*
     * Exports are built completely into a temporary file first and then sent with a known size.
     * A streamed download that fails halfway leaves the browser waiting forever; this way an
     * error is a normal error page and a finished file always arrives whole.
     */

    public function exportExcel(Request $request): BinaryFileResponse
    {
        $this->authorizeAnalysis($request);
        $sel = $this->selection($request);
        abort_unless($sel['tally'], 404);
        @set_time_limit(180);

        $book = new ResultAnalysisWorkbook($sel['tally']);
        $path = $this->tempFile('xlsx');
        $book->save($path);

        return response()->download($path, $book->filename(), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** Raw data, one row per polling unit, for anyone who wants to run their own numbers. */
    public function exportCsv(Request $request): BinaryFileResponse
    {
        $this->authorizeAnalysis($request);
        $sel = $this->selection($request);
        abort_unless($sel['tally'], 404);
        $r = $sel['tally']->report();
        $parties = array_column($r['parties'], 'party');
        $labels = array_map(fn ($f) => $f['label'], ResultTally::FLAGS);
        $name = str($r['meta']['election']['name'].' '.$r['meta']['office_label'].' '.$r['meta']['area']['name'].' results')->slug().'.csv';

        @set_time_limit(180);
        $path = $this->tempFile('csv');
        (function () use ($r, $parties, $labels, $path) {
            $out = fopen($path, 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names with accents correctly
            fputcsv($out, array_merge(
                ['LGA', 'Ward', 'PU code', 'Polling unit', 'Status', 'Counted in totals', 'Registered voters', 'Accredited voters', 'Turnout %', 'Valid votes', 'Rejected votes', 'Leading party'],
                array_map(fn ($p) => "{$p} votes", $parties),
                ['Result-sheet photos', 'Checks', 'Received at'],
            ), ',', '"', '');
            foreach ($r['pus'] as $u) {
                $in = (bool) $u['result_id'];
                $row = [$u['lga'], $u['ward'], $u['code'], $u['name'], $in ? $u['status'] : 'not in', $u['counted'] ? 'yes' : 'no',
                    $u['registered'], $in ? $u['accredited'] : '', $u['turnout'] ?? '', $in ? $u['valid'] : '', $in ? $u['rejected'] : '', $u['leader'] ?? ''];
                foreach ($parties as $p) {
                    $row[] = $in ? ($u['votes'][$p] ?? 0) : '';
                }
                $row[] = $u['evidence'];
                $row[] = implode('; ', array_map(fn ($f) => $labels[$f], $u['flags']));
                $row[] = $u['submitted_at'] ? (string) $u['submitted_at'] : '';
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        })();

        return response()->download($path, $name, ['Content-Type' => 'text/csv; charset=UTF-8'])->deleteFileAfterSend();
    }

    /* ------------------------------------------------------------ elections */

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
            ->with('success', 'Election created. Agents can now send results for it.');
    }

    public function toggleElection(Request $request, Election $election)
    {
        $this->authorizeAnalysis($request);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $election->update(['is_active' => (bool) $data['is_active']]);

        return back()->with('success', $election->is_active ? 'Election open: agents can send results.' : 'Election closed to new results.');
    }

    /** Only an election that has no results yet can be removed. */
    public function destroyElection(Request $request, Election $election)
    {
        $this->authorizeAnalysis($request);
        abort_if($election->results()->exists(), 422, 'This election already has results and cannot be deleted. Close it instead.');
        $election->delete();

        return redirect()->route('election-analysis.index')->with('success', 'Election deleted.');
    }

    /* -------------------------------------------------------------- helpers */

    private function tempFile(string $extension): string
    {
        $dir = storage_path('app/exports');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir.'/'.str()->uuid().'.'.$extension;
    }

    /** Election, office, area and basis from the query string, each falling back to a safe default. */
    private function selection(Request $request): array
    {
        $elections = Election::query()->withCount('results')->orderByDesc('date')->orderBy('name')->get();
        $election = $elections->firstWhere('id', $request->query('election_id')) ?? $elections->firstWhere('is_active', true) ?? $elections->first();

        $offices = collect(ElectionOffices::allOptions())
            ->filter(fn ($o) => ! $election || $election->type?->allowsOffice($o['value']))
            ->map(fn ($o) => ['value' => $o['value'], 'label' => $o['label']])->values();
        $office = $offices->firstWhere('value', $request->query('office'))['value'] ?? $offices->first()['value'] ?? null;

        $basis = $request->query('basis') === ResultTally::VERIFIED ? ResultTally::VERIFIED : ResultTally::RECEIVED;
        $area = $this->area($request);

        return [
            'elections' => $elections->map(fn (Election $e) => [
                'id' => $e->id, 'name' => $e->name, 'type' => $e->type?->value, 'type_label' => $e->type?->label(),
                'date' => $e->date?->toDateString(), 'is_active' => $e->is_active, 'results' => $e->results_count,
            ])->values(),
            'offices' => $offices,
            'election_id' => $election?->id,
            'office' => $office,
            'basis' => $basis,
            'area' => $area,
            'tally' => $election && $office ? new ResultTally($election, $office, $area, $basis) : null,
        ];
    }

    /** The area to analyse; anything outside the operating state falls back to the whole state. */
    private function area(Request $request): Area
    {
        $state = Area::state();
        abort_unless($state, 422, 'Load the state, LGAs, wards and polling units first.');

        $level = (string) $request->query('area_level');
        $id = (string) $request->query('area_id');

        if (in_array($level, ['zone', 'lga', 'ward'], true) && $id
            && LocationChain::within($level, 'state', $state->id)->where('id', $id)->exists()) {
            return new Area($level, $id);
        }

        return $state;
    }

    private function authorizeAnalysis(Request $request): void
    {
        // Analysis covers the whole state: super admins and state-wide admins only.
        abort_unless($request->user()?->checkPermissionTo('results.analyse') && Access::isStateWide($request->user()), 403);
    }
}
