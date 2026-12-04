<?php

namespace Database\Seeders;

use App\Enums\AspirantOffice;
use App\Enums\ElectionType;
use App\Enums\Role;
use App\Models\Election;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demo governorship results for testing the analysis (NOT real figures).
 *
 *   php artisan db:seed --class=ResultSeeder
 *
 * Fills about three quarters of the polling units of the active governorship election with
 * believable figures: turnout 20-50%, a few rejected ballots, a mix of verified / pending /
 * disputed, and a handful of over-voted units so the checks have something to show.
 * Skipped in production. Re-running replaces the demo results for that election.
 */
class ResultSeeder extends Seeder
{
    private const SHARE = ['PRP' => 34, 'APC' => 30, 'PDP' => 22, 'NNPP' => 6, 'ADC' => 4, 'SDP' => 2, 'LP' => 1, 'APGA' => 1];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Skipped in production: these are demo figures.');

            return;
        }

        $election = Election::where('type', ElectionType::STATE->value)->orderByDesc('is_active')->first()
            ?? Election::create(['name' => '2027 Governorship and State House of Assembly Election', 'type' => ElectionType::STATE->value, 'date' => '2027-03-06', 'is_active' => true]);
        $uploader = User::role([Role::SUPER_ADMIN->value, Role::ADMIN->value])->value('id');
        if (! $uploader) {
            $this->command?->error('Create a super admin first.');

            return;
        }

        $office = AspirantOffice::GOVERNOR->value;
        DB::table('results')->where('election_id', $election->id)->where('office', $office)->delete();
        mt_srand(2027);

        $pus = DB::table('pus as p')->join('wards as w', 'w.id', '=', 'p.ward_id')->join('lgas as l', 'l.id', '=', 'w.lga_id')
            ->get(['p.id', 'p.registered_voters', 'w.id as ward_id', 'l.id as lga_id', 'l.zone_id', 'l.name as lga']);
        $states = DB::table('zones')->pluck('state_id', 'id');

        // Each LGA leans its own way so the map is not uniform.
        $lean = [];
        foreach ($pus->pluck('lga')->unique() as $lga) {
            $lean[$lga] = collect(self::SHARE)->map(fn ($s) => max(0.5, $s * (0.55 + mt_rand(0, 90) / 100)))->all();
        }

        $rows = [];
        $now = now();
        foreach ($pus as $i => $pu) {
            if (mt_rand(1, 100) > 76) {
                continue; // not reported yet
            }
            $registered = (int) $pu->registered_voters;
            if ($registered < 20) {
                continue;
            }
            $accredited = (int) round($registered * mt_rand(20, 50) / 100);
            $rejected = (int) round($accredited * mt_rand(5, 40) / 1000);
            $valid = max(0, $accredited - $rejected - mt_rand(0, 3));

            $weights = collect($lean[$pu->lga])->map(fn ($w) => $w * (0.7 + mt_rand(0, 60) / 100));
            $sum = $weights->sum();
            $votes = $weights->map(fn ($w) => (int) floor($valid * $w / $sum))->all();
            $votes['PRP'] += $valid - array_sum($votes);

            $roll = mt_rand(1, 100);
            $status = $roll <= 58 ? 'verified' : ($roll <= 95 ? 'pending' : 'disputed');
            if (mt_rand(1, 250) === 1) { // a few over-voted units
                $votes['APC'] += (int) round($accredited * 0.3);
            }

            $at = $now->copy()->subHours(14)->addMinutes((int) ($i / max(1, $pus->count()) * 780) + mt_rand(0, 40));
            $rows[] = [
                'id' => (string) Str::uuid(), 'election_id' => $election->id, 'office' => $office, 'date' => $election->date,
                'pu_id' => $pu->id, 'ward_id' => $pu->ward_id, 'lga_id' => $pu->lga_id, 'zone_id' => $pu->zone_id, 'state_id' => $states[$pu->zone_id] ?? null,
                'registered_voters' => $registered, 'accredited_voters' => $accredited, 'rejected_votes' => $rejected,
                'party_votes' => json_encode(array_filter($votes)), 'total_valid_votes' => array_sum($votes),
                'status' => $status, 'uploaded_by' => $uploader,
                'verified_by' => $status === 'pending' ? null : $uploader, 'verified_at' => $status === 'pending' ? null : $at,
                'created_at' => $at, 'updated_at' => $at,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('results')->insert($chunk);
        }

        $this->command?->info(count($rows).' demo results added to "'.$election->name.'" (governor).');
    }
}
