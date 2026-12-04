<?php

namespace Database\Seeders;

use App\Enums\AspirantOffice;
use App\Enums\ConstituencyType;
use App\Enums\Role;
use App\Models\Constituency;
use App\Models\User;
use App\Models\Zone;
use App\Support\LocationChain;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * PRP candidates for the 2027 elections in Bauchi State, as published by INEC and reported
 * in the press (Leadership, Guardian, Premium Times, Daily Trust, Legit, 2026):
 *
 *   Governor            Sen. Shehu Buba Umar
 *   Deputy governor     Tijjani Aliyu Mohammed
 *   Senate, Bauchi N.   Sen. Sama'ila Dahuwa Kaila
 *   Senate              Barden Gabas  (district not stated in the reports: placed in Bauchi South,
 *                                      the seat Sen. Buba vacates. Confirm and edit if needed.)
 *
 *   php artisan db:seed --class=PrpCandidatesSeeder
 *
 * Accounts are created inactive with a random password: they appear on the dashboards as
 * aspirants but nobody can sign in with them until an admin activates them and sets a password.
 * Safe to re-run.
 */
class PrpCandidatesSeeder extends Seeder
{
    public function run(): void
    {
        $stateId = LocationChain::operatingStateId();
        if (! $stateId) {
            $this->command?->error('Seed the locations and constituencies first.');

            return;
        }

        $governorship = Constituency::where('type', ConstituencyType::GOVERNORSHIP->value)->where('state_id', $stateId)->first();
        $senate = fn (string $zone) => Constituency::where('type', ConstituencyType::SENATORIAL->value)
            ->where('zone_id', Zone::where('state_id', $stateId)->whereRaw('UPPER(name) LIKE ?', ['%'.strtoupper($zone).'%'])->value('id'))
            ->first();

        $candidates = [
            [
                'email' => 'shehu.buba@prp-bauchi.ng', 'first' => 'Shehu', 'middle' => 'Buba', 'last' => 'Umar',
                'office' => AspirantOffice::GOVERNOR, 'constituency' => $governorship, 'title' => 'Senator',
                'vision' => 'One Bauchi where no community is left behind: security first, fair appointments and a living wage.',
            ],
            [
                'email' => 'tijjani.aliyu@prp-bauchi.ng', 'first' => 'Tijjani', 'middle' => 'Aliyu', 'last' => 'Mohammed',
                'office' => AspirantOffice::DEPUTY_GOVERNOR, 'constituency' => $governorship, 'title' => null, 'vision' => null,
            ],
            [
                'email' => 'samaila.dahuwa@prp-bauchi.ng', 'first' => "Sama'ila", 'middle' => 'Dahuwa', 'last' => 'Kaila',
                'office' => AspirantOffice::SENATE, 'constituency' => $senate('NORTH'), 'title' => 'Senator', 'vision' => null,
            ],
            [
                'email' => 'barden.gabas@prp-bauchi.ng', 'first' => 'Barden', 'middle' => null, 'last' => 'Gabas',
                'office' => AspirantOffice::SENATE, 'constituency' => $senate('SOUTH'), 'title' => 'Barden Gabas', 'vision' => null,
            ],
        ];

        DB::transaction(function () use ($candidates, $stateId) {
            foreach ($candidates as $c) {
                if (! $c['constituency']) {
                    $this->command?->warn("Skipped {$c['first']} {$c['last']}: constituency not found (run ConstituencySeeder).");

                    continue;
                }

                $user = User::firstOrNew(['email' => $c['email']]);
                if (! $user->exists) {
                    $user->forceFill(['password' => Hash::make(Str::random(40)), 'is_active' => false]);
                }
                $user->forceFill(['first_name' => $c['first'], 'middle_name' => $c['middle'], 'last_name' => $c['last']])->save();

                $user->syncRoles([Role::ASPIRANT->value]);
                $user->profile()->updateOrCreate(['user_id' => $user->id], ['state_id' => $stateId]);
                $user->aspirant()->updateOrCreate(['user_id' => $user->id], [
                    'constituency_id' => $c['constituency']->id,
                    'office' => $c['office']->value,
                    'title' => $c['title'],
                    'vision' => $c['vision'],
                ]);
            }
        });

        $this->command?->info('PRP candidates seeded. Accounts are inactive until an admin activates them.');
    }
}
