<?php

declare(strict_types=1);

use Hifz\Enums\BackupStatus;
use Hifz\Facades\Hifz;
use Hifz\Models\Backup;
use Hifz\Support\ProtectedCopy;
use Hifz\Ui\SettingsStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('lists backups with counters and honours the filters', function (): void {
    $first = Hifz::run('database', 'staging');
    $second = Hifz::run('database', 'production');

    $response = $this->get('/hifz');

    $response->assertOk()
        ->assertSee('Backups')
        ->assertSee($first->name)
        ->assertSee($second->name)
        ->assertSee('Stored');

    $filtered = $this->get('/hifz?environment=staging');

    $filtered->assertOk()
        ->assertSee($first->name)
        ->assertDontSee($second->name);
});

it('shows one backup with its log', function (): void {
    $backup = Hifz::run('database');

    $this->get('/hifz/backups/'.$backup->getKey())
        ->assertOk()
        ->assertSee($backup->name)
        ->assertSee('What happened')
        ->assertSee('start');
});

it('takes a backup from the page', function (): void {
    $this->post('/hifz/backups', ['type' => 'database', 'environment' => 'local'])
        ->assertRedirect();

    $backup = Backup::query()->firstOrFail();

    expect($backup->status)->toBe(BackupStatus::Completed)
        ->and($backup->environment)->toBe('local');
});

it('refuses a restore unless the name is typed exactly', function (): void {
    Schema::create('notes', function ($table): void {
        $table->id();
        $table->string('body');
    });

    DB::table('notes')->insert(['body' => 'kept']);
    $backup = Hifz::run('database');

    DB::table('notes')->insert(['body' => 'added after the backup']);
    expect(DB::table('notes')->count())->toBe(2);

    $this->post('/hifz/backups/'.$backup->getKey().'/restore', [
        'type' => 'database',
        'confirm' => 'not the name',
    ])->assertSessionHas('hifz_error');

    expect(DB::table('notes')->count())->toBe(2);

    $this->post('/hifz/backups/'.$backup->getKey().'/restore', [
        'type' => 'database',
        'confirm' => $backup->name,
    ])->assertSessionHas('hifz_status');

    DB::purge('testing');

    expect(DB::table('notes')->count())->toBe(1)
        ->and(DB::table('notes')->value('body'))->toBe('kept');
});

it('saves a setting to the override file and applies it', function (): void {
    $this->put('/hifz/settings', [
        'tab' => 'retention',
        'hifz.retention.max_count' => '7',
        'hifz.retention.auto_cleanup' => '1',
    ])->assertSessionHas('hifz_status');

    expect(config('hifz.retention.max_count'))->toBe(7)
        ->and((bool) config('hifz.retention.auto_cleanup'))->toBeTrue();

    $saved = json_decode((string) file_get_contents((string) config('hifz.ui.settings_path')), true);

    expect($saved)->toBeArray()
        ->and($saved['hifz.retention.max_count'] ?? null)->toBe(7);

    $this->get('/hifz/settings/retention')
        ->assertOk()
        ->assertSee('saved here');
});

it('rejects a setting that would delete every backup', function (): void {
    $this->put('/hifz/settings', [
        'tab' => 'retention',
        'hifz.retention.max_count' => '0',
    ])->assertSessionHas('hifz_error');

    expect(config('hifz.retention.max_count'))->not->toBe(0);
});

it('shows every settings tab and the destination notes', function (): void {
    foreach (['general', 'database', 'files', 'destinations', 'retention', 'notifications', 'restore', 'advanced'] as $tab) {
        $this->get('/hifz/settings/'.$tab)->assertOk()->assertSee(ucfirst($tab));
    }

    $this->get('/hifz/settings/destinations')
        ->assertOk()
        ->assertSee('hifz:destinations')
        ->assertSee('hifz.destinations.ftp.host');

    $this->get('/hifz/settings/restore')->assertOk()->assertSee('hifz.restore.drop_unknown_tables');
    $this->get('/hifz/settings/advanced')->assertOk()->assertSee('hifz.lock_seconds')->assertSee('Fixed at boot');
});

it('exposes every config option except secrets and boot-time values', function (): void {
    $flat = static function (array $items, string $prefix = '') use (&$flat): array {
        $keys = [];

        foreach ($items as $key => $value) {
            if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                $keys = array_merge($keys, $flat($value, $prefix.$key.'.'));
            } else {
                $keys[] = 'hifz.'.$prefix.$key;
            }
        }

        return $keys;
    };

    $config = $flat((array) config('hifz'));
    $configOnly = [
        'hifz.destinations.disks', 'hifz.destinations.ftp.username', 'hifz.destinations.ftp.password',
        'hifz.archive.encryption.key', 'hifz.monitoring.webhooks',
        'hifz.download.prefix', 'hifz.download.middleware', 'hifz.tables.backups', 'hifz.tables.logs',
        'hifz.ui.enabled', 'hifz.ui.prefix', 'hifz.ui.middleware', 'hifz.ui.settings_path',
    ];

    $missing = array_diff($config, array_keys(SettingsStore::EDITABLE), $configOnly);

    expect(array_values($missing))->toBe([]);
});

it('never lets a secret be edited from the browser', function (): void {
    foreach (array_keys(SettingsStore::EDITABLE) as $key) {
        expect($key)->not->toMatch('/password|secret|token|username|webhook|encryption\.key|\.key$/');
    }
});

