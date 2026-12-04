<?php

declare(strict_types=1);

namespace Backkeep\Contracts;

use Backkeep\Exceptions\BackupFailedException;

interface Archiver
{
    /**
     * @param  list<string>  $paths  absolute file or directory paths
     * @param  list<string>  $exclude  path segments that disqualify a file
     * @return array{files:int,entries:int} what went in
     *
     * @throws BackupFailedException
     */
    public function archive(array $paths, string $targetZip, array $exclude = [], bool $followLinks = false): array;

    /**
     * @return int number of entries extracted
     *
     * @throws BackupFailedException
     */
    public function extract(string $zipPath, string $targetDirectory): int;
}
