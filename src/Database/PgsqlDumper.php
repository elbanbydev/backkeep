<?php

declare(strict_types=1);

namespace Backkeep\Database;

use Backkeep\Contracts\DatabaseDumper;
use Backkeep\Exceptions\BackkeepException;
use Backkeep\Exceptions\BackupFailedException;
use Backkeep\Support\ProcessRunner;
use Illuminate\Database\Connection;

/**
 * PostgreSQL dumps through the official client binaries.
 *
 * A hand written PostgreSQL dump would have to reimplement sequences,
 * defaults, constraints, extensions and ownership, and get every one of them
 * right. pg_dump already does. If the binary is missing this fails with a
 * message that says so, instead of producing a dump that looks fine and
 * restores to a broken schema.
 */
final class PgsqlDumper implements DatabaseDumper
{
    /**
     * @param  array{host:string, port:string, database:string, username:string, password:string}  $connection
     */
    public function __construct(
        private readonly array $connection,
        private readonly ?string $dumpBinary = null,
        private readonly ?string $restoreBinary = null,
        private readonly int $timeout = 600,
        private readonly ?ProcessRunner $runner = null,
        private readonly ?Connection $database = null,
    ) {}

    public function dump(string $targetPath): int
    {
        $this->run(
            $this->binary($this->dumpBinary, 'pg_dump'),
            array_merge($this->connectionArguments(), ['--no-owner', '--no-privileges', '--clean', '--if-exists', '-f', $targetPath]),
        );

        return 1;
    }

    public function restore(string $dumpPath): int
    {
        if (! is_file($dumpPath)) {
            throw new BackupFailedException(sprintf('The dump [%s] is missing.', $dumpPath));
        }

        $cleaned = $this->cleanDump($dumpPath);

        try {
            $this->run(
                $this->binary($this->restoreBinary, 'psql'),
                array_merge($this->connectionArguments(), ['-v', 'ON_ERROR_STOP=1', '--single-transaction', '-f', $cleaned]),
            );
        } finally {
            if ($cleaned !== $dumpPath) {
                @unlink($cleaned);
            }
        }

        return 1;
    }

    /**
     * A dump written by a newer pg_dump can set a session setting this server
     * does not have, and psql then stops before restoring anything.
     */
    private function cleanDump(string $dumpPath): string
    {
        if ($this->database === null) {
            return $dumpPath;
        }

        try {
            $statement = $this->database->getPdo()->query('select name from pg_settings');

            if ($statement === false) {
                return $dumpPath;
            }

            /** @var list<string> $settings */
            $settings = $statement->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\Throwable) {
            return $dumpPath;
        }

        return PgsqlDumpSanitizer::clean($dumpPath, $settings) ?? $dumpPath;
    }

    public function tableCount(): int
    {
        // Counted by the caller through the connection; see DumperFactory.
        return 0;
    }

    /**
     * @param  list<string>  $arguments
     */
    private function run(string $binary, array $arguments): void
    {
        $runner = $this->runner ?? new ProcessRunner;

        $environment = [];

        if ($this->connection['password'] !== '') {
            $environment['PGPASSWORD'] = $this->connection['password'];
        }

        try {
            $runner->run(array_merge([$binary], $arguments), $environment, $this->timeout);
        } catch (BackkeepException $exception) {
            throw new BackupFailedException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @return list<string>
     */
    private function connectionArguments(): array
    {
        $arguments = ['-h', $this->connection['host'], '-p', $this->connection['port'], '-U', $this->connection['username']];

        if ($this->connection['database'] !== '') {
            $arguments[] = '-d';
            $arguments[] = $this->connection['database'];
        }

        return $arguments;
    }

    private function binary(?string $configured, string $fallback): string
    {
        $binary = $configured === null ? '' : trim($configured);

        return $binary === '' ? $fallback : $binary;
    }
}
