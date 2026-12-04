<?php

declare(strict_types=1);

namespace Backkeep\Support;

use Backkeep\Exceptions\RestoreFailedException;

/**
 * Copies an extracted backup tree back over the application.
 */
final class FileTree
{
    /**
     * @param  list<string>  $skip  file names to leave behind (the SQL dump, usually)
     */
    public static function copy(string $from, string $to, array $skip = []): int
    {
        if (! is_dir($from)) {
            throw new RestoreFailedException(sprintf('There is nothing to restore in [%s].', $from));
        }

        if (! is_dir($to) && ! @mkdir($to, 0775, true) && ! is_dir($to)) {
            throw new RestoreFailedException(sprintf('Could not create [%s].', $to));
        }

        $copied = 0;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            if (! $item instanceof \SplFileInfo) {
                continue;
            }

            $relative = ltrim(substr($item->getPathname(), strlen($from)), '/');
            $target = rtrim($to, '/').'/'.$relative;

            if ($item->isDir()) {
                if (! is_dir($target) && ! @mkdir($target, 0775, true) && ! is_dir($target)) {
                    throw new RestoreFailedException(sprintf('Could not create [%s].', $target));
                }

                continue;
            }

            if (in_array($item->getFilename(), $skip, true)) {
                continue;
            }

            $directory = dirname($target);

            if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
                throw new RestoreFailedException(sprintf('Could not create [%s].', $directory));
            }

            if (! @copy($item->getPathname(), $target)) {
                throw new RestoreFailedException(sprintf('Could not write [%s].', $target));
            }

            $copied++;
        }

        return $copied;
    }
}
