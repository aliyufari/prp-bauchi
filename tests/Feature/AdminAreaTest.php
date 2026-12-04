<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->map = makeMap();
    $this->super = User::factory()->create();
    $this->super->assignRole(Role::SUPER_ADMIN->value);
});

test('a super admin creates an admin for one LGA from user management', function () {
    $this->actingAs($this->super)->get('/dashboard/users')->assertOk();

    $this->actingAs($this->super)->post('/dashboard/users', [
        'first_name' => 'Zainab', 'last_name' => 'Musa', 'email' => 'zainab@example.com', 'password' => 'secret123',
        'lga_id' => $this->map->lga->id,
    ])->assertSessionHasNoErrors();

    $admin = User::where('email', 'zainab@example.com')->first();
    expect($admin->hasRole(Role::ADMIN->value))->toBeTrue()
        ->and($admin->profile->lga_id)->toBe($this->map->lga->id);

    $this->actingAs($admin)->get('/dashboard')
        ->assertInertia(fn (Assert $p) => $p->where('view', 'admin')
            ->where('data.situation.area.level', 'lga')
            ->where('data.filterLevels', ['ward']));
});

test('an admin must be given an area', function () {
    $this->actingAs($this->super)->post('/dashboard/users', [
        'first_name' => 'No', 'last_name' => 'Area', 'email' => 'no@example.com', 'password' => 'secret123',
    ])->assertSessionHasErrors('state_id');
});

test('an admin without an area gets nothing', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    $this->actingAs($admin)->get('/dashboard')->assertForbidden();
});

test('a ward admin only sees people in his ward', function () {
    $admin = adminUser($this->map, ['ward_id' => $this->map->w1->id]);
    $inside = person(Role::MEMBER, ['ward_id' => $this->map->w1->id]);
    $outside = person(Role::MEMBER, ['ward_id' => $this->map->w2->id]);

    $this->actingAs($admin)->get('/dashboard/members')
        ->assertInertia(fn (Assert $p) => $p->where('members.meta.total', 1)->where('members.data.0.id', $inside->id));
    $this->actingAs($admin)->get('/dashboard?ward='.$this->map->w2->id)->assertNotFound();
});

test('admins do not manage admins, and campaign-wide pages need the whole state', function () {
    $lgaAdmin = adminUser($this->map, ['lga_id' => $this->map->lga->id]);
    $stateAdmin = adminUser($this->map);

    $this->actingAs($stateAdmin)->get('/dashboard/users')->assertForbidden();
    $this->actingAs($stateAdmin)->get('/dashboard/aspirants')->assertOk();
    $this->actingAs($lgaAdmin)->get('/dashboard/aspirants')->assertForbidden();
    $this->actingAs($lgaAdmin)->get('/dashboard/election-analysis')->assertForbidden();
});

test('suspending an admin from user management signs him out', function () {
    $admin = adminUser($this->map);

    $this->actingAs($this->super)->patch("/dashboard/users/{$admin->id}/status", ['is_active' => false])->assertRedirect();
    $this->actingAs($admin->fresh())->get('/dashboard')->assertRedirect(route('login'));
});

test('super admins cannot be edited or deleted from user management', function () {
    $other = User::factory()->create();
    $other->assignRole(Role::SUPER_ADMIN->value);

    $this->actingAs($this->super)->delete("/dashboard/users/{$other->id}")->assertNotFound();
});

test('admins edit their profile on the settings page; there is no separate profile page', function () {
    $this->actingAs(adminUser($this->map))->get('/settings/profile')
        ->assertInertia(fn (Assert $p) => $p->component('settings/Profile'));
    $this->actingAs($this->super)->get('/dashboard/my-profile')->assertNotFound();
});

test('super admins never appear in the user management table', function () {
    $other = User::factory()->create(['first_name' => 'Hidden']);
    $other->assignRole(Role::SUPER_ADMIN->value);
    $admin = adminUser($this->map);

    $this->actingAs($this->super)->get('/dashboard/users')
        ->assertInertia(fn (Assert $p) => $p
            ->has('users.data', 1)
            ->where('users.data.0.id', $admin->id)
            ->where('statistics.admins', 1)
            ->missing('statistics.superAdmins'));
});

test('only super admins can see login activity', function () {
    $this->actingAs($this->super)->get('/dashboard/login-activity')->assertOk();
    $this->actingAs(adminUser($this->map))->get('/dashboard/login-activity')->assertNotFound();
});

