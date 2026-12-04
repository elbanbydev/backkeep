<?php

declare(strict_types=1);

use Hifz\Enums\BackupStatus;
use Hifz\Facades\Hifz;
use Hifz\Support\FileManifest;

it('knows which files changed between two manifests', function (): void {
    $directory = sys_get_temp_dir().'/hifz-inc-'.bin2hex(random_bytes(4));
    mkdir($directory, 0775, true);
    file_put_contents($directory.'/a.txt', 'one');
    file_put_contents($directory.'/b.txt', 'two');

    $first = FileManifest::build([$directory]);
    file_put_contents($directory.'/a.txt', 'one changed');
    unlink($directory.'/b.txt');
    file_put_contents($directory.'/c.txt', 'three');
    $second = FileManifest::build([$directory]);

    $diff = FileManifest::diff($first, $second);

    expect($diff['changed'])->toHaveCount(2)
        ->and($diff['deleted'])->toHaveCount(1);
});

it('records a manifest and links the next backup to it', function (): void {
    $directory = sys_get_temp_dir().'/hifz-inc2-'.bin2hex(random_bytes(4));
    mkdir($directory, 0775, true);
    // Real sizes: with a few dozen bytes the incremental note costs more than
    // the files it skips, and the comparison would say nothing.
    file_put_contents($directory.'/keep.txt', base64_encode(random_bytes(300_000)));
    file_put_contents($directory.'/change.txt', base64_encode(random_bytes(50_000)));

    config()->set('hifz.files.include', [$directory]);
    config()->set('hifz.incremental.enabled', true);

    $first = Hifz::run('files');

    file_put_contents($directory.'/change.txt', base64_encode(random_bytes(50_000)));

    $second = Hifz::run('files');

    expect($first->status)->toBe(BackupStatus::Completed)
        ->and($first->manifest)->toBeArray()
        ->and($second->status)->toBe(BackupStatus::Completed)
        ->and($second->base_backup_id)->toBe($first->getKey())
        ->and($second->size)->toBeLessThan($first->size);
});
