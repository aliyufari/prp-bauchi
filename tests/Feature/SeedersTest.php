<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\Jurisdiction;
use Database\Seeders\ConstituencySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PrpCandidatesSeeder;
use Database\Seeders\TestTeamSeeder;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->map = makeMap();
});

test('the test team is two agents and two coordinators in one ward', function () {
    $this->seed(TestTeamSeeder::class);
    $this->seed(TestTeamSeeder::class); // re-run is safe

    expect(User::role(Role::PARTY_AGENT->value)->count())->toBe(2)
        ->and(User::role(Role::COORDINATOR->value)->count())->toBe(2);

    $ward = Jurisdiction::for(User::where('email', 'wardagent@prp.test')->first());
    $pu = Jurisdiction::for(User::where('email', 'puagent@prp.test')->first());
    expect($ward->level)->toBe('ward')->and($pu->level)->toBe('pu')
        ->and($ward->id)->toBe($this->map->w1->id)
        ->and($pu->id)->toBe($this->map->pu1a->id);

    $this->post('/login', ['email' => 'puagent@prp.test', 'password' => 'password']);
    $this->assertAuthenticated();
});

test('PRP candidates are seeded as inactive aspirants', function () {
    $this->seed(ConstituencySeeder::class);
    $this->seed(PrpCandidatesSeeder::class);
    $this->seed(PrpCandidatesSeeder::class);

    $gov = User::where('email', 'shehu.buba@prp-bauchi.ng')->first();
    expect($gov->aspirant->office->value)->toBe('governor')
        ->and($gov->is_active)->toBeFalse()
        ->and(User::role(Role::ASPIRANT->value)->count())->toBeGreaterThanOrEqual(2);
});
