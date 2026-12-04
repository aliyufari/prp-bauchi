<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\PledgeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobilization\SaveActivityRequest;
use App\Models\CampaignActivity;
use App\Support\LocationChain;
use App\Support\PerPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Campaign activities (rallies, town halls, door-to-door...) on the map.
 * Each activity can be tagged on the supporters it brought in, so the dashboards show which
 * activities convert into pledges, by type and by area.
 */
class CampaignActivityController extends Controller
{
    private const LOCATION = ['state_id', 'zone_id', 'lga_id', 'ward_id', 'pu_id'];

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->checkPermissionTo('activities.view'), 403);

        $page = CampaignActivity::visibleTo($user)
            ->with(['lga:id,name', 'ward:id,name', 'pu:id,name', 'organizer:id,first_name,last_name'])
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->type, fn ($q, $v) => $q->where('type', $v))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q->where('title', 'like', "%{$s}%")->orWhere('venue', 'like', "%{$s}%")))
            ->when($request->input('period') === 'upcoming', fn ($q) => $q->where('starts_at', '>=', now()->startOfDay())->orderBy('starts_at'))
            ->when($request->input('period') !== 'upcoming', fn ($q) => $q->orderByDesc('starts_at'))
            ->paginate(PerPage::from($request))->withQueryString();

        $pledges = DB::table('mobilization_records')
            ->whereIn('activity_id', collect($page->items())->pluck('id'))
            ->whereIn('status', PledgeStatus::counted())
            ->groupBy('activity_id')->selectRaw('activity_id as k, SUM(headcount) as c')->pluck('c', 'k');

        return Inertia::render('dashboard/activities/Index', [
            'activities' => [
                'data' => collect($page->items())->map(fn (CampaignActivity $a) => [
                    'id' => $a->id,
                    'title' => $a->title,
                    'type' => $a->type?->value,
                    'type_label' => $a->type?->label(),
                    'status' => $a->status?->value,
                    'starts_at' => $a->starts_at?->format('Y-m-d\TH:i'),
                    'ends_at' => $a->ends_at?->format('Y-m-d\TH:i'),
                    'venue' => $a->venue,
                    'place' => $a->placeName(),
                    'expected_attendance' => $a->expected_attendance,
                    'actual_attendance' => $a->actual_attendance,
                    'notes' => $a->notes,
                    'organizer' => $a->organizer ? trim("{$a->organizer->first_name} {$a->organizer->last_name}") : null,
                    'pledges' => (int) ($pledges[$a->id] ?? 0),
                    'state_id' => $a->state_id, 'zone_id' => $a->zone_id, 'lga_id' => $a->lga_id,
                    'ward_id' => $a->ward_id, 'pu_id' => $a->pu_id,
                ])->all(),
                'meta' => [
                    'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                    'from' => $page->firstItem(), 'to' => $page->lastItem(),
                    'per_page' => $page->perPage(), 'total' => $page->total(),
                ],
            ],
            'options' => ['types' => ActivityType::options(), 'statuses' => ActivityStatus::options()],
            'filters' => $request->only(['search', 'status', 'type', 'period']),
            'canManage' => $user->checkPermissionTo('activities.manage'),
        ]);
    }

    public function store(SaveActivityRequest $request)
    {
        CampaignActivity::create($this->payload($request) + [
            'organizer_id' => $request->user()->id,
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Activity saved.');
    }

    public function update(SaveActivityRequest $request, CampaignActivity $campaign_activity)
    {
        $campaign_activity->update($this->payload($request));

        return back()->with('success', 'Activity updated.');
    }

    public function destroy(Request $request, CampaignActivity $campaign_activity)
    {
        abort_unless($request->user()->checkPermissionTo('activities.manage'), 403);
        $campaign_activity->delete(); // tagged records keep their supporters (activity_id -> null)

        return back()->with('success', 'Activity deleted.');
    }

    private function payload(SaveActivityRequest $request): array
    {
        $data = $request->validated();

        // State-wide activity when no place was picked (admins only; others are pinned to their area).
        if (! array_filter(array_intersect_key($data, array_flip(self::LOCATION)))) {
            $data['state_id'] = LocationChain::bauchiStateId();
        }

        // Clear lower levels that were not submitted so a moved activity doesn't keep its old ward.
        foreach (self::LOCATION as $col) {
            $data[$col] ??= null;
        }

        return $data;
    }
}
