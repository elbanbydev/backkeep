<?php

declare(strict_types=1);

namespace Backkeep\Contracts;

use Backkeep\Exceptions\BackupFailedException;

interface DatabaseDumper
{
    /**
     * Write a dump of the configured connection to $targetPath and return the
     * number of statements written.
     *
     * @throws BackupFailedException
     */
    public function dump(string $targetPath): int;

    /**
     * Load a dump file back into the configured connection.
     *
     * @return int number of statements executed
     *
     * @throws BackupFailedException
     */
    public function restore(string $dumpPath): int;

    /**
     * Count the tables the dumper can see, for the system self-test.
     */
    public function tableCount(): int;
}