it('keeps values saved on one tab when another tab is saved', function (): void {
    $this->put('/hifz/settings', ['tab' => 'restore', 'hifz.restore.drop_unknown_tables' => '1']);
    $this->put('/hifz/settings', ['tab' => 'advanced', 'hifz.lock_seconds' => '900']);

    expect((bool) config('hifz.restore.drop_unknown_tables'))->toBeTrue()
        ->and(config('hifz.lock_seconds'))->toBe(900);

    $saved = json_decode((string) file_get_contents((string) config('hifz.ui.settings_path')), true);

    expect($saved)->toHaveKeys(['hifz.restore.drop_unknown_tables', 'hifz.lock_seconds']);
});

it('refuses bad values on the new settings', function (): void {
    foreach ([
        ['hifz.schedule.hour', '25'],
        ['hifz.destinations.ftp.port', '70000'],
        ['hifz.schedule.frequency', 'hourly'],
        ['hifz.files.include', '/definitely/not/here'],
        ['hifz.files.include', ''],
        ['hifz.environment', ''],
        ['hifz.lock_seconds', '5'],
    ] as [$key, $value]) {
        $this->put('/hifz/settings', ['tab' => 'advanced', $key => $value])->assertSessionHas('hifz_error');
    }
});

it('will not turn encryption on without a key in config', function (): void {
    config()->set('hifz.archive.encryption.key', null);

    $this->put('/hifz/settings', ['tab' => 'files', 'hifz.archive.encryption.enabled' => '1'])
        ->assertSessionHas('hifz_error');

    expect((bool) config('hifz.archive.encryption.enabled'))->toBeFalse();
});

it('sends the admin to the protected copy after a restore and deletes it only on a typed command', function (): void {
    Schema::create('notes', function ($table): void {
        $table->id();
        $table->string('body');
    });

    DB::table('notes')->insert(['body' => 'kept']);
    $backup = Hifz::run('database');
    DB::table('notes')->insert(['body' => 'added after the backup']);

    $response = $this->post('/hifz/backups/'.$backup->getKey().'/restore', [
        'type' => 'database',
        'confirm' => $backup->name,
    ]);

    $response->assertSessionHas('hifz_status');
    $location = (string) $response->headers->get('Location');
    expect($location)->toContain('/hifz/protected?copy=');

    DB::purge('testing');

    $copies = app(ProtectedCopy::class)->all();
    expect($copies)->toHaveCount(1);
    $name = $copies[0]['name'];

    $this->get('/hifz/protected?copy='.$name)
        ->assertOk()
        ->assertSee($name)
        ->assertSee('Keep: do nothing')
        ->assertSee('Roll back to this copy');

    // Nothing deletes it unless the exact name is typed.
    $this->delete('/hifz/protected/'.$name, ['confirm' => 'nope'])->assertSessionHas('hifz_error');
    expect(app(ProtectedCopy::class)->find($name))->not->toBeNull();

    // Rolling back from the kept copy restores the state that was live before the restore.
    $this->post('/hifz/protected/'.$name.'/rollback', ['confirm' => $name])->assertSessionHas('hifz_status');
    DB::purge('testing');
    expect(DB::table('notes')->count())->toBe(2)
        ->and(app(ProtectedCopy::class)->find($name))->not->toBeNull();

    $this->delete('/hifz/protected/'.$name, ['confirm' => $name])->assertSessionHas('hifz_status');
    expect(app(ProtectedCopy::class)->find($name))->toBeNull();
});

it('shows an empty protected page when nothing was restored', function (): void {
    $this->get('/hifz/protected')->assertOk()->assertSee('No protected copies');
});

it('ships with the sign-in middleware on by default', function (): void {
    $default = require __DIR__.'/../../config/hifz.php';

    expect($default['ui']['middleware'])->toContain('auth')
        ->and($default['ui']['enabled'])->toBeFalse();
});

it('saves from a real browser form, where PHP turns dots in field names into underscores', function (): void {
    $this->get('/hifz/settings/restore')->assertSee('name="hifz__restore__drop_unknown_tables"', false);

    $this->put('/hifz/settings', [
        'tab' => 'restore',
        'hifz__restore__drop_unknown_tables' => '1',
        'hifz__restore__safety_retries' => '5',
    ])->assertSessionHas('hifz_status');

    expect((bool) config('hifz.restore.drop_unknown_tables'))->toBeTrue()
        ->and(config('hifz.restore.safety_retries'))->toBe(5);
});

it('shows the health and setup checks', function (): void {
    $this->get('/hifz/health')
        ->assertOk()
        ->assertSee('Monitoring')
        ->assertSee('Last successful backup')
        ->assertSee('Test every destination');
});

it('tests every destination from the UI and leaves nothing behind', function (): void {
    $dir = (string) config('hifz.destinations.local.path');

    $this->post('/hifz/health/destinations')->assertRedirect('/hifz/health');

    $this->get('/hifz/health')->assertOk();

    $response = $this->followingRedirects()->post('/hifz/health/destinations');
    $response->assertSee('local')->assertSee('ok');

    expect(glob($dir.'/hifz-probe-*') ?: [])->toBe([]);
});

it('reports a destination that cannot be written to', function (): void {
    config()->set('hifz.destinations.local.path', '/proc/hifz-cannot-write-here');

    $this->followingRedirects()->post('/hifz/health/destinations')->assertSee('FAILED');
});

it('says so when no destination is enabled', function (): void {
    config()->set('hifz.destinations.local.enabled', false);

    $this->post('/hifz/health/destinations')->assertSessionHas('hifz_error');
});
