<?php

declare(strict_types=1);

namespace Hifz\Database;

use Hifz\Contracts\DatabaseDumper;
use Hifz\Exceptions\BackupFailedException;
use Hifz\Support\ProcessRunner;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\DatabaseManager;

/**
 * Picks the right dumper for the connection the application already uses.
 */
final class DumperFactory
{
    public function __construct(
        private readonly DatabaseManager $database,
        private readonly Repository $config,
        private readonly ProcessRunner $runner,
    ) {}

    public function make(): DatabaseDumper
    {
        $configured = $this->config->get('hifz.database.connection');
        $name = is_string($configured) && trim($configured) !== '' ? trim($configured) : null;

        $connection = $this->database->connection($name);
        $driver = $connection->getDriverName();

        $chunk = (int) $this->config->get('hifz.database.chunk', 500);
        $excluded = $this->config->get('hifz.database.exclude_tables', []);
        $excludeTables = [];

        if (is_array($excluded)) {
            foreach ($excluded as $table) {
                if (is_string($table) && trim($table) !== '') {
                    $excludeTables[] = trim($table);
                }
            }
        }

        return match ($driver) {
            'mysql', 'mariadb' => new MySqlDumper($connection->getPdo(), $chunk, $excludeTables),
            'sqlite' => new SqliteDumper($connection->getPdo(), (string) $connection->getConfig('database')),
            'pgsql' => new PgsqlDumper(
                [
                    'host' => (string) ($connection->getConfig('host') ?? '127.0.0.1'),
                    'port' => (string) ($connection->getConfig('port') ?? '5432'),
                    'database' => (string) ($connection->getConfig('database') ?? ''),
                    'username' => (string) ($connection->getConfig('username') ?? ''),
                    'password' => (string) ($connection->getConfig('password') ?? ''),
                ],
                $this->config->get('hifz.database.dump.binary') === null
                    ? null
                    : (string) $this->config->get('hifz.database.dump.binary'),
                $this->config->get('hifz.database.restore.binary') === null
                    ? null
                    : (string) $this->config->get('hifz.database.restore.binary'),
                (int) $this->config->get('hifz.database.dump.timeout', 600),
                $this->runner,
                $connection,
            ),
            default => throw new BackupFailedException(sprintf(
                'Hifz cannot dump a [%s] connection. Supported drivers: mysql, mariadb, sqlite, pgsql.',
                $driver,
            )),
        };
    }
}
