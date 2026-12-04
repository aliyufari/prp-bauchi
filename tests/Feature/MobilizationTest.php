<?php

use App\Enums\Role;
use App\Models\CampaignActivity;
use App\Models\MobilizationRecord;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->map = makeMap();
    $this->coord = coordinator('ward_coordinator', ['ward_id' => $this->map->w1->id]);
});

function mobilizerIn(string $wardId, int $target = 50): User
{
    $m = person(Role::MOBILIZERS, ['ward_id' => $wardId]);
    $m->mobilizer()->create(['target' => $target]);

    return $m->fresh();
}

function pledge(object $t, User $m, array $over = []): \Illuminate\Testing\TestResponse
{
    return $t->actingAs($m)->post('/portal/mobilization', $over + [
        'kind' => 'individual', 'full_name' => 'Musa Ali', 'phone' => '08031234567',
        'pu_id' => $t->map->pu1a->id, 'has_pvc' => true,
    ]);
}

/* ---------------------------------------------------------------- */
/* Coordinators manage mobilizers                                   */
/* ---------------------------------------------------------------- */

test('a coordinator registers a mobilizer in his own ward with a quota', function () {
    $this->actingAs($this->coord)->post('/dashboard/mobilizers', [
        'first_name' => 'Ade', 'last_name' => 'Bello', 'email' => 'ade@example.com', 'password' => 'secret123',
        'ward_id' => $this->map->w1->id, 'target' => 120,
    ])->assertSessionHasNoErrors();

    $m = User::where('email', 'ade@example.com')->first();
    expect($m->hasRole(Role::MOBILIZERS->value))->toBeTrue()
        ->and($m->mobilizer->target)->toBe(120)
        ->and($m->mobilizer->supervisor_id)->toBe($this->coord->id)
        ->and($m->profile->lga_id)->toBe($this->map->lga->id);
});

test('a coordinator cannot place a mobilizer outside his area', function () {
    // A ward coordinator is pinned to his ward: a hand-edited ward id is overwritten, never trusted.
    $this->actingAs($this->coord)->post('/dashboard/mobilizers', [
        'first_name' => 'Ade', 'last_name' => 'Bello', 'email' => 'ade@example.com', 'password' => 'secret123',
        'ward_id' => $this->map->w2->id,
    ]);
    expect(User::where('email', 'ade@example.com')->first()?->profile?->ward_id)->toBe($this->map->w1->id);

    // An LGA coordinator cannot reach into another LGA's ward.
    $otherLga = \App\Models\Lga::create(['name' => 'Lga Two', 'zone_id' => $this->map->zone->id]);
    $farWard = \App\Models\Ward::create(['name' => 'Far Ward', 'lga_id' => $otherLga->id]);
    $lgaCoord = coordinator('lga_coordinator', ['lga_id' => $this->map->lga->id]);

    $this->actingAs($lgaCoord)->post('/dashboard/mobilizers', [
        'first_name' => 'Bala', 'last_name' => 'Musa', 'email' => 'bala@example.com', 'password' => 'secret123',
        'ward_id' => $farWard->id,
    ])->assertSessionHasErrors();
    expect(User::where('email', 'bala@example.com')->exists())->toBeFalse();
});

test('a coordinator only lists and opens mobilizers in his area', function () {
    $mine = mobilizerIn($this->map->w1->id);
    $other = mobilizerIn($this->map->w2->id);

    $this->actingAs($this->coord)->get('/dashboard/mobilizers')
        ->assertInertia(fn (Assert $p) => $p->where('mobilizers.meta.total', 1)->where('mobilizers.data.0.id', $mine->id));
    $this->actingAs($this->coord)->get("/dashboard/mobilizers/{$other->id}")->assertNotFound();
});

/* ---------------------------------------------------------------- */
/* Mobilizers record supporters                                     */
/* ---------------------------------------------------------------- */

test('a mobilizer records a supporter in his ward and sees his quota go down', function () {
    $m = mobilizerIn($this->map->w1->id, target: 10);

    pledge($this, $m)->assertSessionHasNoErrors();
    pledge($this, $m, ['kind' => 'group', 'full_name' => 'Unguwar Ajiya elders', 'phone' => null, 'headcount' => 4])->assertSessionHasNoErrors();

    $this->actingAs($m)->get('/portal')
        ->assertInertia(fn (Assert $p) => $p->where('mobilization.pledged', 5)->where('mobilization.remaining', 5)->where('mobilization.progress', 50));
});

test('a mobilizer cannot record supporters outside his ward', function () {
    $m = mobilizerIn($this->map->w1->id);

    pledge($this, $m, ['pu_id' => $this->map->pu2a->id])->assertSessionHasErrors('pu_id');
});

test('the same phone number is only ever counted once, however it is typed', function () {
    $m = mobilizerIn($this->map->w1->id);
    $m2 = mobilizerIn($this->map->w1->id);

    pledge($this, $m)->assertSessionHasNoErrors();
    pledge($this, $m2, ['phone' => '+234 803 123 4567'])->assertSessionHasErrors('phone');
});

