<?php

declare(strict_types=1);

use Backkeep\Enums\BackupStatus;
use Backkeep\Facades\Backkeep;
use Backkeep\Health\HealthChecker;
use Backkeep\Models\Backup;

it('flags a backup that never ran', function (): void {
    $report = app(HealthChecker::class)->check();

    expect($report->ok())->toBeFalse()
        ->and($report->lastBackupAt)->toBeNull();
});

it('is healthy after a successful run', function (): void {
    Backkeep::run('database');

    $report = app(HealthChecker::class)->check();

    expect($report->ok())->toBeTrue()
        ->and($report->hoursSinceLastBackup)->toBe(0);
});

it('flags a stale backup', function (): void {
    $backup = Backkeep::run('database');

    Backup::query()->whereKey($backup->getKey())->update([
        'created_at' => now()->subDays(5),
        'status' => BackupStatus::Completed->value,
    ]);

    config()->set('backkeep.monitoring.stale_after_hours', 48);

    $report = app(HealthChecker::class)->check();

    expect($report->ok())->toBeFalse()
        ->and($report->hoursSinceLastBackup)->toBeGreaterThan(48);
});
