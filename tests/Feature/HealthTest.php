<?php

declare(strict_types=1);

use Hifz\Enums\BackupStatus;
use Hifz\Facades\Hifz;
use Hifz\Health\HealthChecker;
use Hifz\Models\Backup;

it('flags a backup that never ran', function (): void {
    $report = app(HealthChecker::class)->check();

    expect($report->ok())->toBeFalse()
        ->and($report->lastBackupAt)->toBeNull();
});

it('is healthy after a successful run', function (): void {
    Hifz::run('database');

    $report = app(HealthChecker::class)->check();

    expect($report->ok())->toBeTrue()
        ->and($report->hoursSinceLastBackup)->toBe(0);
});

it('flags a stale backup', function (): void {
    $backup = Hifz::run('database');

    Backup::query()->whereKey($backup->getKey())->update([
        'created_at' => now()->subDays(5),
        'status' => BackupStatus::Completed->value,
    ]);

    config()->set('hifz.monitoring.stale_after_hours', 48);

    $report = app(HealthChecker::class)->check();

    expect($report->ok())->toBeFalse()
        ->and($report->hoursSinceLastBackup)->toBeGreaterThan(48);
});
