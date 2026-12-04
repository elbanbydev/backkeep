<?php

declare(strict_types=1);

namespace Hifz\Console;

use Hifz\Destinations\DestinationResolver;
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

    public function handle(DestinationResolver $destinations): int
    {
        $all = $destinations->all();

        if ($all === []) {
            $this->error('No destination is enabled.');

            return self::FAILURE;
        }

        $rows = [];
        $failed = false;
        $probe = tempnam(sys_get_temp_dir(), 'hifz-probe-');

        if ($probe === false) {
            $this->error('Could not create a probe file.');

            return self::FAILURE;
        }

        file_put_contents($probe, 'hifz destination probe');
        $name = 'hifz-probe-'.bin2hex(random_bytes(4)).'.txt';

        foreach ($all as $key => $destination) {
            try {
                $location = $destination->put($probe, $name);
                $size = $destination->size($name);
                $exists = $destination->exists($name);

                if (! (bool) $this->option('keep')) {
                    $destination->delete($name);
                }

                $ok = $exists && $size !== null && $size > 0;
                $failed = $failed || ! $ok;

                $rows[] = [$key, $ok ? 'ok' : 'FAIL', $location, $size === null ? '-' : (string) $size];
            } catch (\Throwable $exception) {
                $failed = true;
                $rows[] = [$key, 'FAIL', $exception->getMessage(), '-'];
            }
        }

        @unlink($probe);

        $this->table(['Destination', 'Result', 'Location / error', 'Bytes'], $rows);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
