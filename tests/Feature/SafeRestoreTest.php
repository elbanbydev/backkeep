<?php

declare(strict_types=1);

use Hifz\Facades\Hifz;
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
