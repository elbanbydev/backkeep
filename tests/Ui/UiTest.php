<?php

declare(strict_types=1);

use Hifz\Enums\BackupStatus;
use Hifz\Facades\Hifz;
use Hifz\Models\Backup;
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

it('shows the six settings tabs and the destination summary', function (): void {
    foreach (['general', 'database', 'files', 'destinations', 'retention', 'notifications'] as $tab) {
        $this->get('/hifz/settings/'.$tab)->assertOk()->assertSee(ucfirst($tab));
    }

    $this->get('/hifz/settings/destinations')
        ->assertOk()
        ->assertSee('hifz:destinations')
        ->assertSee('hifz:doctor');
});
