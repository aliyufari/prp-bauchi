<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
 // ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/*
| Shared fixtures for the access and mobilization tests.
|
|   Bauchi > Zone A > LGA 1 > Ward 1 (PU 1a: 1000 voters, PU 1b: 600)
|                           > Ward 2 (PU 2a: 400)
*/
function makeMap(): object
{
    $state = \App\Models\State::create(['name' => 'Bauchi']);
    $zone = \App\Models\Zone::create(['name' => 'Zone A', 'state_id' => $state->id]);
    $lga = \App\Models\Lga::create(['name' => 'Lga One', 'zone_id' => $zone->id]);
    $w1 = \App\Models\Ward::create(['name' => 'Ward One', 'lga_id' => $lga->id]);
    $w2 = \App\Models\Ward::create(['name' => 'Ward Two', 'lga_id' => $lga->id]);

    return (object) [
        'state' => $state, 'zone' => $zone, 'lga' => $lga, 'w1' => $w1, 'w2' => $w2,
        'pu1a' => \App\Models\Pu::create(['ward_id' => $w1->id, 'code' => '01', 'name' => 'Pu 1a', 'registered_voters' => 1000]),
        'pu1b' => \App\Models\Pu::create(['ward_id' => $w1->id, 'code' => '02', 'name' => 'Pu 1b', 'registered_voters' => 600]),
        'pu2a' => \App\Models\Pu::create(['ward_id' => $w2->id, 'code' => '03', 'name' => 'Pu 2a', 'registered_voters' => 400]),
    ];
}

function person(\App\Enums\Role $role, array $location = [], array $attrs = []): \App\Models\User
{
    $user = \App\Models\User::factory()->create($attrs);
    $user->assignRole($role->value);
    $user->profile()->create($location);

    return $user->fresh();
}

function coordinator(string $type, array $location): \App\Models\User
{
    $user = person(\App\Enums\Role::COORDINATOR, $location);
    $user->coordinator()->create(['type' => $type]);

    return $user->fresh();
}

/** An admin (support admin) working the given area; the whole state by default. */
function adminUser(object $map, array $area = []): \App\Models\User
{
    return person(\App\Enums\Role::ADMIN, $area ?: ['state_id' => $map->state->id]);
}

function aspirantUser(object $map, string $name = 'Bauchi Governorship'): \App\Models\User
{
    $c = \App\Models\Constituency::create(['name' => $name, 'type' => \App\Enums\ConstituencyType::GOVERNORSHIP->value, 'state_id' => $map->state->id]);
    $user = person(\App\Enums\Role::ASPIRANT, ['state_id' => $map->state->id]);
    $user->aspirant()->create(['constituency_id' => $c->id, 'office' => 'governor']);

    return $user->fresh();
}
