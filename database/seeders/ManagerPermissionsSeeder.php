<?php

namespace Database\Seeders;

use App\Enums\Role as RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Lets field roles manage the people below them inside their own location.
 *
 * Permissions only open the door. Everything else is already enforced by the app:
 *  - Jurisdiction::coversUser / visibleTo -> a manager only sees and touches people in their
 *    own state / zone / LGA / ward / polling unit;
 *  - RoleHierarchy::canManage / canAssign -> nobody manages anyone at or above their own rank;
 *  - the location pickers only offer levels strictly below the manager's own.
 *
 * Run through PermissionSeeder, which first resets each role to its base set, so the matrix
 * below is the complete list: anything removed here is revoked on the next seed.
 * Idempotent: grants field permissions additively; removes the legacy management-dashboard
 * permission from party agents so they consistently use the dedicated portal dashboard.
 *   php artisan db:seed --class=ManagerPermissionsSeeder
 */
class ManagerPermissionsSeeder extends Seeder
{
    private const FULL = ['view', 'create', 'update', 'delete', 'export'];
    private const EDIT = ['view', 'create', 'update', 'export'];
    private const READ = ['view', 'export'];

    /** role => module => actions */
    private function matrix(): array
    {
        return [
            // Coordinators run the campaign on the ground in their area: their own team
            // (lower-level coordinators, mobilizers, members) and mobilization. Election-day
            // work (agents, polling-unit evidence, results) belongs to supervisory agents and
            // returning officers; coordinators follow it read-only on their dashboard.
            RoleName::COORDINATOR->value => [
                'dashboard' => ['view', 'export'],
                'coordinators' => self::FULL, // lower-level coordinators only (hierarchy rule)
                'mobilizers' => self::FULL,
                'members' => self::FULL,
                'mobilization' => ['view', 'verify', 'export'],
                'activities' => ['view', 'manage'],
            ],
            // Supervisory agents run election day: agents, polling units, evidence and results.
            RoleName::SUPERVISORY_AGENT->value => [
                'dashboard' => ['view', 'export'],
                'party-agents' => self::FULL,
                'polling-units' => ['view'],
                'pu-tasks' => ['view'],
                'results' => ['view', 'upload', 'verify'],
            ],
            // Returning officers collate results for their LGA and manage the agents in it.
            RoleName::RETURNING_OFFICER->value => [
                'dashboard' => ['view', 'export'],
                'party-agents' => self::EDIT,
                'polling-units' => ['view'],
                'pu-tasks' => ['view'],
                'results' => ['view', 'upload', 'verify'],
            ],
            // Party agents register members and report results from their ward / polling unit.
            RoleName::PARTY_AGENT->value => [
                'members' => self::EDIT,
                'polling-units' => ['view'],
                'pu-tasks' => ['manage'],
                'results' => ['view', 'upload'],
            ],
        ];
    }

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->matrix() as $roleName => $modules) {
            $role = Role::where('name', $roleName)->first();
            if (!$role) {
                $this->command?->warn("Role '{$roleName}' not found, skipped.");
                continue;
            }

            $names = [];
            foreach ($modules as $module => $actions) {
                foreach ($actions as $action) {
                    $names[] = "{$module}.{$action}";
                }
            }

            foreach ($names as $name) {
                Permission::findOrCreate($name, $role->guard_name);
            }

            $role->givePermissionTo($names);

            // Party agents use the dedicated, mobile-first portal dashboard.
            // Remove the legacy dashboard.view grant so Access::layoutFor() selects the portal layout.
            if ($roleName === RoleName::PARTY_AGENT->value) {
                $role->revokePermissionTo('dashboard.view');
            }

            $this->command?->info("{$roleName}: " . count($names) . ' permissions ensured.');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
