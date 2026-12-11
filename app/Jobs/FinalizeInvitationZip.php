<?php

namespace App\Jobs;

use App\Models\InvitationGenerationRun;
use App\Services\InvitationZipService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class FinalizeInvitationZip implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public string $runMarker;

    public function __construct(public int $runId)
    {
        $this->runMarker = 'invitation-finalizer-run-'.$runId.'-end';
        $this->onConnection('database');
        $this->onQueue((string) config('invitations.queue'));
        $this->afterCommit();
    }

    public function handle(InvitationZipService $zipService): void
    {
        DB::transaction(function () use ($zipService): void {
            $run = InvitationGenerationRun::query()->whereKey($this->runId)->lockForUpdate()->firstOrFail();

            if ($run->status === 'cancelled') {
                return;
            }

            if ($run->status === 'completed' && $run->zip_path !== null && Storage::disk('local')->exists($run->zip_path)) {
                return;
            }

            if ($run->status === 'failed' || $run->completed_guests !== $run->total_guests || $run->invitations()->where('status', '!=', 'completed')->exists()) {
                throw new RuntimeException('The invitation ZIP cannot be finalized before every guest invitation succeeds.');
            }

            $run->update(['status' => 'finalizing', 'finalization_started_at' => now()]);
            $zipPath = $zipService->create($run);
            $run->update(['status' => 'completed', 'zip_path' => $zipPath]);
        });
    }

    public function failed(Throwable $exception): void
    {
        DB::transaction(function () use ($exception): void {
            $run = InvitationGenerationRun::query()->whereKey($this->runId)->lockForUpdate()->first();
            if ($run === null || ! in_array($run->status, InvitationGenerationRun::ACTIVE_STATUSES, true)) {
                return;
            }

            $run->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
            ]);
        });
    }
}
