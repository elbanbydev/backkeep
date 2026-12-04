<?php

declare(strict_types=1);

namespace Hifz\Database;

use Hifz\Contracts\DatabaseDumper;
use Hifz\Exceptions\BackupFailedException;
use PDO;
use PDOException;

/**
 * SQLite backups are the database file itself, taken with VACUUM INTO so the
 * copy is consistent even while the application is writing.
 */
final class SqliteDumper implements DatabaseDumper
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $databasePath,
    ) {
    }

    public function dump(string $targetPath): int
    {
        if (is_file($targetPath) && ! @unlink($targetPath)) {
            throw new BackupFailedException(sprintf('Could not replace the old dump [%s].', $targetPath));
        }

        try {
            $this->pdo->exec('VACUUM INTO ' . $this->pdo->quote($targetPath));

            return 1;
        } catch (PDOException) {
            // Older SQLite builds have no VACUUM INTO. A plain copy of the
            // file is the honest fallback, and it is what the file is.
            if (! @copy($this->databasePath, $targetPath)) {
                throw new BackupFailedException(
                    'Could not copy the SQLite database. Check that the file exists and is readable.',
                );
            }

            return 1;
        }
    }

    public function restore(string $dumpPath): int
    {
        if (! is_file($dumpPath)) {
            throw new BackupFailedException(sprintf('The dump [%s] is missing.', $dumpPath));
        }

        if (! @copy($dumpPath, $this->databasePath)) {
            throw new BackupFailedException(
                sprintf('Could not write the SQLite database back to [%s].', $this->databasePath),
            );
        }

        return 1;
    }

    public function tableCount(): int
    {
        $statement = $this->pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table'");

        if ($statement === false) {
            throw new BackupFailedException('Could not count the SQLite tables.');
        }

        return (int) $statement->fetchColumn();
    }
}
