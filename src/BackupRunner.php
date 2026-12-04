<?php

declare(strict_types=1);

namespace Hifz;

use Hifz\Contracts\Archiver;
use Hifz\Database\DumperFactory;
use Hifz\Destinations\DestinationResolver;
use Hifz\Enums\BackupStatus;
use Hifz\Enums\BackupType;
use Hifz\Events\BackupCompleted;
use Hifz\Events\BackupFailed;
use Hifz\Events\BackupStarted;
use Hifz\Exceptions\DestinationException;
use Hifz\Exceptions\HifzException;
use Hifz\Models\Backup;
use Hifz\Notifications\Notifier;
use Hifz\Support\ArtifactNamer;
use Hifz\Support\Encrypter;
use Hifz\Support\FileManifest;
use Hifz\Support\PathResolver;
use Hifz\Support\Retention;
use Illuminate\Contracts\Config\Repository;

/**
 * One backup, from the first row to the stored file.
 *
 * Everything that can go wrong is written down: the row becomes failed with
 * the error, the operation log keeps each step, and a destination that is
 * down does not take the backup with it as long as one other destination
 * accepted the file.
 */
final class BackupRunner
{
    public function __construct(
        private readonly Repository $config,
        private readonly DestinationResolver $destinations,
        private readonly DumperFactory $dumpers,
        private readonly Archiver $archiver,
        private readonly PathResolver $paths,
        private readonly Retention $retention,
        private readonly Notifier $notifier,
    ) {}

    public function run(BackupType $type, ?string $environment = null): Backup
    {
        if (! (bool) $this->config->get('hifz.enabled', true)) {
            throw new HifzException('Hifz is disabled. Set HIFZ_ENABLED=true to take backups.');
        }

        $environment = $this->environment($environment);
        $compressed = (bool) $this->config->get('hifz.archive.compression', true);
        $encrypted = (bool) $this->config->get('hifz.archive.encryption.enabled', false);

        $startedAt = now();
        $startedMicro = microtime(true);
        $artifact = $this->nameArtifact($type, $startedAt, $compressed, $encrypted);

        $backup = Backup::query()->create([
            'name' => $artifact['name'],
            'type' => $type->value,
            'status' => BackupStatus::Pending->value,
            'environment' => $environment,
            'started_at' => $startedAt,
        ]);

        $this->log($backup, 'start', 'info', sprintf(
            'Backup %s started: %s, environment %s.',
            $artifact['name'],
            $type->value,
            $environment,
        ));

        event(new BackupStarted($backup));

        $workDirectory = $this->workDirectory();

        try {
            $backup->forceFill(['status' => BackupStatus::Processing->value])->save();

            $plainName = $encrypted ? substr($artifact['file'], 0, -4) : $artifact['file'];
            $built = $this->buildArtifact($backup, $type, $workDirectory, $plainName, $encrypted);
            $localArtifact = $built['path'];

            [$destinationName, $location, $locations] = $this->store($backup, $localArtifact, $artifact['file']);

            $size = filesize($localArtifact);

            if ($built['manifest'] !== null) {
                $backup->forceFill([
                    'manifest' => $built['manifest'],
                    'base_backup_id' => $built['base_id'],
                ]);
            }

            $backup->forceFill([
                'status' => BackupStatus::Completed->value,
                'destination' => $destinationName,
                'path' => $location,
                'locations' => $locations,
                'size' => $size === false ? null : $size,
                'finished_at' => now(),
                'duration_ms' => (int) round((microtime(true) - $startedMicro) * 1000),
                'error' => null,
            ])->save();

            $this->log($backup, 'finish', 'info', sprintf(
                'Backup stored (%s) on %s.',
                $backup->humanSize(),
                $destinationName,
            ));

            event(new BackupCompleted($backup));
            $this->notifier->completed($backup);
            $this->pruneIfNeeded($backup);

            return $backup;
        } catch (\Throwable $exception) {
            $backup->forceFill([
                'status' => BackupStatus::Failed->value,
                'error' => mb_substr($exception->getMessage(), 0, 2000),
                'finished_at' => now(),
                'duration_ms' => (int) round((microtime(true) - $startedMicro) * 1000),
            ])->save();

            $this->log($backup, 'failed', 'error', $exception->getMessage());

            event(new BackupFailed($backup));
            $this->notifier->failed($backup);

            return $backup;
        } finally {
            $this->removeDirectory($workDirectory);
        }
    }

