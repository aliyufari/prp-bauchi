<?php

namespace Database\Seeders;

use App\Enums\CoordinatorType;
use App\Enums\PartyAgentType;
use App\Enums\Role;
use App\Models\Lga;
use App\Models\Pu;
use App\Models\Ward;
use App\Traits\SeedsUsers;
use Illuminate\Database\Seeder;

/**
 * A small field team for testing, all in ONE ward so the accounts see each other:
 *
 *   wardagent@prp.test         Ward party agent        (the ward)
 *   puagent@prp.test           Polling-unit agent      (first PU of that ward)
 *   lgacoordinator@prp.test    LGA coordinator         (the ward's LGA)
 *   wardcoordinator@prp.test   Ward coordinator        (the ward)
 *
 *   php artisan db:seed --class=TestTeamSeeder
 *
 * Password: TEST_USERS_PASSWORD from .env, else "password". Skipped in production unless
 * SEED_TEST_USERS=true is set (for a hosted test server running with APP_ENV=production).
 * Safe to re-run: accounts are updated, never duplicated.
 */
class TestTeamSeeder extends Seeder
{
    use SeedsUsers;

    public function run(): void
    {
        if (app()->isProduction() && ! filter_var(env('SEED_TEST_USERS', false), FILTER_VALIDATE_BOOL)) {
            $this->command?->warn('Skipped in production. Set SEED_TEST_USERS=true to seed the test team.');

            return;
        }

        $this->requireRoles();
        $password = (string) env('TEST_USERS_PASSWORD', 'password');

        // Bauchi LGA (the state capital) if present, else the first LGA that has polling units.
        $lga = Lga::whereRaw('UPPER(name) = ?', ['BAUCHI'])->whereHas('wards.pus')->first()
            ?? Lga::whereHas('wards.pus')->orderBy('name')->first();

        if (! $lga) {
            $this->command?->error('Seed the locations first (BauchiLocationsSeeder).');

            return;
        }

        $ward = Ward::where('lga_id', $lga->id)->whereHas('pus')->orderBy('name')->first();
        $pu = Pu::where('ward_id', $ward->id)->orderBy('code')->first();

        $wardAgent = $this->makeUser('wardagent@prp.test', Role::PARTY_AGENT, ['ward_id' => $ward->id], ['Musa', 'Wardagent'], $password, sync: true);
        $wardAgent->partyAgent()->updateOrCreate(['user_id' => $wardAgent->id], ['type' => PartyAgentType::SUPER->value]);

        $puAgent = $this->makeUser('puagent@prp.test', Role::PARTY_AGENT, ['pu_id' => $pu->id], ['Aisha', 'Puagent'], $password, sync: true);
        $puAgent->partyAgent()->updateOrCreate(['user_id' => $puAgent->id], ['type' => PartyAgentType::NORMAL->value]);

        $lgaCoordinator = $this->makeUser('lgacoordinator@prp.test', Role::COORDINATOR, ['lga_id' => $lga->id], ['Ibrahim', 'Lgacoordinator'], $password, sync: true);
        $lgaCoordinator->coordinator()->updateOrCreate(['user_id' => $lgaCoordinator->id], ['type' => CoordinatorType::LGA_COORDINATOR->value]);

        $wardCoordinator = $this->makeUser('wardcoordinator@prp.test', Role::COORDINATOR, ['ward_id' => $ward->id], ['Hadiza', 'Wardcoordinator'], $password, sync: true);
        $wardCoordinator->coordinator()->updateOrCreate(['user_id' => $wardCoordinator->id], ['type' => CoordinatorType::WARD_COORDINATOR->value]);

        $this->command?->info("Test team seeded in {$lga->name} LGA, {$ward->name} ward, polling unit {$pu->code} {$pu->name}.");
    }
}
