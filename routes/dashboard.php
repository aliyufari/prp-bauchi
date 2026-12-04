<?php

use App\Http\Controllers\Dashboard\AspirantController;
use App\Http\Controllers\Dashboard\DashboardReportController;
use App\Http\Controllers\Dashboard\ElectionAnalysisController;
use App\Http\Controllers\Dashboard\CampaignTeamController;
use App\Http\Controllers\Dashboard\CampaignTeamMemberController;
use App\Http\Controllers\Dashboard\LocationOptionsController;
use App\Http\Controllers\Dashboard\MemberController;
use App\Http\Controllers\Dashboard\PortalController;
use App\Http\Controllers\Dashboard\PartyFigureController;
use App\Http\Controllers\Dashboard\PuController;
use App\Http\Controllers\Dashboard\PuTaskController;
use App\Http\Controllers\Dashboard\ResultController;
use App\Http\Controllers\Dashboard\UserManagementActionController;
use App\Http\Controllers\Dashboard\LoginActivityController;

use App\Http\Controllers\Dashboard\{
    CoordinatorController, PartyAgentController, ReturningOfficerController,
    StakeholderController, SupervisoryAgentController, MobilizerController,
    MobilizationController, CampaignActivityController, MobilizerPortalController, UserManagementController,
};

use Illuminate\Support\Facades\Route;

