<?php

declare(strict_types=1);

namespace Backkeep\Events;

use Backkeep\Models\Backup;

final class BackupStarted
{
    public function __construct(public readonly Backup $backup) {}
}
