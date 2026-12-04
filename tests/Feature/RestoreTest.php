<?php

declare(strict_types=1);

use Hifz\Enums\BackupStatus;
use Hifz\Exceptions\RestoreFailedException;
use Hifz\Facades\Hifz;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('restores the database it backed up', function (): void {
    Schema::create('invoices', function ($table): void {
        $table->id();
        $table->string('number');
    });

    DB::table('invoices')->insert(['number' => 'INV-1']);

    $backup = Hifz::run('database');

    expect($backup->status)->toBe(BackupStatus::Completed);

    DB::table('invoices')->insert(['number' => 'INV-2']);
    expect(DB::table('invoices')->count())->toBe(2);

    $result = Hifz::restore($backup->getKey(), 'database', true);

    DB::purge('testing');

    expect($result->backupId)->toBe($backup->getKey())
        ->and($result->statements)->toBeGreaterThan(0)
        ->and(DB::table('invoices')->count())->toBe(1)
        ->and(DB::table('invoices')->value('number'))->toBe('INV-1');
});

it('refuses to restore without an explicit confirmation', function (): void {
    $backup = Hifz::run('database');

    expect(fn () => Hifz::restore($backup->getKey(), 'database', false))
        ->toThrow(RestoreFailedException::class);
});
