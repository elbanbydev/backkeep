<?php

declare(strict_types=1);

use Hifz\Enums\BackupStatus;
use Hifz\Facades\Hifz;
use Hifz\Support\Encrypter;
use Illuminate\Support\Facades\Schema;

it('stores an encrypted backup that only the key can open', function (): void {
    Schema::create('secrets', function ($table): void {
        $table->id();
        $table->string('value');
    });

    config()->set('hifz.archive.encryption.enabled', true);
    config()->set('hifz.archive.encryption.key', 'a very private key');

    $backup = Hifz::run('database');

    expect($backup->status)->toBe(BackupStatus::Completed)
        ->and(str_ends_with((string) $backup->path, '.enc'))->toBeTrue();

    $encrypter = new Encrypter('a very private key');
    expect($encrypter->isEncrypted((string) $backup->path))->toBeTrue();

    $plain = tempnam(sys_get_temp_dir(), 'hifz-plain-');
    $encrypter->decrypt((string) $backup->path, (string) $plain);

    $zip = new ZipArchive;
    expect($zip->open((string) $plain))->toBeTrue();
    $zip->close();

    @unlink((string) $plain);
});
