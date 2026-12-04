<?php

declare(strict_types=1);

use Backkeep\Enums\BackupStatus;
use Backkeep\Facades\Backkeep;

it('archives the configured files and honours exclusions', function (): void {
    $directory = sys_get_temp_dir().'/backkeep-files-'.bin2hex(random_bytes(6));
    mkdir($directory.'/nested', 0775, true);
    file_put_contents($directory.'/one.txt', 'first file');
    file_put_contents($directory.'/nested/two.txt', 'second file');
    file_put_contents($directory.'/nested/skip.me', 'excluded');

    config()->set('backkeep.files.include', [$directory]);
    config()->set('backkeep.files.exclude', ['skip.me']);

    $backup = Backkeep::run('files');

    expect($backup->status)->toBe(BackupStatus::Completed)
        ->and(is_file((string) $backup->path))->toBeTrue();

    $zip = new ZipArchive;
    expect($zip->open((string) $backup->path))->toBeTrue();

    $names = [];

    for ($index = 0; $index < $zip->numFiles; $index++) {
        $names[] = (string) $zip->getNameIndex($index);
    }

    $zip->close();

    $joined = implode(' ', $names);

    expect($joined)->toContain('one.txt')
        ->and($joined)->toContain('two.txt')
        ->and($joined)->not->toContain('skip.me');
});
