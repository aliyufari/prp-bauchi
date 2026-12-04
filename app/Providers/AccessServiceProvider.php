<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\CampaignActivity;
use App\Models\CampaignTeam;
use App\Models\MobilizationRecord;
use App\Models\Pu;
use App\Models\Result;
use App\Models\User;
use App\Models\UserProfile;
use App\Observers\NormalizeLocationObserver;
use App\Observers\UserSecurityObserver;
use App\Support\Access;
use App\Support\Jurisdiction;
use App\Support\RoleHierarchy;
use ArrayObject;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AccessServiceProvider extends ServiceProvider
{
    private const UUID = '[0-9a-fA-F\-]{36}';
    
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->scoped('jurisdiction.cache', fn () => new ArrayObject());
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        UserProfile::observe(NormalizeLocationObserver::class);
        Result::observe(NormalizeLocationObserver::class);
        User::observe(UserSecurityObserver::class);
        CampaignActivity::observe(NormalizeLocationObserver::class);
        MobilizationRecord::observe(NormalizeLocationObserver::class);

        $this->registerManagedUserGates();
        $this->registerAspirantGates();
        $this->registerBindings();
    }

    /** Modules whose records are Users, filtered by role + jurisdiction. */
    private function managed(): array
    {
        return [
            'members'            => ['role' => Role::MEMBER->value,            'param' => 'member'],
            'party-agents'       => ['role' => Role::PARTY_AGENT->value,       'param' => 'party_agent'],
            'coordinators'       => ['role' => Role::COORDINATOR->value,       'param' => 'coordinator'],
            'stakeholders'       => ['role' => Role::STAKEHOLDER->value,       'param' => 'stakeholder'],
            'returning-officers' => ['role' => Role::RETURNING_OFFICER->value, 'param' => 'returning_officer'],
            'supervisory-agents' => ['role' => Role::SUPERVISORY_AGENT->value, 'param' => 'supervisory_agent'],
            'mobilizers'         => ['role' => Role::MOBILIZERS->value,        'param' => 'mobilizer'],
        ];
    }

    /**
     * Gate names use a COLON ("members:update"). Spatie registers a gate for every
     * permission name ("members.update") that returns true as soon as the user holds
     * the permission, which would skip our jurisdiction checks. Never reuse that name.
     */
    private function registerManagedUserGates(): void
    {
        foreach ($this->managed() as $module => $cfg) {
            Gate::define("{$module}:viewAny", fn (User $a) => $a->checkPermissionTo("{$module}.view"));
            Gate::define("{$module}:create", fn (User $a) => $a->checkPermissionTo("{$module}.create"));
            Gate::define("{$module}:export", fn (User $a) => $a->checkPermissionTo("{$module}.export"));

            foreach (['view', 'update', 'delete'] as $action) {
                Gate::define("{$module}:{$action}", function (User $actor, User $target) use ($module, $cfg, $action) {
                    if (!$actor->checkPermissionTo("{$module}.{$action}")) {
                        return false;
                    }
                    if (!$target->hasRole($cfg['role'])) {
                        return false;
                    }
                    if ($action === 'delete' && $actor->is($target)) {
                        return false;
                    }
                    if (!Jurisdiction::for($actor)->coversUser($target)) {
                        return false;
                    }

                    // Coordinators may only view subordinate coordinators; peers and
                    // higher-level coordinators are not exposed through guessed URLs.
                    if ($module === 'coordinators' && $action === 'view') {
                        return RoleHierarchy::canManage($actor, $target);
                    }

                    return $action === 'view' || RoleHierarchy::canManage($actor, $target);
                });
            }
        }
    }

    /** Aspirants are campaign-owned, not geographic. */
    private function registerAspirantGates(): void
    {
        // Aspirants are campaign-wide: only super admins and state-wide admins manage them.
        Gate::define('aspirants:viewAny', fn (User $a) => $a->checkPermissionTo('aspirants.view') && Access::isStateWide($a));
        Gate::define('aspirants:manage', fn (User $a) => $a->checkPermissionTo('aspirants.manage') && Access::isStateWide($a));
        Gate::define('aspirants:export', fn (User $a) => $a->checkPermissionTo('aspirants.export') && Access::isStateWide($a));
        // Only real aspirants are exposed, and only to admins with aspirants.view or to the aspirant himself.
        Gate::define('aspirants:view', fn (User $a, User $t) => $t->hasRole(Role::ASPIRANT->value)
            && (($a->checkPermissionTo('aspirants.view') && Access::isStateWide($a)) || $a->is($t)));
    }

    private function registerBindings(): void
    {
        $viewer = fn () => request()->user() ?? abort(401);

        foreach ($this->managed() as $cfg) {
            Route::pattern($cfg['param'], self::UUID);
            Route::bind($cfg['param'], fn (string $v) => User::role($cfg['role'])->visibleTo($viewer())->findOrFail($v));
        }

        // Aspirant URLs only ever resolve to users who hold the aspirant role.
        Route::pattern('aspirant', self::UUID);
        Route::bind('aspirant', fn (string $v) => User::role(Role::ASPIRANT->value)->findOrFail($v));

        foreach (['polling_unit', 'campaign_team', 'result', 'team_member', 'user'] as $param) {
            Route::pattern($param, self::UUID);
        }

        Route::bind('polling_unit', fn (string $v) => Pu::visibleTo($viewer())->findOrFail($v));
        Route::bind('campaign_team', fn (string $v) => CampaignTeam::visibleTo($viewer())->findOrFail($v));
        Route::bind('result', fn (string $v) => Result::visibleTo($viewer())->findOrFail($v));

        // Mobilization: managers resolve records / activities in their area only;
        // a mobilizer resolves only the records he entered himself.
        Route::pattern('mobilization_record', self::UUID);
        Route::pattern('my_record', self::UUID);
        Route::pattern('campaign_activity', self::UUID);
        Route::pattern('admin', self::UUID);
        Route::bind('mobilization_record', fn (string $v) => MobilizationRecord::visibleTo($viewer())->findOrFail($v));
        Route::bind('my_record', fn (string $v) => MobilizationRecord::where('mobilizer_id', $viewer()->id)->findOrFail($v));
        Route::bind('campaign_activity', fn (string $v) => CampaignActivity::visibleTo($viewer())->findOrFail($v));
    }
}
