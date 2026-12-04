<?php

namespace App\Http\Controllers\Dashboard;

use App\Exports\FormattedArrayExport;
use App\Http\Controllers\Controller;
use App\Support\Access;
use App\Support\Area;
use App\Support\ElectionOffices;
use App\Support\SituationReport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Downloads the dashboard the user is looking at, as Excel. The area is the user's own
 * (admin: state, or the LGA / ward picked in the filters; coordinator: his jurisdiction;
 * aspirant: his constituency), never one chosen freely in the URL.
 */
class DashboardReportController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $kind = Access::dashboardFor($user);
        abort_unless(in_array($kind, [Access::ADMIN, Access::SCOPED, Access::ASPIRANT], true), 403);

        $area = Area::forUser($user);
        abort_unless($area, 403, 'No area has been assigned to your account yet.');

        // Only admins may narrow the report with filters, and only inside their own area.
        if ($kind === Access::ADMIN) {
            $f = $request->validate(['lga' => ['nullable', 'uuid'], 'ward' => ['nullable', 'uuid']]);
            $area = Area::narrowedFor($user, $f['lga'] ?? null, $f['ward'] ?? null);
        }

        $office = $kind === Access::ASPIRANT
            ? $user->aspirant?->office?->value
            : ElectionOffices::default()->value;

        $r = SituationReport::build($area, $office);
        $k = $r['kpis'];

        $rows = [
            ['Area', ucfirst($area->level), $area->name()],
            ['Area', 'Generated', now()->format('j M Y, g:i a')],
            ['Voters', 'Registered voters', $k['registered']],
            ['Voters', 'Polling units', $k['pollingUnits']],
            ['Mobilization', 'Pledge target', $k['target']],
            ['Mobilization', 'Pledged', $k['pledged']],
            ['Mobilization', 'Pledged this week', $k['pledgedThisWeek']],
            ['Mobilization', '% of target', $k['pledgedPct'].'%'],
            ['Mobilization', 'Verified', $k['verified']],
            ['Mobilization', 'Waiting for verification', $k['pendingVerification']],
            ['Mobilization', 'With PVC', $k['withPvc']],
            ['Mobilizers', 'Total', $k['mobilizers']['total']],
            ['Mobilizers', 'Active', $k['mobilizers']['active']],
            ['Mobilizers', 'Inactive', $k['mobilizers']['inactive']],
            ['People', 'Members', $k['members']],
            ['People', 'Party agents', $k['partyAgents']],
            ['People', 'Coordinators', $k['coordinators']],
            ['Coverage', 'Polling units with an agent', $k['puWithAgents'].' ('.$k['agentCoveragePct'].'%)'],
            ['Activities', 'Planned (upcoming)', $k['activitiesPlanned']],
            ['Activities', 'Held in the last 30 days', $k['activitiesHeldLast30']],
            ['Results', 'Office', $office ? ElectionOffices::labelFor($office) : 'All'],
            ['Results', 'Polling units reported', $r['results']['reportedPus']],
            ['Results', 'Our votes ('.$r['results']['ourParty'].')', $r['results']['ourVotes']],
            ['Results', 'Our share', $r['results']['ourShare'].'%'],
            ['Results', 'Leading party', $r['results']['leader'] ?? '—'],
        ];

        foreach ($r['attention'] as $item) {
            $rows[] = ['Needs attention', $item['title'], $item['detail']];
        }

        $level = $r['breakdown']['level'];
        foreach ($r['breakdown']['rows'] as $row) {
            $rows[] = [
                'By '.($level === 'lga' ? 'LGA' : $level),
                $row['name'],
                sprintf(
                    '%s registered · %s target · %s pledged (%s%%) · %s mobilizers · %s agents · %s our votes',
                    number_format($row['registered']), number_format($row['target']), number_format($row['pledged']),
                    $row['pledgedPct'], $row['mobilizers'], $row['agents'], number_format($row['ourVotes']),
                ),
            ];
        }

        $name = 'situation-report-'.Str::slug((string) $area->name()).'.xlsx';

        return Excel::download(new FormattedArrayExport(['Section', 'Metric', 'Value'], $rows, 'Situation Report'), $name);
    }
}
