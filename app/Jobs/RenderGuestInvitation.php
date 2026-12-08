<?php

namespace App\Jobs;

use App\Models\EventInvitationDesign;
use App\Models\GeneratedInvitation;
use App\Models\Guest;
use App\Models\InvitationGenerationRun;
use App\Services\InvitationRenderer;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RenderGuestInvitation implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout;

    public function __construct(public int $runId, public int $guestId)
    {
        $this->onQueue((string) config('invitations.queue'));
        $this->timeout = (int) config('invitations.job_timeout');
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(InvitationRenderer $renderer): void
    {
        $record = GeneratedInvitation::query()
            ->where('invitation_generation_run_id', $this->runId)
            ->where('guest_id', $this->guestId)
            ->firstOrFail();
        $disk = Storage::disk('local');

        if ($record->status === 'completed' && $record->file_path !== null && $disk->exists($record->file_path)) {
            return;
        }

        $run = InvitationGenerationRun::query()->findOrFail($this->runId);
        $guest = Guest::query()->findOrFail($this->guestId);
        $relativePath = sprintf('events/%d/invitation-runs/%d/guests/%s.png', $run->event_id, $run->id, $guest->uuid);
        $absolutePath = $disk->path($relativePath);
        $design = new EventInvitationDesign([
            'template_path' => $run->template_path,
            'template_width' => $run->template_width,
            'template_height' => $run->template_height,
            'configuration' => $run->configuration,
        ]);

        $disk->makeDirectory(dirname($relativePath));
        $claimed = GeneratedInvitation::query()
            ->whereKey($record->id)
            ->whereNotIn('status', ['completed', 'failed'])
            ->update(['status' => 'processing', 'error_message' => null]);
        if ($claimed !== 1) {
            return;
        }

        $renderer->render($design, $guest, $absolutePath);

        DB::transaction(function () use ($record, $run, $relativePath): void {
            $updated = GeneratedInvitation::query()
                ->whereKey($record->id)
                ->where('status', 'processing')
                ->update(['status' => 'completed', 'file_path' => $relativePath]);

            if ($updated === 1) {
                InvitationGenerationRun::query()->whereKey($run->id)->increment('completed_guests');
            }
        });
    }

    public function failed(Throwable $exception): void
    {
        $record = GeneratedInvitation::query()
            ->where('invitation_generation_run_id', $this->runId)
            ->where('guest_id', $this->guestId)
            ->first();

        if ($record === null || $record->status === 'completed' || $record->status === 'failed') {
            return;
        }

        DB::transaction(function () use ($record, $exception): void {
            $updated = GeneratedInvitation::query()
                ->whereKey($record->id)
                ->whereNotIn('status', ['completed', 'failed'])
                ->update(['status' => 'failed', 'error_message' => $exception->getMessage()]);

            if ($updated === 1) {
                InvitationGenerationRun::query()->whereKey($this->runId)->update([
                    'status' => 'failed',
                    'failed_guests' => DB::raw('failed_guests + 1'),
                    'error_message' => 'One or more invitations could not be rendered.',
                ]);
            }
        });
    }
}
