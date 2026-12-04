<?php

namespace App\Console\Commands;

use App\Enums\AspirantOffice;
use App\Enums\ElectionType;
use App\Enums\Role;
use App\Models\Election;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mock governorship results for testing the analysis, on any server, live included.
 *
 *   php artisan results:demo              add (or refresh) the mock results
 *   php artisan results:demo --share=50   only about half the polling units report
 *   php artisan results:demo --clear      remove the demo election and all its results
 *
 * Everything goes into its own election, "DEMO – Governorship (test data)", which is created
 * closed so agents can't send real results to it. Real elections and their results are never
 * read, changed or deleted.
 */
class DemoResults extends Command
{
    public const ELECTION = 'DEMO – Governorship (test data)';

    protected $signature = 'results:demo
        {--clear : Remove the demo election and all its results}
        {--share=76 : Percent of polling units that report (1-100)}
        {--force : Do not ask for confirmation on a live server}';

    protected $description = 'Add or remove mock governorship results in a separate demo election';

    private const SHARE = ['PRP' => 34, 'APC' => 30, 'PDP' => 22, 'NNPP' => 6, 'ADC' => 4, 'SDP' => 2, 'LP' => 1, 'APGA' => 1];

    public function handle(): int
    {
        if ($this->option('clear')) {
            return $this->clear();
        }

        if (app()->isProduction() && ! $this->option('force')
            && ! $this->confirm('This is a live server. Add mock results in the separate "'.self::ELECTION.'" election?', true)) {
            return self::FAILURE;
        }

        $uploader = User::role([Role::SUPER_ADMIN->value, Role::ADMIN->value])->value('id');
        if (! $uploader) {
            $this->error('Create a super admin first.');

            return self::FAILURE;
        }

        $pus = DB::table('pus as p')->join('wards as w', 'w.id', '=', 'p.ward_id')->join('lgas as l', 'l.id', '=', 'w.lga_id')
            ->get(['p.id', 'p.registered_voters', 'w.id as ward_id', 'l.id as lga_id', 'l.zone_id', 'l.name as lga']);
        if ($pus->isEmpty()) {
            $this->error('Load the polling units first.');

            return self::FAILURE;
        }

        $election = Election::firstOrCreate(
            ['name' => self::ELECTION],
            ['type' => ElectionType::STATE->value, 'date' => now()->toDateString(), 'is_active' => false,
                'description' => 'Mock figures for testing. Delete with: php artisan results:demo --clear'],
        );
        $office = AspirantOffice::GOVERNOR->value;
        $share = max(1, min(100, (int) $this->option('share')));

        DB::table('results')->where('election_id', $election->id)->delete();
        mt_srand(2027);
        $states = DB::table('zones')->pluck('state_id', 'id');

        // Each LGA leans its own way so the picture is not uniform.
        $lean = [];
        foreach ($pus->pluck('lga')->unique() as $lga) {
            $lean[$lga] = collect(self::SHARE)->map(fn ($s) => max(0.5, $s * (0.55 + mt_rand(0, 90) / 100)))->all();
        }

        $rows = [];
        $now = now();
        foreach ($pus as $i => $pu) {
            $registered = (int) $pu->registered_voters;
            if (mt_rand(1, 100) > $share || $registered < 20) {
                continue; // not reported yet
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
            if (mt_rand(1, 250) === 1) { // a few over-voted units, so the checks have something to show
                $votes['APC'] += (int) round($accredited * 0.3);
            }

            $at = $now->copy()->subHours(14)->addMinutes((int) ($i / max(1, $pus->count()) * 780) + mt_rand(0, 40));
            $rows[] = [
                'id' => (string) Str::uuid(), 'election_id' => $election->id, 'office' => $office, 'date' => $election->date,
                'pu_id' => $pu->id, 'ward_id' => $pu->ward_id, 'lga_id' => $pu->lga_id, 'zone_id' => $pu->zone_id, 'state_id' => $states[$pu->zone_id] ?? null,
                'registered_voters' => $registered, 'accredited_voters' => $accredited, 'rejected_votes' => $rejected,
                'party_votes' => json_encode(array_filter($votes)), 'total_valid_votes' => array_sum($votes),
                'status' => $status, 'remarks' => 'Demo data', 'uploaded_by' => $uploader,
                'verified_by' => $status === 'pending' ? null : $uploader, 'verified_at' => $status === 'pending' ? null : $at,
                'created_at' => $at, 'updated_at' => $at,
            ];
        }

        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('results')->insert($chunk);
            }
        });

        $this->info(number_format(count($rows)).' mock results added to "'.self::ELECTION.'" (governor).');
        $this->line('Open Result analysis and pick that election. Remove it with: php artisan results:demo --clear');

        return self::SUCCESS;
    }

    private function clear(): int
    {
        $election = Election::where('name', self::ELECTION)->first();
        if (! $election) {
            $this->info('No demo election found. Nothing to remove.');

            return self::SUCCESS;
        }

        $n = DB::transaction(function () use ($election) {
            $n = DB::table('results')->where('election_id', $election->id)->delete();
            $election->delete();

            return $n;
        });
        $this->info('Removed the demo election and '.number_format($n).' mock results. Real elections were not touched.');

        return self::SUCCESS;
    }
}
