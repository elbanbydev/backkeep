<?php

declare(strict_types=1);

use Backkeep\Archives\ZipArchiver;
use Backkeep\Exceptions\BackupFailedException;
use Backkeep\Support\PathResolver;

it('knows when a disk cannot hold the archive it is about to unpack', function (): void {
    $archiver = new ZipArchiver(new PathResolver(sys_get_temp_dir()));
    $shortfall = (new ReflectionClass($archiver))->getMethod('shortfall');
    $shortfall->setAccessible(true);

    expect($shortfall->invoke(null, 5 * 1024 * 1024, 1024 * 1024))->toBeGreaterThan(0)
        ->and($shortfall->invoke(null, 5 * 1024 * 1024, 500 * 1024 * 1024))->toBeLessThan(0)
        ->and($shortfall->invoke(null, 0, 1))->toBe(0)
        ->and($shortfall->invoke(null, 5, false))->toBe(0);
});

it('refuses an entry that would land outside the target directory', function (): void {
    $zipPath = sys_get_temp_dir().'/backkeep-arch-'.bin2hex(random_bytes(4)).'.zip';
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('../../escaped.txt', 'nope');
    $zip->close();

    $archiver = new ZipArchiver(new PathResolver(sys_get_temp_dir()));
    $target = sys_get_temp_dir().'/backkeep-arch-out-'.bin2hex(random_bytes(4));

    expect(fn () => $archiver->extract($zipPath, $target))->toThrow(BackupFailedException::class)
        ->and(is_file(sys_get_temp_dir().'/../../escaped.txt'))->toBeFalse();

    @unlink($zipPath);
});

it('extracts a normal archive and keeps the bytes', function (): void {
    $zipPath = sys_get_temp_dir().'/backkeep-arch-'.bin2hex(random_bytes(4)).'.zip';
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('dir/file.txt', 'hello');
    $zip->close();

    $archiver = new ZipArchiver(new PathResolver(sys_get_temp_dir()));
    $target = sys_get_temp_dir().'/backkeep-arch-out-'.bin2hex(random_bytes(4));

    expect($archiver->extract($zipPath, $target))->toBe(1)
        ->and((string) file_get_contents($target.'/dir/file.txt'))->toBe('hello');

    @unlink($zipPath);
});
