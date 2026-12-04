<?php

declare(strict_types=1);

namespace Hifz\Database;

use Illuminate\Database\Connection;

/**
 * Tables that exist now but are not in a dump.
 *
 * A restore replaces the tables a dump holds and leaves every other table
 * alone, so a table created after the backup survives. With
 * hifz.restore.drop_unknown_tables on, those are dropped so the database ends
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

        $sql = (string) @file_get_contents($sqlPath);
        preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`([^`]+)`/i', $sql, $matches);

        $inDump = array_flip($matches[1]);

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
