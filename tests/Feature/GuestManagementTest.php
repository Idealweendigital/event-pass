<?php

use App\Models\Attendance;
use App\Models\Event;
use App\Models\Guest;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

function createTestEvent(string $status = 'active'): Event
{
    return Event::create(['name' => 'رویداد آزمایشی', 'event_date' => '2026-12-01', 'status' => $status]);
}

it('seeds one admin account idempotently', function () {
    $this->seed(AdminUserSeeder::class);
    $this->seed(AdminUserSeeder::class);

    expect(User::where('role', 'admin')->count())->toBe(1)
        ->and(User::where('username', 'admin')->value('password'))->not->toBe('idealadpass');
});

it('logs the seeded administrator in with a username', function () {
    $this->seed(AdminUserSeeder::class);

    $this->post(route('login.store'), ['username' => 'admin', 'password' => 'idealadpass'])
        ->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertRedirect(route('admin.events.index'));
});

it('denies the operator access to administrative pages', function () {
    $operator = User::factory()->create(['role' => 'operator']);

    $this->actingAs($operator)->get(route('admin.events.index'))->assertForbidden();
});

it('renders the administration and operator pages with local assets', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $operator = User::factory()->create(['role' => 'operator']);
    $event = createTestEvent();
    $guest = $event->guests()->create(['uuid' => '63d345b9-3bdc-45e7-8451-d16774df407e']);

    $this->actingAs($admin)->get(route('admin.events.index'))->assertOk()->assertSee('/build/assets/app-');
    $this->get(route('admin.import.create', $event))->assertOk()->assertSee('first_name');
    $this->get(route('admin.events.report', $event))->assertOk()->assertSee('درصد حضور');
    $this->get(route('admin.guests.qr', [$event, $guest]))->assertOk()->assertSee($event->name);
    $this->actingAs($operator)->get(route('operator.scan', $event))->assertOk()->assertSee('دوربین فعال است', false);
});

it('keeps guest phone uniqueness within each event and permits blank phones', function () {
    $event = createTestEvent();
    $anotherEvent = createTestEvent();
    $admin = User::factory()->create(['role' => 'admin']);
    $phone = '09120000001';

    $this->actingAs($admin)->post(route('admin.guests.store', $event), ['phone' => $phone])->assertRedirect();
    $this->actingAs($admin)->post(route('admin.guests.store', $anotherEvent), ['phone' => $phone])->assertRedirect();
    $this->actingAs($admin)->post(route('admin.guests.store', $event), ['phone' => ''])->assertRedirect();
    $this->actingAs($admin)->post(route('admin.guests.store', $event), ['phone' => ''])->assertRedirect();
    $this->actingAs($admin)->post(route('admin.guests.store', $event), ['phone' => $phone])->assertSessionHasErrors('phone');

    expect(Guest::count())->toBe(4);
});

it('records an attendance once and rejects a guest from a different event', function () {
    $operator = User::factory()->create(['role' => 'operator']);
    $event = createTestEvent();
    $otherEvent = createTestEvent();
    $guest = $event->guests()->create(['uuid' => '56c31b6a-8562-4a53-a8c7-4272cc694cb5']);

    $this->actingAs($operator)->postJson(route('operator.attendance.store'), ['event_id' => $otherEvent->id, 'uuid' => $guest->uuid])
        ->assertNotFound();
    $this->actingAs($operator)->postJson(route('operator.attendance.store'), ['event_id' => $event->id, 'uuid' => $guest->uuid])
        ->assertOk()->assertJsonPath('message', 'حضور با موفقیت ثبت شد');
    $this->actingAs($operator)->postJson(route('operator.attendance.store'), ['event_id' => $event->id, 'uuid' => $guest->uuid])
        ->assertConflict()->assertJsonPath('message', 'این مهمان قبلاً وارد شده است');

    expect(Attendance::count())->toBe(1);
});

it('rejects attendance for a completed event', function () {
    $operator = User::factory()->create(['role' => 'operator']);
    $event = createTestEvent('completed');
    $guest = $event->guests()->create(['uuid' => 'cb63ee8d-e238-4971-8ba4-ea85d3134881']);

    $this->actingAs($operator)->postJson(route('operator.attendance.store'), ['event_id' => $event->id, 'uuid' => $guest->uuid])
        ->assertUnprocessable();

    expect(Attendance::count())->toBe(0);
});

it('imports no guests when the uploaded spreadsheet contains duplicate phones', function () {
    $event = createTestEvent();
    $admin = User::factory()->create(['role' => 'admin']);
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['phone', 'job', 'last_name', 'first_name'],
        ['09120000005', 'مهندس', 'احمدی', 'سارا'],
        ['09120000005', 'پزشک', 'کریمی', 'علی'],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'guest-import-');
    (new Xlsx($spreadsheet))->save($path);
    $file = UploadedFile::fake()->createWithContent('guests.xlsx', file_get_contents($path));
    unlink($path);

    $this->actingAs($admin)->post(route('admin.import.store', $event), ['file' => $file])
        ->assertSessionHasErrors(['file' => 'ردیف 3: شماره 09120000005 در فایل تکراری است (ردیف 2).'])
        ->assertSessionHas('errors');

    expect($event->guests()->count())->toBe(0);
});

it('imports guests with reordered headers and skips empty rows', function () {
    $event = createTestEvent();
    $admin = User::factory()->create(['role' => 'admin']);
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['job', 'phone', 'first_name', 'last_name'],
        ['مهندس', '09120000008', 'ندا', 'رضایی'],
        [null, null, null, null],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'guest-import-');
    (new Xlsx($spreadsheet))->save($path);
    $file = UploadedFile::fake()->createWithContent('guests.xlsx', file_get_contents($path));
    unlink($path);

    $this->actingAs($admin)->post(route('admin.import.store', $event), ['file' => $file])
        ->assertRedirect(route('admin.guests.index', $event));

    $guest = $event->guests()->firstOrFail();
    expect($event->guests()->count())->toBe(1)
        ->and($guest->phone)->toBe('09120000008')
        ->and($guest->uuid)->toBeUuid();
});
