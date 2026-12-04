<?php

declare(strict_types=1);

use Backkeep\Enums\BackupStatus;
use Backkeep\Facades\Backkeep;

it('stores a copy on every named disk', function (): void {
    $first = sys_get_temp_dir().'/backkeep-disk-a-'.bin2hex(random_bytes(4));
    $second = sys_get_temp_dir().'/backkeep-disk-b-'.bin2hex(random_bytes(4));

    config()->set('filesystems.disks.backkeep_a', ['driver' => 'local', 'root' => $first]);
    config()->set('filesystems.disks.backkeep_b', ['driver' => 'local', 'root' => $second]);
    config()->set('backkeep.destinations.disks', [
        'a' => ['disk' => 'backkeep_a', 'path' => 'backups'],
        'b' => ['disk' => 'backkeep_b', 'path' => 'backups'],
    ]);

    $backup = Backkeep::run('database');

    expect($backup->status)->toBe(BackupStatus::Completed)
        ->and($backup->destination)->toBe('local')
        ->and($backup->locations)->toHaveKeys(['local', 'a', 'b'])
        ->and(glob($first.'/backups/*'))->not->toBeEmpty()
        ->and(glob($second.'/backups/*'))->not->toBeEmpty();
});
