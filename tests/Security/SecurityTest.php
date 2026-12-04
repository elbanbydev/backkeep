<?php

declare(strict_types=1);

use Hifz\Facades\Hifz;
use Hifz\Models\Backup;
use Hifz\Ui\SettingsStore;
use Illuminate\Support\Facades\URL;

it('sends a guest away from every page that can change or reveal data', function (): void {
    $backup = Hifz::run('database');

    $pages = [
        '/hifz',
        '/hifz/backups/'.$backup->getKey(),
        '/hifz/health',
        '/hifz/protected',
        '/hifz/settings',
        '/hifz/settings/advanced',
        '/hifz/backups/'.$backup->getKey().'/download',
    ];

    foreach ($pages as $page) {
        $this->get($page)->assertRedirect('/login');
    }

    $actions = [
        ['post', '/hifz/backups'],
        ['delete', '/hifz/backups/'.$backup->getKey()],
        ['post', '/hifz/backups/'.$backup->getKey().'/restore'],
        ['post', '/hifz/health/destinations'],
        ['put', '/hifz/settings'],
        ['post', '/hifz/settings/reset'],
    ];

    foreach ($actions as [$method, $url]) {
        $this->{$method}($url)->assertRedirect('/login');
    }

    // Nothing was deleted or restored on the way past.
    expect(Backup::query()->count())->toBe(1);
});

it('serves a download only through a signed link that still matches', function (): void {
    $backup = Hifz::run('database');

    $signed = URL::temporarySignedRoute('hifz.download', now()->addMinutes(5), ['backup' => $backup->getKey()]);

    $this->get($signed)->assertOk();

    // A link signed for one backup, pointed at another id.
    $other = Backup::query()->create(['name' => 'other', 'type' => 'database', 'status' => 'completed']);
    $tampered = str_replace('/'.$backup->getKey(), '/'.$other->getKey(), $signed);

    $this->get($tampered)->assertForbidden();

    // A link whose signature is a guess.
    $this->get($signed.'x')->assertForbidden();

    // A link that expired.
    $expired = URL::temporarySignedRoute('hifz.download', now()->subMinute(), ['backup' => $backup->getKey()]);

    $this->get($expired)->assertForbidden();

    // No signature at all.
    $this->get('/hifz-download/backups/'.$backup->getKey())->assertForbidden();
});

it('keeps secrets and boot settings out of the settings file, whatever is posted', function (): void {
    $store = app(SettingsStore::class);

    $saved = $store->save([
        'hifz.archive.encryption.key' => 'attacker-key',
        'hifz.ui.middleware' => ['web'],
        'hifz.database.password' => 'hunter2',
        'hifz.notifications.mail.to' => 'attacker@example.com',
        'hifz.retention.max_count' => '9',
    ]);

    expect($saved)->toHaveKey('hifz.retention.max_count')
        ->and($saved)->not->toHaveKey('hifz.archive.encryption.key')
        ->and($saved)->not->toHaveKey('hifz.ui.middleware')
        ->and($saved)->not->toHaveKey('hifz.database.password')
        ->and(config('hifz.archive.encryption.key'))->not->toBe('attacker-key')
        ->and(config('hifz.ui.middleware'))->not->toBe(['web']);

    $written = (string) file_get_contents($store->path());

    expect($written)->not->toContain('attacker-key')
        ->and($written)->not->toContain('hunter2');
});
