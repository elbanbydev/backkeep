<?php

declare(strict_types=1);

use Backkeep\Enums\BackupStatus;
use Backkeep\Exceptions\RestoreFailedException;
use Backkeep\Facades\Backkeep;
use Backkeep\Models\Backup;
use Backkeep\Support\Checksum;
use Backkeep\Tests\Support\FlakyDisk;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

function invoicesTable(): void
{
    Schema::create('invoices', function ($table): void {
        $table->id();
        $table->string('number');
    });
}

it('fails the restore instead of the data when the dump inside the archive is garbage', function (): void {
    invoicesTable();
    DB::table('invoices')->insert(['number' => 'INV-1']);

    $backup = Backkeep::run('database');

    DB::table('invoices')->insert(['number' => 'INV-2']);

    // A file that is a valid archive holding a dump that was already broken
    // when it was taken: the checksum cannot catch this one, because the
    // checksum is of the archive and the archive has not changed since.
    $path = (string) $backup->path;
    $zip = new ZipArchive;

    expect($zip->open($path))->toBeTrue();

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);

        if (str_ends_with($name, '.sql')) {
            $zip->addFromString($name, "THIS IS NOT SQL AT ALL;\n");
        }
    }

    $zip->close();

    Backup::query()->whereKey($backup->getKey())->update(['checksum' => Checksum::ofFile($path)]);

    expect(fn () => Backkeep::restore((int) $backup->getKey(), 'database', true))
        ->toThrow(RestoreFailedException::class);

    // Refused before the live database was replaced, so both rows are still
    // there: the restore does not need a recovery step to undo itself.
    DB::purge('testing');

    expect(DB::table('invoices')->orderBy('id')->pluck('number')->all())->toBe(['INV-1', 'INV-2'])
        ->and(app()->isDownForMaintenance())->toBeFalse()
        ->and(Artisan::call('backkeep:recover'))->toBe(0);
});

it('does not record a destination whose connection died mid-upload', function (): void {
    Storage::extend('flaky', fn () => new FlakyDisk);

    config()->set('filesystems.disks.backkeep_flaky', ['driver' => 'flaky']);
    config()->set('backkeep.destinations.disks', [
        'offsite' => ['disk' => 'backkeep_flaky', 'path' => 'b', 'attempts' => 2],
    ]);

    $backup = Backkeep::run('database');

    expect($backup->status)->toBe(BackupStatus::Completed)
        ->and($backup->locations)->not->toHaveKey('offsite')
        ->and((string) $backup->error)->toContain('not on every destination')
        ->and(is_file((string) $backup->path))->toBeTrue()
        ->and(Checksum::ofFile((string) $backup->path))->toBe((string) $backup->checksum)
        ->and(Backkeep::restorePreview((int) $backup->getKey(), 'database'))->not->toBeNull();
});

it('never lets retention take the only good backup when the newest run failed', function (): void {
    config()->set('backkeep.retention.max_count', 1);
    config()->set('backkeep.retention.auto_cleanup', false);

    $good = Backkeep::run('database');

    Backup::query()->create([
        'name' => 'failed-after-it',
        'type' => 'database',
        'status' => BackupStatus::Failed->value,
        'destination' => 'local',
        'path' => null,
        'size' => 0,
        'error' => 'the database went away',
        'created_at' => now()->addMinutes(5),
        'updated_at' => now()->addMinutes(5),
    ]);

    expect(Backkeep::clean())->toBe(0)
        ->and(Backup::query()->whereKey($good->getKey())->exists())->toBeTrue()
        ->and(is_file((string) $good->path))->toBeTrue();
});

it('prunes failed rows only when asked to, and the good backup still stays', function (): void {
    config()->set('backkeep.retention.max_count', 1);
    config()->set('backkeep.retention.keep_failed', false);
    config()->set('backkeep.retention.auto_cleanup', false);

    $good = Backkeep::run('database');

    Backup::query()->create([
        'name' => 'failed-after-it',
        'type' => 'database',
        'status' => BackupStatus::Failed->value,
        'destination' => 'local',
        'path' => null,
        'size' => 0,
        'error' => 'the database went away',
        'created_at' => now()->addMinutes(5),
        'updated_at' => now()->addMinutes(5),
    ]);

    expect(Backkeep::clean())->toBe(1)
        ->and(Backup::query()->whereKey($good->getKey())->exists())->toBeTrue()
        ->and(Backup::query()->count())->toBe(1);
});

it('refuses a SQLite dump that was cut short, before it replaces the live database', function (): void {
    invoicesTable();
    DB::table('invoices')->insert(['number' => 'INV-1']);

    $backup = Backkeep::run('database');
    DB::table('invoices')->insert(['number' => 'INV-2']);

    // Half a database file, inside an archive whose checksum is correct
    // because that is how it was stored.
    $path = (string) $backup->path;
    $zip = new ZipArchive;

    expect($zip->open($path))->toBeTrue();

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);

        if (str_ends_with($name, '.sql')) {
            $whole = (string) $zip->getFromIndex($i);
            $zip->addFromString($name, substr($whole, 0, (int) floor(strlen($whole) / 2)));
        }
    }

    $zip->close();

    Backup::query()->whereKey($backup->getKey())->update(['checksum' => Checksum::ofFile($path)]);

    expect(fn () => Backkeep::restore((int) $backup->getKey(), 'database', true))
        ->toThrow(RestoreFailedException::class);

    DB::purge('testing');

    expect(DB::table('invoices')->orderBy('id')->pluck('number')->all())->toBe(['INV-1', 'INV-2']);
});
