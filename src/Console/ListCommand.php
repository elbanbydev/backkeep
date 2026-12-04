<?php

declare(strict_types=1);

namespace Backkeep\Console;

use Backkeep\BackkeepManager;
use Illuminate\Console\Command;

final class ListCommand extends Command
{
    protected $signature = 'backkeep:list
        {--type= : database, files or full}
        {--status= : pending, processing, completed or failed}
        {--environment= : Only backups tagged with this environment}
        {--limit=20 : How many rows to show}';

    protected $description = 'List the backups Backkeep has taken.';

    public function handle(BackkeepManager $backkeep): int
    {
        $filters = [
            'type' => $this->stringOption('type'),
            'status' => $this->stringOption('status'),
            'environment' => $this->stringOption('environment'),
        ];

        $backups = $backkeep->backups($filters, (int) $this->option('limit'));

        if ($backups->isEmpty()) {
            $this->info('No backups match.');

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($backups as $backup) {
            $rows[] = [
                $backup->getKey(),
                $backup->name,
                $backup->type->value,
                $backup->status->value,
                $backup->humanSize(),
                $backup->environment ?? '-',
                $backup->created_at?->format('Y-m-d H:i') ?? '-',
            ];
        }

        $this->table(['ID', 'Name', 'Type', 'Status', 'Size', 'Environment', 'Created'], $rows);

        return self::SUCCESS;
    }

    /**
     * Console options are mixed: an array when the flag is repeated. Anything
     * that is not a non-empty string means the filter was not given.
     */
    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
