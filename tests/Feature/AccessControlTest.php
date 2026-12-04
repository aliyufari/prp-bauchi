<?php

use App\Enums\ConstituencyType;
use App\Enums\Role;
use App\Models\Constituency;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->map = makeMap();
});

/* ---------------------------------------------------------------- */
/* One user, one dashboard                                          */
/* ---------------------------------------------------------------- */

test('admins get the admin dashboard', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::SUPER_ADMIN->value);

    $this->actingAs($admin)->get('/dashboard')
        ->assertInertia(fn (Assert $p) => $p->component('dashboard/Index')->where('view', 'admin')
            ->where('data.situation.kpis.registered', 2000));
});

test('a coordinator gets only his own area, with its registered voters', function () {
    $c = coordinator('ward_coordinator', ['ward_id' => $this->map->w1->id]);

    $this->actingAs($c)->get('/dashboard')
        ->assertInertia(fn (Assert $p) => $p->where('view', 'ward')
            ->where('data.situation.area.id', $this->map->w1->id)
            ->where('data.situation.kpis.registered', 1600)
            ->where('data.situation.kpis.pollingUnits', 2));
});

test('a coordinator with no location gets no dashboard at all', function () {
    $c = person(Role::COORDINATOR);
    $c->coordinator()->create(['type' => 'lga_coordinator']);

    $this->actingAs($c)->get('/dashboard')->assertForbidden();
});

test('a dashboard permission without a field role or location opens nothing', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('dashboard.view');

    $this->actingAs($user)->get('/dashboard')->assertForbidden();
});

test('an aspirant gets his own read-only aspirant dashboard', function () {
    $a = aspirantUser($this->map);

    $this->actingAs($a)->get('/dashboard')
        ->assertInertia(fn (Assert $p) => $p->where('view', 'aspirant')
            ->where('data.situation.area.level', 'state')
            ->where('data.situation.mobilizerBoard', [])
            ->has('data.profile')->has('data.team'));
});

test('a senatorial aspirant only sees figures for his district', function () {
    $c = Constituency::create(['name' => 'Zone A Senatorial District', 'type' => ConstituencyType::SENATORIAL->value, 'state_id' => $this->map->state->id, 'zone_id' => $this->map->zone->id]);
    $a = person(Role::ASPIRANT, ['state_id' => $this->map->state->id]);
    $a->aspirant()->create(['constituency_id' => $c->id, 'office' => 'senate']);

    $this->actingAs($a)->get('/dashboard')
        ->assertInertia(fn (Assert $p) => $p->where('data.situation.area.level', 'zone')
            ->where('data.situation.area.id', $this->map->zone->id));
});

test('portal users are sent back to the portal from any management page', function () {
    $agent = person(Role::PARTY_AGENT, ['pu_id' => $this->map->pu1a->id]);

    $this->actingAs($agent)->get('/dashboard')->assertRedirect(route('portal.home'));
    $this->actingAs($agent)->get('/dashboard/members')->assertRedirect('/portal');
    $this->actingAs($agent)->get('/dashboard/mobilization')->assertRedirect('/portal');
    $this->actingAs($agent)->post('/dashboard/members', [])->assertForbidden();
});

test('management users cannot open the field portal', function () {
    $c = coordinator('lga_coordinator', ['lga_id' => $this->map->lga->id]);

    $this->actingAs($c)->get('/portal')->assertRedirect('/dashboard');
    $this->actingAs($c)->get('/portal/mobilization')->assertRedirect('/dashboard');
    $this->actingAs($c)->post('/portal/mobilization', [])->assertForbidden();
});

test('the shared props tell the browser which dashboard the user has', function () {
    $m = person(Role::MOBILIZERS, ['ward_id' => $this->map->w1->id]);

    $this->actingAs($m)->get('/portal')
        ->assertInertia(fn (Assert $p) => $p->where('auth.dashboard', 'portal')->where('auth.layout', 'portal'));
});

