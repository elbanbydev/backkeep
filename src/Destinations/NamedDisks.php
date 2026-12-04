<?php

declare(strict_types=1);

namespace Backkeep\Destinations;

use Backkeep\Contracts\Destination;
use Backkeep\Exceptions\DestinationException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Filesystem\FilesystemManager;

/**
 * Any number of named disks, in a deliberate order.
 *
 * The base package offers one `disk` destination. Real setups want more than
 * one: the S3 bucket as the durable copy, the R2 bucket as the cheap one, a
 * local disk as the fast one. Each entry here becomes a destination named
 * after its key, and the order in the configuration is the order they are
 * tried, so the first one that accepts the file is the primary.
 */
final class NamedDisks
{
    public function __construct(
        private readonly Repository $config,
        private readonly FilesystemManager $filesystems,
    ) {}

    /**
     * @return array<string, Destination>
     */
    public function all(): array
    {
        $configured = $this->config->get('backkeep.destinations.disks', []);

        if (! is_array($configured)) {
            return [];
        }

        $destinations = [];

        foreach ($configured as $name => $settings) {
            if (! is_string($name) || ! is_array($settings)) {
                continue;
            }

            if (($settings['enabled'] ?? true) !== true) {
                continue;
            }

            $disk = $settings['disk'] ?? null;

            if (! is_string($disk) || trim($disk) === '') {
                throw new DestinationException(sprintf(
                    'The [%s] backup destination has no disk configured.',
                    $name,
                ));
            }

            $destination = new FilesystemDestination(
                $this->filesystems,
                trim($disk),
                (string) ($settings['path'] ?? 'backkeep'),
                $name,
                (int) ($settings['temporary_url_minutes'] ?? 0),
            );

            $attempts = (int) ($settings['attempts'] ?? 1);

            $destinations[$name] = $attempts > 1
                ? new RetryingDestination($destination, $attempts, (int) ($settings['retry_delay_ms'] ?? 500))
                : $destination;
        }

        return $destinations;
    }
}
