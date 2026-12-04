<?php

declare(strict_types=1);

namespace Hifz\Facades;

use Hifz\HifzManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Hifz\Models\Backup run(\Hifz\Enums\BackupType|string $type = \Hifz\Enums\BackupType::Full, ?string $environment = null)
 * @method static void queue(\Hifz\Enums\BackupType|string $type = \Hifz\Enums\BackupType::Full, ?string $environment = null)
 * @method static \Illuminate\Database\Eloquent\Collection<int, \Hifz\Models\Backup> backups(array<string, string> $filters = [], int $limit = 20)
 * @method static \Hifz\Data\BackupStats stats()
 * @method static \Hifz\Data\RestoreResult restore(int $id, \Hifz\Enums\RestoreType|string $type = \Hifz\Enums\RestoreType::Full, bool $force = false)
 * @method static bool delete(int $id)
 * @method static int clean(bool $dryRun = false)
 * @method static \Hifz\Data\SystemCheck check()
 * @method static array<string, \Hifz\Contracts\Destination> destinations()
 *
 * @see HifzManager
 */
final class Hifz extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'hifz';
    }
}
