<?php

declare(strict_types=1);

use Hifz\Facades\Hifz;

it('reports a healthy setup', function (): void {
    $check = Hifz::check();

    expect($check->ok())->toBeTrue()
        ->and($check->failures())->toBe([]);
});

it('reports missing destinations as a failure', function (): void {
    config()->set('hifz.destinations.local.enabled', false);

    $check = Hifz::check();

    expect($check->ok())->toBeFalse();
});
