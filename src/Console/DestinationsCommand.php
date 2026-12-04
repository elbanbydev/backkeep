<?php

declare(strict_types=1);

namespace Hifz\Console;

use Hifz\Destinations\DestinationProbe;
use Hifz\Exceptions\HifzException;
use Illuminate\Console\Command;

/**
 * Proves every destination can take a file, before you need it to.
 *
 * It writes a small probe, reads the size back and deletes it again, so a
 * bucket with a wrong key or a folder with wrong permissions fails here and
 * not at 3am.
 */
final class DestinationsCommand extends Command
{
    protected $signature = 'hifz:destinations {--keep : Leave the probe files in place}';

    protected $description = 'Check every configured destination can store and remove a file.';

    public function handle(DestinationProbe $probe): int
    {
        try {
            $results = $probe->run((bool) $this->option('keep'));
        } catch (HifzException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $failed = false;
        $rows = [];

        foreach ($results as $result) {
            $failed = $failed || ! $result['ok'];
            $rows[] = [$result['destination'], $result['ok'] ? 'ok' : 'FAIL', $result['detail'], $result['bytes'] === null ? '-' : (string) $result['bytes']];
        }

        $this->table(['Destination', 'Result', 'Location / error', 'Bytes'], $rows);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
