<?php

declare(strict_types=1);

namespace Backkeep\Destinations;

use Backkeep\Contracts\Destination;
use Backkeep\Exceptions\DestinationException;

final class LocalDestination implements Destination
{
    public function __construct(
        private readonly string $path,
        private readonly ?string $secondaryPath = null,
    ) {}

    public function name(): string
    {
        return 'local';
    }

    public function put(string $localPath, string $remoteName): string
    {
        $target = $this->path.DIRECTORY_SEPARATOR.$remoteName;
        $this->ensureDirectory($this->path);
        $this->copy($localPath, $target);

        if ($this->secondaryPath !== null && $this->secondaryPath !== '') {
            $this->ensureDirectory($this->secondaryPath);
            $this->copy($target, $this->secondaryPath.DIRECTORY_SEPARATOR.$remoteName);
        }

        return $target;
    }

    public function delete(string $remoteName): bool
    {
        $target = $this->path.DIRECTORY_SEPARATOR.$remoteName;
        $deleted = true;

        if (is_file($target)) {
            $deleted = @unlink($target);
        }

        if ($this->secondaryPath !== null && $this->secondaryPath !== '') {
            $secondary = $this->secondaryPath.DIRECTORY_SEPARATOR.$remoteName;
            if (is_file($secondary)) {
                $deleted = @unlink($secondary) && $deleted;
            }
        }

        return $deleted;
    }

    public function exists(string $remoteName): bool
    {
        return is_file($this->path.DIRECTORY_SEPARATOR.$remoteName);
    }

    public function size(string $remoteName): ?int
    {
        $target = $this->path.DIRECTORY_SEPARATOR.$remoteName;
        $size = is_file($target) ? filesize($target) : false;

        return $size === false ? null : $size;
    }

    public function location(string $remoteName): string
    {
        $location = $this->path.DIRECTORY_SEPARATOR.$remoteName;

        if ($this->secondaryPath !== null && $this->secondaryPath !== '') {
            $location .= ' (+ copy in '.$this->secondaryPath.')';
        }

        return $location;
    }

    public function copyTo(string $remoteName, string $targetPath): void
    {
        $source = $this->path.DIRECTORY_SEPARATOR.$remoteName;

        if (! is_file($source)) {
            throw new DestinationException(sprintf('The backup [%s] is not in [%s].', $remoteName, $this->path));
        }

        $this->copy($source, $targetPath);
    }

    public function downloadUrl(string $remoteName): ?string
    {
        return null;
    }

    public function secondaryPath(): ?string
    {
        return $this->secondaryPath;
    }

    private function ensureDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }

        if (! @mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new DestinationException(sprintf('Could not create backup directory [%s].', $directory));
        }
    }

    /**
     * Copy through a temporary name, flush it to the disk and only then make
     * it visible under its real name.
     *
     * A copy straight to the final name leaves a file that looks like a
     * backup when the process or the machine dies halfway through, and a
     * backup sitting in the page cache is not on the disk yet. Both are
     * reported as a stored backup otherwise.
     */
    private function copy(string $from, string $to): void
    {
        if (! is_file($from)) {
            throw new DestinationException(sprintf('Backup artifact [%s] is missing.', $from));
        }

        $temporary = $to.'.part-'.bin2hex(random_bytes(4));

        if (! @copy($from, $temporary)) {
            @unlink($temporary);

            throw new DestinationException(sprintf('Could not copy the backup to [%s]. Check the folder permissions.', $to));
        }

        @chmod($temporary, 0640);

        $handle = @fopen($temporary, 'r+b');

        if ($handle === false) {
            @unlink($temporary);

            throw new DestinationException(sprintf('Could not reopen the copy at [%s] to flush it.', $temporary));
        }

        fflush($handle);

        if (function_exists('fsync')) {
            @fsync($handle);
        }

        fclose($handle);

        if (! @rename($temporary, $to)) {
            @unlink($temporary);

            throw new DestinationException(sprintf('Could not move the backup into place at [%s].', $to));
        }
    }
}
