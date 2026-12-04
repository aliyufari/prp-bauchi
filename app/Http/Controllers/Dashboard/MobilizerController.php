<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\PledgeStatus;
use App\Enums\Role;
use App\Exports\FormattedArrayExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobilizer\StoreMobilizerRequest;
use App\Http\Requests\Mobilizer\UpdateMobilizerRequest;
use App\Http\Resources\MobilizerResource;
use App\Models\User;
use App\Support\PerPage;
use App\Support\ScopedLocations;
use App\Traits\AppliesJurisdiction;
use App\Traits\StoresUserAvatar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Coordinators recruit and manage the mobilizers of their area: who works which ward or unit,
 * with what quota, and how far each one has got. Reach is limited by Jurisdiction + RoleHierarchy
 * exactly like the other people modules.
 */
class MobilizerController extends Controller
{
    use AppliesJurisdiction, StoresUserAvatar;

    private const PROFILE_FIELDS = [
        'phone', 'gender', 'occupation', 'education_status',
        'state_id', 'zone_id', 'lga_id', 'ward_id', 'pu_id',
    ];

    public function index(Request $request)
    {
        Gate::authorize('mobilizers:viewAny');
        $this->enforceFilters($request);
        $user = $request->user();

        $query = $this->withPerformance($this->base($user))
            ->with(['profile.lga', 'profile.ward', 'profile.pu', 'mobilizer.supervisor']);
        $this->applyFilters($query, $request);
        $this->applySort($query, $request);

        $page = $query->paginate(PerPage::from($request))->withQueryString();
        $locations = ScopedLocations::options($user);

        return Inertia::render('dashboard/mobilizers/Index', [
            'mobilizers' => [
                'data' => MobilizerResource::collection($page->items()),
                'meta' => [
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'from' => $page->firstItem(),
                    'to' => $page->lastItem(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                ],
            ],
            'statistics' => $this->statistics($user),
            'filterOptions' => [
                'wards' => $locations['wards'] ?? collect(),
                'statuses' => [['value' => 'active', 'label' => 'Active'], ['value' => 'inactive', 'label' => 'Suspended']],
            ],
            'filters' => $request->only(['search', 'ward', 'status']),
        ]);
    }

    public function store(StoreMobilizerRequest $request)
    {
        DB::transaction(function () use ($request) {
            $data = $request->validated();

            $user = User::create([
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);

            $user->assignRole(Role::MOBILIZERS->value);
            $user->profile()->create($this->profileData($data));
            $user->mobilizer()->create([
                'target' => (int) ($data['target'] ?? 0),
                'notes' => $data['notes'] ?? null,
                // The coordinator who registers a mobilizer manages him.
                'supervisor_id' => $request->user()->hasRole(Role::COORDINATOR->value) ? $request->user()->id : null,
            ]);
            $this->syncUserAvatar($user, $request);
        });

        return back()->with('success', 'Mobilizer created.');
    }

    public function update(UpdateMobilizerRequest $request, User $mobilizer)
    {
        DB::transaction(function () use ($request, $mobilizer) {
            $data = $request->validated();

            $mobilizer->update([
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                ...(! empty($data['password']) ? ['password' => Hash::make($data['password'])] : []),
            ]);

            $mobilizer->profile()->updateOrCreate(['user_id' => $mobilizer->id], $this->profileData($data));
            $mobilizer->mobilizer()->updateOrCreate(['user_id' => $mobilizer->id], [
                'target' => (int) ($data['target'] ?? 0),
                'notes' => $data['notes'] ?? null,
            ]);
            $this->syncUserAvatar($mobilizer, $request);
        });

        return back()->with('success', 'Mobilizer updated.');
    }

    public function show(User $mobilizer)
    {
        Gate::authorize('mobilizers:view', $mobilizer);

        $mobilizer = $this->withPerformance(User::query()->whereKey($mobilizer->id))
            ->with(['profile.state', 'profile.zone', 'profile.lga', 'profile.ward', 'profile.pu', 'mobilizer.supervisor'])
            ->firstOrFail();

        return Inertia::render('dashboard/people/Show', [
            'person' => new MobilizerResource($mobilizer),
            'kind' => 'Mobilizer',
        ]);
    }

    public function destroy(User $mobilizer)
    {
        Gate::authorize('mobilizers:delete', $mobilizer);

        // His records stay (mobilizer_id becomes null): the supporters are still real.
        $mobilizer->delete();

        return back()->with('success', 'Mobilizer deleted.');
    }

    public function bulkDestroy(Request $request)
    {
        $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['uuid']]);
        $actor = $request->user();

        $deletable = $this->base($actor)->whereIn('users.id', $request->ids)->get()
            ->filter(fn (User $t) => Gate::forUser($actor)->allows('mobilizers:delete', $t));
        $deletable->each->delete();
        $skipped = count($request->ids) - $deletable->count();

        return back()->with('success', "{$deletable->count()} deleted".($skipped ? ", {$skipped} skipped (not permitted)." : '.'));
    }

