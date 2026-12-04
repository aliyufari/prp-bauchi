<?php

use App\Enums\AspirantOffice;
use App\Enums\Role;
use App\Exports\FormattedArrayExport;
use App\Models\Constituency;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->map = makeMap();
});

test('every public page opens for visitors', function (string $url, string $component) {
    $this->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component($component));
})->with([
    ['/', 'Welcome'], ['/aspirants', 'public/Aspirants'], ['/about', 'public/About'],
    ['/priorities', 'public/Priorities'], ['/contact', 'public/Contact'],
]);

test('aspirants are listed governor first with public details only', function () {
    $c = Constituency::create(['name' => 'Bauchi Governorship', 'type' => 'governorship', 'state_id' => $this->map->state->id]);
    foreach ([[AspirantOffice::SENATE, 'Barden', 'Gabas'], [AspirantOffice::GOVERNOR, 'Shehu', 'Umar']] as [$office, $first, $last]) {
        $u = User::factory()->create(['first_name' => $first, 'last_name' => $last]);
        $u->assignRole(Role::ASPIRANT->value);
        $u->aspirant()->create(['constituency_id' => $c->id, 'office' => $office->value]);
    }

    $this->get('/aspirants')->assertInertia(fn (Assert $p) => $p
        ->has('aspirants', 2)
        ->where('aspirants.0.office', 'governor')
        ->where('aspirants.0.name', 'Shehu Umar')
        ->missing('aspirants.0.email'));
});

test('the about page shows real counts from the register', function () {
    $this->get('/about')->assertInertia(fn (Assert $p) => $p->where('coverage.lgas', 1)->where('coverage.wards', 2)->where('coverage.pus', 3));
});

test('list exports keep phone numbers as text and have a title and header row', function () {
    Excel::store(new FormattedArrayExport(['Full name', 'Phone', 'Votes', 'Status'], [['Aisha Bello', '08031234567', 1200, 'Active']], 'Members'), 'test-export.xlsx', 'local');
    $ws = IOFactory::load(storage_path('app/private/test-export.xlsx'))->getActiveSheet();
    @unlink(storage_path('app/private/test-export.xlsx'));

    expect($ws->getCell('A1')->getValue())->toBe('Members')
        ->and($ws->getCell('A4')->getValue())->toBe('Full name')
        ->and($ws->getCell('B5')->getValue())->toBe('08031234567')
        ->and($ws->getCell('C5')->getValue())->toBe(1200)
        ->and($ws->getFreezePane())->toBe('A5')
        ->and($ws->getAutoFilter()->getRange())->toBe('A4:D5');
});
