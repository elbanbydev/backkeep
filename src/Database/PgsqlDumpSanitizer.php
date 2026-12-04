<?php

declare(strict_types=1);

namespace Backkeep\Database;

/**
 * Removes session settings a dump sets but the target server does not know.
 *
 * pg_dump writes its session settings at the top of every dump, and a client
 * from a newer major version can write a setting that an older server has
 * never heard of: pg_dump 17 adds `SET transaction_timeout = 0;`, and
 * PostgreSQL 16 answers "unrecognized configuration parameter". psql stops on
 * that line, so the restore never runs, and the operator sees a version
 * mismatch that looks like a broken backup.
 *
 * The settings are only session behaviour for the restore itself. Dropping the
 * ones the server does not have changes nothing else, and every setting the
 * server does have is kept exactly as dumped.
 */
final class PgsqlDumpSanitizer
{
    /**
     * Returns the path of a cleaned copy, or null when the dump needed no change.
     *
     * @param  list<string>  $knownSettings  setting names reported by the target server
     */
    public static function clean(string $dumpPath, array $knownSettings): ?string
    {
        $known = [];

        foreach ($knownSettings as $setting) {
            $known[strtolower($setting)] = true;
        }

        if ($known === []) {
            return null;
        }

        $handle = fopen($dumpPath, 'rb');

        if ($handle === false) {
            return null;
        }

        $preamble = [];

        while (($line = fgets($handle)) !== false) {
            $preamble[] = $line;

            if (! self::isPreamble($line)) {
                break;
            }
        }

        $kept = [];
        $dropped = 0;

        foreach ($preamble as $line) {
            $setting = self::settingName($line);

            if ($setting !== null && ! isset($known[strtolower($setting)])) {
                $dropped++;

                continue;
            }

            $kept[] = $line;
        }

        if ($dropped === 0) {
            fclose($handle);

            return null;
        }

        $copy = tempnam(sys_get_temp_dir(), 'backkeep-pg-restore-');

        if ($copy === false) {
            fclose($handle);

            return null;
        }

        $target = fopen($copy, 'wb');

        if ($target === false) {
            fclose($handle);

            return null;
        }

        fwrite($target, implode('', $kept));
        stream_copy_to_stream($handle, $target);

        fclose($target);
        fclose($handle);

        return $copy;
    }

    /**
     * The top of a pg_dump file is comments, psql meta commands and session
     * settings. Data is never scanned, so a table that stores a line looking
     * like a setting keeps it.
     */
    private static function isPreamble(string $line): bool
    {
        $trimmed = ltrim($line);

        if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '/*')) {
            return true;
        }

        if (str_starts_with($trimmed, '\\')) {
            return true;
        }

        if (stripos($trimmed, 'SELECT pg_catalog.set_config') === 0) {
            return true;
        }

        return self::settingName($line) !== null;
    }

    private static function settingName(string $line): ?string
    {
        if (preg_match('/^SET\s+"?([A-Za-z_][A-Za-z0-9_.]*)"?\s*=/i', $line, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }
}
