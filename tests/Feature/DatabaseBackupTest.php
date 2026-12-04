<?php

declare(strict_types=1);

use Backkeep\Enums\BackupStatus;
use Backkeep\Enums\BackupType;
use Backkeep\Facades\Backkeep;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('takes a database backup and stores the file', function (): void {
    Schema::create('notes', function ($table): void {
        $table->id();
        $table->string('body');
    });

    DB::table('notes')->insert(['body' => 'first note']);

    $backup = Backkeep::run(BackupType::Database, 'staging');

    expect($backup->status)->toBe(BackupStatus::Completed)
        ->and($backup->environment)->toBe('staging')
        ->and($backup->destination)->toBe('local')
        ->and($backup->path)->not->toBeNull()
        ->and(is_file((string) $backup->path))->toBeTrue()
        ->and($backup->size)->toBeGreaterThan(0)
        ->and($backup->logs()->count())->toBeGreaterThan(1);

    // The default archive is a zip with clean entry names: the dump sits at the
    // root of the archive, not under the temporary folder it was written to.
    $zip = new ZipArchive;
    expect($zip->open((string) $backup->path))->toBeTrue();

    $sql = $zip->getFromName('database.sql');
    $zip->close();

    expect($sql)->toBeString()->toContain('first note');
});

it('writes a plain sql file when compression is off', function (): void {
    config()->set('backkeep.archive.compression', false);

    $backup = Backkeep::run('database');

    expect($backup->status)->toBe(BackupStatus::Completed)
        ->and(str_ends_with((string) $backup->path, '.sql'))->toBeTrue();
});

it('records a failure instead of throwing when the database is unreachable', function (): void {
    // A connection of its own: breaking the application connection would make
    // it impossible to even write down the failed backup.
    config()->set('database.connections.broken', [
        'driver' => 'sqlite',
        'database' => '/nonexistent/folder/db.sqlite',
        'prefix' => '',
    ]);
    config()->set('backkeep.database.connection', 'broken');

    $backup = Backkeep::run('database');

    expect($backup->status)->toBe(BackupStatus::Failed)
        ->and($backup->error)->not->toBeNull();
});
