<?php

declare(strict_types=1);

namespace Backkeep\Console;

use Backkeep\BackkeepManager;
use Illuminate\Console\Command;

final class TestCommand extends Command
{
    protected $signature = 'backkeep:test';

    protected $description = 'Check that this server can take and store a backup.';

    public function handle(BackkeepManager $backkeep): int
    {
        $check = $backkeep->check();

        $rows = [];

        foreach ($check->items as $item) {
            $rows[] = [$item['ok'] ? 'ok' : 'FAIL', $item['label'], $item['detail']];
        }

        $this->table(['Result', 'Check', 'Detail'], $rows);

        if ($check->ok()) {
            $this->info('Everything Backkeep needs is in place.');

            return self::SUCCESS;
        }

        $this->error('Some checks failed. A backup may not finish until they are fixed.');

        return self::FAILURE;
    }
}
