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
        'hifz.enabled' => 'bool',
        'hifz.environment' => 'string',
        'hifz.database.connection' => 'string',
        'hifz.database.chunk' => 'int',
        'hifz.files.follow_links' => 'bool',
        'hifz.archive.compression' => 'bool',
        'hifz.retention.max_count' => 'int',
        'hifz.retention.auto_cleanup' => 'bool',
        'hifz.retention.keep_failed' => 'bool',
        'hifz.schedule.enabled' => 'bool',
        'hifz.schedule.frequency' => 'string',
        'hifz.schedule.hour' => 'int',
        'hifz.schedule.minute' => 'int',
        'hifz.schedule.type' => 'string',
        'hifz.monitoring.stale_after_hours' => 'int',
        'hifz.notifications.mail.enabled' => 'bool',
        'hifz.notifications.mail.to' => 'list',
        'hifz.notifications.mail.on_success' => 'bool',
        'hifz.notifications.mail.on_failure' => 'bool',
        'hifz.download.enabled' => 'bool',
        'hifz.download.ttl' => 'int',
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

            if ($value !== null) {
                $saved[$key] = $value;
            }
        }

        $this->write($saved);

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

        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new HifzException(sprintf('Could not create [%s] to save settings.', $directory));
        }

        $encoded = json_encode($values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($encoded === false || @file_put_contents($path, $encoded."\n") === false) {
            throw new HifzException(sprintf('Could not write settings to [%s].', $path));
        }
    }

    private function coerce(string $key, string $type, mixed $value): mixed
    {
        return match ($type) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL),
            'int' => $this->integer($key, $value),
            'list' => $this->list($value),
            default => is_scalar($value) ? trim((string) $value) : '',
        };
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

        if ($key === 'hifz.retention.max_count' && $number < 1) {
            throw new HifzException('Keep at least one backup, or turn automatic cleanup off instead.');
        }

        if ($key === 'hifz.schedule.hour' && $number > 23) {
            throw new HifzException('The hour has to be between 0 and 23.');
        }

        if ($key === 'hifz.schedule.minute' && $number > 59) {
            throw new HifzException('The minute has to be between 0 and 59.');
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
