<?php

namespace Database\Seeders;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\PledgeStatus;
use App\Enums\Role;
use App\Models\CampaignActivity;
use App\Models\Constituency;
use App\Models\Lga;
use App\Models\MobilizationRecord;
use App\Models\Pu;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo data for the mobilization dashboards (never runs in production).
 *
 *   php artisan db:seed --class=MobilizationDemoSeeder
 *
 * Creates, in one LGA: an LGA coordinator, a mobilizer per ward with a quota, a dozen activities
 * and a few hundred supporter records spread over the last ten weeks. Every account's password
 * is "password". Needs the locations (BauchiLocationsSeeder) and permissions seeded first.
 */
class MobilizationDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Skipped: demo data is never seeded in production.');

            return;
        }

        $lga = Lga::query()->whereHas('wards')->orderBy('name')->first();
        if (! $lga) {
            $this->command?->error('Seed the locations first (BauchiLocationsSeeder).');

            return;
        }

        mt_srand(42);
        $coordinator = $this->user('coordinator@demo.test', 'Hauwa', 'Coordinator', Role::COORDINATOR, ['lga_id' => $lga->id]);
        $coordinator->coordinator()->updateOrCreate([], ['type' => 'lga_coordinator']);

        $wards = $lga->wards()->orderBy('name')->get();
        $activities = collect();

        foreach ($wards as $i => $ward) {
            // Leave one ward without a mobilizer so the dashboard has something to flag.
            if ($i === $wards->count() - 1) {
                continue;
            }

            $m = $this->user("mobilizer{$i}@demo.test", 'Mobilizer', $ward->name, Role::MOBILIZERS, ['ward_id' => $ward->id]);
            $m->mobilizer()->updateOrCreate([], ['target' => mt_rand(80, 200), 'supervisor_id' => $coordinator->id]);

            if ($i % 2 === 0) {
                $activities->push(CampaignActivity::create([
                    'title' => "{$ward->name} town hall",
                    'type' => [ActivityType::TOWN_HALL, ActivityType::RALLY, ActivityType::DOOR_TO_DOOR][$i % 3],
                    'status' => ActivityStatus::DONE,
                    'starts_at' => now()->subDays(mt_rand(3, 60)),
                    'ward_id' => $ward->id,
                    'expected_attendance' => 300,
                    'actual_attendance' => mt_rand(120, 450),
                    'organizer_id' => $coordinator->id,
                    'created_by' => $coordinator->id,
                ]));
            }

            $pus = Pu::where('ward_id', $ward->id)->pluck('id');
            $quiet = $i === 1; // one mobilizer has gone quiet

            foreach (range(1, mt_rand(15, 60)) as $n) {
                $group = mt_rand(1, 8) === 1;
                $record = MobilizationRecord::create([
                    'mobilizer_id' => $m->id,
                    'activity_id' => $activities->isNotEmpty() && mt_rand(1, 3) === 1 ? $activities->random()->id : null,
                    'pu_id' => $pus->random(),
                    'kind' => $group ? 'group' : 'individual',
                    'full_name' => $group ? "Group {$n}" : fake()->name(),
                    'phone' => $group ? null : '080'.str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT),
                    'gender' => ['male', 'female', null][mt_rand(0, 2)],
                    'age_group' => ['18-24', '25-34', '35-49', '50+'][mt_rand(0, 3)],
                    'has_pvc' => [true, true, false, null][mt_rand(0, 3)],
                    'headcount' => $group ? mt_rand(3, 25) : 1,
                    'status' => [PledgeStatus::PLEDGED, PledgeStatus::VERIFIED, PledgeStatus::VERIFIED, PledgeStatus::REJECTED][mt_rand(0, 3)],
                ]);
                $when = now()->subDays($quiet ? mt_rand(12, 70) : mt_rand(0, 70));
                $record->forceFill(['created_at' => $when, 'updated_at' => $when])->saveQuietly();
            }
        }

        CampaignActivity::create([
            'title' => "{$lga->name} LGA rally", 'type' => ActivityType::RALLY, 'status' => ActivityStatus::PLANNED,
            'starts_at' => now()->addDays(4)->setTime(10, 0), 'lga_id' => $lga->id, 'venue' => 'Central market square',
            'expected_attendance' => 2000, 'organizer_id' => $coordinator->id, 'created_by' => $coordinator->id,
        ]);

        // A governorship aspirant for the aspirant dashboard.
        $c = Constituency::where('type', 'governorship')->first();
        if ($c) {
            $a = $this->user('aspirant@demo.test', 'Demo', 'Aspirant', Role::ASPIRANT, ['state_id' => $c->state_id]);
            $a->aspirant()->updateOrCreate([], ['constituency_id' => $c->id, 'office' => 'governor', 'vision' => 'A safer, fairer and more prosperous Bauchi for every family.']);
        }

        $this->command?->info("Demo data seeded in {$lga->name} LGA. Accounts: coordinator@demo.test, mobilizer0@demo.test, aspirant@demo.test (password: password).");
    }

    private function user(string $email, string $first, string $last, Role $role, array $location): User
    {
        $user = User::firstOrCreate(['email' => $email], [
            'first_name' => $first, 'last_name' => $last, 'password' => Hash::make('password'), 'is_active' => true,
        ]);
        $user->syncRoles([$role->value]);
        $user->profile()->updateOrCreate(['user_id' => $user->id], $location);

        return $user;
    }
}
