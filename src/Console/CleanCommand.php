<?php

declare(strict_types=1);

namespace Backkeep\Console;

use Backkeep\BackkeepManager;
use Illuminate\Console\Command;

final class CleanCommand extends Command
{
    protected $signature = 'backkeep:clean
        {--dry-run : Only say how many would be removed}';

    protected $description = 'Remove the backups past the retention limit.';

    public function handle(BackkeepManager $backkeep): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $count = $backkeep->clean($dryRun);

        $this->info($dryRun
            ? sprintf('%d backup(s) would be removed.', $count)
            : sprintf('%d backup(s) removed.', $count));

        return self::SUCCESS;
    }
}
