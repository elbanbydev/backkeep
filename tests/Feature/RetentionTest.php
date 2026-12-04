<?php

declare(strict_types=1);

use Hifz\Enums\BackupStatus;
use Hifz\Facades\Hifz;
use Hifz\Models\Backup;

it('keeps only the newest backups', function (): void {
    config()->set('hifz.retention.max_count', 1);
    config()->set('hifz.retention.auto_cleanup', true);

    $first = Hifz::run('database');
    $second = Hifz::run('database');

    expect($first->status)->toBe(BackupStatus::Completed)
        ->and($second->status)->toBe(BackupStatus::Completed)
        ->and(Backup::query()->count())->toBe(1)
        ->and(is_file((string) $first->path))->toBeFalse()
        ->and(is_file((string) $second->path))->toBeTrue();
});

it('reports what a manual clean would remove', function (): void {
    config()->set('hifz.retention.max_count', 1);
    config()->set('hifz.retention.auto_cleanup', false);

    Hifz::run('database');
    Hifz::run('database');

    expect(Hifz::clean(true))->toBe(1)
        ->and(Backup::query()->count())->toBe(2);

    expect(Hifz::clean())->toBe(1)
        ->and(Backup::query()->count())->toBe(1);
});
