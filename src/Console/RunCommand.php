<?php

declare(strict_types=1);

namespace Backkeep\Console;

use Backkeep\BackkeepManager;
use Backkeep\Enums\BackupType;
use Illuminate\Console\Command;

final class RunCommand extends Command
{
    protected $signature = 'backkeep:run
        {type=full : database, files or full}
        {--environment= : Tag the backup with an environment name}
        {--queue : Hand the work to the queue instead of running it inline}';

    protected $description = 'Take a backup of the database, the configured files, or both.';

    public function handle(BackkeepManager $backkeep): int
    {
        $input = $this->argument('type');

        try {
            $type = BackupType::fromInput(is_string($input) ? $input : 'full');
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $environment = $this->option('environment');
        $environment = is_string($environment) && trim($environment) !== '' ? trim($environment) : null;

        if ((bool) $this->option('queue')) {
            $backkeep->queue($type, $environment);
            $this->info('Backup queued.');

            return self::SUCCESS;
        }

        $backup = $backkeep->run($type, $environment);

        if ($backup->isCompleted()) {
            $this->info(sprintf(
                'Backup %s completed: %s, stored on %s.',
                $backup->name,
                $backup->humanSize(),
                (string) $backup->destination,
            ));

            if ($backup->error !== null && $backup->error !== '') {
                $this->warn((string) $backup->error);
            }

            return self::SUCCESS;
        }

        $this->error(sprintf('Backup %s failed: %s', $backup->name, (string) $backup->error));

        return self::FAILURE;
    }
}
