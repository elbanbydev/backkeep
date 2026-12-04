<?php

declare(strict_types=1);

namespace Hifz\Console;

use Hifz\Contracts\Destination;
use Hifz\Destinations\DestinationResolver;
use Hifz\Models\Backup;
use Hifz\Support\Checksum;
use Illuminate\Console\Command;

/**
 * Pulls each backup back down and compares it with the checksum taken when it
 * was written. This is the only way to know that the file on the bucket is
 * still the file you stored.
 */
final class VerifyCommand extends Command
{
    protected $signature = 'hifz:verify
        {id? : One backup id; omit to check the newest ones}
        {--limit=10 : How many recent backups to check when no id is given}';

    protected $description = 'Check stored backups against the checksum taken when they were written.';

    public function handle(DestinationResolver $destinations): int
    {
        $query = Backup::query()->whereNotNull('checksum')->orderByDesc('id');

        $id = $this->argument('id');

        if (is_string($id) && $id !== '') {
            $query->whereKey((int) $id);
        } else {
            $query->limit((int) $this->option('limit'));
        }

        $backups = $query->get();

        if ($backups->isEmpty()) {
            $this->info('No backups carry a checksum yet.');

            return self::SUCCESS;
        }

        $rows = [];
        $failed = false;
        $all = $destinations->all();

        foreach ($backups as $backup) {
            $destination = $all[$backup->destination ?? ''] ?? ($all === [] ? null : reset($all));

            if (! $destination instanceof Destination) {
                $rows[] = [$backup->getKey(), $backup->name, 'SKIP', 'no destination'];

                continue;
            }

            $temporary = tempnam(sys_get_temp_dir(), 'hifz-verify-');

            if ($temporary === false) {
                $rows[] = [$backup->getKey(), $backup->name, 'SKIP', 'no temp file'];

                continue;
            }

            try {
                $destination->copyTo($backup->fileName(), $temporary);
                $actual = Checksum::ofFile($temporary);
                $ok = hash_equals((string) $backup->checksum, $actual);
                $failed = $failed || ! $ok;
                $rows[] = [$backup->getKey(), $backup->name, $ok ? 'ok' : 'MISMATCH', substr($actual, 0, 12)];
            } catch (\Throwable $exception) {
                $failed = true;
                $rows[] = [$backup->getKey(), $backup->name, 'FAIL', $exception->getMessage()];
            } finally {
                @unlink($temporary);
            }
        }

        $this->table(['ID', 'Name', 'Result', 'Detail'], $rows);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
