<?php

declare(strict_types=1);

namespace Backkeep\Ui;

use Backkeep\Exceptions\BackkeepException;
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
        'backkeep.enabled' => 'bool',
        'backkeep.environment' => 'string',
        'backkeep.environments' => 'lines',
        'backkeep.download.enabled' => 'bool',
        'backkeep.download.ttl' => 'int',
        'backkeep.ui.per_page' => 'int',
        'backkeep.ui.title' => 'string',
        // Database
        'backkeep.database.connection' => 'string',
        'backkeep.database.chunk' => 'int',
        'backkeep.database.exclude_tables' => 'lines',
        'backkeep.database.dump.binary' => 'string',
        'backkeep.database.dump.timeout' => 'int',
        'backkeep.database.restore.binary' => 'string',
        'backkeep.database.restore.timeout' => 'int',
        // Files and archive
        'backkeep.files.include' => 'lines',
        'backkeep.files.exclude' => 'lines',
        'backkeep.files.follow_links' => 'bool',
        'backkeep.archive.compression' => 'bool',
        'backkeep.archive.encryption.enabled' => 'bool',
        'backkeep.archive.temporary_path' => 'string',
        // Destinations (no usernames, passwords or keys: those stay in config)
        'backkeep.destinations.local.enabled' => 'bool',
        'backkeep.destinations.local.path' => 'string',
        'backkeep.destinations.local.secondary_path' => 'string',
        'backkeep.destinations.ftp.enabled' => 'bool',
        'backkeep.destinations.ftp.host' => 'string',
        'backkeep.destinations.ftp.port' => 'int',
        'backkeep.destinations.ftp.path' => 'string',
        'backkeep.destinations.ftp.passive' => 'bool',
        'backkeep.destinations.ftp.ssl' => 'bool',
        'backkeep.destinations.ftp.timeout' => 'int',
        'backkeep.destinations.disk.enabled' => 'bool',
        'backkeep.destinations.disk.disk' => 'string',
        'backkeep.destinations.disk.path' => 'string',
        // Retention, schedule, monitoring
        'backkeep.retention.max_count' => 'int',
        'backkeep.retention.auto_cleanup' => 'bool',
        'backkeep.retention.keep_failed' => 'bool',
        'backkeep.schedule.enabled' => 'bool',
        'backkeep.schedule.frequency' => 'string',
        'backkeep.schedule.hour' => 'int',
        'backkeep.schedule.minute' => 'int',
        'backkeep.schedule.type' => 'string',
        'backkeep.schedule.environment' => 'string',
        'backkeep.monitoring.stale_after_hours' => 'int',
        'backkeep.monitoring.minimum_free_megabytes' => 'int',
        // Restore
        'backkeep.restore.maintenance_mode' => 'bool',
        'backkeep.restore.safety_backup' => 'bool',
        'backkeep.restore.drop_unknown_tables' => 'bool',
        'backkeep.restore.safety_retries' => 'int',
        'backkeep.restore.safety_path' => 'string',
        'backkeep.restore.state_path' => 'string',
        'backkeep.lock_seconds' => 'int',
        // Queue
        'backkeep.queue.sync' => 'bool',
        'backkeep.queue.connection' => 'string',
        'backkeep.queue.queue' => 'string',
        'backkeep.queue.timeout' => 'int',
        // Notifications (webhook URLs are secrets and stay in config)
        'backkeep.notifications.mail.enabled' => 'bool',
        'backkeep.notifications.mail.to' => 'list',
        'backkeep.notifications.mail.on_success' => 'bool',
        'backkeep.notifications.mail.on_failure' => 'bool',
        'backkeep.notifications.mail.include_download_links' => 'bool',
    ];

    /**
     * Allowed values for the keys that take one of a few words.
     *
     * @var array<string, list<string>>
     */
    public const CHOICES = [
        'backkeep.schedule.frequency' => ['daily', 'weekly', 'monthly'],
        'backkeep.schedule.type' => ['full', 'database', 'files'],
    ];

    /**
     * The range a number has to fall in, as [min, max].
     *
     * @var array<string, array{int, int}>
     */
    private const RANGES = [
        'backkeep.database.chunk' => [1, 100000],
        'backkeep.database.dump.timeout' => [1, 86400],
        'backkeep.database.restore.timeout' => [1, 86400],
        'backkeep.destinations.ftp.port' => [1, 65535],
        'backkeep.destinations.ftp.timeout' => [1, 3600],
        'backkeep.retention.max_count' => [1, 100000],
        'backkeep.schedule.hour' => [0, 23],
        'backkeep.schedule.minute' => [0, 59],
        'backkeep.monitoring.stale_after_hours' => [1, 8760],
        'backkeep.monitoring.minimum_free_megabytes' => [0, 100000000],
        'backkeep.restore.safety_retries' => [1, 20],
        'backkeep.lock_seconds' => [60, 604800],
        'backkeep.queue.timeout' => [60, 86400],
        'backkeep.download.ttl' => [1, 525600],
        'backkeep.ui.per_page' => [5, 200],
    ];

    public function __construct(private readonly Repository $config) {}

    public function path(): string
    {
        $configured = $this->config->get('backkeep.ui.settings_path');

        if (is_string($configured) && trim($configured) !== '') {
            return $configured;
        }

        return storage_path('app/backkeep/settings.json');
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

            if ($key === 'backkeep.archive.encryption.enabled' && $value === true) {
                $encryptionKey = $this->config->get('backkeep.archive.encryption.key');

                if (! is_string($encryptionKey) || trim($encryptionKey) === '') {
                    throw new BackkeepException('Encryption needs a key, and the key is only ever set in config (BACKKEEP_ENCRYPTION_KEY). Set it there first.');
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
            throw new BackkeepException(sprintf('Could not create [%s] to save settings.', $directory));
        }

        $encoded = json_encode($values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($encoded === false || @file_put_contents($path, $encoded."\n") === false) {
            throw new BackkeepException(sprintf('Could not write settings to [%s].', $path));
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
            throw new BackkeepException(sprintf('[%s] has to be one of: %s.', $key, implode(', ', self::CHOICES[$key])));
        }

        if (in_array($key, ['backkeep.environment', 'backkeep.destinations.local.path'], true) && $text === '') {
            throw new BackkeepException(sprintf('[%s] cannot be empty.', $key));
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

        if (in_array($key, ['backkeep.files.include', 'backkeep.environments'], true) && $clean === []) {
            throw new BackkeepException(sprintf('[%s] needs at least one entry.', $key));
        }

        if ($key === 'backkeep.files.include') {
            foreach ($clean as $path) {
                if (! file_exists($path) && ! file_exists(base_path($path))) {
                    throw new BackkeepException(sprintf('The path [%s] does not exist, so a backup would silently skip it.', $path));
                }
            }
        }

        return $clean;
    }

    private function integer(string $key, mixed $value): int
    {
        if (! is_numeric($value)) {
            throw new BackkeepException(sprintf('[%s] has to be a number.', $key));
        }

        $number = (int) $value;

        if ($number < 0) {
            throw new BackkeepException(sprintf('[%s] cannot be negative.', $key));
        }

        if (isset(self::RANGES[$key])) {
            [$min, $max] = self::RANGES[$key];

            if ($number < $min || $number > $max) {
                throw new BackkeepException(sprintf('[%s] has to be between %d and %d.', $key, $min, $max));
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
