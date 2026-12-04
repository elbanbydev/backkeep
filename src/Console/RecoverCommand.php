<?php

declare(strict_types=1);

namespace Hifz\Console;

use Hifz\Enums\BackupStatus;
use Hifz\Exceptions\RestoreFailedException;
use Hifz\HifzManager;
use Hifz\Models\Backup;
use Hifz\Support\OperationLock;
use Hifz\Support\RestoreState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * What to run after a restore that never finished.
 *
 * It answers three questions without touching anything: is the application
 * still offline, what was being restored, and which backup holds the data as
 * it was before the restore started. Then it can put the site back up, or put
 * the data back from that backup.
 */
final class RecoverCommand extends Command
{
    protected $signature = 'hifz:recover
        {--lift : Bring the application back up and clear the restore marker}
        {--restore-safety : Restore the backup taken just before the restore that failed}
        {--force : Confirm that the safety backup may replace live data}';

    protected $description = 'Inspect and clean up after a restore that did not finish.';

    public function handle(HifzManager $hifz, RestoreState $state, OperationLock $lock): int
    {
        $marker = $state->read();

        if ((bool) $this->option('restore-safety')) {
            if ($marker === null || ! isset($marker['safety_backup_name'])) {
                $this->error('No pre-restore backup is recorded, so there is nothing to go back to.');

                return self::FAILURE;
            }

            if (! (bool) $this->option('force')) {
                $this->error(sprintf(
                    'Restoring backup %s replaces live data. Add --force when you mean it.',
                    (string) $marker['safety_backup_name'],
                ));

                return self::FAILURE;
            }

            $safety = $this->safetyBackup($marker);

            if (! $safety instanceof Backup) {
                $this->error('The recorded pre-restore backup cannot be found, on disk or in the database.');

                return self::FAILURE;
            }

            try {
                $result = $hifz->restore(
                    (int) $safety->getKey(),
                    (string) ($marker['type'] ?? 'full'),
                    true,
                );
            } catch (RestoreFailedException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }

            $this->info(sprintf(
                'Restored the pre-restore backup: %d statement(s), %d file(s).',
                $result->statements,
                $result->files,
            ));

            return self::SUCCESS;
        }

        if ((bool) $this->option('lift')) {
            if (app()->isDownForMaintenance()) {
                Artisan::call('up');
            }

            $state->clear();
            $lock->forceRelease();

            $this->info('The application is back up, the restore marker is cleared and the lock is released.');

            return self::SUCCESS;
        }

        return $this->report($marker);
    }

    /**
     * The row for the pre-restore backup, rebuilt from the marker when the
     * restored database no longer has it: a database restore replaces the very
     * table these rows live in.
     *
     * @param  array<string, mixed>  $marker
     */
    private function safetyBackup(array $marker): ?Backup
    {
        $id = (int) ($marker['safety_backup_id'] ?? 0);

        if ($id > 0) {
            $existing = Backup::query()->find($id);

            if ($existing instanceof Backup) {
                return $existing;
            }
        }

        $name = $marker['safety_backup_name'] ?? null;
        $path = $marker['safety_backup_path'] ?? null;

        if (! is_string($name) || ! is_string($path) || $name === '' || $path === '') {
            return null;
        }

        if (! is_file($path)) {
            return null;
        }

        return Backup::query()->create([
            'name' => $name,
            'type' => (string) ($marker['safety_backup_type'] ?? 'full'),
            'status' => BackupStatus::Completed->value,
            'environment' => 'pre-restore',
            'destination' => $marker['safety_backup_destination'] ?? null,
            'path' => $path,
            'size' => $marker['safety_backup_size'] ?? null,
            'started_at' => now(),
            'finished_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $marker
     */
    private function report(?array $marker): int
    {
        $this->line('Application: '.(app()->isDownForMaintenance() ? 'in maintenance mode (offline)' : 'online'));

        if ($marker === null) {
            $this->line('Restore marker: none, so the last restore finished or none ever ran.');

            if (app()->isDownForMaintenance()) {
                $this->warn('The application is offline but no Hifz restore is running. If that is not on purpose, run: php artisan up');
            }

            return self::SUCCESS;
        }

        $this->line('Restore marker: found');
        $this->line('  backup:      '.((string) ($marker['backup_name'] ?? '?')).' (id '.((string) ($marker['backup_id'] ?? '?')).')');
        $this->line('  type:        '.((string) ($marker['type'] ?? '?')));
        $this->line('  started at:  '.((string) ($marker['started_at'] ?? '?')));
        $this->line('  finished at: '.((string) ($marker['finished_at'] ?? 'never')));
        $this->line('  failed:      '.((bool) ($marker['failed'] ?? false) ? 'yes' : 'no'));

        if (($marker['error'] ?? null) !== null) {
            $this->line('  error:       '.((string) $marker['error']));
        }

        if (($marker['safety_backup_id'] ?? null) !== null) {
            $this->line('  backup taken before it: '.((string) ($marker['safety_backup_name'] ?? '?')).' (id '.((string) $marker['safety_backup_id']).')');
        } else {
            $this->line('  backup taken before it: none (hifz.restore.safety_backup was off)');
        }

        $this->newLine();
        $this->line('What you can do:');
        $this->line('  php artisan hifz:recover --lift                      put the application back up');
        $this->line('  php artisan hifz:recover --restore-safety --force    put the old data back');

        return self::SUCCESS;
    }
}
