<?php

declare(strict_types=1);

namespace Backkeep\Database;

use Backkeep\Contracts\DatabaseDumper;
use Backkeep\Exceptions\BackupFailedException;
use Backkeep\Exceptions\RestoreFailedException;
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
    ) {}

    public function dump(string $targetPath): int
    {
        if (is_file($targetPath) && ! @unlink($targetPath)) {
            throw new BackupFailedException(sprintf('Could not replace the old dump [%s].', $targetPath));
        }

        try {
            $this->pdo->exec('VACUUM INTO '.$this->pdo->quote($targetPath));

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

        // A SQLite backup is the database file itself, so a restore is a file
        // copy: nothing inside it is read on the way in. A file that is not a
        // database, or one that is damaged, would be copied over the live
        // database and only discovered when the application tried to read it.
        // So it is opened here first, while the live file is still untouched.
        $this->assertRestorable($dumpPath);

        // Written beside the database and renamed into place, so a copy that
        // stops halfway (a full disk) leaves the old file where it was.
        $temporary = $this->databasePath.'.backkeep-restore';

        if (! @copy($dumpPath, $temporary)) {
            @unlink($temporary);

            throw new BackupFailedException(
                sprintf('Could not write the SQLite database back to [%s].', $this->databasePath),
            );
        }

        if (! @rename($temporary, $this->databasePath)) {
            @unlink($temporary);

            throw new BackupFailedException(
                sprintf('Could not replace the SQLite database at [%s].', $this->databasePath),
            );
        }

        return 1;
    }

    /**
     * Refuse a file that SQLite would not open, before it can replace anything.
     */
    private function assertRestorable(string $dumpPath): void
    {
        $handle = @fopen($dumpPath, 'rb');
        $header = $handle === false ? '' : (string) fread($handle, 16);

        if (is_resource($handle)) {
            fclose($handle);
        }

        if ($header !== "SQLite format 3\0") {
            throw new RestoreFailedException(sprintf(
                'The dump [%s] is not a SQLite database: it does not start with a SQLite header.',
                basename($dumpPath),
            ));
        }

        try {
            $pdo = new PDO('sqlite:'.$dumpPath, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
            ]);
            $check = $pdo->query('PRAGMA quick_check');
            $result = $check === false ? 'unreadable' : (string) $check->fetchColumn();
        } catch (PDOException $e) {
            throw new RestoreFailedException(sprintf(
                'The dump [%s] cannot be opened as a SQLite database: %s',
                basename($dumpPath),
                $e->getMessage(),
            ));
        }

        if (strtolower($result) !== 'ok') {
            throw new RestoreFailedException(sprintf(
                'The dump [%s] is a damaged SQLite database (%s).',
                basename($dumpPath),
                $result,
            ));
        }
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
