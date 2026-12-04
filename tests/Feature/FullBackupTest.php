<?php

declare(strict_types=1);

use Hifz\Enums\BackupStatus;
use Hifz\Facades\Hifz;
use Illuminate\Support\Facades\Schema;

it('puts the database dump and the files in one archive', function (): void {
    Schema::create('clients', function ($table): void {
        $table->id();
        $table->string('name');
    });

    $directory = sys_get_temp_dir() . '/hifz-full-' . bin2hex(random_bytes(6));
    mkdir($directory, 0775, true);
    file_put_contents($directory . '/document.txt', 'a document');

    config()->set('hifz.files.include', [$directory]);

    $backup = Hifz::run('full');

    expect($backup->status)->toBe(BackupStatus::Completed);

    $zip = new ZipArchive;
    expect($zip->open((string) $backup->path))->toBeTrue();

    $names = [];

    for ($index = 0; $index < $zip->numFiles; $index++) {
        $names[] = (string) $zip->getNameIndex($index);
    }

    $zip->close();

    $joined = implode(' ', $names);

    expect($joined)->toContain('database.sql')
        ->and($joined)->toContain('document.txt');
});
