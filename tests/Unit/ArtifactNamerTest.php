<?php

declare(strict_types=1);

use Backkeep\Enums\BackupType;
use Backkeep\Support\ArtifactNamer;

it('names a full backup', function (): void {
    $name = ArtifactNamer::for(BackupType::Full, new DateTimeImmutable('2026-12-04 03:08:13'), true, false);

    expect($name['name'])->toBe('full_backup_2026-12-04_03-08-13')
        ->and($name['file'])->toBe('full_backup_2026-12-04_03-08-13.zip');
});

it('keeps an uncompressed database dump as sql', function (): void {
    $name = ArtifactNamer::for(BackupType::Database, new DateTimeImmutable('2026-12-04 03:08:13'), false, false);

    expect($name['file'])->toBe('database_backup_2026-12-04_03-08-13.sql');
});

it('marks an encrypted artifact', function (): void {
    $name = ArtifactNamer::for(BackupType::Database, new DateTimeImmutable('2026-12-04 03:08:13'), false, true);

    expect($name['file'])->toBe('database_backup_2026-12-04_03-08-13.sql.enc');
});
