<?php

declare(strict_types=1);

namespace Backkeep\Console;

use Backkeep\BackkeepManager;
use Backkeep\Support\OperationLock;
use Backkeep\Support\ProtectedCopy;
use Backkeep\Support\RestoreState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * What to run after a restore that never finished.
 *
 * It answers three questions without touching anything: is the application
 * still offline, what was being restored, and which protected copy holds the
 * state from before it started. Then it can put the site back up, or put the
 * data back from that copy.
 *
 * The copy itself is never restored from: each attempt restores a throwaway
 * copy of it, so a failed recovery leaves the original exactly as it was and
 * the next attempt starts from a fresh one.
 */
final class RecoverCommand extends Command
{
    protected $signature = 'backkeep:recover
        {--lift : Bring the application back up and clear the restore marker}
        {--restore-safety : Put the state back from the protected copy taken before the restore}
        {--copy= : Roll back to this kept protected copy by name, even when no restore failed}
        {--force : Confirm that the protected copy may replace live data}';

    protected $description = 'Inspect and clean up after a restore that did not finish.';

    public function handle(
        BackkeepManager $backkeep,
        RestoreState $state,
        OperationLock $lock,
        ProtectedCopy $protected,
    ): int {
        $marker = $state->read();

        $copy = $this->option('copy');

        if ((bool) $this->option('restore-safety') && is_string($copy) && $copy !== '') {
            if ($protected->find($copy) === null) {
                $this->error(sprintf('There is no protected copy called [%s]. See: php artisan backkeep:protected list', $copy));

                return self::FAILURE;
            }

            if (! (bool) $this->option('force')) {
                $this->error(sprintf('Rolling back to %s replaces live data. Add --force when you mean it.', $copy));

                return self::FAILURE;
            }

            return $this->rollback($backkeep, $protected, $copy, 'full');
        }

        if ((bool) $this->option('restore-safety')) {
            $status = $this->restoreProtected($backkeep, $protected, $marker);

            // One command is the point: once the state is back, the site is
            // too. A failed recovery leaves everything as it was, marker and
            // maintenance mode included, so it can be run again.
            if ($status === self::SUCCESS) {
                $this->lift($state, $lock);
            }

            return $status;
        }

        if ((bool) $this->option('lift')) {
            $this->lift($state, $lock);

            return self::SUCCESS;
        }

        return $this->report($marker);
    }

    private function lift(RestoreState $state, OperationLock $lock): void
    {
        if (app()->isDownForMaintenance()) {
            Artisan::call('up');
        }

        $state->clear();
        $lock->forceRelease();

        $this->info('The application is back up, the restore marker is cleared and the lock is released.');
    }

    /**
     * @param  array<string, mixed>|null  $marker
     */
    private function restoreProtected(BackkeepManager $backkeep, ProtectedCopy $protected, ?array $marker): int
    {
        if ($marker === null || ! isset($marker['protected_name'])) {
            $this->error('No protected copy is recorded, so there is nothing to go back to.');

            return self::FAILURE;
        }

        $name = (string) $marker['protected_name'];

        if (! (bool) $this->option('force')) {
            $this->error(sprintf(
                'Restoring %s replaces live data. Add --force when you mean it.',
                $name,
            ));

            return self::FAILURE;
        }

        return $this->rollback($backkeep, $protected, $name, (string) ($marker['type'] ?? 'full'));
    }

    private function rollback(BackkeepManager $backkeep, ProtectedCopy $protected, string $name, string $type): int
    {
        try {
            $outcome = $backkeep->rollbackToProtected(
                $name,
                $type,
                fn (int $attempt, string $message) => $this->warn(sprintf('Attempt %d failed: %s', $attempt, $message)),
            );
        } catch (\Throwable $exception) {
            $this->error(sprintf(
                '%s The file is at %s.',
                $exception->getMessage(),
                $protected->directory().'/'.$name.'.zip',
            ));

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Recovered from the protected copy on attempt %d: %d statement(s), %d file(s).',
            $outcome['attempts'],
            $outcome['result']->statements,
            $outcome['result']->files,
        ));
        $this->line(sprintf('The protected copy %s is untouched.', $name));

        return self::SUCCESS;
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
                $this->warn('The application is offline but no Backkeep restore is running. If that is not on purpose, run: php artisan up');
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

        if (($marker['protected_name'] ?? null) !== null) {
            $this->line('  protected copy: '.((string) $marker['protected_name']).' at '.((string) ($marker['protected_path'] ?? '?')));
        } else {
            $this->line('  protected copy: none (backkeep.restore.safety_backup was off)');
        }

        $this->newLine();
        $this->line('What you can do:');
        $this->line('  php artisan backkeep:recover --lift                       put the application back up');
        $this->line('  php artisan backkeep:recover --restore-safety --force     put the state back from the protected copy');
        $this->line('  php artisan backkeep:protected list                       see the copies and their sizes');

        return self::SUCCESS;
    }
}
