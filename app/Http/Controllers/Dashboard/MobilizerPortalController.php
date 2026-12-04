<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\ActivityStatus;
use App\Enums\AgeGroup;
use App\Enums\PledgeKind;
use App\Enums\PledgeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobilization\SaveRecordRequest;
use App\Models\CampaignActivity;
use App\Models\MobilizationRecord;
use App\Models\Pu;
use App\Models\User;
use App\Support\Jurisdiction;
use App\Support\PerPage;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The mobilizer's own pages in the portal: his quota, what he has brought in, and the form
 * to record a supporter. A mobilizer only ever sees and edits records he entered himself
 * (route binding "my_record"), and only while a coordinator has not checked them yet.
 */
class MobilizerPortalController extends Controller
{
    public function index(Request $request)
    {
        $user = $this->mobilizer($request);

        $records = $user->mobilizationRecords()
            ->with(['pu:id,name,code', 'activity:id,title'])
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('full_name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")))
            ->latest()
            ->paginate(PerPage::from($request, 20))->withQueryString();

        return Inertia::render('portal/mobilization/Index', [
            'summary' => self::summary($user),
            'records' => [
                'data' => collect($records->items())->map(fn (MobilizationRecord $r) => [
                    'id' => $r->id,
                    'kind' => $r->kind?->value,
                    'full_name' => $r->full_name,
                    'phone' => $r->phone,
                    'gender' => $r->gender,
                    'age_group' => $r->age_group?->value,
                    'has_pvc' => $r->has_pvc,
                    'headcount' => $r->headcount,
                    'pu_id' => $r->pu_id,
                    'pu' => $r->pu ? "{$r->pu->code} · {$r->pu->name}" : null,
                    'activity_id' => $r->activity_id,
                    'activity' => $r->activity?->title,
                    'note' => $r->note,
                    'status' => $r->status?->value,
                    'editable' => $r->status === PledgeStatus::PLEDGED,
                    'created_at' => $r->created_at?->toIso8601String(),
                ])->all(),
                'meta' => [
                    'current_page' => $records->currentPage(), 'last_page' => $records->lastPage(),
                    'from' => $records->firstItem(), 'to' => $records->lastItem(),
                    'per_page' => $records->perPage(), 'total' => $records->total(),
                ],
            ],
            'options' => $this->options($user),
            'filters' => $request->only(['status', 'search']),
        ]);
    }

    public function store(SaveRecordRequest $request)
    {
        $user = $this->mobilizer($request);

        MobilizationRecord::create($request->validated() + [
            'mobilizer_id' => $user->id,
            'status' => PledgeStatus::PLEDGED,
        ]);

        return back()->with('success', 'Supporter recorded. Well done!');
    }

    public function update(SaveRecordRequest $request, MobilizationRecord $my_record)
    {
        $this->mobilizer($request);
        $my_record->update($request->validated());

        return back()->with('success', 'Record updated.');
    }

    public function destroy(Request $request, MobilizationRecord $my_record)
    {
        $this->mobilizer($request);
        abort_unless($my_record->status === PledgeStatus::PLEDGED, 403, 'A coordinator has already checked this record.');
        $my_record->delete();

        return back()->with('success', 'Record removed.');
    }

    /** Quota progress block, also shown on the portal home. */
    public static function summary(User $user): array
    {
        $target = (int) ($user->mobilizer?->target ?? 0);
        $base = fn () => $user->mobilizationRecords();
        $pledged = (int) $base()->whereIn('status', PledgeStatus::counted())->sum('headcount');

        return [
            'target' => $target,
            'pledged' => $pledged,
            'remaining' => max(0, $target - $pledged),
            'progress' => $target > 0 ? (int) min(100, round($pledged / $target * 100)) : null,
            'verified' => (int) $base()->whereIn('status', [PledgeStatus::VERIFIED->value, PledgeStatus::VOTED->value])->sum('headcount'),
            'pending' => $base()->where('status', PledgeStatus::PLEDGED->value)->count(),
            'rejected' => $base()->where('status', PledgeStatus::REJECTED->value)->count(),
            'thisWeek' => (int) $base()->whereIn('status', PledgeStatus::counted())->where('created_at', '>=', now()->startOfWeek())->sum('headcount'),
            'today' => (int) $base()->whereIn('status', PledgeStatus::counted())->where('created_at', '>=', now()->startOfDay())->sum('headcount'),
            'area' => Jurisdiction::for($user)->name(),
            'hasArea' => Jurisdiction::for($user)->hasAccess(),
        ];
    }

    private function options(User $user): array
    {
        return [
            // Units the mobilizer works: his one unit, or every unit of his ward.
            'pus' => Pu::visibleTo($user)->orderBy('code')->limit(300)->get(['pus.id', 'code', 'name'])
                ->map(fn ($p) => ['value' => $p->id, 'label' => "{$p->code} · {$p->name}"]),
            'activities' => CampaignActivity::reachableBy($user)
                ->where('status', '!=', ActivityStatus::CANCELLED->value)
                ->where('starts_at', '>=', now()->subDays(60))
                ->orderByDesc('starts_at')->limit(50)->get(['id', 'title', 'starts_at'])
                ->map(fn ($a) => ['value' => $a->id, 'label' => $a->title.' ('.$a->starts_at->format('j M').')']),
            'kinds' => PledgeKind::options(),
            'ageGroups' => AgeGroup::options(),
        ];
    }

    private function mobilizer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->checkPermissionTo('mobilization.record'), 403);

        return $user;
    }
}
