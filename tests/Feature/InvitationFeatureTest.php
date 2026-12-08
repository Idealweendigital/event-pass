<?php

use App\Jobs\FinalizeInvitationZip;
use App\Jobs\RenderGuestInvitation;
use App\Models\Event;
use App\Models\EventInvitationDesign;
use App\Models\GeneratedInvitation;
use App\Models\Guest;
use App\Models\InvitationGenerationRun;
use App\Models\User;
use App\Services\InvitationRenderer;
use App\Services\InvitationZipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('saves and restores an invitation design with the original template intact', function () {
    Storage::fake('local');
    $admin = User::factory()->create(['role' => 'admin']);
    $event = Event::create(['name' => 'Invitation event', 'event_date' => '2026-12-01', 'status' => 'active']);
    $template = UploadedFile::fake()->image('template.png', 640, 480);
    $originalContent = file_get_contents($template->getRealPath());
    $configuration = [
        'first_name' => ['x' => 0.4, 'y' => 0.35, 'font_size' => 42, 'color' => '#123456', 'opacity' => 0.9],
        'last_name' => ['x' => 0.6, 'y' => 0.48, 'font_size' => 38, 'color' => '#654321', 'opacity' => 0.8],
        'qr' => ['x' => 0.8, 'y' => 0.8, 'width' => 0.16, 'height' => 0.16],
    ];

    $this->actingAs($admin)
        ->get(route('admin.invitations.design.edit', $event))
        ->assertOk()
        ->assertSee('id="template"', false)
        ->assertSee('data-setting="first_name.font_size"', false)
        ->assertSee('data-setting="last_name.font_size"', false)
        ->assertSee('data-setting="qr.width"', false);

    $this->post(route('admin.invitations.design.store', $event), [
        'template' => $template,
        'configuration' => $configuration,
    ])->assertRedirect(route('admin.invitations.design.edit', $event));

    $design = $event->fresh()->invitationDesign;

    expect($design)->not->toBeNull()
        ->and($design->template_width)->toBe(640)
        ->and($design->template_height)->toBe(480)
        ->and($design->configuration)->toBe($configuration)
        ->and(Storage::disk('local')->get($design->template_path))->toBe($originalContent)
        ->and($design->template_hash)->toBe(hash('sha256', $originalContent));

    $templateResponse = $this->actingAs($admin)
        ->get(route('admin.invitations.template', $event))
        ->assertOk();
    expect($templateResponse->headers->get('Cache-Control'))
        ->toContain('private')
        ->toContain('no-store');

    $operator = User::factory()->create(['role' => 'operator']);
    $this->actingAs($operator)
        ->get(route('admin.invitations.template', $event))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.invitations.design.edit', $event))
        ->assertOk()
        ->assertSee('data-width="640"', false)
        ->assertSee('data-height="480"', false);
});

it('rejects unknown invitation rendering settings', function () {
    Storage::fake('local');
    $admin = User::factory()->create(['role' => 'admin']);
    $event = Event::create(['name' => 'Invitation event', 'event_date' => '2026-12-01', 'status' => 'active']);
    $configuration = [
        'first_name' => ['x' => 0.4, 'y' => 0.35, 'font_size' => 42, 'color' => '#123456', 'opacity' => 0.9, 'font_path' => 'outside.ttf'],
        'last_name' => ['x' => 0.6, 'y' => 0.48, 'font_size' => 38, 'color' => '#654321', 'opacity' => 0.8],
        'qr' => ['x' => 0.8, 'y' => 0.8, 'width' => 0.16, 'height' => 0.16],
    ];

    $this->actingAs($admin)
        ->post(route('admin.invitations.design.store', $event), [
            'template' => UploadedFile::fake()->image('template.png', 640, 480),
            'configuration' => $configuration,
        ])
        ->assertSessionHasErrors('configuration.first_name');

    expect(EventInvitationDesign::query()->count())->toBe(0);
});

