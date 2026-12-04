<?php

declare(strict_types=1);

namespace Backkeep\Enums;

enum RestoreType: string
{
    case Database = 'database';
    case Files = 'files';
    case Full = 'full';

    public static function fromInput(string $value): self
    {
        return match (strtolower(trim($value))) {
            'database', 'db', 'sql' => self::Database,
            'files', 'file' => self::Files,
            'full', 'all', 'complete' => self::Full,
            default => throw new \InvalidArgumentException(sprintf(
                'Unknown restore type [%s]. Use database, files or full.',
                $value,
            )),
        };
    }

    public function includesDatabase(): bool
    {
        return $this !== self::Files;
    }

    public function includesFiles(): bool
    {
        return $this !== self::Database;
    }
}
