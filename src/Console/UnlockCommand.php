<?php

declare(strict_types=1);

namespace Backkeep\Console;

use Backkeep\Support\OperationLock;
use Illuminate\Console\Command;

/**
 * Drops the lock a process that died is still holding.
 *
 * The lock is how two backups, or a restore and a backup, are kept apart. It
 * also means a machine that lost power mid-backup refuses every new run until
 * the lock expires (an hour by default). This is the command a person runs
 * after they have checked that nothing is actually running.
 */
final class UnlockCommand extends Command
{
    protected $signature = 'backkeep:unlock';

    protected $description = 'Drop the backup/restore lock a dead process left behind.';

    public function handle(OperationLock $lock): int
    {
        $lock->forceRelease();

        $this->info('The lock is released. Nothing is running now, so a new backup or restore can start.');

        return self::SUCCESS;
    }
}
