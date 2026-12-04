<?php

declare(strict_types=1);

namespace Backkeep\Console;

use Backkeep\BackkeepManager;
use Illuminate\Console\Command;

final class StatsCommand extends Command
{
    protected $signature = 'backkeep:stats';

    protected $description = 'Show how many backups ran, how many succeeded, and how much space they take.';

    public function handle(BackkeepManager $backkeep): int
    {
        $stats = $backkeep->stats();

        $this->table(['Metric', 'Value'], [
            ['Backups', (string) $stats->total],
            ['Succeeded', (string) $stats->completed],
            ['Failed', (string) $stats->failed],
            ['Total size', $this->bytes($stats->totalSize)],
            ['Average size', $this->bytes($stats->averageSize)],
            ['Average duration', $stats->averageDurationMs > 0 ? sprintf('%.1fs', $stats->averageDurationMs / 1000) : 'not recorded'],
        ]);

        return self::SUCCESS;
    }

    private function bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $index = 0;

        while ($value >= 1024 && $index < count($units) - 1) {
            $value /= 1024;
            $index++;
        }

        return $index === 0 ? sprintf('%d %s', (int) $value, $units[$index]) : sprintf('%.2f %s', $value, $units[$index]);
    }
}
