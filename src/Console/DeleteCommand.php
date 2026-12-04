<?php

declare(strict_types=1);

namespace Hifz\Console;

use Hifz\Exceptions\HifzException;
use Hifz\HifzManager;
use Illuminate\Console\Command;

final class DeleteCommand extends Command
{
    protected $signature = 'hifz:delete
        {id : The backup id}
        {--force : Delete without asking}
        {--forget : Drop the record even if a stored copy could not be removed}';

    protected $description = 'Delete a backup row and its stored files.';

    public function handle(HifzManager $hifz): int
    {
        $id = (int) $this->argument('id');

        if (! (bool) $this->option('force') && ! $this->confirm(sprintf('Delete backup %d and its files?', $id))) {
            $this->info('Nothing deleted.');

            return self::SUCCESS;
        }

        try {
            $found = $hifz->delete($id, (bool) $this->option('forget'));
        } catch (HifzException $exception) {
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
