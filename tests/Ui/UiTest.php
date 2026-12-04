<?php

declare(strict_types=1);

use Backkeep\Enums\BackupStatus;
use Backkeep\Facades\Backkeep;
use Backkeep\Models\Backup;
use Backkeep\Support\ProtectedCopy;
use Backkeep\Ui\SettingsStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('lists backups with counters and honours the filters', function (): void {
    $first = Backkeep::run('database', 'staging');
    $second = Backkeep::run('database', 'production');

    $response = $this->get('/backkeep');

    $response->assertOk()
        ->assertSee('Backups')
        ->assertSee($first->name)
        ->assertSee($second->name)
        ->assertSee('Stored');

    $filtered = $this->get('/backkeep?environment=staging');

    $filtered->assertOk()
        ->assertSee($first->name)
        ->assertDontSee($second->name);
});

it('shows one backup with its log', function (): void {
    $backup = Backkeep::run('database');

    $this->get('/backkeep/backups/'.$backup->getKey())
        ->assertOk()
        ->assertSee($backup->name)
        ->assertSee('What happened')
        ->assertSee('start');
});

it('takes a backup from the page', function (): void {
    $this->post('/backkeep/backups', ['type' => 'database', 'environment' => 'local'])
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
    $backup = Backkeep::run('database');

    DB::table('notes')->insert(['body' => 'added after the backup']);
    expect(DB::table('notes')->count())->toBe(2);

    $this->post('/backkeep/backups/'.$backup->getKey().'/restore', [
        'type' => 'database',
        'confirm' => 'not the name',
    ])->assertSessionHas('backkeep_error');

    expect(DB::table('notes')->count())->toBe(2);

    $this->post('/backkeep/backups/'.$backup->getKey().'/restore', [
        'type' => 'database',
        'confirm' => $backup->name,
    ])->assertSessionHas('backkeep_status');

    DB::purge('testing');

    expect(DB::table('notes')->count())->toBe(1)
        ->and(DB::table('notes')->value('body'))->toBe('kept');
});

it('saves a setting to the override file and applies it', function (): void {
    $this->put('/backkeep/settings', [
        'tab' => 'retention',
        'backkeep.retention.max_count' => '7',
        'backkeep.retention.auto_cleanup' => '1',
    ])->assertSessionHas('backkeep_status');

    expect(config('backkeep.retention.max_count'))->toBe(7)
        ->and((bool) config('backkeep.retention.auto_cleanup'))->toBeTrue();

    $saved = json_decode((string) file_get_contents((string) config('backkeep.ui.settings_path')), true);

    expect($saved)->toBeArray()
        ->and($saved['backkeep.retention.max_count'] ?? null)->toBe(7);

    $this->get('/backkeep/settings/retention')
        ->assertOk()
        ->assertSee('saved here');
});

it('rejects a setting that would delete every backup', function (): void {
    $this->put('/backkeep/settings', [
        'tab' => 'retention',
        'backkeep.retention.max_count' => '0',
    ])->assertSessionHas('backkeep_error');

    expect(config('backkeep.retention.max_count'))->not->toBe(0);
});

it('shows every settings tab and the destination notes', function (): void {
    foreach (['general', 'database', 'files', 'destinations', 'retention', 'notifications', 'restore', 'advanced'] as $tab) {
        $this->get('/backkeep/settings/'.$tab)->assertOk()->assertSee(ucfirst($tab));
    }

    $this->get('/backkeep/settings/destinations')
        ->assertOk()
        ->assertSee('backkeep:destinations')
        ->assertSee('backkeep.destinations.ftp.host');

    $this->get('/backkeep/settings/restore')->assertOk()->assertSee('backkeep.restore.drop_unknown_tables');
    $this->get('/backkeep/settings/advanced')->assertOk()->assertSee('backkeep.lock_seconds')->assertSee('Fixed at boot');
});

it('exposes every config option except secrets and boot-time values', function (): void {
    $flat = static function (array $items, string $prefix = '') use (&$flat): array {
        $keys = [];

        foreach ($items as $key => $value) {
            if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                $keys = array_merge($keys, $flat($value, $prefix.$key.'.'));
            } else {
                $keys[] = 'backkeep.'.$prefix.$key;
            }
        }

        return $keys;
    };

    $config = $flat((array) config('backkeep'));
    $configOnly = [
        'backkeep.destinations.disks', 'backkeep.destinations.ftp.username', 'backkeep.destinations.ftp.password',
        'backkeep.archive.encryption.key', 'backkeep.monitoring.webhooks',
        'backkeep.download.prefix', 'backkeep.download.middleware', 'backkeep.tables.backups', 'backkeep.tables.logs',
        'backkeep.ui.enabled', 'backkeep.ui.prefix', 'backkeep.ui.middleware', 'backkeep.ui.settings_path',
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
    $this->put('/backkeep/settings', ['tab' => 'restore', 'backkeep.restore.drop_unknown_tables' => '1']);
    $this->put('/backkeep/settings', ['tab' => 'advanced', 'backkeep.lock_seconds' => '900']);

    expect((bool) config('backkeep.restore.drop_unknown_tables'))->toBeTrue()
        ->and(config('backkeep.lock_seconds'))->toBe(900);

    $saved = json_decode((string) file_get_contents((string) config('backkeep.ui.settings_path')), true);

    expect($saved)->toHaveKeys(['backkeep.restore.drop_unknown_tables', 'backkeep.lock_seconds']);
});

