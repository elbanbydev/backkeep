<?php

declare(strict_types=1);

namespace Hifz\Console;

use Hifz\HifzManager;
use Hifz\Support\OperationLock;
use Hifz\Support\ProtectedCopy;
use Hifz\Support\RestoreState;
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
    protected $signature = 'hifz:recover
        {--lift : Bring the application back up and clear the restore marker}
        {--restore-safety : Put the state back from the protected copy taken before the restore}
        {--force : Confirm that the protected copy may replace live data}';

    protected $description = 'Inspect and clean up after a restore that did not finish.';

    public function handle(
        HifzManager $hifz,
        RestoreState $state,
        OperationLock $lock,
        ProtectedCopy $protected,
    ): int {
        $marker = $state->read();

        if ((bool) $this->option('restore-safety')) {
            return $this->restoreProtected($hifz, $protected, $marker);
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
     * @param  array<string, mixed>|null  $marker
     */
    private function restoreProtected(HifzManager $hifz, ProtectedCopy $protected, ?array $marker): int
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

        $type = (string) ($marker['type'] ?? 'full');
        $attempts = max(1, (int) config('hifz.restore.safety_retries', 3));
        $lastMessage = 'unknown error';

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $workDirectory = rtrim(sys_get_temp_dir(), '/').'/hifz-recovery-'.bin2hex(random_bytes(6));

            try {
                // A fresh throwaway copy every time: the protected archive is
                // only ever read, so a failed attempt cannot damage the way back.
                $copy = $protected->workingCopy($name, $workDirectory);
                $result = $hifz->restoreFromArtifact($copy, $type);

                $this->info(sprintf(
                    'Recovered from the protected copy on attempt %d of %d: %d statement(s), %d file(s).',
                    $attempt,
                    $attempts,
                    $result->statements,
                    $result->files,
                ));
                $this->line(sprintf('The protected copy %s is untouched.', $name));

                return self::SUCCESS;
            } catch (\Throwable $exception) {
                $lastMessage = $exception->getMessage();
                $this->warn(sprintf('Attempt %d failed: %s', $attempt, $exception->getMessage()));
            } finally {
                $this->removeDirectory($workDirectory);
            }
        }

        $this->error(sprintf(
            'Every attempt failed. The protected copy is still at %s, so nothing is lost: %s',
            $protected->directory().'/'.$name.'.zip',
            $lastMessage,
        ));

        return self::FAILURE;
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

        if (($marker['protected_name'] ?? null) !== null) {
            $this->line('  protected copy: '.((string) $marker['protected_name']).' at '.((string) ($marker['protected_path'] ?? '?')));
        } else {
            $this->line('  protected copy: none (hifz.restore.safety_backup was off)');
        }

        $this->newLine();
        $this->line('What you can do:');
        $this->line('  php artisan hifz:recover --lift                       put the application back up');
        $this->line('  php artisan hifz:recover --restore-safety --force     put the state back from the protected copy');
        $this->line('  php artisan hifz:protected list                       see the copies and their sizes');

        return self::SUCCESS;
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
