<?php

declare(strict_types=1);

namespace Hifz\Destinations;

use Hifz\Exceptions\HifzException;

/**
 * Proves destinations can take a file: writes a small probe, reads the size
 * back and removes it again. Shared by `hifz:destinations` and the admin UI.
 */
final class DestinationProbe
{
    public function __construct(private readonly DestinationResolver $destinations) {}

    /**
     * @return list<array{destination:string, ok:bool, detail:string, bytes:int|null}>
     */
    public function run(bool $keep = false): array
    {
        $all = $this->destinations->all();

        if ($all === []) {
            throw new HifzException('No destination is enabled.');
        }

        $probe = tempnam(sys_get_temp_dir(), 'hifz-probe-');

        if ($probe === false) {
            throw new HifzException('Could not create a probe file.');
        }

        file_put_contents($probe, 'hifz destination probe');
        $name = 'hifz-probe-'.bin2hex(random_bytes(4)).'.txt';
        $rows = [];

        foreach ($all as $key => $destination) {
            try {
                $location = $destination->put($probe, $name);
                $size = $destination->size($name);
                $exists = $destination->exists($name);

                if (! $keep) {
                    $destination->delete($name);
                }

                $rows[] = [
                    'destination' => (string) $key,
                    'ok' => $exists && $size !== null && $size > 0,
                    'detail' => (string) $location,
                    'bytes' => $size,
                ];
            } catch (\Throwable $exception) {
                $rows[] = ['destination' => (string) $key, 'ok' => false, 'detail' => $exception->getMessage(), 'bytes' => null];
            }
        }

        @unlink($probe);

        return $rows;
    }
}
