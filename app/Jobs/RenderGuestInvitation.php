<?php

namespace App\Jobs;

use App\Models\EventInvitationDesign;
use App\Models\GeneratedInvitation;
use App\Models\Guest;
use App\Models\InvitationGenerationRun;
use App\Services\InvitationGenerationFileLock;
use App\Services\InvitationRenderer;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class RenderGuestInvitation implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout;

    public function __construct(public int $runId, public int $guestId)
    {
        $this->onQueue((string) config('invitations.queue'));
        $this->afterCommit();
        $this->timeout = (int) config('invitations.job_timeout');
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(InvitationRenderer $renderer, InvitationGenerationFileLock $fileLock): void
    {
        $disk = Storage::disk('local');

        $fileLock->withSharedLock($this->runId, function () use ($disk, $renderer): void {
            $claim = DB::transaction(function () use ($disk): ?array {
                $run = InvitationGenerationRun::query()->whereKey($this->runId)->lockForUpdate()->firstOrFail();
                if (! in_array($run->status, InvitationGenerationRun::ACTIVE_STATUSES, true)) {
                    return null;
                }

                $record = GeneratedInvitation::query()
                    ->where('invitation_generation_run_id', $this->runId)
                    ->where('guest_id', $this->guestId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($record->status === 'completed' && $record->file_path !== null && $disk->exists($record->file_path)) {
                    return null;
                }

                $record->update(['status' => 'processing', 'error_message' => null]);

                return ['run' => $run, 'record_id' => $record->id];
            });

            if ($claim === null) {
                return;
            }

            $run = $claim['run'];
            $guest = Guest::query()->findOrFail($this->guestId);
            $relativePath = sprintf('events/%d/invitation-runs/%d/guests/%s.png', $run->event_id, $run->id, $guest->uuid);
            $temporaryPath = $relativePath.'.'.Str::uuid().'.part';
            $design = new EventInvitationDesign([
                'template_path' => $run->template_path,
                'template_width' => $run->template_width,
                'template_height' => $run->template_height,
                'configuration' => $run->configuration,
            ]);

            $disk->makeDirectory(dirname($relativePath));

            try {
                $renderer->render($design, $guest, $disk->path($temporaryPath));

                $completed = DB::transaction(function () use ($disk, $temporaryPath, $relativePath): bool {
                    $run = InvitationGenerationRun::query()->whereKey($this->runId)->lockForUpdate()->firstOrFail();
                    if (! in_array($run->status, InvitationGenerationRun::ACTIVE_STATUSES, true)) {
                        return false;
                    }

                    $record = GeneratedInvitation::query()
                        ->where('invitation_generation_run_id', $this->runId)
                        ->where('guest_id', $this->guestId)
                        ->lockForUpdate()
                        ->first();

                    if ($record === null || $record->status !== 'processing') {
                        return false;
                    }

                    if (! $disk->move($temporaryPath, $relativePath)) {
                        throw new RuntimeException('Unable to save the generated invitation image.');
                    }

                    $record->update(['status' => 'completed', 'file_path' => $relativePath]);
                    $run->increment('completed_guests');

                    return true;
                });

                if (! $completed) {
                    $disk->delete($temporaryPath);
                }
            } catch (Throwable $exception) {
                $disk->delete($temporaryPath);
                throw $exception;
            }
        });
    }

    public function failed(Throwable $exception): void
    {
        DB::transaction(function () use ($exception): void {
            $run = InvitationGenerationRun::query()->whereKey($this->runId)->lockForUpdate()->first();
            if ($run === null || ! in_array($run->status, InvitationGenerationRun::ACTIVE_STATUSES, true)) {
                return;
            }

            $record = GeneratedInvitation::query()
                ->where('invitation_generation_run_id', $this->runId)
                ->where('guest_id', $this->guestId)
                ->lockForUpdate()
                ->first();
            if ($record === null || in_array($record->status, ['completed', 'failed'], true)) {
                return;
            }

            $record->update(['status' => 'failed', 'error_message' => $exception->getMessage()]);
            $run->increment('failed_guests');
            $run->update([
                'status' => 'failed',
                'error_message' => 'One or more invitations could not be rendered.',
            ]);
        });
    }
}
