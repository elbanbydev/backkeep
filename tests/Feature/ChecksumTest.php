<?php

declare(strict_types=1);

use Hifz\Exceptions\RestoreFailedException;
use Hifz\Facades\Hifz;

it('records a checksum and notices when the stored file changes', function (): void {
    $backup = Hifz::run('database');

    expect($backup->checksum)->not->toBeNull()
        ->and(strlen((string) $backup->checksum))->toBe(64);

    $path = (string) $backup->path;
    file_put_contents($path, 'tampered');

    expect(fn () => Hifz::restore($backup->getKey(), 'database', true))
        ->toThrow(RestoreFailedException::class);
});
