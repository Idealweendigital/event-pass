<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\FinalizeInvitationZip;
use App\Jobs\RenderGuestInvitation;
use App\Models\Event;
use App\Models\GeneratedInvitation;
use App\Models\InvitationGenerationRun;
use Illuminate\Bus\Batch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class InvitationGenerationController extends Controller
{
    public function start(Event $event): RedirectResponse
    {
        $design = $event->invitationDesign;
        abort_unless($design !== null, 422, 'ابتدا الگوی کارت دعوت را ذخیره کنید.');

        $guestIds = $event->guests()->orderBy('id')->pluck('id');
        $run = InvitationGenerationRun::create([
            'event_id' => $event->id,
            'event_invitation_design_id' => $design->id,
            'template_path' => $design->template_path,
            'template_width' => $design->template_width,
            'template_height' => $design->template_height,
            'configuration' => $design->configuration,
            'status' => 'pending',
            'total_guests' => $guestIds->count(),
        ]);

        $event->guests()->whereKey($guestIds)->select(['id', 'uuid'])->orderBy('id')->chunkById(200, function ($guests) use ($run): void {
            GeneratedInvitation::insert($guests->map(fn ($guest): array => [
                'invitation_generation_run_id' => $run->id,
                'guest_id' => $guest->id,
                'guest_uuid' => $guest->uuid,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ])->all());
        });

        $jobs = $guestIds->map(fn (int $guestId): RenderGuestInvitation => new RenderGuestInvitation($run->id, $guestId))->all();
        $run->update(['status' => 'running']);

        if ($jobs === []) {
            $this->dispatchFinalizer($run);

            return back()->with('success', 'تولید کارت‌های دعوت در صف قرار گرفت.');
        }

        try {
            $batch = Bus::batch($jobs)
                ->name('Invitation generation: '.$event->name)
                ->onConnection('database')
                ->onQueue((string) config('invitations.queue'))
                ->then(function (Batch $batch) use ($run): void {
                    $this->dispatchFinalizer($run);
                })
                ->catch(function (Batch $batch, Throwable $exception) use ($run): void {
                    $run->update(['status' => 'failed', 'error_message' => $exception->getMessage()]);
                })
                ->dispatch();

            $run->update(['batch_id' => $batch->id]);
        } catch (Throwable $exception) {
            $run->update(['status' => 'failed', 'error_message' => $exception->getMessage()]);
            throw $exception;
        }

        return back()->with('success', 'تولید کارت‌های دعوت در صف قرار گرفت.');
    }

    public function status(Event $event, InvitationGenerationRun $run): JsonResponse
    {
        abort_unless($run->event_id === $event->id, 404);

        return response()->json([
            'id' => $run->id,
            'status' => $run->status,
            'total' => $run->total_guests,
            'completed' => $run->completed_guests,
            'failed' => $run->failed_guests,
            'progress' => $run->total_guests === 0 ? 100 : (int) floor(($run->completed_guests / $run->total_guests) * 100),
            'error' => $run->error_message,
            'download_url' => $run->status === 'completed' ? route('admin.invitations.download', [$event, $run]) : null,
        ]);
    }

    public function download(Event $event, InvitationGenerationRun $run): StreamedResponse
    {
        Log::warning('Temporary invitation download diagnostic: controller reached.', [
            'event_id' => $event->id,
            'run_id' => $run->id,
        ]);

        $downloadContext = [
            'event_id' => $event->id,
            'run_id' => $run->id,
            'run_event_id' => $run->event_id,
            'status' => $run->status,
            'zip_path' => $run->zip_path,
            'file_exists' => $run->zip_path !== null && Storage::disk('local')->exists($run->zip_path),
        ];
        Log::warning('Temporary invitation download diagnostic: run validation.', $downloadContext);
        abort_unless($run->event_id === $event->id && $run->status === 'completed' && $run->zip_path !== null, 404);

        $downloadContext['file_exists'] = Storage::disk('local')->exists($run->zip_path);
        Log::warning('Temporary invitation download diagnostic: archive validation.', $downloadContext);
        abort_unless(Storage::disk('local')->exists($run->zip_path), 404);

        $response = Storage::disk('local')->download($run->zip_path, 'invitations-'.$event->id.'-'.$run->id.'.zip');
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    public function latest(Event $event): View
    {
        $run = $event->invitationGenerationRuns()->latest()->first();

        return view('admin.invitations.status', compact('event', 'run'));
    }

    private function dispatchFinalizer(InvitationGenerationRun $run): void
    {
        try {
            FinalizeInvitationZip::dispatch($run->id);
        } catch (Throwable $exception) {
            $run->update(['status' => 'failed', 'error_message' => $exception->getMessage()]);
            throw $exception;
        }
    }
}
