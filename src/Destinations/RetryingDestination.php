<?php

declare(strict_types=1);

namespace Backkeep\Destinations;

use Backkeep\Contracts\Destination;

/**
 * Retries a destination that fails for a moment.
 *
 * A dropped connection to an object store is the most common reason a backup
 * lands in one place and not the other. Three attempts with a growing pause
 * costs a few seconds and saves the copy.
 */
final class RetryingDestination implements Destination
{
    public function __construct(
        private readonly Destination $inner,
        private readonly int $attempts = 3,
        private readonly int $sleepMilliseconds = 500,
    ) {}

    public function name(): string
    {
        return $this->inner->name();
    }

    public function put(string $localPath, string $remoteName): string
    {
        $attempt = 0;
        $lastError = null;

        while ($attempt < max(1, $this->attempts)) {
            $attempt++;

            try {
                return $this->inner->put($localPath, $remoteName);
            } catch (\Throwable $exception) {
                $lastError = $exception;

                if ($attempt < $this->attempts) {
                    usleep($this->sleepMilliseconds * 1000 * $attempt);
                }
            }
        }

        // The loop runs at least once and returns on success, so the last
        // error is what is left to report.
        throw $lastError;
    }

    public function delete(string $remoteName): bool
    {
        return $this->inner->delete($remoteName);
    }

    public function exists(string $remoteName): bool
    {
        return $this->inner->exists($remoteName);
    }

    public function size(string $remoteName): ?int
    {
        return $this->inner->size($remoteName);
    }

    public function location(string $remoteName): string
    {
        return $this->inner->location($remoteName);
    }

    public function copyTo(string $remoteName, string $targetPath): void
    {
        $this->inner->copyTo($remoteName, $targetPath);
    }

    public function downloadUrl(string $remoteName): ?string
    {
        return $this->inner->downloadUrl($remoteName);
    }
}
