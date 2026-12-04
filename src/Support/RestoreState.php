<?php

declare(strict_types=1);

namespace Hifz\Support;

use Illuminate\Contracts\Config\Repository;

/**
 * A note on disk that says a restore is running, and what to do if it never
 * finished.
 *
 * The process that restores can die in ways no finally block survives: a
 * killed worker, a restart, a fatal error, a deploy in the middle. When that
 * happens the marker is still there, so `php artisan hifz:recover` can say
 * what was being restored, whether the application was taken offline, and
 * which pre-restore backup to go back to.
 */
final class RestoreState
{
    public function __construct(private readonly Repository $config) {}

    public function path(): string
    {
        $configured = $this->config->get('hifz.restore.state_path');

        if (is_string($configured) && trim($configured) !== '') {
            return $configured;
        }

        return storage_path('app/hifz/restore-in-progress.json');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function read(): ?array
    {
        $path = $this->path();

        if (! is_file($path)) {
            return null;
        }

        $raw = @file_get_contents($path);

        if ($raw === false || trim($raw) === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array{id:int, name:string, destination:string|null, path:string|null, size:int|null, type:string}|null  $safety
     */
    public function start(
        int $backupId,
        string $backupName,
        string $type,
        ?array $safety,
        bool $maintenance,
    ): void {
        $this->write([
            'backup_id' => $backupId,
            'backup_name' => $backupName,
            'type' => $type,
            'safety_backup_id' => $safety['id'] ?? null,
            'safety_backup_name' => $safety['name'] ?? null,
            'safety_backup_destination' => $safety['destination'] ?? null,
            'safety_backup_path' => $safety['path'] ?? null,
            'safety_backup_size' => $safety['size'] ?? null,
            'safety_backup_type' => $safety['type'] ?? null,
            'maintenance' => $maintenance,
            'started_at' => date('c'),
            'failed' => false,
            'error' => null,
            'finished_at' => null,
        ]);
    }

    public function fail(string $message): void
    {
        $state = $this->read() ?? [];

        $state['failed'] = true;
        $state['error'] = $message;
        $state['finished_at'] = date('c');

        $this->write($state);
    }

    public function finish(): void
    {
        $this->clear();
    }

    public function clear(): void
    {
        $path = $this->path();

        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function write(array $state): void
    {
        $path = $this->path();
        $directory = dirname($path);

        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            return;
        }

        $encoded = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($encoded !== false) {
            @file_put_contents($path, $encoded."\n");
        }
    }
}
