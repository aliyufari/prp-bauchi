<?php

namespace App\Http\Controllers\Dashboard;

use App\Support\PerPage;
use App\Enums\AspirantOffice;
use App\Enums\ElectionParty;
use App\Enums\ElectionType;
use App\Enums\ResultStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Result\StoreResultRequest;
use App\Http\Requests\Result\UpdateResultRequest;
use App\Http\Resources\ResultResource;
use App\Models\Election;
use App\Models\Pu;
use App\Models\Result;
use App\Models\User;
use App\Support\Access;
use App\Support\Area;
use App\Support\ElectionOffices;
use App\Support\LocationChain;
use App\Support\ResultTally;
use App\Support\ScopedLocations;
use Illuminate\Support\Facades\DB;
use App\Traits\AppliesJurisdiction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ResultController extends Controller
{
    use AppliesJurisdiction;

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Result::class);
        $this->enforceFilters($request);
        $user = $request->user();

        $elections = Election::query()->orderByDesc('is_active')->orderByDesc('date')->orderBy('name')->get();
        $election = $elections->firstWhere('id', $request->query('election')) ?? $elections->first();
        $base = fn () => Result::query()->visibleTo($user)
            ->when($election, fn ($q) => $q->where('results.election_id', $election->id))
            ->when($request->office, fn ($q, $v) => $q->where('results.office', $v));

        $query = $base()->with(['election', 'pu.submissions', 'ward', 'lga', 'uploader', 'verifier']);
        $this->applyFilters($query, $request);
        $this->applySort($query, $request);
        $results = $query->paginate(PerPage::from($request, 15))->withQueryString();

        return Inertia::render('dashboard/results/Index', [
            'results' => [
                'data' => ResultResource::collection($results->items()),
                'meta' => [
                    'current_page' => $results->currentPage(), 'last_page' => $results->lastPage(),
                    'from' => $results->firstItem(), 'to' => $results->lastItem(),
                    'per_page' => $results->perPage(), 'total' => $results->total(),
                ],
            ],
            'statistics' => $this->statistics($base),
            'elections' => $elections->map(fn (Election $e) => ['value' => $e->id, 'label' => $e->name.($e->is_active ? '' : ' (closed)')])->values(),
            'election' => $election?->id,
            'filterOptions' => ['offices' => $this->officeOptions(), 'lgas' => $this->lgaOptions($user)],
            'formOptions' => [
                'offices' => $this->officeOptions(),
                'parties' => $this->partyOptions(),
                'states' => ScopedLocations::options($user)['states'],
                'elections' => $elections->where('is_active', true)->map(fn (Election $e) => [
                    'value' => $e->id,
                    'label' => $e->name,
                    'type' => $e->type?->value,
                    'type_label' => $e->type?->label(),
                ])->values(),
                'officeGroups' => collect(ElectionType::cases())->mapWithKeys(fn (ElectionType $type) => [$type->value => $type->officeValues()]),
            ],
            'filters' => $request->only(['search', 'office', 'status', 'lga']),
            'ourParty' => (string) config('elections.our_party', 'PRP'),
            'review' => fn () => $request->query('review') ? $this->review($request) : null,
            'canUpload' => $user->checkPermissionTo('results.upload'),
            'canAnalyse' => $user->checkPermissionTo('results.analyse') && Access::isStateWide($user),
        ]);
    }

    /** Everything a verifier needs to compare one result with its evidence. */
    private function review(Request $request): ?array
    {
        $result = Result::query()->visibleTo($request->user())
            ->with(['election', 'pu.ward.lga', 'pu.submissions', 'ward', 'lga', 'uploader', 'verifier'])
            ->find($request->query('review'));
        if (! $result) {
            return null;
        }

        $user = $request->user();
        $submission = $result->pu?->submissions->firstWhere('office', $result->office);
        $canSeeMedia = $user->checkPermissionTo('pu-tasks.view') || $user->checkPermissionTo('pu-tasks.manage');
        $office = $result->office?->value;

        return (new ResultResource($result))->toArray($request) + [
            'evidence' => $canSeeMedia && $submission ? [
                'sheets' => collect($submission->sheets ?? [])->values()->map(fn ($f, $i) => [
                    'name' => $f['name'] ?? 'Sheet '.($i + 1),
                    'url' => route('pu-media', [$result->pu_id, 'sheet', $i, 'office' => $office]),
                ])->all(),
                'video' => $submission->video_path ? ['name' => $submission->video_name, 'url' => route('pu-media', [$result->pu_id, 'video', 'office' => $office])] : null,
            ] : ['sheets' => [], 'video' => null],
            'parties' => collect($result->party_votes ?? [])->map(fn ($v) => (int) $v)->filter()->sortDesc()
                ->map(fn ($v, $p) => ['party' => (string) $p, 'votes' => $v, 'share' => ResultTally::pct($v, (int) $result->total_valid_votes)])->values()->all(),
            'our_party' => (string) config('elections.our_party', 'PRP'),
            'updated_at' => $result->updated_at?->toISOString(),
        ];
    }

    public function store(StoreResultRequest $request)
    {
        $data = $request->validated();
        $pu = Pu::findOrFail($data['pu_id']);

        $election = Election::findOrFail($data['election_id']);

        // The observer fills ward/lga/zone/state from the PU.
        $data['date'] = $election->date?->toDateString();
        $data['registered_voters'] = $data['registered_voters'] ?? $pu->registered_voters ?? 0;
        $data['uploaded_by'] = $request->user()->id;
        Result::create($data);

        return back()->with('success', 'Result uploaded.');
    }

    public function update(UpdateResultRequest $request, Result $result)
    {
        $data = $request->validated();
        $election = Election::findOrFail($data['election_id']);
        $data['date'] = $election->date?->toDateString();
        $result->update($data);

        return back()->with('success', 'Result updated.');
    }

    public function verify(Request $request, Result $result)
    {
        Gate::authorize('verify', $result);

        $data = $request->validate([
            'status' => ['required', Rule::enum(ResultStatus::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $note = trim((string) ($data['note'] ?? ''));
        $result->update([
            'status' => $data['status'],
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
            'remarks' => $note !== '' ? trim(($result->remarks ? $result->remarks."\n" : '').ucfirst($data['status']).': '.$note) : $result->remarks,
        ]);

        return back()->with('success', match ($data['status']) {
            ResultStatus::VERIFIED->value => 'Result verified.',
            ResultStatus::DISPUTED->value => 'Result marked as disputed. It is left out of the totals.',
            default => 'Result sent back for review.',
        });
    }

    public function destroy(Result $result)
    {
        Gate::authorize('delete', $result);

        $result->delete();

        return back()->with('success', 'Result deleted.');
    }

    protected function applyFilters($query, Request $request): void
    {
        $query
            ->when($request->search, fn ($q, $s) => $q->whereHas('pu', fn ($p) => $p
                ->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%")))
            ->when(in_array($request->status, array_column(ResultStatus::cases(), 'value'), true), fn ($q) => $q->where('results.status', $request->status))
            ->when($request->status === 'flagged', fn ($q) => $this->flagged($q))
            ->when($request->lga, fn ($q, $v) => $q->where('results.lga_id', $v))
            ->when($request->ward, fn ($q, $v) => $q->where('results.ward_id', $v))
            ->when($request->pu, fn ($q, $v) => $q->where('results.pu_id', $v));
    }

    protected function applySort($query, Request $request): void
    {
        // Oldest pending first when reviewing, newest first otherwise.
        $sortBy = $request->get('sort_by', 'created_at');
        if (! $request->filled('sort_by') && $request->status === ResultStatus::PENDING->value) {
            $query->orderBy('results.created_at');

            return;
        }
        $direction = $request->get('sort_direction', 'desc') === 'asc' ? 'asc' : 'desc';
        $sortable = ['created_at', 'accredited_voters', 'total_valid_votes'];

        $query->orderBy('results.' . (in_array($sortBy, $sortable, true) ? $sortBy : 'created_at'), $direction);
    }

    /** Over-voting or more accredited voters than the register: the results to look at first. */
    private function flagged($q)
    {
        return $q->where(fn ($q) => $q
            ->whereRaw('(results.total_valid_votes + results.rejected_votes) > results.accredited_voters')
            ->orWhereHas('pu', fn ($p) => $p->where('pus.registered_voters', '>', 0)->whereColumn('pus.registered_voters', '<', 'results.accredited_voters')));
    }

    protected function statistics(\Closure $base): array
    {
        return [
            'total' => $base()->count(),
            'verified' => $base()->where('results.status', ResultStatus::VERIFIED->value)->count(),
            'pending' => $base()->where('results.status', ResultStatus::PENDING->value)->count(),
            'disputed' => $base()->where('results.status', ResultStatus::DISPUTED->value)->count(),
            'flagged' => $this->flagged($base())->count(),
        ];
    }

    /** LGAs the user can filter by (his own area only). */
    private function lgaOptions(User $user): array
    {
        $area = Area::forUser($user) ?? Area::state();
        if (! $area || in_array($area->level, ['ward', 'pu'], true)) {
            return [];
        }

        return DB::table('lgas')->whereIn('id', LocationChain::within('lga', $area->level, $area->id))
            ->orderBy('name')->get(['id', 'name'])->map(fn ($l) => ['value' => $l->id, 'label' => $l->name])->all();
    }

    protected function officeOptions(): array
    {
        return collect(AspirantOffice::cases())
            ->filter(fn ($office) => in_array($office->value, (array) config('elections.active_offices', ['governor']), true))
            ->map(fn ($c) => ['value' => $c->value, 'label' => ElectionOffices::labelFor($c->value)])->values()->all();
    }

    protected function partyOptions(): array
    {
        return ElectionParty::options();
    }
}