test('a mobilizer edits only his own records, and only until they are checked', function () {
    $m = mobilizerIn($this->map->w1->id);
    $other = mobilizerIn($this->map->w1->id);
    pledge($this, $m);
    $record = MobilizationRecord::first();

    $this->actingAs($other)->patch("/portal/mobilization/{$record->id}", ['kind' => 'individual', 'full_name' => 'X', 'pu_id' => $this->map->pu1a->id])->assertNotFound();

    $record->update(['status' => 'verified']);
    $this->actingAs($m)->patch("/portal/mobilization/{$record->id}", ['kind' => 'individual', 'full_name' => 'X', 'pu_id' => $this->map->pu1a->id])->assertForbidden();
    $this->actingAs($m)->delete("/portal/mobilization/{$record->id}")->assertForbidden();
});

/* ---------------------------------------------------------------- */
/* Verification desk                                                */
/* ---------------------------------------------------------------- */

test('a coordinator verifies records in his area only', function () {
    $m1 = mobilizerIn($this->map->w1->id);
    $m2 = mobilizerIn($this->map->w2->id);
    pledge($this, $m1);
    pledge($this, $m2, ['phone' => '08030000000', 'pu_id' => $this->map->pu2a->id]);
    [$mine, $theirs] = [MobilizationRecord::where('ward_id', $this->map->w1->id)->first(), MobilizationRecord::where('ward_id', $this->map->w2->id)->first()];

    $this->actingAs($this->coord)->patch("/dashboard/mobilization/{$mine->id}", ['status' => 'verified'])->assertRedirect();
    $this->actingAs($this->coord)->patch("/dashboard/mobilization/{$theirs->id}", ['status' => 'verified'])->assertNotFound();

    expect($mine->fresh()->status->value)->toBe('verified')
        ->and($mine->fresh()->verified_by)->toBe($this->coord->id)
        ->and($theirs->fresh()->status->value)->toBe('pledged');
});

test('rejected records stop counting towards the target', function () {
    $m = mobilizerIn($this->map->w1->id);
    pledge($this, $m);
    $record = MobilizationRecord::first();

    $this->actingAs($this->coord)->patch("/dashboard/mobilization/{$record->id}", ['status' => 'rejected', 'note' => 'Duplicate'])->assertRedirect();

    $this->actingAs($this->coord)->get('/dashboard')
        ->assertInertia(fn (Assert $p) => $p->where('data.situation.kpis.pledged', 0));
});

/* ---------------------------------------------------------------- */
/* The coordinator's situation room                                 */
/* ---------------------------------------------------------------- */

test('the coordinator dashboard lines up voters, targets, pledges and activities per unit', function () {
    $m = mobilizerIn($this->map->w1->id);
    $this->actingAs($this->coord)->post('/dashboard/activities', [
        'title' => 'Ward 1 town hall', 'type' => 'town_hall', 'status' => 'done',
        'starts_at' => now()->subDay()->format('Y-m-d H:i'), 'pu_id' => $this->map->pu1a->id,
    ])->assertSessionHasNoErrors();
    $activity = CampaignActivity::first();

    pledge($this, $m, ['activity_id' => $activity->id])->assertSessionHasNoErrors();
    pledge($this, $m, ['phone' => '08030000001', 'pu_id' => $this->map->pu1b->id])->assertSessionHasNoErrors();
    $this->actingAs($this->coord)->patch("/dashboard/mobilization/targets/{$this->map->pu1a->id}", ['target' => 100])->assertRedirect();

    $this->actingAs($this->coord)->get('/dashboard')
        ->assertInertia(fn (Assert $p) => $p
            ->where('data.situation.kpis.registered', 1600)
            // PU 1a has its own target (100); PU 1b uses 25% of 600 = 150.
            ->where('data.situation.kpis.target', 250)
            ->where('data.situation.kpis.pledged', 2)
            ->where('data.situation.breakdown.level', 'pu')
            ->where('data.situation.breakdown.rows.0.name', 'Pu 1a')
            ->where('data.situation.breakdown.rows.0.pledged', 1)
            ->where('data.situation.breakdown.rows.0.activities', 1)
            ->where('data.situation.activityEffect.0.pledges', 1)
            ->where('data.situation.mobilizerBoard.0.pledged', 2));
});

test('the attention list names areas that have no mobilizer', function () {
    $lgaCoord = coordinator('lga_coordinator', ['lga_id' => $this->map->lga->id]);
    mobilizerIn($this->map->w1->id);

    $this->actingAs($lgaCoord)->get('/dashboard')
        ->assertInertia(fn (Assert $p) => $p->where('data.situation.attention.0.level', 'high')
            ->where('data.situation.attention.0.title', '1 ward with no mobilizer'));
});

test('a mobilizer can only tag activities that reach his ward', function () {
    $m = mobilizerIn($this->map->w1->id);
    $elsewhere = CampaignActivity::create(['title' => 'Ward 2 rally', 'type' => 'rally', 'status' => 'done', 'starts_at' => now(), 'ward_id' => $this->map->w2->id]);
    $lgaWide = CampaignActivity::create(['title' => 'LGA rally', 'type' => 'rally', 'status' => 'done', 'starts_at' => now(), 'lga_id' => $this->map->lga->id]);

    pledge($this, $m, ['activity_id' => $elsewhere->id])->assertSessionHasErrors('activity_id');
    pledge($this, $m, ['activity_id' => $lgaWide->id])->assertSessionHasNoErrors();
});
