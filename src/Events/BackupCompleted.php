<?php

declare(strict_types=1);

namespace Backkeep\Events;

use Backkeep\Models\Backup;

final class BackupCompleted
{
    public function __construct(public readonly Backup $backup) {}
}