    /**
     * Names are unique in the table, and two backups can start inside the
     * same second, so a taken name gets a counter until it is free.
     *
     * @return array{name:string, file:string, extension:string}
     */
    private function nameArtifact(
        BackupType $type,
        \DateTimeInterface $startedAt,
        bool $compressed,
        bool $encrypted,
    ): array {
        $artifact = ArtifactNamer::for($type, $startedAt, $compressed, $encrypted);
        $counter = 2;

        while (Backup::query()->where('name', $artifact['name'])->exists()) {
            $artifact = ArtifactNamer::for($type, $startedAt, $compressed, $encrypted, (string) $counter);
            $counter++;
        }

        return $artifact;
    }

    /**
     * Build the file that will be stored.
     *
     * @return array{path:string, manifest:array<string, array{size:int, mtime:int, sha256:string}>|null, base_id:int|null}
     */
    private function buildArtifact(
        Backup $backup,
        BackupType $type,
        string $workDirectory,
        string $plainName,
        bool $encrypted,
    ): array {
        $plainPath = $workDirectory.'/'.$plainName;
        $sources = [];

        if ($type->includesDatabase()) {
            $dumpPath = $workDirectory.'/database.sql';
            $statements = $this->dumpers->make()->dump($dumpPath);

            $this->log($backup, 'database', 'info', sprintf('Database dumped: %d statements.', $statements), [
                'statements' => $statements,
            ]);

            $sources[] = $dumpPath;
        }

        $incremental = null;

        if ($type->includesFiles()) {
            $incremental = $this->incrementalSources($backup, $workDirectory);
            $sources = array_merge($sources, $incremental['sources']);
        }

        $compressed = (bool) $this->config->get('hifz.archive.compression', true);

        if ($type === BackupType::Database && ! $compressed) {
            if (! isset($sources[0]) || ! is_file($sources[0])) {
                throw new HifzException('The database dump was not written, so there is nothing to store.');
            }

            if (! @rename($sources[0], $plainPath) && ! @copy($sources[0], $plainPath)) {
                throw new HifzException(sprintf('Could not move the dump to [%s].', $plainPath));
            }

            $this->log($backup, 'archive', 'info', 'Stored the dump as a plain .sql file.');
        } else {
            $result = $this->archiver->archive(
                $sources,
                $plainPath,
                $this->exclude(),
                (bool) $this->config->get('hifz.files.follow_links', false),
            );

            $this->log($backup, 'archive', 'info', sprintf(
                'Archive written with %d files.',
                $result['files'],
            ), $result);
        }

        if (! $encrypted) {
            return [
                'path' => $plainPath,
                'manifest' => $incremental['manifest'] ?? null,
                'base_id' => $incremental['base_id'] ?? null,
            ];
        }

        $encryptedPath = $plainPath.'.enc';
        $key = (string) $this->config->get('hifz.archive.encryption.key', '');

        (new Encrypter($key))->encrypt($plainPath, $encryptedPath);
        @unlink($plainPath);

        $this->log($backup, 'encryption', 'info', 'Archive encrypted with AES-256-GCM.');

        return [
            'path' => $encryptedPath,
            'manifest' => $incremental['manifest'] ?? null,
            'base_id' => $incremental['base_id'] ?? null,
        ];
    }

    /**
     * @return array{0:string, 1:string, 2:array<string, string>}
     */
    private function store(Backup $backup, string $localArtifact, string $remoteName): array
    {
        $destinations = $this->destinations->all();

        if ($destinations === []) {
            throw new DestinationException(
                'No backup destination is enabled, so the backup has nowhere to go.',
            );
        }

        $locations = [];
        $failures = [];
        $primaryName = null;
        $primaryLocation = null;

        foreach ($destinations as $name => $destination) {
            try {
                $location = $destination->put($localArtifact, $remoteName);
                $locations[$name] = $location;

                if ($primaryName === null) {
                    $primaryName = $name;
                    $primaryLocation = $location;
                }

                $this->log($backup, 'store:'.$name, 'info', 'Stored on '.$destination->name().': '.$destination->location($remoteName));
            } catch (\Throwable $exception) {
                $failures[$name] = $exception->getMessage();

                $this->log($backup, 'store:'.$name, 'error', sprintf(
                    'Could not store on %s: %s',
                    $destination->name(),
                    $exception->getMessage(),
                ));
            }
        }

        if ($primaryName === null || $primaryLocation === null) {
            throw new DestinationException(
                'Every destination refused the backup: '.implode('; ', $failures),
            );
        }

        return [$primaryName, $primaryLocation, $locations];
    }

