<?php

declare(strict_types=1);

namespace Backkeep\Health;

use Backkeep\Destinations\DestinationResolver;
use Backkeep\Enums\BackupStatus;
use Backkeep\Models\Backup;
use Illuminate\Contracts\Config\Repository;

/**
 * The questions to ask about a backup system when nothing is obviously wrong.
 *
 * A backup that stopped running three weeks ago looks exactly like a healthy
 * one from the outside: no errors, no alerts, no files. This is what catches
 * that.
 */
final class HealthChecker
{
    public function __construct(
        private readonly Repository $config,
        private readonly DestinationResolver $destinations,
    ) {}

    public function check(): HealthReport
    {
        $items = [];

        $last = Backup::query()
            ->where('status', BackupStatus::Completed->value)
            ->orderByDesc('created_at')
            ->first();

        $staleAfterHours = (int) $this->config->get('backkeep.monitoring.stale_after_hours', 48);
        $hours = null;

        if ($last instanceof Backup && $last->created_at !== null) {
            $hours = (int) $last->created_at->diffInHours(now());

            $items[] = [
                'label' => 'Last successful backup',
                'ok' => $hours <= $staleAfterHours,
                'detail' => sprintf('%d hours ago (%s)', $hours, $last->name),
            ];
        } else {
            $items[] = [
                'label' => 'Last successful backup',
                'ok' => false,
                'detail' => 'never',
            ];
        }

        if ($last instanceof Backup) {
            try {
                $enabled = array_keys($this->destinations->all());
            } catch (\Throwable) {
                $enabled = [];
            }

            $stored = array_keys((array) $last->locations);
            $missing = $stored === [] ? [] : array_values(array_diff($enabled, $stored));

            if ($missing !== []) {
                $items[] = [
                    'label' => 'Last backup reached every destination',
                    'ok' => false,
                    'detail' => 'missing on '.implode(', ', $missing),
                ];
            }
        }

        $failedRecently = Backup::query()
            ->where('status', BackupStatus::Failed->value)
            ->where('created_at', '>=', now()->subDay())
            ->count();

        $items[] = [
            'label' => 'Failures in the last 24 hours',
            'ok' => $failedRecently === 0,
            'detail' => (string) $failedRecently,
        ];

        try {
            $all = $this->destinations->all();
            $items[] = [
                'label' => 'Destinations',
                'ok' => $all !== [],
                'detail' => $all === [] ? 'none enabled' : implode(', ', array_keys($all)),
            ];
        } catch (\Throwable $exception) {
            $items[] = ['label' => 'Destinations', 'ok' => false, 'detail' => $exception->getMessage()];
        }

        $free = @disk_free_space(sys_get_temp_dir());
        $minimum = (int) $this->config->get('backkeep.monitoring.minimum_free_megabytes', 512) * 1024 * 1024;

        $items[] = [
            'label' => 'Free space where the archive is built',
            'ok' => $free === false ? false : $free >= $minimum,
            'detail' => $free === false ? 'unknown' : sprintf('%.1f GB', $free / 1073741824),
        ];

        $scheduleEnabled = (bool) $this->config->get('backkeep.schedule.enabled', false);
        $items[] = [
            'label' => 'Schedule',
            'ok' => $scheduleEnabled || $last instanceof Backup,
            'detail' => $scheduleEnabled ? 'enabled' : 'off (manual backups only)',
        ];

        return new HealthReport($items, $last?->created_at, $hours);
    }
}
