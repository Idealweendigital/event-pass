<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\FinalizeInvitationZip;
use App\Jobs\RenderGuestInvitation;
use App\Models\Event;
use App\Models\GeneratedInvitation;
use App\Models\InvitationGenerationRun;
use App\Services\InvitationGenerationFileLock;
use Illuminate\Bus\Batch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class InvitationGenerationController extends Controller
{
    public function start(Event $event): RedirectResponse
    {
        $design = $event->invitationDesign;
        abort_unless($design !== null, 422, 'ابتدا الگوی کارت دعوت را ذخیره کنید.');

        $dispatchException = null;
        $run = DB::transaction(function () use ($event, $design, &$dispatchException): ?InvitationGenerationRun {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            $activeRun = InvitationGenerationRun::query()
                ->where('event_id', $event->id)
                ->whereIn('status', InvitationGenerationRun::ACTIVE_STATUSES)
                ->lockForUpdate()
                ->first();

            if ($activeRun !== null) {
                return null;
            }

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

            $run->update(['status' => 'running']);
            $jobs = $guestIds->map(fn (int $guestId): RenderGuestInvitation => new RenderGuestInvitation($run->id, $guestId))->all();

            try {
                if ($jobs === []) {
                    $this->dispatchFinalizer($run);

                    return $run;
                }

                $batch = Bus::batch($jobs)
                    ->name('Invitation generation: '.$event->name)
                    ->onConnection('database')
                    ->onQueue((string) config('invitations.queue'))
                    ->then(function (Batch $batch) use ($run): void {
                        $this->dispatchFinalizer($run);
                    })
                    ->catch(function (Batch $batch, Throwable $exception) use ($run): void {
                        $this->markRunFailed($run->id, $exception->getMessage());
                    })
                    ->dispatch();

                $run->update(['batch_id' => $batch->id]);
            } catch (Throwable $exception) {
                $run->update(['status' => 'failed', 'error_message' => $exception->getMessage()]);
                $dispatchException = $exception;
            }

            return $run;
        });

        if ($dispatchException !== null) {
            throw $dispatchException;
        }

        if ($run === null) {
            return back()->withErrors(['generation' => 'تولید کارت دعوت برای این رویداد از قبل در حال انجام است.']);
        }

        return back()->with('success', 'تولید کارت‌های دعوت در صف قرار گرفت.');
    }

    public function cancel(Event $event, InvitationGenerationRun $run, InvitationGenerationFileLock $fileLock): RedirectResponse
    {
        abort_unless($run->event_id === $event->id, 404);
        $requestedWhileActive = in_array($run->status, InvitationGenerationRun::ACTIVE_STATUSES, true);

        $canCancel = DB::transaction(function () use ($run, $requestedWhileActive): bool {
            $lockedRun = InvitationGenerationRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

            if ($lockedRun->status === 'cancelled') {
                return true;
            }

            if (! in_array($lockedRun->status, InvitationGenerationRun::ACTIVE_STATUSES, true)
                && ! ($requestedWhileActive && $lockedRun->status === 'completed')) {
                return false;
            }

            $lockedRun->update(['status' => 'cancelled', 'zip_path' => null, 'error_message' => null]);

            return true;
        });

        if (! $canCancel) {
            return back()->withErrors(['generation' => 'این تولید دیگر در حال انجام نیست.']);
        }

        $run->refresh();
        $fileLock->withExclusiveLock($run->id, function () use ($run): void {
            if ($run->batch_id !== null) {
                Bus::findBatch($run->batch_id)?->cancel();
            }

            $queueConnection = config('queue.connections.database.connection');
            DB::connection($queueConnection)->table(config('queue.connections.database.table'))
                ->where('queue', config('invitations.queue'))
                ->where(function ($query) use ($run): void {
                    if ($run->batch_id !== null) {
                        $query->where('payload', 'like', '%'.$run->batch_id.'%');
                    }

                    $query->orWhere('payload', 'like', '%invitation-finalizer-run-'.$run->id.'-end%');
                })
                ->delete();

            $runDirectory = sprintf('events/%d/invitation-runs/%d', $run->event_id, $run->id);
            $disk = Storage::disk('local');
            if ($disk->directoryExists($runDirectory) && ! $disk->deleteDirectory($runDirectory)) {
                throw new RuntimeException('Unable to remove the cancelled invitation files.');
            }
            $run->invitations()->delete();
        });

        return back()->with('success', 'تولید کارت دعوت لغو شد و فایل‌های این اجرا حذف شدند.');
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
        if (! InvitationGenerationRun::query()
            ->whereKey($run->id)
            ->whereIn('status', InvitationGenerationRun::ACTIVE_STATUSES)
            ->exists()) {
            return;
        }

        try {
            FinalizeInvitationZip::dispatch($run->id);
        } catch (Throwable $exception) {
            $this->markRunFailed($run->id, $exception->getMessage());
            throw $exception;
        }
    }

    private function markRunFailed(int $runId, string $errorMessage): void
    {
        InvitationGenerationRun::query()
            ->whereKey($runId)
            ->whereIn('status', InvitationGenerationRun::ACTIVE_STATUSES)
            ->update(['status' => 'failed', 'error_message' => $errorMessage]);
    }
}
