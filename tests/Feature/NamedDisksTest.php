<?php

declare(strict_types=1);

use Hifz\Enums\BackupStatus;
use Hifz\Facades\Hifz;

it('stores a copy on every named disk', function (): void {
    $first = sys_get_temp_dir().'/hifz-disk-a-'.bin2hex(random_bytes(4));
    $second = sys_get_temp_dir().'/hifz-disk-b-'.bin2hex(random_bytes(4));

    config()->set('filesystems.disks.hifz_a', ['driver' => 'local', 'root' => $first]);
    config()->set('filesystems.disks.hifz_b', ['driver' => 'local', 'root' => $second]);
    config()->set('hifz.destinations.disks', [
        'a' => ['disk' => 'hifz_a', 'path' => 'backups'],
        'b' => ['disk' => 'hifz_b', 'path' => 'backups'],
    ]);

    $backup = Hifz::run('database');

    expect($backup->status)->toBe(BackupStatus::Completed)
        ->and($backup->destination)->toBe('local')
        ->and($backup->locations)->toHaveKeys(['local', 'a', 'b'])
        ->and(glob($first.'/backups/*'))->not->toBeEmpty()
        ->and(glob($second.'/backups/*'))->not->toBeEmpty();
});
