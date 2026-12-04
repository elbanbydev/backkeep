<?php

declare(strict_types=1);

use Hifz\Enums\BackupStatus;
use Hifz\Enums\BackupType;
use Hifz\Facades\Hifz;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('takes a database backup and stores the file', function (): void {
    Schema::create('notes', function ($table): void {
        $table->id();
        $table->string('body');
    });

    DB::table('notes')->insert(['body' => 'first note']);

    $backup = Hifz::run(BackupType::Database, 'staging');

    expect($backup->status)->toBe(BackupStatus::Completed)
        ->and($backup->environment)->toBe('staging')
        ->and($backup->destination)->toBe('local')
        ->and($backup->path)->not->toBeNull()
        ->and(is_file((string) $backup->path))->toBeTrue()
        ->and($backup->size)->toBeGreaterThan(0)
        ->and($backup->logs()->count())->toBeGreaterThan(1);

    expect((string) file_get_contents((string) $backup->path))->toContain('first note');
});

it('writes a plain sql file when compression is off', function (): void {
    config()->set('hifz.archive.compression', false);

    $backup = Hifz::run('database');

    expect($backup->status)->toBe(BackupStatus::Completed)
        ->and(str_ends_with((string) $backup->path, '.sql'))->toBeTrue();
});

it('records a failure instead of throwing when the database is unreachable', function (): void {
    config()->set('database.connections.testing.database', '/nonexistent/folder/db.sqlite');
    DB::purge('testing');

    $backup = Hifz::run('database');

    expect($backup->status)->toBe(BackupStatus::Failed)
        ->and($backup->error)->not->toBeNull();
});
