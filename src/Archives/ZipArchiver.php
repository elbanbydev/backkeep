<?php

declare(strict_types=1);

namespace Hifz\Archives;

use Hifz\Contracts\Archiver;
use Hifz\Exceptions\BackupFailedException;
use Hifz\Support\PathResolver;

/**
 * Zip archives through PHP's own zip extension, which every shared host has.
 */
final class ZipArchiver implements Archiver
{
    public function __construct(private readonly PathResolver $paths)
    {
    }

    public function archive(array $paths, string $targetZip, array $exclude = [], bool $followLinks = false): array
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new BackupFailedException('The zip extension is not installed, so files cannot be archived.');
        }

        $zip = new \ZipArchive;

        if ($zip->open($targetZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new BackupFailedException(sprintf('Could not create the archive [%s].', $targetZip));
        }

        $files = 0;
        $entries = 0;

        try {
            foreach ($paths as $path) {
                $absolute = $this->paths->absolute($path);

                if (is_file($absolute)) {
                    if ($this->excluded($absolute, $exclude)) {
                        continue;
                    }

                    if ($zip->addFile($absolute, $this->archiveName($absolute)) === false) {
                        throw new BackupFailedException(sprintf('Could not add [%s] to the archive.', $absolute));
                    }

                    $files++;
                    $entries++;

                    continue;
                }

                if (! is_dir($absolute)) {
                    continue;
                }

                $flags = \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO;

                if ($followLinks) {
                    $flags |= \FilesystemIterator::FOLLOW_SYMLINKS;
                }

                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($absolute, $flags),
                    \RecursiveIteratorIterator::LEAVES_ONLY,
                    \RecursiveIteratorIterator::CATCH_GET_CHILD,
                );

                foreach ($iterator as $file) {
                    if (! $file instanceof \SplFileInfo || ! $file->isFile()) {
                        continue;
                    }

                    $filePath = $file->getPathname();

                    if (! $followLinks && $file->isLink()) {
                        continue;
                    }

                    if ($this->excluded($filePath, $exclude)) {
                        continue;
                    }

                    if ($zip->addFile($filePath, $this->archiveName($filePath)) === false) {
                        continue;
                    }

                    $files++;
                    $entries++;
                }
            }

            if ($entries === 0) {
                // An empty archive is not a backup. Say so instead of storing
                // a file that restores to nothing.
                throw new BackupFailedException(
                    'Nothing matched the configured paths, so there was nothing to archive.',
                );
            }
        } finally {
            $zip->close();
        }

        return ['files' => $files, 'entries' => $entries];
    }

    public function extract(string $zipPath, string $targetDirectory): int
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new BackupFailedException('The zip extension is not installed, so files cannot be restored.');
        }

        $zip = new \ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw new BackupFailedException(sprintf('Could not open the archive [%s].', $zipPath));
        }

        $target = rtrim($targetDirectory, '/');
        $extracted = 0;

        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);

                if ($name === false) {
                    continue;
                }

                if (! $this->isSafeEntry($name)) {
                    throw new BackupFailedException(sprintf(
                        'The archive contains an unsafe path [%s]; refusing to extract it.',
                        $name,
                    ));
                }

                if (str_ends_with($name, '/')) {
                    continue;
                }

                $directory = dirname($target . '/' . $name);

                if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
                    throw new BackupFailedException(sprintf('Could not create [%s] while restoring.', $directory));
                }

                $stream = $zip->getStream($name);

                if ($stream === false) {
                    throw new BackupFailedException(sprintf('Could not read [%s] from the archive.', $name));
                }

                $destination = $target . '/' . $name;
                $out = @fopen($destination, 'wb');

                if ($out === false) {
                    fclose($stream);

                    throw new BackupFailedException(sprintf('Could not write [%s] while restoring.', $destination));
                }

                stream_copy_to_stream($stream, $out);
                fclose($stream);
                fclose($out);

                $extracted++;
            }
        } finally {
            $zip->close();
        }

        return $extracted;
    }

    /**
     * @param list<string> $exclude
     */
    private function excluded(string $path, array $exclude): bool
    {
        if ($exclude === []) {
            return false;
        }

        $normalised = '/' . trim(str_replace('\\', '/', $path), '/') . '/';

        foreach ($exclude as $segment) {
            $segment = trim(str_replace('\\', '/', $segment), '/');

            if ($segment !== '' && str_contains($normalised, '/' . $segment . '/')) {
                return true;
            }
        }

        return false;
    }

    private function archiveName(string $absolute): string
    {
        $display = ltrim(str_replace('\\', '/', $this->paths->display($absolute)), '/');

        return $display === '' ? basename($absolute) : $display;
    }

    private function isSafeEntry(string $name): bool
    {
        if (str_starts_with($name, '/') || str_starts_with($name, '\\')) {
            return false;
        }

        if (preg_match('/^[A-Za-z]:/', $name) === 1) {
            return false;
        }

        foreach (explode('/', str_replace('\\', '/', $name)) as $segment) {
            if ($segment === '..') {
                return false;
            }
        }

        return true;
    }
}
