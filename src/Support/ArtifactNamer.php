<?php

declare(strict_types=1);

namespace Backkeep\Support;

use Backkeep\Enums\BackupType;

/**
 * Names a backup the way the run will store it:
 * database_backup_2026-12-04_03-08-13.zip, and .sql.enc for an encrypted
 * database-only dump.
 */
final class ArtifactNamer
{
    /**
     * @return array{name:string, file:string, extension:string}
     */
    public static function for(
        BackupType $type,
        \DateTimeInterface $at,
        bool $compressed,
        bool $encrypted,
        ?string $suffix = null,
    ): array {
        $name = sprintf('%s_backup_%s', $type->value, $at->format('Y-m-d_H-i-s'));

        if ($suffix !== null && $suffix !== '') {
            $name .= '_'.$suffix;
        }

        $extension = match (true) {
            $type === BackupType::Database && ! $compressed => 'sql',
            default => 'zip',
        };

        $file = $name.'.'.$extension;

        if ($encrypted) {
            $file .= '.enc';
        }

        return ['name' => $name, 'file' => $file, 'extension' => $extension];
    }
}
