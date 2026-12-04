<?php

declare(strict_types=1);

namespace Backkeep\Support;

use Backkeep\Contracts\Archiver;
use Backkeep\Database\DumperFactory;
use Backkeep\Exceptions\RestoreFailedException;
use Illuminate\Contracts\Config\Repository;

/**
 * The copy of the live state taken before a restore, kept somewhere the rest
 * of the package never touches.
 *
 * It is a full backup on its own: the database dump and every configured file
 * in one archive, written straight into the protected directory rather than
 * into a destination. That is deliberate. Destinations are what retention,
 * backkeep:clean and a restore delete from; a protected copy has to survive all
 * three, so it lives outside them, with a sidecar file that describes it.
 *
 * Deleting one is a person's decision, never the package's.
 */
final class ProtectedCopy
{
    public function __construct(
        private readonly Repository $config,
        private readonly DumperFactory $dumpers,
        private readonly Archiver $archiver,
        private readonly PathResolver $paths,
    ) {}

    public function directory(): string
    {
        $configured = $this->config->get('backkeep.restore.safety_path');

        if (is_string($configured) && trim($configured) !== '') {
            return rtrim(trim($configured), '/');
        }

        return rtrim(storage_path('backkeep-protected'), '/');
    }

    /**
     * Take the copy. Throws when it cannot be taken: a restore that has no way
     * back is not allowed to start.
     *
     * @return array{name:string, path:string, size:int, created_at:string, files:int, statements:int, reason:string, checksum:string}
     */
    public function create(string $reason = 'pre-restore', ?int $restoreBackupId = null): array
    {
        $directory = $this->directory();

        if (! is_dir($directory) && ! @mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new RestoreFailedException(sprintf(
                'Could not create the protected directory [%s]. Point backkeep.restore.safety_path somewhere writable.',
                $directory,
            ));
        }

        if (! is_writable($directory)) {
            throw new RestoreFailedException(sprintf('The protected directory [%s] is not writable.', $directory));
        }

        $name = $this->freeName($directory);
        $workDirectory = rtrim(sys_get_temp_dir(), '/').'/backkeep-protected-'.bin2hex(random_bytes(6));

        if (! @mkdir($workDirectory, 0700, true) && ! is_dir($workDirectory)) {
            throw new RestoreFailedException('Could not create a working directory for the protected copy.');
        }

        try {
            $dumpPath = $workDirectory.'/database.sql';
            $statements = $this->dumpers->make()->dump($dumpPath);

            $sources = [$dumpPath];
            $sources = array_merge($sources, $this->filePaths());

            $target = $directory.'/'.$name.'.zip';
            $result = $this->archiver->archive(
                $sources,
                $target,
                $this->exclude(),
                (bool) $this->config->get('backkeep.files.follow_links', false),
            );

            $size = filesize($target);
            $meta = [
                'name' => $name,
                'path' => $target,
                'size' => $size === false ? 0 : $size,
                'checksum' => (string) hash_file('sha256', $target),
                'created_at' => date('c'),
                'files' => $result['files'],
                'statements' => $statements,
                'reason' => $reason,
                'restore_backup_id' => $restoreBackupId,
            ];

            $encoded = json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

            if ($encoded === false || @file_put_contents($directory.'/'.$name.'.json', $encoded."\n") === false) {
                throw new RestoreFailedException('The protected copy was written but its description was not.');
            }

            @chmod($directory.'/'.$name.'.json', 0640);

            // Read-only from here on: nothing in the package writes to it
            // again, and a mistaken write fails instead of corrupting it.
            @chmod($target, 0640);

            return $meta;
        } finally {
            $this->removeDirectory($workDirectory);
        }
    }

    /**
     * @return list<array{name:string, path:string, size:int, created_at:string, files:int, statements:int, reason:string, checksum:string}>
     */
    public function all(): array
    {
        $directory = $this->directory();

        if (! is_dir($directory)) {
            return [];
        }

        $copies = [];

        foreach (glob($directory.'/*.json') ?: [] as $sidecar) {
            $meta = $this->read($sidecar);

            if ($meta !== null) {
                $copies[] = $meta;
            }
        }

        usort($copies, static fn (array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));

        return $copies;
    }

