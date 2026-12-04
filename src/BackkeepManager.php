<?php

declare(strict_types=1);

namespace Backkeep;

use Backkeep\Contracts\Archiver;
use Backkeep\Contracts\Destination;
use Backkeep\Data\BackupStats;
use Backkeep\Data\RestoreResult;
use Backkeep\Data\SystemCheck;
use Backkeep\Database\DumperFactory;
use Backkeep\Database\UnknownTables;
use Backkeep\Destinations\DestinationResolver;
use Backkeep\Enums\BackupStatus;
use Backkeep\Enums\BackupType;
use Backkeep\Enums\RestoreType;
use Backkeep\Events\RestoreCompleted;
use Backkeep\Events\RestoreFailed;
use Backkeep\Events\RestoreStarted;
use Backkeep\Exceptions\BackkeepException;
use Backkeep\Exceptions\RestoreFailedException;
use Backkeep\Jobs\RunBackupJob;
use Backkeep\Models\Backup;
use Backkeep\Models\BackupLog;
use Backkeep\Support\Checksum;
use Backkeep\Support\Encrypter;
use Backkeep\Support\FileTree;
use Backkeep\Support\OperationLock;
use Backkeep\Support\ProtectedCopy;
use Backkeep\Support\RestoreState;
use Backkeep\Support\Retention;
use Backkeep\Support\StatementSplitter;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Artisan;

/**
 * The package's front door: what a developer calls from a controller, a
 * command or a test. Backkeep::run(), Backkeep::restore(), Backkeep::stats().
 */
final class BackkeepManager
{
    public function __construct(
        private readonly Repository $config,
        private readonly BackupRunner $runner,
        private readonly DestinationResolver $destinations,
        private readonly Retention $retention,
        private readonly DumperFactory $dumpers,
        private readonly Archiver $archiver,
        private readonly Dispatcher $bus,
        private readonly Application $app,
        private readonly OperationLock $lock,
        private readonly RestoreState $state,
        private readonly ProtectedCopy $protected,
    ) {}

    public function run(BackupType|string $type = BackupType::Full, ?string $environment = null): Backup
    {
        $this->lock->acquire((int) $this->config->get('backkeep.lock_seconds', 3600));

        try {
            return $this->runner->run($this->type($type), $environment);
        } finally {
            $this->lock->release();
        }
    }

    /**
     * Hand the backup to the queue instead of taking it inline.
     */
    public function queue(BackupType|string $type = BackupType::Full, ?string $environment = null): void
    {
        $this->bus->dispatch(new RunBackupJob($this->type($type), $environment));
    }

    /**
     * @param  array<string, string|null>  $filters
     * @return Collection<int, Backup>
     */
    public function backups(array $filters = [], int $limit = 20): Collection
    {
        $query = Backup::query()->orderByDesc('created_at')->orderByDesc('id');

        if (isset($filters['type']) && $filters['type'] !== '') {
            $query->where('type', $filters['type']);
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['environment']) && $filters['environment'] !== '') {
            $query->where('environment', $filters['environment']);
        }

