<?php

declare(strict_types=1);

namespace Backkeep\Enums;

enum BackupType: string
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
                'Unknown backup type [%s]. Use database, files or full.',
                $value,
            )),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Database => 'database',
            self::Files => 'files',
            self::Full => 'full',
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

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
