<?php

declare(strict_types=1);

use Backkeep\Enums\BackupStatus;
use Backkeep\Facades\Backkeep;
use Backkeep\Support\Encrypter;
use Illuminate\Support\Facades\Schema;

it('stores an encrypted backup that only the key can open', function (): void {
    Schema::create('secrets', function ($table): void {
        $table->id();
        $table->string('value');
    });

    config()->set('backkeep.archive.encryption.enabled', true);
    config()->set('backkeep.archive.encryption.key', 'a very private key');

    $backup = Backkeep::run('database');

    expect($backup->status)->toBe(BackupStatus::Completed)
        ->and(str_ends_with((string) $backup->path, '.enc'))->toBeTrue();

    $encrypter = new Encrypter('a very private key');
    expect($encrypter->isEncrypted((string) $backup->path))->toBeTrue();

    $plain = tempnam(sys_get_temp_dir(), 'backkeep-plain-');
    $encrypter->decrypt((string) $backup->path, (string) $plain);

    $zip = new ZipArchive;
    expect($zip->open((string) $plain))->toBeTrue();
    $zip->close();

    @unlink((string) $plain);
});
