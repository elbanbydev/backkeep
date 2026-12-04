<?php

declare(strict_types=1);

namespace Backkeep\Destinations;

use Backkeep\Contracts\Destination;
use Backkeep\Exceptions\DestinationException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Filesystem\FilesystemManager;
use League\Flysystem\Ftp\FtpAdapter;

final class DestinationResolver
{
    public function __construct(
        private readonly Repository $config,
        private readonly FilesystemManager $filesystems,
        private readonly NamedDisks $disks,
    ) {}

    /**
     * Every destination enabled in the configuration, primary first.
     *
     * @return array<string, Destination>
     */
    public function all(): array
    {
        $destinations = [];

        $local = $this->section('local');
        if (($local['enabled'] ?? false) === true) {
            $secondary = isset($local['secondary_path']) ? trim((string) $local['secondary_path']) : '';
            $destinations['local'] = new LocalDestination(
                (string) ($local['path'] ?? storage_path('backkeep')),
                $secondary === '' ? null : $secondary,
            );
        }

        $ftp = $this->section('ftp');
        if (($ftp['enabled'] ?? false) === true) {
            $destinations['ftp'] = $this->ftp($ftp);
        }

        foreach ($this->disks->all() as $name => $destination) {
            $destinations[$name] = $destination;
        }

        $disk = $this->section('disk');
        if (($disk['enabled'] ?? false) === true) {
            $destinations['disk'] = new FilesystemDestination(
                $this->filesystems,
                (string) ($disk['disk'] ?? 'local'),
                (string) ($disk['path'] ?? 'backkeep'),
                'disk',
                (int) $this->config->get('backkeep.download.ttl', 0),
            );
        }

        return $destinations;
    }

    public function primary(): Destination
    {
        $all = $this->all();

        if ($all === []) {
            throw new DestinationException(
                'No backup destination is enabled. Turn on backkeep.destinations.local or configure another one.',
            );
        }

        $primary = reset($all);

        return $primary;
    }

    /**
     * @return array<string, mixed>
     */
    private function section(string $key): array
    {
        $value = $this->config->get('backkeep.destinations.'.$key, []);

        return is_array($value) ? $value : [];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function ftp(array $config): Destination
    {
        if (! class_exists(FtpAdapter::class)) {
            throw new DestinationException(
                'The FTP destination needs league/flysystem-ftp. Run: composer require league/flysystem-ftp',
            );
        }

        $host = (string) ($config['host'] ?? '');
        if ($host === '') {
            throw new DestinationException('The FTP destination is enabled but backkeep.destinations.ftp.host is empty.');
        }

        $this->filesystems->set('backkeep-ftp', $this->filesystems->build([
            'driver' => 'ftp',
            'host' => $host,
            'port' => (int) ($config['port'] ?? 21),
            'username' => (string) ($config['username'] ?? ''),
            'password' => (string) ($config['password'] ?? ''),
            // The login directory is the root. The folder below it is created on the first write,
            // where a root that does not exist yet makes Flysystem's FTP adapter fail outright.
            'root' => '',
            'passive' => (bool) ($config['passive'] ?? true),
            'ssl' => (bool) ($config['ssl'] ?? false),
            'timeout' => (int) ($config['timeout'] ?? 30),
        ]));

        return new FilesystemDestination(
            $this->filesystems,
            'backkeep-ftp',
            trim((string) ($config['path'] ?? ''), ''),
            'ftp',
        );
    }
}
