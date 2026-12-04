<?php

declare(strict_types=1);

namespace Hifz\Console;

use Hifz\HifzManager;
use Illuminate\Console\Command;

final class ListCommand extends Command
{
    protected $signature = 'hifz:list
        {--type= : database, files or full}
        {--status= : pending, processing, completed or failed}
        {--environment= : Only backups tagged with this environment}
        {--limit=20 : How many rows to show}';

    protected $description = 'List the backups Hifz has taken.';

    public function handle(HifzManager $hifz): int
    {
        $filters = [
            'type' => (string) $this->option('type'),
            'status' => (string) $this->option('status'),
            'environment' => (string) $this->option('environment'),
        ];

        $backups = $hifz->backups($filters, (int) $this->option('limit'));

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
}
