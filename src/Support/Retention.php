<?php

declare(strict_types=1);

namespace Backkeep\Support;

use Backkeep\Enums\BackupStatus;
use Backkeep\Models\Backup;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Collection;

/**
 * Decides which backups are past the retention limit.
 *
 * It only decides: deleting a row also has to delete the file on every
 * destination, so the manager does the deleting and this class stays honest
 * about what it is.
 */
final class Retention
{
    public function __construct(private readonly Repository $config) {}

    /**
     * @return Collection<int, Backup>
     */
    public function stale(): Collection
    {
        $max = (int) $this->config->get('backkeep.retention.max_count', 3);

        if ($max < 1) {
            return new Collection;
        }

        $keepFailed = (bool) $this->config->get('backkeep.retention.keep_failed', true);

        $query = Backup::query()
            ->where('status', BackupStatus::Completed->value)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        /** @var Collection<int, Backup> $completed */
        $completed = $query->get();

        /** @var Collection<int, Backup> $stale */
        $stale = $completed->slice($max)->values();

        if ($keepFailed) {
            return $stale;
        }

        $failed = Backup::query()
            ->where('status', BackupStatus::Failed->value)
            ->orderByDesc('created_at')
            ->get();

        return $stale->concat($failed)->values();
    }
}