    public function export(Request $request)
    {
        Gate::authorize('mobilizers:export');
        $this->enforceFilters($request);

        $query = $this->withPerformance($this->base($request->user()))->with(['profile.lga', 'profile.ward', 'profile.pu', 'mobilizer']);
        $this->applyFilters($query, $request);
        $this->applySort($query, $request);

        $rows = $query->get()->map(fn (User $u) => [
            trim("{$u->first_name} {$u->last_name}"), $u->email, $u->profile?->phone,
            $u->profile?->lga?->name, $u->profile?->ward?->name, $u->profile?->pu?->name,
            (int) ($u->mobilizer?->target ?? 0), (int) ($u->pledged_headcount ?? 0), (int) ($u->verified_headcount ?? 0),
            $u->is_active ? 'Active' : 'Suspended',
        ])->all();

        return Excel::download(new FormattedArrayExport(
            ['Full name', 'Email', 'Phone', 'LGA', 'Ward', 'Polling unit', 'Target', 'Pledged', 'Verified', 'Status'],
            $rows, 'Mobilizers',
        ), 'mobilizers.xlsx');
    }

    /* ------------------------------------------------------------------ */

    private function base(User $viewer)
    {
        return User::query()->role(Role::MOBILIZERS->value)->visibleTo($viewer);
    }

    /** Adds pledged / verified headcount, record count and last record date to each mobilizer. */
    private function withPerformance($query)
    {
        $counted = PledgeStatus::counted();
        $verified = [PledgeStatus::VERIFIED->value, PledgeStatus::VOTED->value];

        return $query
            ->withSum(['mobilizationRecords as pledged_headcount' => fn ($q) => $q->whereIn('status', $counted)], 'headcount')
            ->withSum(['mobilizationRecords as verified_headcount' => fn ($q) => $q->whereIn('status', $verified)], 'headcount')
            ->withCount('mobilizationRecords as records_count')
            ->withMax('mobilizationRecords as last_record_at', 'created_at');
    }

    private function profileData(array $data): array
    {
        return array_intersect_key($data, array_flip(self::PROFILE_FIELDS));
    }

    protected function applyFilters($query, Request $request): void
    {
        $query
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('users.first_name', 'like', "%{$s}%")
                ->orWhere('users.last_name', 'like', "%{$s}%")
                ->orWhere('users.email', 'like', "%{$s}%")
                ->orWhereHas('profile', fn ($q) => $q->where('phone', 'like', "%{$s}%"))))
            ->when($request->ward, fn ($q, $v) => $q->whereHas('profile', fn ($q) => $q->where('ward_id', $v)))
            ->when($request->status, fn ($q, $v) => $q->where('users.is_active', $v === 'active'));
    }

    protected function applySort($query, Request $request): void
    {
        $sortBy = $request->get('sort_by', 'created_at');
        $direction = $request->get('sort_direction', 'desc') === 'asc' ? 'asc' : 'desc';

        if (in_array($sortBy, ['pledged_headcount', 'last_record_at'], true)) {
            $query->orderBy($sortBy, $direction);

            return;
        }

        $sortable = ['first_name', 'last_name', 'email', 'is_active', 'created_at'];
        $query->orderBy('users.'.(in_array($sortBy, $sortable, true) ? $sortBy : 'created_at'), $direction);
    }

    protected function statistics(User $viewer): array
    {
        $ids = $this->base($viewer)->select('users.id');
        $counted = PledgeStatus::counted();
        $records = fn () => DB::table('mobilization_records')->whereIn('mobilizer_id', $ids);

        return [
            'total' => $this->base($viewer)->count(),
            'active' => $this->base($viewer)->where('users.is_active', true)->count(),
            'quota' => (int) DB::table('mobilizers')->whereIn('user_id', $ids)->sum('target'),
            'pledged' => (int) $records()->whereIn('status', $counted)->sum('headcount'),
        ];
    }
}
