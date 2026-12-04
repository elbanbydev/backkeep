<?php

declare(strict_types=1);

use Backkeep\Facades\Backkeep;

it('reports a healthy setup', function (): void {
    $check = Backkeep::check();

    expect($check->ok())->toBeTrue()
        ->and($check->failures())->toBe([]);
});

it('reports missing destinations as a failure', function (): void {
    config()->set('backkeep.destinations.local.enabled', false);

    $check = Backkeep::check();

    expect($check->ok())->toBeFalse();
});
