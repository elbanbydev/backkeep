<?php

declare(strict_types=1);

namespace Hifz\Destinations;

use Hifz\Contracts\Destination;
use Hifz\Exceptions\DestinationException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;

/**
 * Any Laravel filesystem disk, local or remote (s3, spaces, r2, b2, ftp...).
 */
final class FilesystemDestination implements Destination
{
    public function __construct(
        private readonly FilesystemManager $filesystems,
        private readonly string $diskName,
        private readonly string $directory,
        private readonly string $label = 'disk',
        private readonly int $temporaryUrlMinutes = 0,
    ) {
    }

    public function name(): string
    {
        return $this->label;
    }

    public function put(string $localPath, string $remoteName): string
    {
        $stream = @fopen($localPath, 'rb');

        if ($stream === false) {
            throw new DestinationException(sprintf('Could not open the backup artifact [%s].', $localPath));
        }

        try {
            $stored = $this->disk()->put($this->remotePath($remoteName), $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($stored === false) {
            throw new DestinationException(sprintf('Disk [%s] refused the backup upload.', $this->diskName));
        }

        return $this->remotePath($remoteName);
    }

    public function delete(string $remoteName): bool
    {
        return $this->disk()->delete($this->remotePath($remoteName));
    }

    public function exists(string $remoteName): bool
    {
        return $this->disk()->exists($this->remotePath($remoteName));
    }

    public function size(string $remoteName): ?int
    {
        try {
            return $this->disk()->size($this->remotePath($remoteName));
        } catch (\Throwable) {
            return null;
        }
    }

    public function location(string $remoteName): string
    {
        return $this->diskName . ':' . $this->remotePath($remoteName);
    }

    public function copyTo(string $remoteName, string $targetPath): void
    {
        $stream = $this->disk()->readStream($this->remotePath($remoteName));

        if ($stream === null) {
            throw new DestinationException(sprintf('The backup [%s] is not on disk [%s].', $remoteName, $this->diskName));
        }

        $out = @fopen($targetPath, 'wb');

        if ($out === false) {
            if (is_resource($stream)) {
                fclose($stream);
            }

            throw new DestinationException(sprintf('Could not create [%s].', $targetPath));
        }

        try {
            stream_copy_to_stream($stream, $out);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            fclose($out);
        }
    }

    public function downloadUrl(string $remoteName): ?string
    {
        if ($this->temporaryUrlMinutes <= 0) {
            return null;
        }

        try {
            return $this->disk()->temporaryUrl(
                $this->remotePath($remoteName),
                now()->addMinutes($this->temporaryUrlMinutes),
            );
        } catch (\Throwable) {
            return null;
        }
    }

    private function remotePath(string $remoteName): string
    {
        $directory = trim($this->directory, '/');

        return $directory === '' ? $remoteName : $directory . '/' . $remoteName;
    }

    private function disk(): Filesystem
    {
        return $this->filesystems->disk($this->diskName);
    }
}
