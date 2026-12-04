<?php

declare(strict_types=1);

namespace Hifz\Ui;

use Hifz\Exceptions\HifzException;
use Illuminate\Contracts\Config\Repository;

/**
 * The settings page, without letting a web page rewrite your .env.
 *
 * The config file stays the source of truth. What someone changes in the UI is
 * written to one JSON file in storage and laid over the config when the
 * package boots, so it survives a restart, is visible in one place, and can be
 * reset from the same page.
 */
final class SettingsStore
{
    /**
     * Every key the settings page may change, with the type it is stored as.
     * Anything not in this list cannot be written from the UI: the encryption
     * key, for one, never travels through a browser.
     *
     * @var array<string, string>
     */
    public const EDITABLE = [
        // General
        'hifz.enabled' => 'bool',
        'hifz.environment' => 'string',
        'hifz.environments' => 'lines',
        'hifz.download.enabled' => 'bool',
        'hifz.download.ttl' => 'int',
        'hifz.ui.per_page' => 'int',
        'hifz.ui.title' => 'string',
        // Database
        'hifz.database.connection' => 'string',
        'hifz.database.chunk' => 'int',
        'hifz.database.exclude_tables' => 'lines',
        'hifz.database.dump.binary' => 'string',
        'hifz.database.dump.timeout' => 'int',
        'hifz.database.restore.binary' => 'string',
        'hifz.database.restore.timeout' => 'int',
        // Files and archive
        'hifz.files.include' => 'lines',
        'hifz.files.exclude' => 'lines',
        'hifz.files.follow_links' => 'bool',
        'hifz.archive.compression' => 'bool',
        'hifz.archive.encryption.enabled' => 'bool',
        'hifz.archive.temporary_path' => 'string',
        // Destinations (no usernames, passwords or keys: those stay in config)
        'hifz.destinations.local.enabled' => 'bool',
        'hifz.destinations.local.path' => 'string',
        'hifz.destinations.local.secondary_path' => 'string',
        'hifz.destinations.ftp.enabled' => 'bool',
        'hifz.destinations.ftp.host' => 'string',
        'hifz.destinations.ftp.port' => 'int',
        'hifz.destinations.ftp.path' => 'string',
        'hifz.destinations.ftp.passive' => 'bool',
        'hifz.destinations.ftp.ssl' => 'bool',
        'hifz.destinations.ftp.timeout' => 'int',
        'hifz.destinations.disk.enabled' => 'bool',
        'hifz.destinations.disk.disk' => 'string',
        'hifz.destinations.disk.path' => 'string',
        // Retention, schedule, monitoring
        'hifz.retention.max_count' => 'int',
        'hifz.retention.auto_cleanup' => 'bool',
        'hifz.retention.keep_failed' => 'bool',
        'hifz.schedule.enabled' => 'bool',
        'hifz.schedule.frequency' => 'string',
        'hifz.schedule.hour' => 'int',
        'hifz.schedule.minute' => 'int',
        'hifz.schedule.type' => 'string',
        'hifz.schedule.environment' => 'string',
        'hifz.monitoring.stale_after_hours' => 'int',
        'hifz.monitoring.minimum_free_megabytes' => 'int',
        // Restore
        'hifz.restore.maintenance_mode' => 'bool',
        'hifz.restore.safety_backup' => 'bool',
        'hifz.restore.drop_unknown_tables' => 'bool',
        'hifz.restore.safety_retries' => 'int',
        'hifz.restore.safety_path' => 'string',
        'hifz.restore.state_path' => 'string',
        'hifz.lock_seconds' => 'int',
        // Queue
        'hifz.queue.sync' => 'bool',
        'hifz.queue.connection' => 'string',
        'hifz.queue.queue' => 'string',
        'hifz.queue.timeout' => 'int',
        // Notifications (webhook URLs are secrets and stay in config)
        'hifz.notifications.mail.enabled' => 'bool',
        'hifz.notifications.mail.to' => 'list',
        'hifz.notifications.mail.on_success' => 'bool',
        'hifz.notifications.mail.on_failure' => 'bool',
        'hifz.notifications.mail.include_download_links' => 'bool',
    ];

    /**
     * Allowed values for the keys that take one of a few words.
     *
     * @var array<string, list<string>>
     */
    public const CHOICES = [
        'hifz.schedule.frequency' => ['daily', 'weekly', 'monthly'],
        'hifz.schedule.type' => ['full', 'database', 'files'],
    ];

    /**
     * The range a number has to fall in, as [min, max].
     *
     * @var array<string, array{int, int}>
     */
    private const RANGES = [
        'hifz.database.chunk' => [1, 100000],
        'hifz.database.dump.timeout' => [1, 86400],
        'hifz.database.restore.timeout' => [1, 86400],
        'hifz.destinations.ftp.port' => [1, 65535],
        'hifz.destinations.ftp.timeout' => [1, 3600],
        'hifz.retention.max_count' => [1, 100000],
        'hifz.schedule.hour' => [0, 23],
        'hifz.schedule.minute' => [0, 59],
        'hifz.monitoring.stale_after_hours' => [1, 8760],
        'hifz.monitoring.minimum_free_megabytes' => [0, 100000000],
        'hifz.restore.safety_retries' => [1, 20],
        'hifz.lock_seconds' => [60, 604800],
        'hifz.queue.timeout' => [60, 86400],
        'hifz.download.ttl' => [1, 525600],
        'hifz.ui.per_page' => [5, 200],
    ];

