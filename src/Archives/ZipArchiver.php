<?php

declare(strict_types=1);

namespace Backkeep\Archives;

use Backkeep\Contracts\Archiver;
use Backkeep\Exceptions\BackupFailedException;
use Backkeep\Support\PathResolver;

/**
 * Zip archives through PHP's own zip extension, which every shared host has.
 */
final class ZipArchiver implements Archiver
{
    public function __construct(private readonly PathResolver $paths) {}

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

                    if ($zip->addFile($filePath, $this->directoryEntryName($absolute, $filePath)) === false) {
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

        // Unpacking into a full disk leaves half a tree behind and the
        // restore has already replaced the database by then. The sizes in the
        // archive are known before a byte is written, so ask first.
        $needed = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);

            if (is_array($stat)) {
                $needed += (int) $stat['size'];
            }
        }

        $spaceDirectory = is_dir($targetDirectory) ? $targetDirectory : dirname($targetDirectory);
        $free = @disk_free_space($spaceDirectory);

        if (self::shortfall($needed, $free === false ? false : (int) $free) > 0) {
            $zip->close();

            throw new BackupFailedException(sprintf(
                'The archive needs %s to unpack and [%s] has %s free. Nothing was extracted.',
                self::bytes($needed),
                $targetDirectory,
                self::bytes($free === false ? 0 : (int) $free),
            ));
        }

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

                $directory = dirname($target.'/'.$name);

                if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
                    throw new BackupFailedException(sprintf('Could not create [%s] while restoring.', $directory));
                }

                $stream = $zip->getStream($name);

                if ($stream === false) {
                    throw new BackupFailedException(sprintf('Could not read [%s] from the archive.', $name));
                }

                $destination = $target.'/'.$name;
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
     * How many bytes short the target is, leaving a margin so the restore is
     * not the thing that fills the disk to the last block.
     */
    private static function shortfall(int $needed, int|false $free): int
    {
        if ($free === false || $needed <= 0) {
            return 0;
        }

        $margin = 16 * 1024 * 1024;

        return $needed + $margin - $free;
    }

    private static function bytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024 * 1024) {
            return round($bytes / (1024 * 1024 * 1024), 1).' GB';
        }

        if ($bytes >= 1024 * 1024) {
            return round($bytes / (1024 * 1024), 1).' MB';
        }

        return round($bytes / 1024, 1).' KB';
    }

    /**
     * @param  list<string>  $exclude
     */
    private function excluded(string $path, array $exclude): bool
    {
        if ($exclude === []) {
            return false;
        }

        $normalised = '/'.trim(str_replace('\\', '/', $path), '/').'/';

        foreach ($exclude as $segment) {
            $segment = trim(str_replace('\\', '/', $segment), '/');

            if ($segment !== '' && str_contains($normalised, '/'.$segment.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The name a single file gets inside the archive.
     *
     * A file under the application root keeps its relative path, which is what
     * makes a restore land back in the right places. A file outside it, such as
     * a database dump written to a temporary folder, is stored under its own
     * name rather than the absolute path it happens to live at.
     */
    private function archiveName(string $absolute): string
    {
        $display = $this->paths->display($absolute);

        if ($this->paths->isAbsolute($display)) {
            return basename($absolute);
        }

        $display = ltrim(str_replace('\\', '/', $display), '/');

        return $display === '' ? basename($absolute) : $display;
    }

    /**
     * The name one file of a directory tree gets inside the archive: the
     * directory's own relative path when it sits under the application root,
     * its folder name otherwise.
     */
    private function directoryEntryName(string $root, string $filePath): string
    {
        $display = $this->paths->display($root);

        $prefix = $this->paths->isAbsolute($display)
            ? basename($root)
            : ltrim(str_replace('\\', '/', $display), '/');

        $root = rtrim(str_replace('\\', '/', $root), '/');
        $relative = ltrim(substr(str_replace('\\', '/', $filePath), strlen($root)), '/');

        return $prefix === '' ? $relative : $prefix.'/'.$relative;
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
