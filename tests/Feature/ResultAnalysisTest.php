<?php

use App\Enums\Role;
use App\Models\Election;
use App\Models\Result;
use App\Models\User;
use App\Support\Area;
use App\Support\ResultTally;
use Database\Seeders\PermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->map = makeMap();
    $this->super = User::factory()->create();
    $this->super->assignRole(Role::SUPER_ADMIN->value);
    $this->election = Election::create(['name' => '2027 Governorship', 'type' => 'state', 'is_active' => true]);
    $this->add = fn ($pu, array $votes, int $accredited, string $status = 'verified', int $rejected = 0) => Result::create([
        'election_id' => $this->election->id, 'pu_id' => $pu->id, 'office' => 'governor', 'party_votes' => $votes,
        'accredited_voters' => $accredited, 'rejected_votes' => $rejected, 'status' => $status, 'uploaded_by' => $this->super->id,
    ]);
});

test('the tally counts, leaders, turnout and votes still outstanding are right', function () {
    ($this->add)($this->map->pu1a, ['PRP' => 300, 'APC' => 200], 510, 'verified', 10);  // register 1000
    ($this->add)($this->map->pu1b, ['PRP' => 50, 'APC' => 100], 150, 'pending');        // register 600
    ($this->add)($this->map->pu2a, ['APC' => 999], 1000, 'disputed');                   // left out

    $r = (new ResultTally($this->election, 'governor', Area::state()))->report();

    expect($r['summary']['counted'])->toBe(2)
        ->and($r['summary']['valid'])->toBe(650)
        ->and($r['summary']['registered_counted'])->toBe(1600)
        ->and($r['summary']['turnout'])->toBe(41.3)               // 660 / 1600
        ->and($r['summary']['outstanding'])->toBe(400)            // pu2a register not counted
        ->and($r['leader']['party'])->toBe('PRP')
        ->and($r['leader']['margin'])->toBe(50)
        ->and($r['leader']['decided'])->toBeFalse()               // 50 < 400 still out
        ->and($r['ours']['leading'])->toBeTrue()
        ->and($r['flag_counts']['disputed'])->toBe(1)
        ->and($r['flag_counts']['over_accreditation'])->toBe(1);  // 1000 > 400 registered

    $verified = (new ResultTally($this->election, 'governor', Area::state(), ResultTally::VERIFIED))->report();
    expect($verified['summary']['counted'])->toBe(1)->and($verified['summary']['valid'])->toBe(500);
});

test('over-voting is flagged', function () {
    ($this->add)($this->map->pu1a, ['PRP' => 300], 200);
    $r = (new ResultTally($this->election, 'governor', Area::state()))->report();
    expect($r['flag_counts'])->toHaveKey('over_voting')->and($r['summary']['flags'])->toBe(1);
});

test('the analysis page drills down from the state to an LGA', function () {
    ($this->add)($this->map->pu1a, ['PRP' => 300, 'APC' => 200], 500);

    $this->actingAs($this->super)->get('/dashboard/election-analysis')
        ->assertInertia(fn (Assert $p) => $p->component('dashboard/election-analysis/Index')
            ->where('report.meta.group', 'lga')->where('report.leader.party', 'PRP')->missing('report.pus'));

    $this->actingAs($this->super)->get('/dashboard/election-analysis?area_level=lga&area_id='.$this->map->lga->id)
        ->assertInertia(fn (Assert $p) => $p->where('report.meta.group', 'ward')->has('report.rows', 2));
});

test('Excel, CSV and the print page download for the selection', function () {
    ($this->add)($this->map->pu1a, ['PRP' => 300, 'APC' => 200], 500);
    $q = '?election_id='.$this->election->id.'&office=governor';

    $xlsx = $this->actingAs($this->super)->get('/dashboard/election-analysis/export/excel'.$q);
    $xlsx->assertOk()->assertHeader('content-length');
    expect($xlsx->headers->get('content-disposition'))->toContain('.xlsx');

    $csv = $this->actingAs($this->super)->get('/dashboard/election-analysis/export'.$q);
    $csv->assertOk();
    $csv->assertHeader('content-length');
    expect(file_get_contents($csv->baseResponse->getFile()->getPathname()))->toContain('PRP votes')->toContain('Pu 1a');

    $this->actingAs($this->super)->get('/dashboard/election-analysis/print'.$q)
        ->assertInertia(fn (Assert $p) => $p->component('dashboard/election-analysis/Print'));
});

test('admins limited to an LGA cannot open the state analysis', function () {
    $this->actingAs(adminUser($this->map, ['lga_id' => $this->map->lga->id]))
        ->get('/dashboard/election-analysis')->assertForbidden();
});

test('an election with results cannot be deleted; an empty one can', function () {
    ($this->add)($this->map->pu1a, ['PRP' => 1], 5);
    $this->actingAs($this->super)->delete('/dashboard/election-analysis/elections/'.$this->election->id)->assertStatus(422);

    $empty = Election::create(['name' => 'Empty', 'type' => 'state']);
    $this->actingAs($this->super)->delete('/dashboard/election-analysis/elections/'.$empty->id)->assertRedirect();
    expect(Election::find($empty->id))->toBeNull();
});

test('the results list shows checks and opens a result for review', function () {
    $res = ($this->add)($this->map->pu1a, ['PRP' => 300], 200, 'pending');

    $this->actingAs($this->super)->get('/dashboard/results?review='.$res->id)
        ->assertInertia(fn (Assert $p) => $p->component('dashboard/results/Index')
            ->where('statistics.flagged', 1)
            ->where('results.data.0.checks', fn ($c) => in_array('over_voting', collect($c)->all(), true))
            ->where('review.id', $res->id)->where('review.parties.0.party', 'PRP'));

    $this->actingAs($this->super)->get('/dashboard/results?status=flagged')
        ->assertInertia(fn (Assert $p) => $p->has('results.data', 1));
});

test('disputing a result keeps the reason', function () {
    $res = ($this->add)($this->map->pu1a, ['PRP' => 30], 40, 'pending');
    $this->actingAs($this->super)->patch("/dashboard/results/{$res->id}/verify", ['status' => 'disputed', 'note' => 'Does not match the sheet'])->assertRedirect();
    expect($res->fresh()->status->value)->toBe('disputed')->and($res->fresh()->remarks)->toContain('Does not match the sheet');
});