/*
| Two walls (see App\Http\Middleware\EnsureArea):
|   area:management -> only users whose dashboard is admin / scoped / aspirant
|   area:portal     -> only users whose dashboard is the field portal
| Controllers still authorise every record by permission + jurisdiction on top of this.
*/
Route::middleware(['auth', 'area:management'])->group(function () {
    Route::get('dashboard/export', DashboardReportController::class)->name('dashboard.export');
    Route::get('dashboard/login-activity', [LoginActivityController::class, 'index'])->name('login-activity.index');
    Route::patch('dashboard/{module}/{user}/status', [UserManagementActionController::class, 'status'])
        ->whereIn('module', ['party-agents', 'coordinators', 'stakeholders', 'returning-officers', 'supervisory-agents', 'members', 'aspirants', 'mobilizers'])
        ->name('managed-users.status');
    Route::prefix('dashboard/members')->name('members.')->group(function () {
        Route::get('/', [MemberController::class, 'index'])->name('index');
        Route::post('/', [MemberController::class, 'store'])->name('store');
        Route::get('export', [MemberController::class, 'export'])->name('export');
        Route::post('bulk-destroy', [MemberController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::get('{member}', [MemberController::class, 'show'])->name('show');
        Route::patch('{member}', [MemberController::class, 'update'])->name('update');
        Route::delete('{member}', [MemberController::class, 'destroy'])->name('destroy');
    });

    $people = [
        'party-agents'       => [PartyAgentController::class,       'party_agent'],
        'coordinators'       => [CoordinatorController::class,      'coordinator'],
        'stakeholders'       => [StakeholderController::class,      'stakeholder'],
        'returning-officers' => [ReturningOfficerController::class, 'returning_officer'],
        'supervisory-agents' => [SupervisoryAgentController::class, 'supervisory_agent'],
        'mobilizers'         => [MobilizerController::class,        'mobilizer'],
    ];

    foreach ($people as $uri => [$controller, $param]) {
        Route::prefix("dashboard/{$uri}")->name("{$uri}.")->group(function () use ($controller, $param) {
            Route::get('/', [$controller, 'index'])->name('index');
            Route::post('/', [$controller, 'store'])->name('store');
            Route::get('export', [$controller, 'export'])->name('export');
            Route::post('bulk-destroy', [$controller, 'bulkDestroy'])->name('bulk-destroy');
            Route::get("{{$param}}", [$controller, 'show'])->name('show');
            Route::patch("{{$param}}", [$controller, 'update'])->name('update');
            Route::delete("{{$param}}", [$controller, 'destroy'])->name('destroy');
        });
    }

    Route::get('dashboard/aspirant', [AspirantController::class, 'governor'])->name('aspirant.show');
    Route::prefix('dashboard/aspirants')->name('aspirants.')->group(function () {
        Route::get('/', [AspirantController::class, 'index'])->name('index');
        Route::post('/', [AspirantController::class, 'store'])->name('store');
        Route::get('/export', [AspirantController::class, 'export'])->name('export');
        Route::post('/bulk-destroy', [AspirantController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::patch('/{aspirant}', [AspirantController::class, 'update'])->name('update');
        Route::get('/{aspirant}', [AspirantController::class, 'show'])->name('show');
        Route::delete('/{aspirant}', [AspirantController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('dashboard/polling-units')->name('polling-units.')->group(function () {
        Route::get('/', [PuController::class, 'index'])->name('index');
        Route::post('/', [PuController::class, 'store'])->name('store');
        Route::get('export', [PuController::class, 'export'])->name('export');
        Route::post('bulk-destroy', [PuController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::patch('{polling_unit}', [PuController::class, 'update'])->name('update');
        Route::delete('{polling_unit}', [PuController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('dashboard/campaign-teams')->name('campaign-teams.')->group(function () {
        Route::get('/', [CampaignTeamController::class, 'index'])->name('index');
        Route::post('/', [CampaignTeamController::class, 'store'])->name('store');
        Route::patch('{campaign_team}', [CampaignTeamController::class, 'update'])->name('update');
        Route::delete('{campaign_team}', [CampaignTeamController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('dashboard/location-options')->name('location-options.')->group(function () {
        Route::get('states', [LocationOptionsController::class, 'states'])->name('states');
        Route::get('zones', [LocationOptionsController::class, 'zones'])->name('zones');
        Route::get('lgas', [LocationOptionsController::class, 'lgas'])->name('lgas');
        Route::get('wards', [LocationOptionsController::class, 'wards'])->name('wards');
        Route::get('pus', [LocationOptionsController::class, 'pus'])->name('pus');
    });

    Route::prefix('dashboard/election-analysis')->name('election-analysis.')->group(function () {
        Route::get('/', [ElectionAnalysisController::class, 'index'])->name('index');
        Route::post('elections', [ElectionAnalysisController::class, 'storeElection'])->name('elections.store');
        Route::patch('elections/{election}/toggle', [ElectionAnalysisController::class, 'toggleElection'])->name('elections.toggle');
        Route::delete('elections/{election}', [ElectionAnalysisController::class, 'destroyElection'])->name('elections.destroy');
        Route::get('print', [ElectionAnalysisController::class, 'print'])->name('print');
        Route::get('export', [ElectionAnalysisController::class, 'exportCsv'])->name('export');
        Route::get('export/excel', [ElectionAnalysisController::class, 'exportExcel'])->name('export.excel');
    });

    Route::prefix('dashboard/results')->name('results.')->group(function () {
        Route::get('/', [ResultController::class, 'index'])->name('index');
        Route::post('/', [ResultController::class, 'store'])->name('store');
        Route::patch('{result}', [ResultController::class, 'update'])->name('update');
        Route::patch('{result}/verify', [ResultController::class, 'verify'])->name('verify');
        Route::delete('{result}', [ResultController::class, 'destroy'])->name('destroy');
    });

    // Mobilization desk: review what mobilizers bring in, and set pledge targets per polling unit.
    Route::prefix('dashboard/mobilization')->name('mobilization.')->group(function () {
        Route::get('/', [MobilizationController::class, 'index'])->name('index');
        Route::get('export', [MobilizationController::class, 'export'])->name('export');
        Route::post('bulk-review', [MobilizationController::class, 'bulkReview'])->name('bulk-review');
        Route::get('targets', [MobilizationController::class, 'targets'])->name('targets');
        Route::patch('targets/{polling_unit}', [MobilizationController::class, 'updateTarget'])->name('targets.update');
        Route::patch('{mobilization_record}', [MobilizationController::class, 'review'])->name('review');
        Route::delete('{mobilization_record}', [MobilizationController::class, 'destroy'])->name('destroy');
    });

    // Read-only profile of the signed-in manager (portal users have portal/profile).

    // User management: super admins manage the admins who help them.
    Route::prefix('dashboard/users')->name('users.')->group(function () {
        Route::get('/', [UserManagementController::class, 'index'])->name('index');
        Route::post('/', [UserManagementController::class, 'store'])->name('store');
        Route::patch('{admin}', [UserManagementController::class, 'update'])->name('update');
        Route::patch('{admin}/status', [UserManagementController::class, 'status'])->name('status');
        Route::delete('{admin}', [UserManagementController::class, 'destroy'])->name('destroy');
    });

    // Campaign activities (rallies, town halls, door-to-door...) inside the user's area.
    Route::prefix('dashboard/activities')->name('activities.')->group(function () {
        Route::get('/', [CampaignActivityController::class, 'index'])->name('index');
        Route::post('/', [CampaignActivityController::class, 'store'])->name('store');
        Route::patch('{campaign_activity}', [CampaignActivityController::class, 'update'])->name('update');
        Route::delete('{campaign_activity}', [CampaignActivityController::class, 'destroy'])->name('destroy');
    });

    // Management review of what the agents submitted.
    Route::get('dashboard/pu-reports', [PuTaskController::class, 'reports'])->name('pu-reports.index');
});

/*
| Field portal (party agents, mobilizers, members, stakeholders, team members).
*/
Route::middleware(['auth', 'area:portal'])->group(function () {
    // Portal pages shared by every portal user (home is in web.php).
    Route::get('portal/profile', [PortalController::class, 'profile'])->name('portal.profile');
    Route::get('portal/agents', [PortalController::class, 'agents'])->name('portal.agents');
    Route::get('portal/team', [PortalController::class, 'team'])->name('portal.team');

    // Mobilizers: record supporters and follow their own quota.
    Route::prefix('portal/mobilization')->name('portal.mobilization')->group(function () {
        Route::get('/', [MobilizerPortalController::class, 'index'])->name('');
        Route::post('/', [MobilizerPortalController::class, 'store'])->name('.store');
        Route::patch('{my_record}', [MobilizerPortalController::class, 'update'])->name('.update');
        Route::delete('{my_record}', [MobilizerPortalController::class, 'destroy'])->name('.destroy');
    });

    // Party-agent field tasks (PU agent: own PU, ward agent: every PU in the ward). Rendered in the portal layout.
    Route::prefix('portal/polling-units')->name('portal.pus')->group(function () {
        Route::get('/', [PuTaskController::class, 'index'])->name('');
        Route::get('{pu}', [PuTaskController::class, 'show'])->name('.show');
        Route::get('{pu}/officials', [PuTaskController::class, 'officials'])->name('.officials');
        Route::put('{pu}/officials', [PuTaskController::class, 'saveOfficials'])->name('.officials.save');
        Route::get('{pu}/sheet', [PuTaskController::class, 'sheet'])->name('.sheet');
        Route::post('{pu}/sheet', [PuTaskController::class, 'saveSheet'])->name('.sheet.save');
        Route::get('{pu}/figures', [PartyFigureController::class, 'show'])->name('.figures');
        Route::post('{pu}/figures', [PartyFigureController::class, 'store'])->name('.figures.save');
        Route::get('{pu}/video', [PuTaskController::class, 'video'])->name('.video');
        Route::post('{pu}/video', [PuTaskController::class, 'saveVideo'])->name('.video.save');
        Route::delete('{pu}/result/file', [PuTaskController::class, 'deleteFile'])->name('.result.file');
    });
});

/*
| Shared by both sides. Each controller authorises the record itself (route bindings only
| resolve records the viewer may see), so no area wall is needed here.
*/
Route::middleware('auth')->group(function () {
    // Team leads and members open their team from the portal; managers from the dashboard.
    Route::prefix('dashboard/campaign-teams')->name('campaign-teams.')->group(function () {
        Route::get('{campaign_team}', [CampaignTeamController::class, 'show'])->name('show');
        Route::post('{campaign_team}/members', [CampaignTeamMemberController::class, 'store'])->name('members.store');
        Route::patch('{campaign_team}/members/{team_member}', [CampaignTeamMemberController::class, 'update'])->name('members.update');
        Route::delete('{campaign_team}/members/{team_member}', [CampaignTeamMemberController::class, 'destroy'])->name('members.destroy');
    });

    // Evidence files: agents see their own unit's, reviewers the units in their area.
    Route::get('pu-media/{pu}/{kind}/{index?}', [PuTaskController::class, 'media'])->whereIn('kind', ['video', 'sheet'])->name('pu-media');
});