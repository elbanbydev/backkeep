<?php

declare(strict_types=1);

namespace Hifz\Support;

/**
 * Turns the paths people write in configuration into absolute paths.
 *
 * Absolute paths are kept as they are. A relative path is resolved against
 * the application base path, so "storage/app/public" means what it looks like
 * it means in a Laravel application.
 */
final class PathResolver
{
    public function __construct(private readonly string $basePath)
    {
    }

    public function absolute(string $path): string
    {
        $path = trim($path);

        if ($path === '') {
            return $this->basePath;
        }

        if ($this->isAbsolute($path)) {
            return rtrim(str_replace('\\', '/', $path), '/');
        }

        return rtrim($this->basePath, '/') . '/' . trim(str_replace('\\', '/', $path), '/');
    }

    public function isAbsolute(string $path): bool
    {
        if (str_starts_with($path, '/')) {
            return true;
        }

        return (bool) preg_match('/^[A-Za-z]:[\\\\\/]/', $path);
    }

    /**
     * A path as it is most useful to a human: relative to the application
     * root when it lives there, absolute otherwise.
     */
    public function display(string $absolute): string
    {
        $base = rtrim($this->basePath, '/') . '/';

        return str_starts_with($absolute, $base)
            ? substr($absolute, strlen($base))
            : $absolute;
    }
}
