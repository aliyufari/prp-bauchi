<?php

use App\Enums\Role;
use App\Models\Election;
use App\Models\Result;
use App\Models\User;
use App\Console\Commands\DemoResults;
use Database\Seeders\PermissionSeeder;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

test('mock results go to their own election and never touch real results', function () {
    $this->seed(PermissionSeeder::class);
    $map = makeMap();
    \Illuminate\Support\Facades\DB::table('pus')->update(['registered_voters' => 500]);
    $super = User::factory()->create();
    $super->assignRole(Role::SUPER_ADMIN->value);
    $real = Election::create(['name' => 'Real 2027', 'type' => 'state', 'is_active' => true]);
    $kept = Result::create(['election_id' => $real->id, 'pu_id' => $map->pu1a->id, 'office' => 'governor', 'party_votes' => ['PRP' => 10], 'accredited_voters' => 10, 'status' => 'verified', 'uploaded_by' => $super->id]);

    $this->artisan('results:demo', ['--share' => 100, '--force' => true])->assertSuccessful();
    $this->artisan('results:demo', ['--share' => 100, '--force' => true])->assertSuccessful(); // re-run refreshes, no duplicates

    $demo = Election::where('name', DemoResults::ELECTION)->first();
    expect($demo->is_active)->toBeFalse()
        ->and(Result::where('election_id', $demo->id)->count())->toBe(3)
        ->and(Result::find($kept->id))->not->toBeNull();

    $this->artisan('results:demo', ['--clear' => true])->assertSuccessful();
    expect(Election::where('name', DemoResults::ELECTION)->exists())->toBeFalse()
        ->and(Result::find($kept->id))->not->toBeNull();
});
