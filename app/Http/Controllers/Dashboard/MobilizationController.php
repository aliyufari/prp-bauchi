<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\PledgeKind;
use App\Enums\PledgeStatus;
use App\Enums\Role;
use App\Exports\FormattedArrayExport;
use App\Http\Controllers\Controller;
use App\Models\CampaignActivity;
use App\Models\MobilizationRecord;
use App\Models\Pu;
use App\Models\User;
use App\Support\Area;
use App\Support\AreaStats;
use App\Support\Jurisdiction;
use App\Support\PerPage;
use App\Support\ScopedLocations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Coordinators' review desk for what mobilizers bring in:
 *  - see every record in their area, filter by ward, unit, mobilizer, activity and status;
 *  - verify (call-back / visit), reject (duplicate, fake) or mark as voted on election day;
 *  - set pledge targets per polling unit.
 *
 * Records resolve through MobilizationRecord::visibleTo (route binding), so a coordinator never
 * touches a record outside his area. Nobody verifies a record he entered himself.
 */
class MobilizationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->checkPermissionTo('mobilization.view'), 403);

        $query = $this->filtered($request, $user)
            ->with(['mobilizer:id,first_name,last_name', 'pu:id,name,code', 'ward:id,name', 'lga:id,name', 'activity:id,title', 'verifier:id,first_name,last_name'])
            ->latest();

        $page = $query->paginate(PerPage::from($request, 25))->withQueryString();
        $area = Area::fromJurisdiction(Jurisdiction::for($user));
        $locations = ScopedLocations::options($user);

        return Inertia::render('dashboard/mobilization/Index', [
            'records' => [
                'data' => collect($page->items())->map(fn (MobilizationRecord $r) => $this->row($r, $user))->all(),
                'meta' => [
                    'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                    'from' => $page->firstItem(), 'to' => $page->lastItem(),
                    'per_page' => $page->perPage(), 'total' => $page->total(),
                ],
            ],
            'summary' => $area ? AreaStats::for($area)->pledges() + AreaStats::for($area)->voters() : null,
            'filterOptions' => [
                'statuses' => PledgeStatus::options(),
                'wards' => $locations['wards'] ?? collect(),
                'mobilizers' => User::role(Role::MOBILIZERS->value)->visibleTo($user)->orderBy('first_name')
                    ->limit(500)->get(['users.id', 'first_name', 'last_name'])
                    ->map(fn ($m) => ['value' => $m->id, 'label' => trim("{$m->first_name} {$m->last_name}")]),
                'activities' => CampaignActivity::visibleTo($user)->latest('starts_at')->limit(200)->get(['id', 'title'])
                    ->map(fn ($a) => ['value' => $a->id, 'label' => $a->title]),
            ],
            'filters' => $request->only(['search', 'status', 'ward', 'mobilizer', 'activity']),
            'can' => [
                'verify' => $user->checkPermissionTo('mobilization.verify'),
                'export' => $user->checkPermissionTo('mobilization.export'),
            ],
        ]);
    }

    /** Verify / reject / mark voted / send back to pledged. */
    public function review(Request $request, MobilizationRecord $mobilization_record)
    {
        $data = $this->validateReview($request);
        $this->authorizeReview($request->user(), $mobilization_record);

        $this->applyReview($mobilization_record, $data, $request->user());

        return back()->with('success', 'Record updated.');
    }

    public function bulkReview(Request $request)
    {
        $data = $this->validateReview($request) + $request->validate([
            'ids' => ['required', 'array', 'max:500'], 'ids.*' => ['uuid'],
        ]);
        $actor = $request->user();
        abort_unless($actor->checkPermissionTo('mobilization.verify'), 403);

        $records = MobilizationRecord::visibleTo($actor)->whereIn('id', $data['ids'])->get()
            ->reject(fn ($r) => $r->mobilizer_id === $actor->id); // never self-verify

        DB::transaction(fn () => $records->each(fn ($r) => $this->applyReview($r, $data, $actor)));
        $skipped = count($data['ids']) - $records->count();

        return back()->with('success', "{$records->count()} updated".($skipped ? ", {$skipped} skipped." : '.'));
    }

    public function destroy(Request $request, MobilizationRecord $mobilization_record)
    {
        $this->authorizeReview($request->user(), $mobilization_record);
        $mobilization_record->delete();

        return back()->with('success', 'Record deleted.');
    }

    public function export(Request $request)
    {
        $user = $request->user();
        abort_unless($user->checkPermissionTo('mobilization.export'), 403);

        $rows = $this->filtered($request, $user)
            ->with(['mobilizer:id,first_name,last_name', 'pu:id,name,code', 'ward:id,name', 'lga:id,name', 'activity:id,title'])
            ->latest()->limit(50000)->get()
            ->map(fn (MobilizationRecord $r) => [
                $r->created_at?->format('Y-m-d H:i'), $r->kind?->label(), $r->full_name, $r->phone, $r->headcount,
                $r->gender, $r->age_group?->value, $r->has_pvc === null ? '' : ($r->has_pvc ? 'Yes' : 'No'),
                $r->lga?->name, $r->ward?->name, $r->pu ? "{$r->pu->code} {$r->pu->name}" : '',
                $r->mobilizer ? trim("{$r->mobilizer->first_name} {$r->mobilizer->last_name}") : '',
                $r->activity?->title, $r->status?->label(),
            ])->all();

        return Excel::download(new FormattedArrayExport(
            ['Recorded', 'Kind', 'Name', 'Phone', 'Headcount', 'Gender', 'Age', 'PVC', 'LGA', 'Ward', 'Polling unit', 'Mobilizer', 'Activity', 'Status'],
            $rows, 'Mobilization',
        ), 'mobilization-records.xlsx');
    }

    /* ------------------------------------------------------------------ */
    /* Targets per polling unit                                           */
    /* ------------------------------------------------------------------ */

    public function targets(Request $request)
    {
        $user = $request->user();
        abort_unless($user->checkPermissionTo('mobilization.view'), 403);
        $share = (float) config('mobilization.target_share', 0.25);

        $pus = Pu::visibleTo($user)
            ->with('ward:id,name,lga_id', 'ward.lga:id,name')
            ->when($request->ward, fn ($q, $v) => $q->where('ward_id', $v))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q->where('pus.name', 'like', "%{$s}%")->orWhere('pus.code', 'like', "%{$s}%")))
            ->orderBy('code')
            ->paginate(PerPage::from($request, 25))->withQueryString();

        $pledged = DB::table('mobilization_records')->whereIn('pu_id', collect($pus->items())->pluck('id'))
            ->whereIn('status', PledgeStatus::counted())->groupBy('pu_id')
            ->selectRaw('pu_id as k, SUM(headcount) as c')->pluck('c', 'k');

        return Inertia::render('dashboard/mobilization/Targets', [
            'units' => [
                'data' => collect($pus->items())->map(fn (Pu $p) => [
                    'id' => $p->id, 'code' => $p->code, 'name' => $p->name,
                    'ward' => $p->ward?->name, 'lga' => $p->ward?->lga?->name,
                    'registered' => (int) $p->registered_voters,
                    'customTarget' => $p->mobilization_target,
                    'target' => $p->mobilization_target ?? (int) round($p->registered_voters * $share),
                    'pledged' => (int) ($pledged[$p->id] ?? 0),
                ])->all(),
                'meta' => [
                    'current_page' => $pus->currentPage(), 'last_page' => $pus->lastPage(),
                    'from' => $pus->firstItem(), 'to' => $pus->lastItem(),
                    'per_page' => $pus->perPage(), 'total' => $pus->total(),
                ],
            ],
            'sharePct' => round($share * 100),
            'wards' => ScopedLocations::options($user)['wards'] ?? collect(),
            'filters' => $request->only(['ward', 'search']),
            'canEdit' => $user->checkPermissionTo('mobilizers.update'),
        ]);
    }

    /** Set (or clear, with null) the pledge target of one polling unit in the user's area. */
    public function updateTarget(Request $request, Pu $polling_unit)
    {
        abort_unless($request->user()->checkPermissionTo('mobilizers.update'), 403);
        $data = $request->validate(['target' => ['nullable', 'integer', 'min:0', 'max:100000']]);

        $polling_unit->update(['mobilization_target' => $data['target']]);

        return back()->with('success', 'Target saved.');
    }

    /* ------------------------------------------------------------------ */

    private function filtered(Request $request, User $user): Builder
    {
        return MobilizationRecord::visibleTo($user)
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->ward, fn ($q, $v) => $q->where('ward_id', $v))
            ->when($request->mobilizer, fn ($q, $v) => $q->where('mobilizer_id', $v))
            ->when($request->activity, fn ($q, $v) => $q->where('activity_id', $v))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('full_name', 'like', "%{$s}%")
                ->orWhere('phone', 'like', '%'.(MobilizationRecord::normalizePhone($s) ?? $s).'%')));
    }

    private function row(MobilizationRecord $r, User $viewer): array
    {
        return [
            'id' => $r->id,
            'kind' => $r->kind?->value,
            'name' => $r->kind === PledgeKind::GROUP ? ($r->full_name ?: 'Group pledge') : $r->full_name,
            'phone' => $r->phone,
            'headcount' => $r->headcount,
            'gender' => $r->gender,
            'age_group' => $r->age_group?->value,
            'has_pvc' => $r->has_pvc,
            'status' => $r->status?->value,
            'note' => $r->note,
            'pu' => $r->pu ? "{$r->pu->code} · {$r->pu->name}" : null,
            'ward' => $r->ward?->name,
            'lga' => $r->lga?->name,
            'activity' => $r->activity?->title,
            'mobilizer' => $r->mobilizer ? trim("{$r->mobilizer->first_name} {$r->mobilizer->last_name}") : null,
            'verifier' => $r->verifier ? trim("{$r->verifier->first_name} {$r->verifier->last_name}") : null,
            'verified_at' => $r->verified_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
            'can_review' => $viewer->checkPermissionTo('mobilization.verify') && $r->mobilizer_id !== $viewer->id,
        ];
    }

    private function validateReview(Request $request): array
    {
        return $request->validate([
            'status' => ['required', Rule::enum(PledgeStatus::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
    }

    private function authorizeReview(User $actor, MobilizationRecord $record): void
    {
        abort_unless($actor->checkPermissionTo('mobilization.verify'), 403);
        abort_if($record->mobilizer_id === $actor->id, 403, 'You cannot verify a record you entered yourself.');
    }

    private function applyReview(MobilizationRecord $record, array $data, User $actor): void
    {
        $status = PledgeStatus::from($data['status']);
        $checked = $status !== PledgeStatus::PLEDGED;

        $record->update([
            'status' => $status,
            'verified_by' => $checked ? $actor->id : null,
            'verified_at' => $checked ? now() : null,
            'note' => array_key_exists('note', $data) && $data['note'] !== null ? $data['note'] : $record->note,
        ]);
    }
}