    public function __construct(private readonly Repository $config) {}

    public function path(): string
    {
        $configured = $this->config->get('hifz.ui.settings_path');

        if (is_string($configured) && trim($configured) !== '') {
            return $configured;
        }

        return storage_path('app/hifz/settings.json');
    }

    /**
     * @return array<string, mixed>
     */
    public function overrides(): array
    {
        $path = $this->path();

        if (! is_file($path)) {
            return [];
        }

        $raw = @file_get_contents($path);

        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return [];
        }

        $overrides = [];

        foreach ($decoded as $key => $value) {
            if (is_string($key) && array_key_exists($key, self::EDITABLE)) {
                $overrides[$key] = $value;
            }
        }

        return $overrides;
    }

    /**
     * Lay the saved values over the configuration.
     */
    public function apply(): void
    {
        foreach ($this->overrides() as $key => $value) {
            $this->config->set($key, $value);
        }
    }

    /**
     * @return array<string, mixed> the values as they are right now
     */
    public function effective(): array
    {
        $values = [];

        foreach (self::EDITABLE as $key => $type) {
            $values[$key] = $this->config->get($key);
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> the values that were saved
     */
    public function save(array $input): array
    {
        $saved = [];

        foreach (self::EDITABLE as $key => $type) {
            if (! array_key_exists($key, $input)) {
                continue;
            }

            $value = $this->coerce($key, $type, $input[$key]);

            if ($key === 'hifz.archive.encryption.enabled' && $value === true) {
                $encryptionKey = $this->config->get('hifz.archive.encryption.key');

                if (! is_string($encryptionKey) || trim($encryptionKey) === '') {
                    throw new HifzException('Encryption needs a key, and the key is only ever set in config (HIFZ_ENCRYPTION_KEY). Set it there first.');
                }
            }

            $saved[$key] = $value;
        }

        $this->write(array_merge($this->overrides(), $saved));

        foreach ($saved as $key => $value) {
            $this->config->set($key, $value);
        }

        return $saved;
    }

    public function reset(): void
    {
        $path = $this->path();

        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function write(array $values): void
    {
        $path = $this->path();
        $directory = dirname($path);

        if (! is_dir($directory) && ! @mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new HifzException(sprintf('Could not create [%s] to save settings.', $directory));
        }

        $encoded = json_encode($values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($encoded === false || @file_put_contents($path, $encoded."\n") === false) {
            throw new HifzException(sprintf('Could not write settings to [%s].', $path));
        }

        @chmod($path, 0640);
    }

    private function coerce(string $key, string $type, mixed $value): mixed
    {
        return match ($type) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL),
            'int' => $this->integer($key, $value),
            'list' => $this->list($value),
            'lines' => $this->lines($key, $value),
            default => $this->text($key, $value),
        };
    }

    private function text(string $key, mixed $value): ?string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        if (isset(self::CHOICES[$key]) && ! in_array($text, self::CHOICES[$key], true)) {
            throw new HifzException(sprintf('[%s] has to be one of: %s.', $key, implode(', ', self::CHOICES[$key])));
        }

        if (in_array($key, ['hifz.environment', 'hifz.destinations.local.path'], true) && $text === '') {
            throw new HifzException(sprintf('[%s] cannot be empty.', $key));
        }

        return $text === '' ? null : $text;
    }

    /**
     * One entry per line (or comma), for paths and names that may hold spaces.
     *
     * @return list<string>
     */
    private function lines(string $key, mixed $value): array
    {
        $items = is_array($value) ? $value : (preg_split('/[\r\n,]+/', (string) $value) ?: []);
        $clean = [];

        foreach ($items as $item) {
            if (is_string($item) && trim($item) !== '') {
                $clean[] = trim($item);
            }
        }

        $clean = array_values(array_unique($clean));

        if (in_array($key, ['hifz.files.include', 'hifz.environments'], true) && $clean === []) {
            throw new HifzException(sprintf('[%s] needs at least one entry.', $key));
        }

        if ($key === 'hifz.files.include') {
            foreach ($clean as $path) {
                if (! file_exists($path) && ! file_exists(base_path($path))) {
                    throw new HifzException(sprintf('The path [%s] does not exist, so a backup would silently skip it.', $path));
                }
            }
        }

        return $clean;
    }

    private function integer(string $key, mixed $value): int
    {
        if (! is_numeric($value)) {
            throw new HifzException(sprintf('[%s] has to be a number.', $key));
        }

        $number = (int) $value;

        if ($number < 0) {
            throw new HifzException(sprintf('[%s] cannot be negative.', $key));
        }

        if (isset(self::RANGES[$key])) {
            [$min, $max] = self::RANGES[$key];

            if ($number < $min || $number > $max) {
                throw new HifzException(sprintf('[%s] has to be between %d and %d.', $key, $min, $max));
            }
        }

        return $number;
    }

    /**
     * @return list<string>
     */
    private function list(mixed $value): array
    {
        if (is_array($value)) {
            $items = $value;
        } else {
            $items = preg_split('/[\s,]+/', (string) $value) ?: [];
        }

        $clean = [];

        foreach ($items as $item) {
            if (is_string($item) && trim($item) !== '') {
                $clean[] = trim($item);
            }
        }

        return array_values(array_unique($clean));
    }
}