        return $query->limit(max(1, $limit))->get();
    }

    public function stats(): BackupStats
    {
        $total = Backup::query()->count();
        $completed = Backup::query()->where('status', BackupStatus::Completed->value)->count();
        $failed = Backup::query()->where('status', BackupStatus::Failed->value)->count();
        $totalSize = (int) Backup::query()->where('status', BackupStatus::Completed->value)->sum('size');
        $averageDuration = Backup::query()->whereNotNull('duration_ms')->avg('duration_ms');

        return new BackupStats(
            total: $total,
            completed: $completed,
            failed: $failed,
            totalSize: $totalSize,
            averageSize: $completed > 0 ? intdiv($totalSize, $completed) : 0,
            averageDurationMs: (int) round((float) $averageDuration),
        );
    }

    public function restore(int $id, RestoreType|string $type = RestoreType::Full, bool $force = false): RestoreResult
    {
        $restoreType = $type instanceof RestoreType ? $type : RestoreType::fromInput($type);

        $backup = Backup::query()->find($id);

        if (! $backup instanceof Backup) {
            throw new RestoreFailedException(sprintf('There is no backup with id %d.', $id));
        }

        if (! $backup->isCompleted()) {
            throw new RestoreFailedException(sprintf(
                'Backup %s is %s; only a completed backup can be restored.',
                $backup->name,
                $backup->status->value,
            ));
        }

        if (! $force) {
            throw new RestoreFailedException(
                'A restore replaces live data. Re-run with force to confirm you mean it.',
            );
        }

        $this->lock->acquire((int) $this->config->get('backkeep.lock_seconds', 3600));

        $maintenance = (bool) $this->config->get('backkeep.restore.maintenance_mode', true);
        $wentDown = false;
        $workDirectory = '';
        $steps = [];
        $statements = 0;
        $files = 0;
        $protected = null;

        try {
            // The artifact comes down and is checked first: a download that
            // fails, or bytes that are not the ones that were stored, must not
            // cost a protected copy, a maintenance window or a single row.
            $workDirectory = rtrim(sys_get_temp_dir(), '/').'/backkeep-restore-'.bin2hex(random_bytes(6));

            if (! @mkdir($workDirectory, 0700, true) && ! is_dir($workDirectory)) {
                throw new RestoreFailedException(sprintf('Could not create the working directory [%s].', $workDirectory));
            }

            $local = $this->pullArtifact($backup, $workDirectory);
            $steps[] = 'Copied the backup down from '.($backup->destination ?? 'the primary destination').'.';

            $this->verifyChecksum($backup, $local);
            $steps[] = 'Checksum matched.';

            // The whole live state, files and database, before anything is
            // replaced, and in a place nothing else in the package deletes
            // from. If it cannot be taken, the restore does not start.
            if ((bool) $this->config->get('backkeep.restore.safety_backup', true)) {
                $protected = $this->protected->create('pre-restore', (int) $backup->getKey());
                $steps[] = sprintf('Protected copy of the live state taken: %s.', $protected['name']);
            }

            // Written before the application goes offline, so a process that
            // dies here leaves a note behind instead of a silent half-restore.
            $this->state->start(
                (int) $backup->getKey(),
                $backup->name,
                $restoreType->value,
                $protected,
                $maintenance,
            );

            if ($maintenance) {
                Artisan::call('down', ['--render' => 'errors::503']);
                $wentDown = true;
            }

            event(new RestoreStarted($backup));

            $applied = $this->applyLocalArtifact($local, $restoreType, $workDirectory);
            $steps = array_merge($steps, $applied['steps']);
            $statements = $applied['statements'];
            $files = $applied['files'];

            $this->state->finish();

            event(new RestoreCompleted($backup));

            return new RestoreResult(
                (int) $backup->getKey(),
                $restoreType,
                $steps,
                $statements,
                $files,
                $protected['name'] ?? null,
            );
        } catch (\Throwable $exception) {
            // Keep the marker: it is the only record of what was being
            // restored when the data ended up in the state it is in.
            $this->state->fail($exception->getMessage());

            event(new RestoreFailed($backup));

            throw new RestoreFailedException($exception->getMessage(), 0, $exception);
        } finally {
            if ($workDirectory !== '') {
                $this->removeDirectory($workDirectory);
            }

            // Whatever happened above, the application does not stay offline
            // because of this package.
            if ($wentDown) {
                Artisan::call('up');
            }

            $this->lock->release();
        }
    }

    /**
     * Put the state back from a protected copy. Every attempt restores from a
     * fresh throwaway copy and the protected archive itself is only read; if
     * the attempts run out, the original is exactly as it was.
     *
     * @param  (callable(int, string): void)|null  $onFailure  Called with the attempt number and the error.
     * @return array{result: RestoreResult, attempts: int}
     */
    public function rollbackToProtected(string $name, RestoreType|string $type = RestoreType::Full, ?callable $onFailure = null): array
    {
        $attempts = max(1, (int) config('backkeep.restore.safety_retries', 3));
        $lastMessage = 'unknown error';

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $workDirectory = rtrim(sys_get_temp_dir(), '/').'/backkeep-recovery-'.bin2hex(random_bytes(6));

            try {
                $copy = $this->protected->workingCopy($name, $workDirectory);

                return ['result' => $this->restoreFromArtifact($copy, $type), 'attempts' => $attempt];
            } catch (\Throwable $exception) {
                $lastMessage = $exception->getMessage();

                if ($onFailure !== null) {
                    $onFailure($attempt, $lastMessage);
                }
            } finally {
                $this->removeDirectory($workDirectory);
            }
        }

        throw new RestoreFailedException(sprintf(
            'Every attempt failed. The protected copy [%s] is untouched and still stored: %s',
            $name,
            $lastMessage,
        ));
    }

    /**
     * Put data back from an artifact on disk, with no row and no destination
     * involved. This is the path recovery uses, so it can restore from a
     * throwaway copy of the protected archive and leave the original alone.
     */
    public function restoreFromArtifact(string $artifactPath, RestoreType|string $type = RestoreType::Full): RestoreResult
    {
        $restoreType = $type instanceof RestoreType ? $type : RestoreType::fromInput($type);

        if (! is_file($artifactPath)) {
            throw new RestoreFailedException(sprintf('There is no file at [%s] to restore from.', $artifactPath));
        }

        // A dead restore may still hold the lock: recovery is exactly the
        // moment to take it back rather than wait an hour for it to expire.
        $this->lock->forceRelease();
        $this->lock->acquire((int) $this->config->get('backkeep.lock_seconds', 3600));

        $workDirectory = rtrim(sys_get_temp_dir(), '/').'/backkeep-recover-'.bin2hex(random_bytes(6));

        try {
            if (! @mkdir($workDirectory, 0700, true) && ! is_dir($workDirectory)) {
                throw new RestoreFailedException(sprintf('Could not create the working directory [%s].', $workDirectory));
            }

            $applied = $this->applyLocalArtifact($artifactPath, $restoreType, $workDirectory);

            return new RestoreResult(0, $restoreType, $applied['steps'], $applied['statements'], $applied['files']);
        } finally {
            $this->removeDirectory($workDirectory);
            $this->lock->release();
        }
    }

    /**
     * Everything a restore does once the artifact is on local disk.
     *
     * @return array{steps:list<string>, statements:int, files:int}
     */
    private function applyLocalArtifact(string $local, RestoreType $restoreType, string $workDirectory): array
    {
        $steps = [];

        if (str_ends_with($local, '.enc')) {
            $key = (string) $this->config->get('backkeep.archive.encryption.key', '');
            $decrypted = $local.'.plain';
            (new Encrypter($key))->decrypt($local, $decrypted);
            @unlink($local);
            $local = $decrypted;
            $steps[] = 'Decrypted the backup.';
        }

        $extractedDirectory = null;
        $sqlPath = null;

        if ($this->isZip($local)) {
            $extractedDirectory = $workDirectory.'/extracted';

            if (! @mkdir($extractedDirectory, 0775, true) && ! is_dir($extractedDirectory)) {
                throw new RestoreFailedException('Could not create the extraction directory.');
            }

            $entries = $this->archiver->extract($local, $extractedDirectory);
            $steps[] = sprintf('Unpacked %d files.', $entries);
            $sqlPath = $this->findSql($extractedDirectory);
        } elseif (str_ends_with($local, '.sql')) {
            $sqlPath = $local;
        }

        $statements = 0;
        $files = 0;

        if ($restoreType->includesDatabase()) {
            if ($sqlPath === null) {
                throw new RestoreFailedException('This backup has no database dump in it.');
            }

            $statements = $this->keepingOwnHistory(fn (): int => $this->dumpers->make()->restore($sqlPath));
            $steps[] = sprintf('Database restored: %d statements.', $statements);

            $unknown = $this->unknownTables($sqlPath);

            if ($unknown !== []) {
                UnknownTables::drop(Backup::query()->getModel()->getConnection(), $unknown);
                $steps[] = sprintf('Dropped %d table(s) that were not in the backup: %s.', count($unknown), implode(', ', $unknown));
            }
        }

        if ($restoreType->includesFiles()) {
            if ($extractedDirectory === null) {
                throw new RestoreFailedException('This backup has no files in it.');
            }

            $files = FileTree::copy(
                $extractedDirectory,
                $this->app->basePath(),
                $sqlPath === null ? [] : [basename($sqlPath)],
            );
            $steps[] = sprintf('Files restored: %d.', $files);
        }

        return ['steps' => $steps, 'statements' => $statements, 'files' => $files];
    }

    /**
     * What a restore would do, without doing it.
     *
     * @return array{backup:int, name:string, type:string, files:int, statements:int, steps:list<string>}
     */
    public function restorePreview(int $id, RestoreType|string $type = RestoreType::Full): array
    {
        $restoreType = $type instanceof RestoreType ? $type : RestoreType::fromInput($type);
        $backup = Backup::query()->find($id);

        if (! $backup instanceof Backup) {
            throw new RestoreFailedException(sprintf('There is no backup with id %d.', $id));
        }

        if (! $backup->isCompleted()) {
            throw new RestoreFailedException(sprintf('Backup %s is %s.', $backup->name, $backup->status->value));
        }

        $workDirectory = rtrim(sys_get_temp_dir(), '/').'/backkeep-preview-'.bin2hex(random_bytes(6));

        if (! @mkdir($workDirectory, 0700, true) && ! is_dir($workDirectory)) {
            throw new RestoreFailedException('Could not create a working directory for the preview.');
        }

        $steps = [];
        $files = 0;
        $statements = 0;

        try {
            $local = $this->pullArtifact($backup, $workDirectory);
            $steps[] = 'Would copy the backup down from '.($backup->destination ?? 'the primary destination').'.';

            $this->verifyChecksum($backup, $local);
            $steps[] = 'Checksum matched.';

            if (str_ends_with($local, '.enc')) {
                $key = (string) $this->config->get('backkeep.archive.encryption.key', '');
                $decrypted = $local.'.plain';
                (new Encrypter($key))->decrypt($local, $decrypted);
                @unlink($local);
                $local = $decrypted;
                $steps[] = 'Would decrypt the backup.';
            }

            $extracted = $workDirectory.'/extracted';
            $sqlPath = null;

            if ($this->isZip($local)) {
                if (! @mkdir($extracted, 0775, true) && ! is_dir($extracted)) {
                    throw new RestoreFailedException('Could not unpack the archive for the preview.');
                }

                $files = $this->archiver->extract($local, $extracted);
                $sqlPath = $this->findSql($extracted);
                $steps[] = sprintf('Would unpack %d files.', $files);
            } elseif (str_ends_with($local, '.sql')) {
                $sqlPath = $local;
            }

            if ($restoreType->includesDatabase() && $sqlPath !== null) {
                $statements = StatementSplitter::countInFile($sqlPath);
                $steps[] = sprintf('Would run %d SQL statements.', $statements);

                $unknown = $this->unknownTables($sqlPath);

                if ($unknown !== []) {
                    $steps[] = sprintf('Would drop %d table(s) that are not in the backup: %s.', count($unknown), implode(', ', $unknown));
                }
            } elseif ($restoreType->includesDatabase()) {
                $steps[] = 'This backup has no database dump in it.';
            }

            if ($restoreType->includesFiles()) {
                $steps[] = sprintf('Would copy %d files over the application root.', $files);
            }

            return [
                'backup' => (int) $backup->getKey(),
                'name' => $backup->name,
                'type' => $restoreType->value,
                'files' => $files,
                'statements' => $statements,
                'steps' => $steps,
            ];
        } finally {
            $this->removeDirectory($workDirectory);
        }
    }

    /**
     * Delete a backup and every stored copy of it.
     *
     * If a copy cannot be removed (a destination is down) the row stays, so the
     * orphan can still be found and removed later. Pass $forget to drop the row anyway.
     *
     * @throws BackkeepException when a stored copy could not be removed
     */
    public function delete(int $id, bool $forget = false): bool
    {
        $backup = Backup::query()->find($id);

        if (! $backup instanceof Backup) {
            return false;
        }

        if (! $this->runner->deleteStoredFiles($backup) && ! $forget) {
            throw new BackkeepException(
                'A stored copy could not be removed, most likely because a destination is down. '
                .sprintf('The backup was kept so you can retry. `php artisan backkeep:delete %d --forget` drops the record anyway and leaves that copy behind.', $id),
            );
        }

        return (bool) $backup->delete();
    }

    public function clean(bool $dryRun = false): int
    {
        $stale = $this->retention->stale();

        if ($dryRun) {
            return $stale->count();
        }

        $deleted = 0;

        foreach ($stale as $backup) {
            if ($this->delete((int) $backup->getKey())) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * @return array<string, Destination>
     */
    public function destinations(): array
    {
        return $this->destinations->all();
    }

    public function check(): SystemCheck
    {
        $items = [];

        $enabled = (bool) $this->config->get('backkeep.enabled', true);
        $items[] = ['label' => 'Backkeep enabled', 'ok' => $enabled, 'detail' => $enabled ? 'yes' : 'BACKKEEP_ENABLED is false'];

        $destinations = [];

        try {
            $destinations = $this->destinations->all();
            $items[] = [
                'label' => 'Destinations',
                'ok' => $destinations !== [],
                'detail' => $destinations === [] ? 'none enabled' : implode(', ', array_keys($destinations)),
            ];
        } catch (\Throwable $exception) {
            $items[] = ['label' => 'Destinations', 'ok' => false, 'detail' => $exception->getMessage()];
        }

        $localPath = $this->config->get('backkeep.destinations.local.path');

        if ((bool) $this->config->get('backkeep.destinations.local.enabled', true) && is_string($localPath)) {
            $writable = is_dir($localPath) ? is_writable($localPath) : is_writable(dirname($localPath));
            $items[] = [
                'label' => 'Local backup folder',
                'ok' => $writable,
                'detail' => $localPath.($writable ? ' (writable)' : ' (not writable)'),
            ];
        }

        $zip = class_exists(\ZipArchive::class);
        $items[] = ['label' => 'Zip extension', 'ok' => $zip, 'detail' => $zip ? 'available' : 'missing'];

        try {
            $tables = $this->dumpers->make()->tableCount();
            $items[] = ['label' => 'Database', 'ok' => true, 'detail' => sprintf('%d tables', $tables)];
        } catch (\Throwable $exception) {
            $items[] = ['label' => 'Database', 'ok' => false, 'detail' => $exception->getMessage()];
        }

        if ((bool) $this->config->get('backkeep.archive.encryption.enabled', false)) {
            $key = (string) $this->config->get('backkeep.archive.encryption.key', '');
            $items[] = [
                'label' => 'Encryption key',
                'ok' => trim($key) !== '',
                'detail' => trim($key) === '' ? 'enabled but no key is set' : 'set',
            ];
        }

        $scheduleEnabled = (bool) $this->config->get('backkeep.schedule.enabled', false);
        $items[] = [
            'label' => 'Schedule',
            'ok' => true,
            'detail' => $scheduleEnabled
                ? sprintf(
                    '%s at %02d:%02d',
                    (string) $this->config->get('backkeep.schedule.frequency', 'daily'),
                    (int) $this->config->get('backkeep.schedule.hour', 22),
                    (int) $this->config->get('backkeep.schedule.minute', 15),
                )
                : 'off',
        ];

        return new SystemCheck($items);
    }

    /**
     * A database restore puts the whole database back to how it was when the
     * backup ran, and that includes Backkeep's own tables. Without this, restoring
     * backup 1 would erase backups 2 and 3 from the list and leave 1 itself
     * stuck as "processing". The rows are read first and written back after,
     * so the history survives whatever the dump contained.
     *
     * @template T
     *
     * @param  callable(): T  $restore
     * @return T
     */
    private function keepingOwnHistory(callable $restore): mixed
    {
        $tables = [Backup::query()->getModel()->getTable(), BackupLog::query()->getModel()->getTable()];
        $connection = Backup::query()->getModel()->getConnection();
        $saved = [];

        foreach ($tables as $table) {
            $saved[$table] = $connection->getSchemaBuilder()->hasTable($table)
                ? array_map(static fn (object $row): array => (array) $row, $connection->table($table)->get()->all())
                : [];
        }

        try {
            return $restore();
        } finally {
            // A SQLite restore swaps the file under the open connection, which
            // still holds the old file's pages and schema. Start from the new one.
            if ($connection->getDriverName() === 'sqlite') {
                $connection->reconnect();
            }

            // With the database cache store the lock is a row in the very
            // database that was just replaced. The dump holds whatever the lock
            // looked like when it was taken (usually another process holding
            // it), so take it back before anything else runs.
            $this->lock->forceRelease();
            $this->lock->acquire((int) $this->config->get('backkeep.lock_seconds', 3600));

            $schema = $connection->getSchemaBuilder();

            if (! $schema->hasTable($tables[0]) || ! $schema->hasTable($tables[1])) {
                Artisan::call('migrate', ['--force' => true]);
            }

            // Logs reference backups, so they go first and come back last.
            foreach (array_reverse($tables) as $table) {
                if ($schema->hasTable($table)) {
                    $connection->table($table)->delete();
                }
            }

            foreach ($tables as $table) {
                if (! $schema->hasTable($table)) {
                    continue;
                }

                $columns = array_flip($schema->getColumnListing($table));

                foreach (array_chunk($saved[$table], 200) as $chunk) {
                    $connection->table($table)->insert(array_map(
                        static fn (array $row): array => array_intersect_key($row, $columns),
                        $chunk,
                    ));
                }
            }
        }
    }

    /**
     * Tables a restore would drop because the backup does not have them. Empty
     * unless backkeep.restore.drop_unknown_tables is on. Backkeep's own tables and the
     * excluded ones (sessions, cache) are never dropped.
     *
     * @return list<string>
     */
    private function unknownTables(string $sqlPath): array
    {
        if (! (bool) $this->config->get('backkeep.restore.drop_unknown_tables', false)) {
            return [];
        }

        $excluded = $this->config->get('backkeep.database.exclude_tables', []);
        $keep = [
            Backup::query()->getModel()->getTable(),
            BackupLog::query()->getModel()->getTable(),
            'migrations',
            ...(is_array($excluded) ? array_values(array_filter($excluded, 'is_string')) : []),
        ];

        return UnknownTables::find(Backup::query()->getModel()->getConnection(), $sqlPath, $keep);
    }

    private function type(BackupType|string $type): BackupType
    {
        return $type instanceof BackupType ? $type : BackupType::fromInput($type);
    }

    /**
     * A restore applies whatever bytes came down. If they are not the bytes
     * that were stored, the database is replaced with damage, so a backup with
     * a checksum is checked before anything is unpacked.
     */
    private function verifyChecksum(Backup $backup, string $localPath): void
    {
        if ($backup->checksum === null || $backup->checksum === '') {
            return;
        }

        if (! hash_equals((string) $backup->checksum, Checksum::ofFile($localPath))) {
            throw new RestoreFailedException(
                'The stored backup does not match the checksum taken when it was written. '
                .'Refusing to restore a file that changed. Nothing was replaced.',
            );
        }
    }

    private function pullArtifact(Backup $backup, string $workDirectory): string
    {
        $fileName = $backup->fileName();
        $destinations = $this->destinations->all();
        $name = $backup->destination ?? '';

        if ($destinations === []) {
            throw new BackkeepException('No destination is configured, so the backup cannot be read back.');
        }

        // The destination it was recorded on first, then every other one that holds a copy.
        $ordered = [];

        if (isset($destinations[$name])) {
            $ordered[$name] = $destinations[$name];
        }

        foreach ($destinations as $key => $candidate) {
            $ordered[$key] ??= $candidate;
        }

        $target = $workDirectory.'/'.$fileName;
        $errors = [];

        foreach ($ordered as $key => $destination) {
            try {
                if (! $destination->exists($fileName)) {
                    $errors[] = $key.': not there';

                    continue;
                }

                $destination->copyTo($fileName, $target);

                return $target;
            } catch (\Throwable $exception) {
                $errors[] = $key.': '.$exception->getMessage();
            }
        }

        throw new BackkeepException(sprintf('The backup [%s] could not be read from any destination (%s).', $fileName, implode('; ', $errors)));
    }

    private function isZip(string $path): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $magic = fread($handle, 2);
        fclose($handle);

        return $magic === 'PK';
    }

    private function findSql(string $directory): ?string
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $item) {
            if ($item instanceof \SplFileInfo && $item->isFile() && str_ends_with($item->getFilename(), '.sql')) {
                return $item->getPathname();
            }
        }

        return null;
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

            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($directory);
    }
}
