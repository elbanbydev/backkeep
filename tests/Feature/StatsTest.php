<?php

declare(strict_types=1);

use Backkeep\Facades\Backkeep;

it('counts backups, sizes and durations', function (): void {
    Backkeep::run('database');
    Backkeep::run('database');

    $stats = Backkeep::stats();

    expect($stats->total)->toBe(2)
        ->and($stats->completed)->toBe(2)
        ->and($stats->failed)->toBe(0)
        ->and($stats->totalSize)->toBeGreaterThan(0)
        ->and($stats->toArray())->toHaveKeys(['total', 'completed', 'failed', 'total_size']);
});
