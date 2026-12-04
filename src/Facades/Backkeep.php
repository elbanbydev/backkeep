<?php

declare(strict_types=1);

namespace Backkeep\Facades;

use Backkeep\BackkeepManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Backkeep\Models\Backup run(\Backkeep\Enums\BackupType|string $type = \Backkeep\Enums\BackupType::Full, ?string $environment = null)
 * @method static void queue(\Backkeep\Enums\BackupType|string $type = \Backkeep\Enums\BackupType::Full, ?string $environment = null)
 * @method static \Illuminate\Database\Eloquent\Collection<int, \Backkeep\Models\Backup> backups(array<string, string> $filters = [], int $limit = 20)
 * @method static \Backkeep\Data\BackupStats stats()
 * @method static \Backkeep\Data\RestoreResult restore(int $id, \Backkeep\Enums\RestoreType|string $type = \Backkeep\Enums\RestoreType::Full, bool $force = false)
 * @method static bool delete(int $id)
 * @method static int clean(bool $dryRun = false)
 * @method static \Backkeep\Data\SystemCheck check()
 * @method static array<string, \Backkeep\Contracts\Destination> destinations()
 *
 * @see BackkeepManager
 */
final class Backkeep extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'backkeep';
    }
}
