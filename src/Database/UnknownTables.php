<?php

declare(strict_types=1);

namespace Backkeep\Database;

use Illuminate\Database\Connection;

/**
 * Tables that exist now but are not in a dump.
 *
 * A restore replaces the tables a dump holds and leaves every other table
 * alone, so a table created after the backup survives. With
 * backkeep.restore.drop_unknown_tables on, those are dropped so the database ends
 * up as it was. Only MySQL and MariaDB: a SQLite restore replaces the whole
 * file already, and PostgreSQL dumps are applied by psql.
 */
final class UnknownTables
{
    /**
     * @param  list<string>  $keep  Tables that are never dropped.
     * @return list<string>
     */
    public static function find(Connection $connection, string $sqlPath, array $keep): array
    {
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return [];
        }

        $inDump = array_flip(self::tablesInDump($sqlPath));

        if ($inDump === []) {
            // A dump with no tables in it is not a state to drop everything to.
            return [];
        }

        $protected = array_flip($keep);
        $unknown = [];

        foreach ($connection->select('SHOW FULL TABLES') as $row) {
            $values = array_values((array) $row);
            $name = (string) ($values[0] ?? '');
            $type = strtoupper((string) ($values[1] ?? 'BASE TABLE'));

            if ($name === '' || $type !== 'BASE TABLE' || isset($inDump[$name]) || isset($protected[$name])) {
                continue;
            }

            $unknown[] = $name;
        }

        sort($unknown);

        return $unknown;
    }

    /**
     * The tables a dump creates, read line by line so a large dump is not held in memory.
     *
     * @return list<string>
     */
    private static function tablesInDump(string $sqlPath): array
    {
        $handle = @fopen($sqlPath, 'rb');

        if ($handle === false) {
            return [];
        }

        $tables = [];
        $continued = false;

        while (($line = fgets($handle, 4096)) !== false) {
            if (! $continued && preg_match('/^CREATE TABLE (?:IF NOT EXISTS )?`([^`]+)`/i', $line, $match) === 1) {
                $tables[] = $match[1];
            }

            $continued = ! str_ends_with($line, "\n");
        }

        fclose($handle);

        return $tables;
    }

    /**
     * @param  list<string>  $tables
     */
    public static function drop(Connection $connection, array $tables): void
    {
        if ($tables === []) {
            return;
        }

        $connection->statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach ($tables as $table) {
                $connection->statement('DROP TABLE IF EXISTS `'.str_replace('`', '``', $table).'`');
            }
        } finally {
            $connection->statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }
}
