<?php

namespace App\Services;

use Closure;
use RuntimeException;

class InvitationGenerationFileLock
{
    public function withSharedLock(int $runId, Closure $callback): mixed
    {
        return $this->withLock($runId, LOCK_SH, $callback);
    }

    public function withExclusiveLock(int $runId, Closure $callback): mixed
    {
        return $this->withLock($runId, LOCK_EX, $callback);
    }

    private function withLock(int $runId, int $operation, Closure $callback): mixed
    {
        $directory = storage_path('framework/cache/invitation-generation-locks');
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('Unable to create invitation generation lock directory.');
        }

        $handle = fopen($directory.'/run-'.$runId.'.lock', 'c');
        if ($handle === false) {
            throw new RuntimeException('Unable to open invitation generation lock.');
        }

        try {
            if (! flock($handle, $operation)) {
                throw new RuntimeException('Unable to acquire invitation generation lock.');
            }

            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