    /**
     * Work out which files this backup has to carry.
     *
     * With incremental backups off, that is every configured path. With them
     * on, it is only the files whose hash changed since the newest completed
     * backup that recorded a manifest, plus a small JSON note of what changed
     * and what disappeared, and a pointer to the backup this one builds on.
     *
     * @return array{sources:list<string>, manifest:array<string, array{size:int, mtime:int, sha256:string}>, base_id:int|null}
     */
    private function incrementalSources(Backup $backup, string $workDirectory): array
    {
        $paths = $this->filePaths();
        $exclude = $this->exclude();
        $manifest = FileManifest::build($paths, $exclude);

        if (! (bool) $this->config->get('hifz.incremental.enabled', false)) {
            return ['sources' => $paths, 'manifest' => $manifest, 'base_id' => null];
        }

        $previous = Backup::query()
            ->where('status', BackupStatus::Completed->value)
            ->whereNotNull('manifest')
            ->orderByDesc('id')
            ->first();

        if (! $previous instanceof Backup || ! is_array($previous->manifest)) {
            $this->log($backup, 'incremental', 'info', 'No earlier manifest: this run is a full one.');

            return ['sources' => $paths, 'manifest' => $manifest, 'base_id' => null];
        }

        /** @var array<string, array{size:int, mtime:int, sha256:string}> $previousManifest */
        $previousManifest = $previous->manifest;
        $diff = FileManifest::diff($previousManifest, $manifest);

        $sources = [];

        foreach ($diff['changed'] as $relative) {
            $absolute = $this->absoluteFromManifestKey($relative);

            if ($absolute !== null && is_file($absolute)) {
                $sources[] = $absolute;
            }
        }

        $note = $workDirectory.'/hifz-incremental.json';
        file_put_contents($note, (string) json_encode([
            'base_backup_id' => (int) $previous->getKey(),
            'changed' => $diff['changed'],
            'deleted' => $diff['deleted'],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $sources[] = $note;

        $this->log($backup, 'incremental', 'info', sprintf(
            'Incremental against backup %d: %d changed, %d deleted.',
            (int) $previous->getKey(),
            count($diff['changed']),
            count($diff['deleted']),
        ));

        return ['sources' => $sources, 'manifest' => $manifest, 'base_id' => (int) $previous->getKey()];
    }

    private function absoluteFromManifestKey(string $relative): ?string
    {
        $relative = ltrim($relative, '/');

        foreach ($this->filePaths() as $path) {
            if (is_file($path) && basename($path) === $relative) {
                return $path;
            }

            if (is_dir($path) && str_starts_with($relative, ltrim(str_replace('\\', '/', $path), '/'))) {
                return '/'.$relative;
            }
        }

        return null;
    }

    private function pruneIfNeeded(Backup $backup): void
    {
        if (! (bool) $this->config->get('hifz.retention.auto_cleanup', true)) {
            return;
        }

        $stale = $this->retention->stale();

        if ($stale->isEmpty()) {
            return;
        }

        $deleted = 0;

        foreach ($stale as $old) {
            if ($this->deleteStoredFiles($old)) {
                $old->delete();
                $deleted++;
            }
        }

        if ($deleted > 0) {
            $this->log($backup, 'retention', 'info', sprintf('Retention removed %d older backup(s).', $deleted));
        }
    }

    public function deleteStoredFiles(Backup $backup): bool
    {
        $destinations = $this->destinations->all();
        $fileName = $backup->fileName();
        $deleted = true;

        foreach ($destinations as $name => $destination) {
            try {
                if (! $destination->exists($fileName)) {
                    continue;
                }

                $deleted = $destination->delete($fileName) && $deleted;
            } catch (\Throwable) {
                $deleted = false;
            }
        }

        return $deleted;
    }

    /**
     * @return list<string>
     */
    private function filePaths(): array
    {
        $configured = $this->config->get('hifz.files.include', []);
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
        $configured = $this->config->get('hifz.files.exclude', []);
        $excluded = [];

        if (is_string($configured)) {
            $configured = [$configured];
        }

        if (is_array($configured)) {
            foreach ($configured as $segment) {
                if (is_string($segment) && trim($segment) !== '') {
                    $excluded[] = trim($segment);
                }
            }
        }

        return $excluded;
    }

    private function environment(?string $environment): string
    {
        if ($environment !== null && trim($environment) !== '') {
            return trim($environment);
        }

        $configured = $this->config->get('hifz.environment');

        return is_string($configured) && trim($configured) !== '' ? trim($configured) : 'production';
    }

    private function workDirectory(): string
    {
        $base = $this->config->get('hifz.archive.temporary_path');
        $base = is_string($base) && trim($base) !== '' ? trim($base) : sys_get_temp_dir();
        $directory = rtrim($base, '/').'/hifz-'.bin2hex(random_bytes(6));

        if (! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new HifzException(sprintf('Could not create the working directory [%s].', $directory));
        }

        return $directory;
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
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

            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($directory);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(Backup $backup, string $step, string $level, string $message, array $context = []): void
    {
        try {
            $backup->logs()->create([
                'step' => $step,
                'level' => $level,
                'message' => $message,
                'context' => $context === [] ? null : $context,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // A log line is never worth losing the backup over.
        }
    }
}
