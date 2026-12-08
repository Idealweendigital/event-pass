<?php

namespace App\Jobs;

use App\Models\InvitationGenerationRun;
use App\Services\InvitationZipService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class FinalizeInvitationZip implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $runId)
    {
        $this->onConnection('database');
        $this->onQueue((string) config('invitations.queue'));
    }

    public function handle(InvitationZipService $zipService): void
    {
        $run = InvitationGenerationRun::query()->findOrFail($this->runId);

        if ($run->status === 'completed' && $run->zip_path !== null && Storage::disk('local')->exists($run->zip_path)) {
            return;
        }

        if ($run->status === 'failed' || $run->completed_guests !== $run->total_guests || $run->invitations()->where('status', '!=', 'completed')->exists()) {
            throw new RuntimeException('The invitation ZIP cannot be finalized before every guest invitation succeeds.');
        }

        $run->update(['status' => 'finalizing', 'finalization_started_at' => now()]);
        $zipPath = $zipService->create($run);
        $run->update(['status' => 'completed', 'zip_path' => $zipPath]);
    }

    public function failed(Throwable $exception): void
    {
        InvitationGenerationRun::query()->whereKey($this->runId)->update([
            'status' => 'failed',
            'error_message' => $exception->getMessage(),
        ]);
    }
}
