<?php

declare(strict_types=1);

namespace Hifz\Database;

use Hifz\Contracts\DatabaseDumper;
use Hifz\Exceptions\BackupFailedException;
use Hifz\Support\StatementSplitter;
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
     * @param list<string> $excludeTables
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly int $chunk = 500,
        private readonly array $excludeTables = [],
    ) {
    }

    public function dump(string $targetPath): int
    {
        $handle = @fopen($targetPath, 'wb');

        if ($handle === false) {
            throw new BackupFailedException(sprintf('Could not create the dump file [%s].', $targetPath));
        }

        $statements = 0;
        $unbuffered = $this->useUnbufferedQueries();

        try {
            $this->write($handle, "-- Hifz database backup\n-- Taken: " . date('c') . "\n\n");
            $this->write($handle, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\n\n");

            foreach ($this->tables() as $table) {
                $this->write($handle, 'DROP TABLE IF EXISTS ' . $this->quoteIdentifier($table) . ";\n");
                $this->write($handle, $this->createStatement($table) . ";\n\n");
                $statements += 2;

                $statements += $this->writeRows($handle, $table);
            }

            $this->write($handle, "SET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n");
        } finally {
            fclose($handle);
            $this->restoreBuffering($unbuffered);
        }

        return $statements;
    }

    public function restore(string $dumpPath): int
    {
        $sql = @file_get_contents($dumpPath);

        if ($sql === false) {
            throw new BackupFailedException(sprintf('Could not read the dump [%s].', $dumpPath));
        }

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');

        $executed = 0;

        try {
            foreach (StatementSplitter::split($sql) as $statement) {
                $this->pdo->exec($statement);
                $executed++;
            }
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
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

    private function createStatement(string $table): string
    {
        $statement = $this->pdo->query('SHOW CREATE TABLE ' . $this->quoteIdentifier($table));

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
     * @param resource $handle
     */
    private function writeRows($handle, string $table): int
    {
        $statement = $this->pdo->query('SELECT * FROM ' . $this->quoteIdentifier($table));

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

            $rows[] = '(' . implode(', ', $values) . ')';

            if (count($rows) >= $this->chunk) {
                $this->writeInsert($handle, $table, $columns, $rows);
                $statements++;
                $rows = [];
            }
        }

        if ($rows !== [] && $columns !== null) {
            $this->writeInsert($handle, $table, $columns, $rows);
            $statements++;
        }

        return $statements;
    }

    /**
     * @param resource $handle
     * @param list<string> $columns
     * @param list<string> $rows
     */
    private function writeInsert($handle, string $table, array $columns, array $rows): void
    {
        $quoted = array_map(fn (string $column): string => $this->quoteIdentifier($column), $columns);

        $this->write(
            $handle,
            'INSERT INTO ' . $this->quoteIdentifier($table)
            . ' (' . implode(', ', $quoted) . ') VALUES' . "\n"
            . implode(",\n", $rows) . ";\n",
        );
    }

    /**
     * @param resource $handle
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
        return '`' . str_replace('`', '``', $identifier) . '`';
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