it('queues one background render for every guest in the selected event', function () {
    Bus::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $event = Event::create(['name' => 'Invitation event', 'event_date' => '2026-12-01', 'status' => 'active']);
    $event->invitationDesign()->create([
        'template_path' => 'events/1/template.png',
        'template_mime_type' => 'image/png',
        'template_width' => 640,
        'template_height' => 480,
        'template_hash' => str_repeat('a', 64),
        'configuration' => ['snapshot' => true],
    ]);
    $guestUuids = [
        '63d345b9-3bdc-45e7-8451-d16774df407e',
        '56c31b6a-8562-4a53-a8c7-4272cc694cb5',
    ];
    foreach ($guestUuids as $uuid) {
        $event->guests()->create(['uuid' => $uuid]);
    }

    $this->actingAs($admin)
        ->post(route('admin.invitations.generate', $event))
        ->assertRedirect();

    $run = InvitationGenerationRun::query()->firstOrFail();
    $pendingInvitations = GeneratedInvitation::query()->where('invitation_generation_run_id', $run->id)->get();

    expect($run->status)->toBe('running')
        ->and($run->total_guests)->toBe(2)
        ->and($run->template_path)->toBe('events/1/template.png')
        ->and($run->configuration)->toBe(['snapshot' => true])
        ->and($pendingInvitations)->toHaveCount(2)
        ->and($pendingInvitations->pluck('guest_uuid')->all())->toEqual($guestUuids);

    Bus::assertBatched(fn ($batch): bool => $batch->jobs->count() === 2
        && $batch->jobs->every(fn ($job): bool => $job instanceof RenderGuestInvitation));
});

it('renders each guest to private storage and finalizes a ZIP after all renders finish', function () {
    Storage::fake('local');
    $admin = User::factory()->create(['role' => 'admin']);
    $event = Event::create(['name' => 'Invitation event', 'event_date' => '2026-12-01', 'status' => 'active']);
    $guestUuid = '63d345b9-3bdc-45e7-8451-d16774df407e';
    $guest = $event->guests()->create(['uuid' => $guestUuid, 'first_name' => 'مینا', 'last_name' => 'رضایی']);
    $templatePath = 'events/'.$event->id.'/invitation-template/template.png';
    $originalTemplate = 'original template contents';
    Storage::disk('local')->put($templatePath, $originalTemplate);
    $design = $event->invitationDesign()->create([
        'template_path' => $templatePath,
        'template_mime_type' => 'image/png',
        'template_width' => 640,
        'template_height' => 480,
        'template_hash' => hash('sha256', $originalTemplate),
        'configuration' => [],
    ]);
    $run = $event->invitationGenerationRuns()->create([
        'event_invitation_design_id' => $design->id,
        'template_path' => $templatePath,
        'template_width' => 640,
        'template_height' => 480,
        'configuration' => ['first_name' => ['font_size' => 48]],
        'status' => 'running',
        'total_guests' => 1,
    ]);
    $invitation = $run->invitations()->create([
        'guest_id' => $guest->id,
        'guest_uuid' => $guestUuid,
        'status' => 'pending',
    ]);
    $design->update([
        'template_path' => 'events/'.$event->id.'/invitation-template/updated.png',
        'configuration' => ['first_name' => ['font_size' => 100]],
    ]);

    $renderer = Mockery::mock(InvitationRenderer::class);
    $renderer->shouldReceive('render')
        ->once()
        ->withArgs(fn (EventInvitationDesign $receivedDesign, Guest $receivedGuest, string $outputPath): bool => $receivedDesign->template_path === $templatePath
            && $receivedDesign->template_width === 640
            && $receivedDesign->configuration === ['first_name' => ['font_size' => 48]]
            && $receivedGuest->uuid === $guestUuid
            && $receivedGuest->first_name === 'مینا'
            && $receivedGuest->last_name === 'رضایی')
        ->andReturnUsing(function (EventInvitationDesign $receivedDesign, Guest $receivedGuest, string $outputPath): void {
            file_put_contents($outputPath, 'generated invitation image');
        });

    (new RenderGuestInvitation($run->id, $guest->id))->handle($renderer);

    $invitation->refresh();
    $run->refresh();
    expect($invitation->status)->toBe('completed')
        ->and($run->completed_guests)->toBe(1)
        ->and(Storage::disk('local')->get($templatePath))->toBe($originalTemplate)
        ->and(Storage::disk('local')->get($invitation->file_path))->toBe('generated invitation image');

    (new FinalizeInvitationZip($run->id))->handle(app(InvitationZipService::class));

    $run->refresh();
    expect($run->status)->toBe('completed')
        ->and(Storage::disk('local')->exists($run->zip_path))->toBeTrue();

    $this->actingAs($admin)
        ->getJson(route('admin.invitations.generations.status', [$event, $run]))
        ->assertOk()
        ->assertJsonPath('status', 'completed')
        ->assertJsonPath('completed', 1)
        ->assertJsonPath('progress', 100);

    $archive = new ZipArchive;
    expect($archive->open(Storage::disk('local')->path($run->zip_path)))->toBeTrue()
        ->and($archive->getNameIndex(0))->toBe('invitations/'.$guestUuid.'.png')
        ->and($archive->getFromIndex(0))->toBe('generated invitation image');
    $archive->close();

    $download = $this->actingAs($admin)
        ->get(route('admin.invitations.download', [$event, $run]))
        ->assertOk();

    expect($download->headers->get('Cache-Control'))
        ->toContain('private')
        ->toContain('no-store');

    $operator = User::factory()->create(['role' => 'operator']);
    $this->actingAs($operator)
        ->get(route('admin.invitations.download', [$event, $run]))
        ->assertForbidden();

    $otherEvent = Event::create(['name' => 'Other event', 'event_date' => '2026-12-02', 'status' => 'active']);
    $this->actingAs($admin)
        ->get(route('admin.invitations.download', [$otherEvent, $run]))
        ->assertNotFound();
});

