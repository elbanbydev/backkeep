<?php

declare(strict_types=1);

use Hifz\Destinations\DestinationResolver;
use Hifz\Exceptions\RestoreFailedException;
use Hifz\Facades\Hifz;
use Hifz\Support\RestoreState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('previews a restore without touching the data', function (): void {
    Schema::create('orders', function ($table): void {
        $table->id();
        $table->string('number');
    });

    DB::table('orders')->insert(['number' => 'A-1']);

    $backup = Hifz::run('database');

    DB::table('orders')->insert(['number' => 'A-2']);

    $preview = Hifz::restorePreview($backup->getKey(), 'database');

    expect($preview['statements'])->toBeGreaterThan(0)
        ->and(DB::table('orders')->count())->toBe(2);
});

it('restores behind the lock and comes back out of maintenance', function (): void {
    $backup = Hifz::run('database');

    Hifz::restore($backup->getKey(), 'database', true);

    expect(app()->isDownForMaintenance())->toBeFalse();
});

it('takes a backup of the live data before it replaces anything', function (): void {
    $backup = Hifz::run('database');

    Hifz::restore($backup->getKey(), 'database', true);

    // The file is the way back; its row may be gone, because restoring the
    // database also restores the table these rows live in.
    $files = glob($this->backupDirectory.'/*pre-restore*');

    expect($files)->not->toBeEmpty()
        ->and(app(RestoreState::class)->read())->toBeNull();
});

it('comes back online and leaves a marker when the restore fails', function (): void {
    $backup = Hifz::run('database');

    // Pull the artifact out from under the restore: it fails after the
    // application has already been taken offline.
    $destinations = app(DestinationResolver::class)->all();
    $destinations['local']->delete($backup->fileName());

    expect(fn () => Hifz::restore($backup->getKey(), 'database', true))
        ->toThrow(RestoreFailedException::class);

    $marker = app(RestoreState::class)->read();

    expect(app()->isDownForMaintenance())->toBeFalse()
        ->and($marker)->toBeArray()
        ->and($marker['failed'])->toBeTrue()
        ->and($marker['safety_backup_id'])->not->toBeNull()
        ->and($marker['safety_backup_name'])->toBeString();
});

it('lifts maintenance and clears the marker with hifz:recover', function (): void {
    Artisan::call('down');

    expect(app()->isDownForMaintenance())->toBeTrue();

    app(RestoreState::class)->start(1, 'database_backup_x', 'database', [
        'id' => 2,
        'name' => 'safety_backup_x',
        'destination' => 'local',
        'path' => '/tmp/safety_backup_x.zip',
        'size' => 1024,
        'type' => 'database',
    ], true);

    $this->artisan('hifz:recover', ['--lift' => true])->assertSuccessful();

    expect(app()->isDownForMaintenance())->toBeFalse()
        ->and(app(RestoreState::class)->read())->toBeNull();
});

it('puts the old data back from the recorded safety backup', function (): void {
    Schema::create('invoices', function ($table): void {
        $table->id();
        $table->string('number');
    });

    DB::table('invoices')->insert(['number' => 'INV-1']);
    $backup = Hifz::run('database');
    DB::table('invoices')->insert(['number' => 'INV-2']);

    $destinations = app(DestinationResolver::class)->all();
    $destinations['local']->delete($backup->fileName());

    expect(fn () => Hifz::restore($backup->getKey(), 'database', true))
        ->toThrow(RestoreFailedException::class);

    DB::table('invoices')->insert(['number' => 'INV-3']);

    $this->artisan('hifz:recover', ['--restore-safety' => true, '--force' => true])->assertSuccessful();

    DB::purge('testing');

    expect(DB::table('invoices')->count())->toBe(2)
        ->and(DB::table('invoices')->pluck('number')->all())->toBe(['INV-1', 'INV-2']);
});
