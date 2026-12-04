<?php

declare(strict_types=1);

namespace Backkeep\Console;

use Backkeep\Health\HealthChecker;
use Illuminate\Console\Command;

final class DoctorCommand extends Command
{
    protected $signature = 'backkeep:doctor {--json : Print the report as JSON, for a monitor}';

    protected $description = 'Answer the question nobody asks until it is too late: is the backup actually running?';

    public function handle(HealthChecker $checker): int
    {
        $report = $checker->check();

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $report->ok() ? self::SUCCESS : self::FAILURE;
        }

        $rows = [];

        foreach ($report->items as $item) {
            $rows[] = [$item['ok'] ? 'ok' : 'ATTENTION', $item['label'], $item['detail']];
        }

        $this->table(['Result', 'Check', 'Detail'], $rows);

        return $report->ok() ? self::SUCCESS : self::FAILURE;
    }
}
