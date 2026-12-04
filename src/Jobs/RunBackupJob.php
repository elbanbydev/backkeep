<?php

declare(strict_types=1);

namespace Backkeep\Jobs;

use Backkeep\BackupRunner;
use Backkeep\Enums\BackupType;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Runs a backup on the queue, which is how a real application should take
 * one: a full backup of a busy site does not belong inside a web request.
 */
final class RunBackupJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public function __construct(
        public readonly BackupType $type = BackupType::Full,
        public readonly ?string $environment = null,
    ) {}

    public function handle(BackupRunner $runner): void
    {
        $runner->run($this->type, $this->environment);
    }
}
