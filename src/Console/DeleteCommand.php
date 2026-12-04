<?php

declare(strict_types=1);

namespace Backkeep\Console;

use Backkeep\BackkeepManager;
use Backkeep\Exceptions\BackkeepException;
use Illuminate\Console\Command;

final class DeleteCommand extends Command
{
    protected $signature = 'backkeep:delete
        {id : The backup id}
        {--force : Delete without asking}
        {--forget : Drop the record even if a stored copy could not be removed}';

    protected $description = 'Delete a backup row and its stored files.';

    public function handle(BackkeepManager $backkeep): int
    {
        $id = (int) $this->argument('id');

        if (! (bool) $this->option('force') && ! $this->confirm(sprintf('Delete backup %d and its files?', $id))) {
            $this->info('Nothing deleted.');

            return self::SUCCESS;
        }

        try {
            $found = $backkeep->delete($id, (bool) $this->option('forget'));
        } catch (BackkeepException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if (! $found) {
            $this->error(sprintf('There is no backup with id %d.', $id));

            return self::FAILURE;
        }

        $this->info(sprintf('Backup %d deleted.', $id));

        return self::SUCCESS;
    }
}
