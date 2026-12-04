<?php

declare(strict_types=1);

namespace Backkeep\Database;

use Backkeep\Contracts\DatabaseDumper;
use Backkeep\Exceptions\BackupFailedException;
use Backkeep\Support\StatementSplitter;
use PDO;

/**
 * A MySQL / MariaDB dump written in plain PHP over PDO.
 *
 * No shell binary, no extension, nothing a shared host can refuse: it walks
 * the tables, writes their schema, and streams the rows out in batches so a
 * large table never has to fit in memory.
 */
final class MySqlDumper implements DatabaseDumper
{
    /**
     * @param  list<string>  $excludeTables
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly int $chunk = 500,
        private readonly array $excludeTables = [],
    ) {}

    public function dump(string $targetPath): int
    {
        $handle = @fopen($targetPath, 'wb');

        if ($handle === false) {
            throw new BackupFailedException(sprintf('Could not create the dump file [%s].', $targetPath));
        }

        $statements = 0;
        $unbuffered = $this->useUnbufferedQueries();
        $timeZone = $this->enterUtc();

        try {
            $this->write($handle, "-- Backkeep database backup\n-- Taken: ".date('c')."\n\n");
            $this->write($handle, "SET NAMES utf8mb4;\nSET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO';\nSET TIME_ZONE='+00:00';\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\n\n");

            foreach ($this->tables() as $table) {
                $this->write($handle, 'DROP TABLE IF EXISTS '.$this->quoteIdentifier($table).";\n");
                $this->write($handle, $this->createStatement($table).";\n\n");
                $statements += 2;

                $statements += $this->writeRows($handle, $table);
            }

            $statements += $this->writeViews($handle);
            $statements += $this->writeRoutines($handle);
            $statements += $this->writeTriggers($handle);
            $statements += $this->writeEvents($handle);

            $this->write($handle, "SET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n");
        } finally {
            fclose($handle);
            $this->restoreBuffering($unbuffered);
            $this->leaveTimeZone($timeZone);
        }

        return $statements;
    }

    public function restore(string $dumpPath): int
    {
        if (! is_file($dumpPath) || ! is_readable($dumpPath)) {
            throw new BackupFailedException(sprintf('Could not read the dump [%s].', $dumpPath));
        }

        $timeZone = $this->enterUtc();
        $sqlMode = $this->sessionValue('sql_mode');

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $this->pdo->exec("SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO'");

        $executed = 0;

        try {
            foreach (StatementSplitter::fromFile($dumpPath) as $statement) {
                $this->pdo->exec($statement);
                $executed++;
            }
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');

            if ($sqlMode !== null) {
                $this->pdo->exec('SET SESSION sql_mode='.$this->pdo->quote($sqlMode));
            }

            $this->leaveTimeZone($timeZone);
        }

        return $executed;
    }

    public function tableCount(): int
    {
        $statement = $this->pdo->query(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'",
        );

        if ($statement === false) {
            throw new BackupFailedException('Could not count the database tables.');
        }

        return (int) $statement->fetchColumn();
    }

    /**
     * @return list<string>
     */
    private function tables(): array
    {
        $statement = $this->pdo->query('SHOW FULL TABLES');

        if ($statement === false) {
            throw new BackupFailedException('Could not list the database tables.');
        }

        $tables = [];

        while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
            $name = (string) ($row[0] ?? '');
            $type = strtoupper((string) ($row[1] ?? 'BASE TABLE'));

            if ($name === '' || $type !== 'BASE TABLE') {
                continue;
            }

            if (in_array($name, $this->excludeTables, true)) {
                continue;
            }

            $tables[] = $name;
        }

