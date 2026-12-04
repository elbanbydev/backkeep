<?php

declare(strict_types=1);

use Backkeep\Facades\Backkeep;
use Backkeep\Models\Backup;
use Backkeep\Ui\SettingsStore;
use Illuminate\Support\Facades\URL;

it('sends a guest away from every page that can change or reveal data', function (): void {
    $backup = Backkeep::run('database');

    $pages = [
        '/backkeep',
        '/backkeep/backups/'.$backup->getKey(),
        '/backkeep/health',
        '/backkeep/protected',
        '/backkeep/settings',
        '/backkeep/settings/advanced',
        '/backkeep/backups/'.$backup->getKey().'/download',
    ];

    foreach ($pages as $page) {
        $this->get($page)->assertRedirect('/login');
    }

    $actions = [
        ['post', '/backkeep/backups'],
        ['delete', '/backkeep/backups/'.$backup->getKey()],
        ['post', '/backkeep/backups/'.$backup->getKey().'/restore'],
        ['post', '/backkeep/health/destinations'],
        ['put', '/backkeep/settings'],
        ['post', '/backkeep/settings/reset'],
    ];

    foreach ($actions as [$method, $url]) {
        $this->{$method}($url)->assertRedirect('/login');
    }

    // Nothing was deleted or restored on the way past.
    expect(Backup::query()->count())->toBe(1);
});

it('serves a download only through a signed link that still matches', function (): void {
    $backup = Backkeep::run('database');

    $signed = URL::temporarySignedRoute('backkeep.download', now()->addMinutes(5), ['backup' => $backup->getKey()]);

    $this->get($signed)->assertOk();

    // A link signed for one backup, pointed at another id.
    $other = Backup::query()->create(['name' => 'other', 'type' => 'database', 'status' => 'completed']);
    $tampered = str_replace('/'.$backup->getKey(), '/'.$other->getKey(), $signed);

    $this->get($tampered)->assertForbidden();

    // A link whose signature is a guess.
    $this->get($signed.'x')->assertForbidden();

    // A link that expired.
    $expired = URL::temporarySignedRoute('backkeep.download', now()->subMinute(), ['backup' => $backup->getKey()]);

    $this->get($expired)->assertForbidden();

    // No signature at all.
    $this->get('/backkeep-download/backups/'.$backup->getKey())->assertForbidden();
});

it('keeps secrets and boot settings out of the settings file, whatever is posted', function (): void {
    $store = app(SettingsStore::class);

    $saved = $store->save([
        'backkeep.archive.encryption.key' => 'attacker-key',
        'backkeep.ui.middleware' => ['web'],
        'backkeep.database.password' => 'hunter2',
        'backkeep.notifications.mail.to' => 'attacker@example.com',
        'backkeep.retention.max_count' => '9',
    ]);

    expect($saved)->toHaveKey('backkeep.retention.max_count')
        ->and($saved)->not->toHaveKey('backkeep.archive.encryption.key')
        ->and($saved)->not->toHaveKey('backkeep.ui.middleware')
        ->and($saved)->not->toHaveKey('backkeep.database.password')
        ->and(config('backkeep.archive.encryption.key'))->not->toBe('attacker-key')
        ->and(config('backkeep.ui.middleware'))->not->toBe(['web']);

    $written = (string) file_get_contents($store->path());

    expect($written)->not->toContain('attacker-key')
        ->and($written)->not->toContain('hunter2');
});