    /**
     * @return array{name:string, path:string, size:int, created_at:string, files:int, statements:int, reason:string, checksum:string}|null
     */
    public function find(string $name): ?array
    {
        $sidecar = $this->directory().'/'.basename($name).'.json';

        return is_file($sidecar) ? $this->read($sidecar) : null;
    }

    /**
     * A throwaway copy of the protected archive, for one recovery attempt.
     * The original is only ever read.
     */
    public function workingCopy(string $name, string $targetDirectory): string
    {
        $meta = $this->find($name);

        if ($meta === null || ! is_file($meta['path'])) {
            throw new RestoreFailedException(sprintf(
                'The protected copy [%s] is no longer in [%s].',
                $name,
                $this->directory(),
            ));
        }

        if (! is_dir($targetDirectory) && ! @mkdir($targetDirectory, 0775, true) && ! is_dir($targetDirectory)) {
            throw new RestoreFailedException(sprintf('Could not create [%s] for the working copy.', $targetDirectory));
        }

        $target = rtrim($targetDirectory, '/').'/'.$meta['name'].'.zip';

        if (! @copy($meta['path'], $target)) {
            throw new RestoreFailedException(sprintf('Could not read the protected copy [%s].', $meta['path']));
        }

        // Recovery from a damaged copy would replace live data with damage.
        if ($meta['checksum'] !== '' && ! hash_equals($meta['checksum'], (string) hash_file('sha256', $target))) {
            @unlink($target);

            throw new RestoreFailedException(sprintf(
                'The protected copy [%s] no longer matches the checksum taken when it was written. It is still in [%s]; nothing was restored from it.',
                $meta['name'],
                $this->directory(),
            ));
        }

        return $target;
    }

    /**
     * Delete one, because someone asked for it by name.
     */
    public function delete(string $name): bool
    {
        $meta = $this->find($name);

        if ($meta === null) {
            return false;
        }

        @chmod($meta['path'], 0640);
        @unlink($meta['path']);
        @unlink($this->directory().'/'.basename($name).'.json');

        return ! is_file($meta['path']);
    }

    private function freeName(string $directory): string
    {
        $base = 'backkeep-protected_'.date('Y-m-d_H-i-s');
        $name = $base;
        $counter = 2;

        while (is_file($directory.'/'.$name.'.zip')) {
            $name = $base.'_'.$counter;
            $counter++;
        }

        return $name;
    }

    /**
     * @return array{name:string, path:string, size:int, created_at:string, files:int, statements:int, reason:string, checksum:string}|null
     */
    private function read(string $sidecar): ?array
    {
        $raw = @file_get_contents($sidecar);

        if ($raw === false) {
            return null;
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded) || ! isset($decoded['name'], $decoded['path'])) {
            return null;
        }

        return [
            'name' => (string) $decoded['name'],
            'path' => (string) $decoded['path'],
            'size' => (int) ($decoded['size'] ?? 0),
            'created_at' => (string) ($decoded['created_at'] ?? ''),
            'files' => (int) ($decoded['files'] ?? 0),
            'statements' => (int) ($decoded['statements'] ?? 0),
            'reason' => (string) ($decoded['reason'] ?? ''),
            'checksum' => (string) ($decoded['checksum'] ?? ''),
        ];
    }

    /**
     * @return list<string>
     */
    private function filePaths(): array
    {
        $configured = $this->config->get('backkeep.files.include', []);
        $paths = [];

        if (is_string($configured)) {
            $configured = [$configured];
        }

        if (is_array($configured)) {
            foreach ($configured as $path) {
                if (is_string($path) && trim($path) !== '') {
                    $paths[] = $this->paths->absolute($path);
                }
            }
        }

        return $paths;
    }

    /**
     * @return list<string>
     */
    private function exclude(): array
    {
        $configured = $this->config->get('backkeep.files.exclude', []);
        $exclude = [];

        if (is_array($configured)) {
            foreach ($configured as $segment) {
                if (is_string($segment) && trim($segment) !== '') {
                    $exclude[] = trim($segment);
                }
            }
        }

        return $exclude;
    }

    private function removeDirectory(string $directory): void
    {
        if ($directory === '' || ! is_dir($directory)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            if (! $item instanceof \SplFileInfo) {
                continue;
            }

            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($directory);
    }
}