test('a coordinator only gets the tools of his own job', function () {
    $this->seed(PermissionSeeder::class); // re-run: the matrix revokes what is not listed
    $c = coordinator('lga_coordinator', ['lga_id' => $this->map->lga->id]);

    foreach (['/dashboard/mobilizers', '/dashboard/members', '/dashboard/coordinators', '/dashboard/mobilization', '/dashboard/activities'] as $url) {
        $this->actingAs($c)->get($url)->assertOk();
    }
    foreach (['/dashboard/party-agents', '/dashboard/stakeholders', '/dashboard/returning-officers', '/dashboard/supervisory-agents', '/dashboard/results', '/dashboard/pu-reports', '/dashboard/polling-units', '/dashboard/campaign-teams'] as $url) {
        $this->actingAs($c)->get($url)->assertForbidden();
    }

    $labels = fn () => collect($this->actingAs($c)->get('/dashboard')->viewData('page')['props']['auth']['navigation'])
        ->flatMap(fn ($g) => collect($g['items'])->pluck('label'))->all();
    expect($labels())->toBe(['Dashboard', 'Coordinators', 'Members', 'Mobilizers', 'Campaign Activities', 'Mobilization Desk', 'Pledge Targets']);
});

/* ---------------------------------------------------------------- */
/* Aspirant profile pages                                           */
/* ---------------------------------------------------------------- */

test('aspirant profiles are only visible to aspirant managers and the aspirant himself', function () {
    $a = aspirantUser($this->map);
    $other = aspirantUser($this->map, 'Other Constituency');
    $admin = adminUser($this->map);
    $coordinator = coordinator('state_coordinator', ['state_id' => $this->map->state->id]);

    $this->actingAs($a)->get("/dashboard/aspirants/{$a->id}")->assertOk();
    $this->actingAs($a)->get("/dashboard/aspirants/{$other->id}")->assertForbidden();
    $this->actingAs($coordinator)->get("/dashboard/aspirants/{$a->id}")->assertForbidden();
    $this->actingAs($admin)->get("/dashboard/aspirants/{$a->id}")->assertOk();
});

test('the aspirant URL never resolves to a user who is not an aspirant', function () {
    $admin = adminUser($this->map);
    $member = person(Role::MEMBER, ['ward_id' => $this->map->w1->id]);

    $this->actingAs($admin)->get("/dashboard/aspirants/{$member->id}")->assertNotFound();
});

/* ---------------------------------------------------------------- */
/* Suspension                                                       */
/* ---------------------------------------------------------------- */

test('a user suspended while signed in is signed out on his next request', function () {
    $c = coordinator('ward_coordinator', ['ward_id' => $this->map->w1->id]);
    $this->actingAs($c)->get('/dashboard')->assertOk();

    $c->forceFill(['is_active' => false])->save();

    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->assertGuest();
});

test('suspending a user deletes his stored sessions and remember-me token', function () {
    config(['session.driver' => 'database']);
    $user = person(Role::MEMBER, ['ward_id' => $this->map->w1->id]);
    $oldToken = $user->getRememberToken();
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    $user->forceFill(['is_active' => false])->save();

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and($user->fresh()->getRememberToken())->not->toBe($oldToken);
});

test('the suspend action signs the account out', function () {
    $c = coordinator('lga_coordinator', ['lga_id' => $this->map->lga->id]);
    $m = person(Role::MOBILIZERS, ['ward_id' => $this->map->w1->id]);

    $this->actingAs($c)->patch("/dashboard/mobilizers/{$m->id}/status", ['is_active' => false])->assertRedirect();

    expect($m->fresh()->is_active)->toBeFalse();
    $this->actingAs($m->fresh())->get('/portal')->assertRedirect(route('login'));
});

/* ---------------------------------------------------------------- */
/* Page size                                                        */
/* ---------------------------------------------------------------- */

test('page size is capped', function () {
    $admin = adminUser($this->map);

    $this->actingAs($admin)->get('/dashboard/members?per_page=1000000')
        ->assertInertia(fn (Assert $p) => $p->where('members.meta.per_page', 100));
    $this->actingAs($admin)->get('/dashboard/members?per_page=-5')
        ->assertInertia(fn (Assert $p) => $p->where('members.meta.per_page', 1));
});

/* ---------------------------------------------------------------- */
/* Profile pictures                                                 */
/* ---------------------------------------------------------------- */

test('profile pictures are served without the public storage link', function () {
    \Illuminate\Support\Facades\Storage::fake('public');
    \Illuminate\Support\Facades\Storage::disk('public')->put('avatars/me.png', 'png-bytes');
    $c = coordinator('ward_coordinator', ['ward_id' => $this->map->w1->id]);
    $c->forceFill(['avatar' => 'avatars/me.png'])->save();

    expect($c->fresh()->avatar_url)->toBe('/avatars/me.png');
    $this->actingAs($c)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('auth.user.avatar_url', '/avatars/me.png'));
    $this->actingAs($c)->get('/avatars/me.png')->assertOk();
    $this->actingAs($c)->get('/avatars/missing.png')->assertNotFound();
});