        return $tables;
    }

    /**
     * @param  resource  $handle
     * @return int statements written
     */
    private function writeViews($handle): int
    {
        $statement = $this->pdo->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'");

        if ($statement === false) {
            return 0;
        }

        // Names first: an unbuffered result set cannot be read while another
        // query runs, and every object below needs a second query.
        $names = [];

        while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
            $view = (string) ($row[0] ?? '');

            if ($view !== '') {
                $names[] = $view;
            }
        }

        $written = 0;

        foreach ($names as $view) {
            $create = $this->showCreate('SHOW CREATE VIEW '.$this->quoteIdentifier($view), 'Create View');

            if ($create === null) {
                continue;
            }

            // A view whose table was dropped still sits in the catalogue, but
            // nothing can select from it and creating it again fails. Writing
            // it into the dump would make the whole restore stop on it, so the
            // dump leaves it out and says why.
            if (! $this->viewRuns($view)) {
                $this->write($handle, '-- Skipped the view '.$this->quoteIdentifier($view)
                    .": a table it reads does not exist, so it cannot be created again.\n\n");

                continue;
            }

            $this->write(
                $handle,
                'DROP VIEW IF EXISTS '.$this->quoteIdentifier($view).";\n"
                .$this->withoutDefiner($create).";\n\n",
            );

            $written += 2;
        }

        return $written;
    }

    /**
     * Whether a view can still be used at all.
     *
     * MySQL keeps a view in the catalogue after the table it reads is dropped,
     * and only says so when something selects from it. This asks, so a broken
     * view is left out of the dump instead of breaking the restore.
     */
    private function viewRuns(string $view): bool
    {
        try {
            $statement = $this->pdo->query('SELECT 1 FROM '.$this->quoteIdentifier($view).' LIMIT 0');

            if ($statement !== false) {
                $statement->closeCursor();
            }

            return true;
        } catch (\PDOException) {
            return false;
        }
    }

    /**
     * Stored procedures and functions. Their bodies contain semicolons, so
     * each one is wrapped in the mysql client's DELIMITER command and stays a
     * single statement for the splitter.
     *
     * @param  resource  $handle
     * @return int statements written
     */
    private function writeRoutines($handle): int
    {
        $statement = $this->pdo->query(
            'SELECT ROUTINE_NAME, ROUTINE_TYPE FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()',
        );

        if ($statement === false) {
            return 0;
        }

        $routines = [];

        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            $name = (string) ($row['ROUTINE_NAME'] ?? '');
            $type = strtoupper((string) ($row['ROUTINE_TYPE'] ?? 'PROCEDURE'));

            if ($name === '' || ! in_array($type, ['PROCEDURE', 'FUNCTION'], true)) {
                continue;
            }

            $routines[] = [$name, $type];
        }

        $written = 0;

        foreach ($routines as [$name, $type]) {
            $create = $this->showCreate(
                'SHOW CREATE '.$type.' '.$this->quoteIdentifier($name),
                $type === 'PROCEDURE' ? 'Create Procedure' : 'Create Function',
            );

            if ($create === null) {
                continue;
            }

            $this->write(
                $handle,
                'DROP '.$type.' IF EXISTS '.$this->quoteIdentifier($name).";\n"
                ."DELIMITER $$\n".$this->withoutDefiner($create)."$$\nDELIMITER ;\n\n",
            );

            $written += 2;
        }

        return $written;
    }

    /**
     * @param  resource  $handle
     * @return int statements written
     */
    private function writeTriggers($handle): int
    {
        $statement = $this->pdo->query('SHOW TRIGGERS');

        if ($statement === false) {
            return 0;
        }

        $names = [];

        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            $name = (string) ($row['Trigger'] ?? '');

            if ($name !== '') {
                $names[] = $name;
            }
        }

        $written = 0;

        foreach ($names as $name) {
            $create = $this->showCreate('SHOW CREATE TRIGGER '.$this->quoteIdentifier($name), 'SQL Original Statement');

            if ($create === null) {
                continue;
            }

            $this->write(
                $handle,
                'DROP TRIGGER IF EXISTS '.$this->quoteIdentifier($name).";\n"
                ."DELIMITER $$\n".$this->withoutDefiner($create)."$$\nDELIMITER ;\n\n",
            );

            $written += 2;
        }

        return $written;
    }

    /**
     * Scheduled events, when the account is allowed to read them.
     *
     * @param  resource  $handle
     * @return int statements written
     */
    private function writeEvents($handle): int
    {
        try {
            $statement = $this->pdo->query(
                'SELECT EVENT_NAME FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()',
            );
        } catch (\PDOException) {
            return 0;
        }

        if ($statement === false) {
            return 0;
        }

        $names = [];

        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            $name = (string) ($row['EVENT_NAME'] ?? '');

            if ($name !== '') {
                $names[] = $name;
            }
        }

        $written = 0;

        foreach ($names as $name) {
            $create = $this->showCreate('SHOW CREATE EVENT '.$this->quoteIdentifier($name), 'Create Event');

            if ($create === null) {
                continue;
            }

            $this->write(
                $handle,
                'DROP EVENT IF EXISTS '.$this->quoteIdentifier($name).";\n"
                ."DELIMITER $$\n".$this->withoutDefiner($create)."$$\nDELIMITER ;\n\n",
            );

            $written += 2;
        }

        return $written;
    }

    private function showCreate(string $query, string $column): ?string
    {
        try {
            $statement = $this->pdo->query($query);
        } catch (\PDOException) {
            return null;
        }

        if ($statement === false) {
            return null;
        }

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if (! is_array($row) || ! isset($row[$column])) {
            return null;
        }

        return (string) $row[$column];
    }

    /**
     * A dump is restored by whichever account runs the restore, so the
     * definer it was written with is dropped rather than kept as a user the
     * target server may not have.
     */
    private function withoutDefiner(string $sql): string
    {
        $sql = preg_replace('/\sDEFINER\s*=\s*`(?:[^`]|``)*`@`(?:[^`]|``)*`/i', '', $sql);

        return preg_replace('/\sDEFINER\s*=\s*[^\s@]+@[^\s]+/i', '', $sql ?? '') ?? '';
    }

    private function sessionValue(string $name): ?string
    {
        try {
            $statement = $this->pdo->query('SELECT @@SESSION.'.$name);
        } catch (\PDOException) {
            return null;
        }

        if ($statement === false) {
            return null;
        }

        $value = $statement->fetchColumn();

        return is_string($value) ? $value : null;
    }

    /**
     * TIMESTAMP columns are read and written in the session time zone, so a
     * dump is taken and restored in UTC: the same value comes back whatever
     * time zone the two servers run in.
     *
     * @return string|null the previous setting, to put back afterwards
     */
    private function enterUtc(): ?string
    {
        $previous = $this->sessionValue('time_zone');

        try {
            $this->pdo->exec("SET SESSION time_zone='+00:00'");
        } catch (\PDOException) {
            return null;
        }

        return $previous;
    }

    private function leaveTimeZone(?string $previous): void
    {
        if ($previous === null) {
            return;
        }

        try {
            $this->pdo->exec('SET SESSION time_zone='.$this->pdo->quote($previous));
        } catch (\PDOException) {
            // The connection is going away; nothing useful to do here.
        }
    }

    private function createStatement(string $table): string
    {
        $statement = $this->pdo->query('SHOW CREATE TABLE '.$this->quoteIdentifier($table));

        if ($statement === false) {
            throw new BackupFailedException(sprintf('Could not read the schema of [%s].', $table));
        }

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if (! is_array($row) || ! isset($row['Create Table'])) {
            throw new BackupFailedException(sprintf('Could not read the schema of [%s].', $table));
        }

        return (string) $row['Create Table'];
    }

    /**
     * @param  resource  $handle
     */
    private function writeRows($handle, string $table): int
    {
        $statement = $this->pdo->query('SELECT * FROM '.$this->quoteIdentifier($table));

        if ($statement === false) {
            throw new BackupFailedException(sprintf('Could not read the rows of [%s].', $table));
        }

        $columns = null;
        $rows = [];
        $statements = 0;

        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            if ($columns === null) {
                $columns = array_keys($row);
            }

            $values = [];

            foreach ($row as $value) {
                $values[] = $this->value($value);
            }

            $rows[] = '('.implode(', ', $values).')';

            if (count($rows) >= $this->chunk) {
                $this->writeInsert($handle, $table, $columns, $rows);
                $statements++;
                $rows = [];
            }
        }

        if ($rows !== []) {
            $this->writeInsert($handle, $table, $columns, $rows);
            $statements++;
        }

        return $statements;
    }

    /**
     * @param  resource  $handle
     * @param  list<string>  $columns
     * @param  list<string>  $rows
     */
    private function writeInsert($handle, string $table, array $columns, array $rows): void
    {
        $quoted = array_map(fn (string $column): string => $this->quoteIdentifier($column), $columns);

        $this->write(
            $handle,
            'INSERT INTO '.$this->quoteIdentifier($table)
            .' ('.implode(', ', $quoted).') VALUES'."\n"
            .implode(",\n", $rows).";\n",
        );
    }

    /**
     * @param  resource  $handle
     */
    private function write($handle, string $text): void
    {
        if (fwrite($handle, $text) === false) {
            throw new BackupFailedException('Could not write to the dump file.');
        }
    }

    private function value(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return var_export($value, true);
        }

        $quoted = $this->pdo->quote((string) $value);

        return $quoted === false ? 'NULL' : $quoted;
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }

    private function useUnbufferedQueries(): bool
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return false;
        }

        if (! defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
            return false;
        }

        /** @var int $attribute */
        $attribute = constant('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY');

        return $this->pdo->setAttribute($attribute, false);
    }

    private function restoreBuffering(bool $wasUnbuffered): void
    {
        if (! $wasUnbuffered || ! defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
            return;
        }

        /** @var int $attribute */
        $attribute = constant('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY');

        $this->pdo->setAttribute($attribute, true);
    }
}