it('refuses bad values on the new settings', function (): void {
    foreach ([
        ['backkeep.schedule.hour', '25'],
        ['backkeep.destinations.ftp.port', '70000'],
        ['backkeep.schedule.frequency', 'hourly'],
        ['backkeep.files.include', '/definitely/not/here'],
        ['backkeep.files.include', ''],
        ['backkeep.environment', ''],
        ['backkeep.lock_seconds', '5'],
    ] as [$key, $value]) {
        $this->put('/backkeep/settings', ['tab' => 'advanced', $key => $value])->assertSessionHas('backkeep_error');
    }
});

it('will not turn encryption on without a key in config', function (): void {
    config()->set('backkeep.archive.encryption.key', null);

    $this->put('/backkeep/settings', ['tab' => 'files', 'backkeep.archive.encryption.enabled' => '1'])
        ->assertSessionHas('backkeep_error');

    expect((bool) config('backkeep.archive.encryption.enabled'))->toBeFalse();
});

it('sends the admin to the protected copy after a restore and deletes it only on a typed command', function (): void {
    Schema::create('notes', function ($table): void {
        $table->id();
        $table->string('body');
    });

    DB::table('notes')->insert(['body' => 'kept']);
    $backup = Backkeep::run('database');
    DB::table('notes')->insert(['body' => 'added after the backup']);

    $response = $this->post('/backkeep/backups/'.$backup->getKey().'/restore', [
        'type' => 'database',
        'confirm' => $backup->name,
    ]);

    $response->assertSessionHas('backkeep_status');
    $location = (string) $response->headers->get('Location');
    expect($location)->toContain('/backkeep/protected?copy=');

    DB::purge('testing');

    $copies = app(ProtectedCopy::class)->all();
    expect($copies)->toHaveCount(1);
    $name = $copies[0]['name'];

    $this->get('/backkeep/protected?copy='.$name)
        ->assertOk()
        ->assertSee($name)
        ->assertSee('Keep: do nothing')
        ->assertSee('Roll back to this copy');

    // Nothing deletes it unless the exact name is typed.
    $this->delete('/backkeep/protected/'.$name, ['confirm' => 'nope'])->assertSessionHas('backkeep_error');
    expect(app(ProtectedCopy::class)->find($name))->not->toBeNull();

    // Rolling back from the kept copy restores the state that was live before the restore.
    $this->post('/backkeep/protected/'.$name.'/rollback', ['confirm' => $name])->assertSessionHas('backkeep_status');
    DB::purge('testing');
    expect(DB::table('notes')->count())->toBe(2)
        ->and(app(ProtectedCopy::class)->find($name))->not->toBeNull();

    $this->delete('/backkeep/protected/'.$name, ['confirm' => $name])->assertSessionHas('backkeep_status');
    expect(app(ProtectedCopy::class)->find($name))->toBeNull();
});

it('shows an empty protected page when nothing was restored', function (): void {
    $this->get('/backkeep/protected')->assertOk()->assertSee('No protected copies');
});

it('ships with the sign-in middleware on by default', function (): void {
    $default = require __DIR__.'/../../config/backkeep.php';

    expect($default['ui']['middleware'])->toContain('auth')
        ->and($default['ui']['enabled'])->toBeFalse();
});

it('saves from a real browser form, where PHP turns dots in field names into underscores', function (): void {
    $this->get('/backkeep/settings/restore')->assertSee('name="backkeep__restore__drop_unknown_tables"', false);

    $this->put('/backkeep/settings', [
        'tab' => 'restore',
        'backkeep__restore__drop_unknown_tables' => '1',
        'backkeep__restore__safety_retries' => '5',
    ])->assertSessionHas('backkeep_status');

    expect((bool) config('backkeep.restore.drop_unknown_tables'))->toBeTrue()
        ->and(config('backkeep.restore.safety_retries'))->toBe(5);
});

it('shows the health and setup checks', function (): void {
    $this->get('/backkeep/health')
        ->assertOk()
        ->assertSee('Monitoring')
        ->assertSee('Last successful backup')
        ->assertSee('Test every destination');
});

it('tests every destination from the UI and leaves nothing behind', function (): void {
    $dir = (string) config('backkeep.destinations.local.path');

    $this->post('/backkeep/health/destinations')->assertRedirect('/backkeep/health');

    $this->get('/backkeep/health')->assertOk();

    $response = $this->followingRedirects()->post('/backkeep/health/destinations');
    $response->assertSee('local')->assertSee('ok');

    expect(glob($dir.'/backkeep-probe-*') ?: [])->toBe([]);
});

it('reports a destination that cannot be written to', function (): void {
    config()->set('backkeep.destinations.local.path', '/proc/backkeep-cannot-write-here');

    $this->followingRedirects()->post('/backkeep/health/destinations')->assertSee('FAILED');
});

it('says so when no destination is enabled', function (): void {
    config()->set('backkeep.destinations.local.enabled', false);

    $this->post('/backkeep/health/destinations')->assertSessionHas('backkeep_error');
});
