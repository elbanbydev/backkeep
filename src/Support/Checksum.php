<?php

declare(strict_types=1);

namespace Backkeep\Support;

use Backkeep\Exceptions\BackkeepException;

/**
 * SHA-256 of a backup artifact, read in chunks so a 4 GB archive does not
 * have to fit in memory.
 *
 * A backup you cannot prove is the backup you took is a guess. This is the
 * number that turns "the file is there" into "the file is the same one".
 */
final class Checksum
{
    public static function ofFile(string $path): string
    {
        if (! is_file($path)) {
            throw new BackkeepException(sprintf('There is no file at [%s] to check.', $path));
        }

        $hash = hash_file('sha256', $path);

        if ($hash === false) {
            throw new BackkeepException(sprintf('Could not read [%s] to check it.', $path));
        }

        return $hash;
    }

    public static function matches(string $path, string $expected): bool
    {
        return hash_equals($expected, self::ofFile($path));
    }
}
