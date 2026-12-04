<?php

namespace Database\Seeders;

use App\Enums\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    private const PEOPLE = [
        'members', 'party-agents', 'coordinators', 'stakeholders', 'returning-officers', 'supervisory-agents',
        'mobilizers',
    ];

    private const SINGLES = [
        'dashboard.view', 'portal.access', 'reports.view', 'pu-tasks.manage', 'pu-tasks.view',
        'campaign.view', 'finance.view',
        'polling-units.view', 'polling-units.manage',
        'results.view', 'results.upload', 'results.verify', 'results.analyse',
        'aspirants.view', 'aspirants.manage', 'aspirants.export',
        'campaign-teams.view', 'campaign-teams.manage',
        // Mobilization: record supporters (mobilizers), review them (coordinators), see the totals.
        'mobilization.record', 'mobilization.view', 'mobilization.verify', 'mobilization.export',
        'activities.view', 'activities.manage',
        'users.manage', 'roles.manage', 'settings.manage', 'audit-logs.view', 'backups.manage',
    ];

    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $permission = $registrar->getPermissionClass();
        $roleModel = $registrar->getRoleClass();

        collect(self::PEOPLE)
            ->flatMap(fn ($module) => $this->crud($module))
            ->merge(self::SINGLES)
            ->unique()
            ->each(fn ($name) => $permission::findOrCreate($name, 'web'));

        foreach (Role::cases() as $role) {
            $roleModel::findOrCreate($role->value, 'web');
        }

        $grant = fn (Role $role, array $perms) => $roleModel::findOrCreate($role->value, 'web')->syncPermissions($perms);

        $grant(Role::SUPER_ADMIN, $permission::pluck('name')->all());
        // Admins help with the work but do not manage other admins or system settings.
        $grant(Role::ADMIN, $permission::whereNotIn('name', ['users.manage', 'roles.manage', 'settings.manage', 'backups.manage'])->pluck('name')->all());

        // Coordinators manage only coordinators below their own level.
        // Their geographic reach is enforced separately by Jurisdiction and the managed-user gates.
        $grant(Role::COORDINATOR, array_merge(
            ['dashboard.view'],
            $this->crud('coordinators'),
        ));

        $grant(Role::SUPERVISORY_AGENT, ['dashboard.view']);
        $grant(Role::RETURNING_OFFICER, ['dashboard.view']);
        $grant(Role::PARTY_AGENT, ['portal.access', 'results.view']);
        $grant(Role::MEMBER, ['portal.access']);
        $grant(Role::STAKEHOLDER, ['portal.access']);
        // Aspirants follow progress on the read-only dashboard (their own people, state-wide results).
        $grant(Role::ASPIRANT, ['portal.access', 'dashboard.view', 'campaign-teams.view']);
        $grant(Role::CAMPAIGN_TEAM_MEMBER, ['portal.access', 'campaign-teams.view']);
        // Mobilizers bring supporters in from their ward / polling unit, from the portal.
        $grant(Role::MOBILIZERS, ['portal.access', 'mobilization.record', 'activities.view']);

        // Field roles manage the people below them inside their own location (additive, runs last).
        $this->call(ManagerPermissionsSeeder::class);
    }

    /** @return array<int, string> */
    private function crud(string $module, array $actions = ['view', 'create', 'update', 'delete', 'export']): array
    {
        return array_map(fn ($a) => "{$module}.{$a}", $actions);
    }
}