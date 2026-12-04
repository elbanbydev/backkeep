<?php

declare(strict_types=1);

namespace Backkeep;

use Backkeep\Contracts\Archiver;
use Backkeep\Database\DumperFactory;
use Backkeep\Destinations\DestinationResolver;
use Backkeep\Enums\BackupStatus;
use Backkeep\Enums\BackupType;
use Backkeep\Events\BackupCompleted;
use Backkeep\Events\BackupFailed;
use Backkeep\Events\BackupStarted;
use Backkeep\Exceptions\BackkeepException;
use Backkeep\Exceptions\DestinationException;
use Backkeep\Models\Backup;
use Backkeep\Notifications\Notifier;
use Backkeep\Support\ArtifactNamer;
use Backkeep\Support\Checksum;
use Backkeep\Support\Encrypter;
use Backkeep\Support\PathResolver;
use Backkeep\Support\Retention;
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
        if (! (bool) $this->config->get('backkeep.enabled', true)) {
            throw new BackkeepException('Backkeep is disabled. Set BACKKEEP_ENABLED=true to take backups.');
        }

        $environment = $this->environment($environment);
        $compressed = (bool) $this->config->get('backkeep.archive.compression', true);
        $encrypted = (bool) $this->config->get('backkeep.archive.encryption.enabled', false);

        $startedAt = now();
        $startedMicro = microtime(true);
        $artifact = $this->nameArtifact(
            $type,
            $startedAt,
            $compressed,
            $encrypted,
            $environment === 'pre-restore' ? 'pre-restore' : null,
        );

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
            $localArtifact = $this->buildArtifact($backup, $type, $workDirectory, $plainName, $encrypted);

            [$destinationName, $location, $locations, $failures] = $this->store($backup, $localArtifact, $artifact['file']);

            $size = filesize($localArtifact);
            $checksum = Checksum::ofFile($localArtifact);

            $backup->forceFill([
                'status' => BackupStatus::Completed->value,
                'destination' => $destinationName,
                'path' => $location,
                'locations' => $locations,
                'size' => $size === false ? null : $size,
                'checksum' => $checksum,
                'finished_at' => now(),
                'duration_ms' => (int) round((microtime(true) - $startedMicro) * 1000),
                // A completed backup that missed a destination says so, instead of looking fully healthy.
                'error' => $failures === [] ? null : mb_substr($this->partialNote($failures), 0, 2000),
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
        ?string $label = null,
    ): array {
        $artifact = ArtifactNamer::for($type, $startedAt, $compressed, $encrypted, $label);
        $counter = 2;

        while (Backup::query()->where('name', $artifact['name'])->exists()) {
            $suffix = $label === null ? (string) $counter : $label.'-'.$counter;
            $artifact = ArtifactNamer::for($type, $startedAt, $compressed, $encrypted, $suffix);
            $counter++;
        }

        return $artifact;
    }

    /**
     * Build the file that will be stored and return its local path.
     */
    private function buildArtifact(
        Backup $backup,
        BackupType $type,
        string $workDirectory,
        string $plainName,
        bool $encrypted,
    ): string {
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

        if ($type->includesFiles()) {
            $sources = array_merge($sources, $this->filePaths());
        }

        $compressed = (bool) $this->config->get('backkeep.archive.compression', true);

        if ($type === BackupType::Database && ! $compressed) {
            if (! isset($sources[0]) || ! is_file($sources[0])) {
                throw new BackkeepException('The database dump was not written, so there is nothing to store.');
            }

            if (! @rename($sources[0], $plainPath) && ! @copy($sources[0], $plainPath)) {
                throw new BackkeepException(sprintf('Could not move the dump to [%s].', $plainPath));
            }

            $this->log($backup, 'archive', 'info', 'Stored the dump as a plain .sql file.');
        } else {
            $result = $this->archiver->archive(
                $sources,
                $plainPath,
                $this->exclude(),
                (bool) $this->config->get('backkeep.files.follow_links', false),
            );

            $this->log($backup, 'archive', 'info', sprintf(
                'Archive written with %d files.',
                $result['files'],
            ), $result);
        }

        if (! $encrypted) {
            return $plainPath;
        }

        $encryptedPath = $plainPath.'.enc';
        $key = (string) $this->config->get('backkeep.archive.encryption.key', '');

        (new Encrypter($key))->encrypt($plainPath, $encryptedPath);
        @unlink($plainPath);

        $this->log($backup, 'encryption', 'info', 'Archive encrypted with AES-256-GCM.');

        return $encryptedPath;
    }

    /**
     * @return array{0:string, 1:string, 2:array<string, string>, 3:array<string, string>}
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

        return [$primaryName, $primaryLocation, $locations, $failures];
    }

    /**
     * @param  array<string, string>  $failures
     */
    private function partialNote(array $failures): string
    {
        $parts = [];

        foreach ($failures as $name => $message) {
            $parts[] = $name.' ('.$message.')';
        }

        return 'Stored, but not on every destination: '.implode('; ', $parts);
    }

    private function pruneIfNeeded(Backup $backup): void
    {
        if (! (bool) $this->config->get('backkeep.retention.auto_cleanup', true)) {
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

        $configured = $this->config->get('backkeep.environment');

        return is_string($configured) && trim($configured) !== '' ? trim($configured) : 'production';
    }

    private function workDirectory(): string
    {
        $base = $this->config->get('backkeep.archive.temporary_path');
        $base = is_string($base) && trim($base) !== '' ? trim($base) : sys_get_temp_dir();
        $directory = rtrim($base, '/').'/backkeep-'.bin2hex(random_bytes(6));

        if (! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new BackkeepException(sprintf('Could not create the working directory [%s].', $directory));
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
