<?php

declare(strict_types=1);

use Backkeep\Enums\BackupStatus;
use Backkeep\Exceptions\BackkeepException;
use Backkeep\Facades\Backkeep;
use Backkeep\Health\HealthChecker;
use Backkeep\Models\Backup;

function twoDisks(): string
{
    $good = sys_get_temp_dir().'/backkeep-good-'.bin2hex(random_bytes(4));

    config()->set('filesystems.disks.backkeep_good', ['driver' => 'local', 'root' => $good]);
    config()->set('filesystems.disks.backkeep_bad', ['driver' => 'local', 'root' => '/proc/backkeep-cannot-write', 'throw' => true]);
    config()->set('backkeep.destinations.disks', [
        'good' => ['disk' => 'backkeep_good', 'path' => 'b', 'attempts' => 1],
        'bad' => ['disk' => 'backkeep_bad', 'path' => 'b', 'attempts' => 1],
    ]);

    return $good;
}

it('completes but says so when one destination could not take the backup', function (): void {
    twoDisks();

    $backup = Backkeep::run('database');

    expect($backup->status)->toBe(BackupStatus::Completed)
        ->and($backup->locations)->toHaveKeys(['local', 'good'])
        ->and($backup->locations)->not->toHaveKey('bad')
        ->and((string) $backup->error)->toContain('not on every destination')->toContain('bad');
});

it('flags a last backup that missed a destination in the health check', function (): void {
    twoDisks();
    Backkeep::run('database');

    $items = collect(app(HealthChecker::class)->check()->items);

    expect($items->firstWhere('label', 'Last backup reached every destination'))
        ->toMatchArray(['ok' => false]);
});

it('reads a backup back from another destination when the recorded one lost the file', function (): void {
    $good = twoDisks();
    config()->set('backkeep.destinations.disks', ['good' => ['disk' => 'backkeep_good', 'path' => 'b', 'attempts' => 1]]);

    $backup = Backkeep::run('database');

    foreach (glob((string) config('backkeep.destinations.local.path').'/*') ?: [] as $file) {
        unlink($file);
    }

    expect(glob($good.'/b/*'))->not->toBeEmpty()
        ->and(Backkeep::restorePreview((int) $backup->getKey(), 'database'))->not->toBeNull();
});

it('keeps the backup when a stored copy cannot be removed, unless told to forget it', function (): void {
    twoDisks();
    $backup = Backkeep::run('database');

    // A copy that exists on a destination whose delete fails: simulate by making the good disk read only.
    $good = (string) config('filesystems.disks.backkeep_good.root');
    chmod($good.'/b', 0555);

    try {
        expect(fn () => Backkeep::delete((int) $backup->getKey()))->toThrow(BackkeepException::class)
            ->and(Backup::query()->find($backup->getKey()))->not->toBeNull();

        expect(Backkeep::delete((int) $backup->getKey(), true))->toBeTrue()
            ->and(Backup::query()->find($backup->getKey()))->toBeNull();
    } finally {
        chmod($good.'/b', 0755);
    }
});
