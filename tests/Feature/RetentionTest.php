<?php

declare(strict_types=1);

use Backkeep\Enums\BackupStatus;
use Backkeep\Facades\Backkeep;
use Backkeep\Models\Backup;

it('keeps only the newest backups', function (): void {
    config()->set('backkeep.retention.max_count', 1);
    config()->set('backkeep.retention.auto_cleanup', true);

    $first = Backkeep::run('database');
    $second = Backkeep::run('database');

    expect($first->status)->toBe(BackupStatus::Completed)
        ->and($second->status)->toBe(BackupStatus::Completed)
        ->and(Backup::query()->count())->toBe(1)
        ->and(is_file((string) $first->path))->toBeFalse()
        ->and(is_file((string) $second->path))->toBeTrue();
});

it('reports what a manual clean would remove', function (): void {
    config()->set('backkeep.retention.max_count', 1);
    config()->set('backkeep.retention.auto_cleanup', false);

    Backkeep::run('database');
    Backkeep::run('database');

    expect(Backkeep::clean(true))->toBe(1)
        ->and(Backup::query()->count())->toBe(2);

    expect(Backkeep::clean())->toBe(1)
        ->and(Backup::query()->count())->toBe(1);
});
