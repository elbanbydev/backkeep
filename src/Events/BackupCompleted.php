<?php

declare(strict_types=1);

namespace Hifz\Events;

use Hifz\Models\Backup;

final class BackupCompleted
{
    public function __construct(public readonly Backup $backup)
    {
    }
}
