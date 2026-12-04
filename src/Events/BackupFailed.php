<?php

declare(strict_types=1);

namespace Backkeep\Events;

use Backkeep\Models\Backup;

final class BackupFailed
{
    public function __construct(public readonly Backup $backup) {}
}
