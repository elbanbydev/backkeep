<?php

declare(strict_types=1);

namespace Hifz\Support;

/**
 * A fingerprint of every file a backup covers: relative path, size, mtime and
 * SHA-256.
 *
 * Compare two of these and you know exactly what changed since the last
 * backup, which is the whole basis of an incremental archive.
 */
final class FileManifest
{
    /**
     * @param  list<string>  $paths  absolute paths
     * @param  list<string>  $exclude  path segments
     * @return array<string, array{size:int, mtime:int, sha256:string}>
     */
    public static function build(array $paths, array $exclude = []): array
    {
        $manifest = [];

        foreach ($paths as $path) {
            if (is_file($path)) {
                $entry = self::entry($path);

                if ($entry !== null) {
                    $manifest[basename($path)] = $entry;
                }

                continue;
            }

            if (! is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if (! $file instanceof \SplFileInfo || ! $file->isFile()) {
                    continue;
                }

                if (self::excluded($file->getPathname(), $exclude)) {
                    continue;
                }

                $entry = self::entry($file->getPathname());

                if ($entry === null) {
                    continue;
                }

                $manifest[self::key($file->getPathname())] = $entry;
            }
        }

        ksort($manifest);

        return $manifest;
    }

    /**
     * @param  array<string, array{size:int, mtime:int, sha256:string}>  $previous
     * @param  array<string, array{size:int, mtime:int, sha256:string}>  $current
     * @return array{changed:list<string>, deleted:list<string>}
     */
    public static function diff(array $previous, array $current): array
    {
        $changed = [];

        foreach ($current as $path => $entry) {
            if (! isset($previous[$path]) || $previous[$path]['sha256'] !== $entry['sha256']) {
                $changed[] = $path;
            }
        }

        $deleted = array_values(array_diff(array_keys($previous), array_keys($current)));

        return ['changed' => $changed, 'deleted' => $deleted];
    }

    /**
     * @return array{size:int, mtime:int, sha256:string}|null
     */
    private static function entry(string $path): ?array
    {
        $hash = @hash_file('sha256', $path);

        if ($hash === false) {
            return null;
        }

        $size = @filesize($path);
        $mtime = @filemtime($path);

        return [
            'size' => $size === false ? 0 : $size,
            'mtime' => $mtime === false ? 0 : $mtime,
            'sha256' => $hash,
        ];
    }

    private static function key(string $absolute): string
    {
        return ltrim(str_replace('\\', '/', $absolute), '/');
    }

    /**
     * @param  list<string>  $exclude
     */
    private static function excluded(string $path, array $exclude): bool
    {
        $normalised = '/'.trim(str_replace('\\', '/', $path), '/').'/';

        foreach ($exclude as $segment) {
            $segment = trim($segment, '/');

            if ($segment !== '' && str_contains($normalised, '/'.$segment.'/')) {
                return true;
            }
        }

        return false;
    }
}
