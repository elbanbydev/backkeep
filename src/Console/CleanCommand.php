<?php

declare(strict_types=1);

namespace Hifz\Console;

use Hifz\HifzManager;
use Illuminate\Console\Command;

final class CleanCommand extends Command
{
    protected $signature = 'hifz:clean
        {--dry-run : Only say how many would be removed}';

    protected $description = 'Remove the backups past the retention limit.';

    public function handle(HifzManager $hifz): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $count = $hifz->clean($dryRun);

        $this->info($dryRun
            ? sprintf('%d backup(s) would be removed.', $count)
            : sprintf('%d backup(s) removed.', $count));

        return self::SUCCESS;
    }
}
