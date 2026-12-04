<?php

declare(strict_types=1);

namespace Backkeep\Data;

use Backkeep\Enums\RestoreType;

final class RestoreResult
{
    /**
     * @param  list<string>  $steps
     */
    public function __construct(
        public readonly int $backupId,
        public readonly RestoreType $type,
        public readonly array $steps,
        public readonly int $statements = 0,
        public readonly int $files = 0,
        public readonly ?string $protectedCopy = null,
    ) {}
}
