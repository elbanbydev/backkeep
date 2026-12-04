<?php

declare(strict_types=1);

namespace Backkeep\Console;

use Backkeep\BackkeepManager;
use Backkeep\Enums\RestoreType;
use Backkeep\Exceptions\RestoreFailedException;
use Illuminate\Console\Command;

final class RestoreCommand extends Command
{
    protected $signature = 'backkeep:restore
        {id : The backup id}
        {--type=full : database, files or full}
        {--force : Confirm that live data may be replaced}
        {--dry-run : Show what would be restored, change nothing}';

    protected $description = 'Restore a backup over the current database and files.';

    public function handle(BackkeepManager $backkeep): int
    {
        $input = $this->option('type');

        try {
            $type = RestoreType::fromInput(is_string($input) ? $input : 'full');
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ((bool) $this->option('dry-run')) {
            try {
                $preview = $backkeep->restorePreview((int) $this->argument('id'), $type);
            } catch (RestoreFailedException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }

            foreach ($preview['steps'] as $step) {
                $this->line(' - '.$step);
            }

            $this->info('Dry run only: nothing was changed.');

            return self::SUCCESS;
        }

        if (! (bool) $this->option('force')) {
            $this->error('A restore replaces live data. Add --force when you are sure.');

            return self::FAILURE;
        }

        try {
            $result = $backkeep->restore((int) $this->argument('id'), $type, true);
        } catch (RestoreFailedException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($result->steps as $step) {
            $this->line(' - '.$step);
        }

        $this->info(sprintf('Backup %d restored (%s).', $result->backupId, $result->type->value));

        return self::SUCCESS;
    }
}
