<?php

declare(strict_types=1);

namespace Backkeep\Tests\Support;

use Illuminate\Contracts\Filesystem\Filesystem;

/**
 * A remote disk that dies halfway through an upload.
 *
 * It is the shape of a dropped network, not of a disk that says no at once:
 * the bytes go out for a while and then the connection goes away, which is
 * the case a backup has to survive without recording a copy that is not there.
 */
final class FlakyDisk implements Filesystem
{
    /** @var array<int, string> */
    public array $attempted = [];

    public function __construct(private readonly float $before = 0.5) {}

    /**
     * @param  array<string, mixed>  $options
     */
    public function put($path, $contents, $options = []): bool
    {
        $this->attempted[] = (string) $path;

        if (is_resource($contents)) {
            $bytes = (int) fstat($contents)['size'];
            $send = (int) floor($bytes * $this->before);
            fread($contents, max(1, $send));
        }

        throw new \RuntimeException('Connection reset by peer');
    }

    public function path($path): string
    {
        return (string) $path;
    }

    public function exists($path): bool
    {
        return false;
    }

    public function get($path): ?string
    {
        return null;
    }

    /**
     * @return resource|null
     */
    public function readStream($path)
    {
        return null;
    }

    public function putFile($path, $file = null, $options = []): false|string
    {
        return false;
    }

    public function putFileAs($path, $file, $name = null, $options = []): false|string
    {
        return false;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function writeStream($path, $resource, array $options = []): bool
    {
        return $this->put($path, $resource, $options);
    }

    public function getVisibility($path): string
    {
        return 'private';
    }

    public function setVisibility($path, $visibility): bool
    {
        return false;
    }

    public function prepend($path, $data): bool
    {
        return false;
    }

    public function append($path, $data): bool
    {
        return false;
    }

    /**
     * @param  string|array<int, string>  $paths
     */
    public function delete($paths): bool
    {
        return false;
    }

    public function copy($from, $to): bool
    {
        return false;
    }

    public function move($from, $to): bool
    {
        return false;
    }

    public function size($path): int
    {
        return 0;
    }

    public function lastModified($path): int
    {
        return 0;
    }

    /**
     * @return array<int, string>
     */
    public function files($directory = null, $recursive = false): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    public function allFiles($directory = null): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    public function directories($directory = null, $recursive = false): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    public function allDirectories($directory = null): array
    {
        return [];
    }

    public function makeDirectory($path): bool
    {
        return false;
    }

    public function deleteDirectory($directory): bool
    {
        return false;
    }
}