it('marks a run failed once after a render exhausts its retries', function () {
    $event = Event::create(['name' => 'Invitation event', 'event_date' => '2026-12-01', 'status' => 'active']);
    $guest = $event->guests()->create(['uuid' => '63d345b9-3bdc-45e7-8451-d16774df407e']);
    $design = $event->invitationDesign()->create([
        'template_path' => 'template.png',
        'template_mime_type' => 'image/png',
        'template_width' => 640,
        'template_height' => 480,
        'template_hash' => str_repeat('a', 64),
        'configuration' => [],
    ]);
    $run = $event->invitationGenerationRuns()->create([
        'event_invitation_design_id' => $design->id,
        'template_path' => $design->template_path,
        'template_width' => $design->template_width,
        'template_height' => $design->template_height,
        'configuration' => $design->configuration,
        'status' => 'running',
        'total_guests' => 1,
    ]);
    $invitation = $run->invitations()->create([
        'guest_id' => $guest->id,
        'guest_uuid' => $guest->uuid,
        'status' => 'processing',
    ]);
    $job = new RenderGuestInvitation($run->id, $guest->id);

    $job->failed(new RuntimeException('Rendering failed.'));
    $job->failed(new RuntimeException('Rendering failed again.'));

    expect($invitation->refresh()->status)->toBe('failed')
        ->and($run->refresh()->status)->toBe('failed')
        ->and($run->failed_guests)->toBe(1);
});

it('does not finalize a ZIP while guest invitations are incomplete', function () {
    $event = Event::create(['name' => 'Invitation event', 'event_date' => '2026-12-01', 'status' => 'active']);
    $design = $event->invitationDesign()->create([
        'template_path' => 'template.png',
        'template_mime_type' => 'image/png',
        'template_width' => 640,
        'template_height' => 480,
        'template_hash' => str_repeat('a', 64),
        'configuration' => [],
    ]);
    $run = $event->invitationGenerationRuns()->create([
        'event_invitation_design_id' => $design->id,
        'template_path' => $design->template_path,
        'template_width' => $design->template_width,
        'template_height' => $design->template_height,
        'configuration' => $design->configuration,
        'status' => 'running',
        'total_guests' => 1,
    ]);

    expect(fn () => (new FinalizeInvitationZip($run->id))->handle(app(InvitationZipService::class)))
        ->toThrow(RuntimeException::class);

    expect($run->refresh()->status)->toBe('running')
        ->and($run->zip_path)->toBeNull();
});
