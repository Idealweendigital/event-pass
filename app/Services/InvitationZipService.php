<?php

namespace App\Services;

use App\Models\InvitationGenerationRun;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class InvitationZipService
{
    public function create(InvitationGenerationRun $run): string
    {
        $disk = Storage::disk('local');
        $relativePath = sprintf('events/%d/invitation-runs/%d/invitations.zip', $run->event_id, $run->id);
        $temporaryPath = $disk->path($relativePath.'.part');
        $zipPath = $disk->path($relativePath);

        $directory = dirname($temporaryPath);
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('Unable to create the invitation ZIP directory.');
        }

        $archive = new ZipArchive;
        if ($archive->open($temporaryPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create the invitation ZIP archive.');
        }

        $closed = false;
        $addedInvitations = 0;
        $sequence = 0;

        try {
            $run->invitations()->with('guest:id,first_name,last_name')->where('status', 'completed')->lazyById(100)->each(function ($invitation) use ($archive, $disk, &$addedInvitations, &$sequence): void {
                if ($invitation->file_path === null || ! $disk->exists($invitation->file_path)) {
                    throw new RuntimeException('A generated invitation file is missing.');
                }

                if ($invitation->guest === null) {
                    throw new RuntimeException('A generated invitation guest is missing.');
                }

                $guestName = trim((string) $invitation->guest->first_name.' '.(string) $invitation->guest->last_name);
                $filename = preg_replace('/[<>:"\/\\\\|?*\x00-\x1F]/', '_', (++$sequence).' - '.$guestName.'.png');

                if (! $archive->addFile($disk->path($invitation->file_path), 'invitations/'.$filename)) {
                    throw new RuntimeException('Unable to add a generated invitation to the ZIP archive.');
                }

                $addedInvitations++;
            });
            if ($addedInvitations !== $run->total_guests) {
                throw new RuntimeException('The invitation ZIP does not contain every guest image.');
            }

            $closed = $archive->close();
            if (! $closed) {
                throw new RuntimeException('Unable to finalize the invitation ZIP archive.');
            }
        } finally {
            if (! $closed) {
                $archive->close();
            }
        }

        if ($disk->exists($relativePath) && ! $disk->delete($relativePath)) {
            throw new RuntimeException('Unable to replace the existing invitation ZIP archive.');
        }

        if (! rename($temporaryPath, $zipPath)) {
            throw new RuntimeException('Unable to finalize the invitation ZIP archive.');
        }

        return $relativePath;
    }
}
