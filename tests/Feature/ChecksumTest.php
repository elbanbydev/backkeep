<?php

declare(strict_types=1);

use Backkeep\Exceptions\RestoreFailedException;
use Backkeep\Facades\Backkeep;
use Backkeep\Support\ProtectedCopy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('records a checksum and notices when the stored file changes', function (): void {
    $backup = Backkeep::run('database');

    expect($backup->checksum)->not->toBeNull()
        ->and(strlen((string) $backup->checksum))->toBe(64);

    $path = (string) $backup->path;
    file_put_contents($path, 'tampered');

    expect(fn () => Backkeep::restore($backup->getKey(), 'database', true))
        ->toThrow(RestoreFailedException::class);
});

it('refuses a changed artifact before it replaces anything', function (): void {
    Schema::create('checksum_rows', function ($table): void {
        $table->id();
        $table->string('value');
    });

    DB::table('checksum_rows')->insert(['value' => 'live']);

    $backup = Backkeep::run('database');

    $before = DB::table('checksum_rows')->value('value');
    $path = (string) $backup->path;
    file_put_contents($path, 'tampered');

    try {
        Backkeep::restore($backup->getKey(), 'database', true);
        $this->fail('A restore of a changed artifact should not run.');
    } catch (RestoreFailedException $exception) {
        expect($exception->getMessage())->toContain('checksum');
    }

    // The live data is exactly as it was, and no protected copy was spent.
    expect(DB::table('checksum_rows')->value('value'))->toBe($before)
        ->and(app()->isDownForMaintenance())->toBeFalse()
        ->and(app(ProtectedCopy::class)->all())->toBe([]);
});
