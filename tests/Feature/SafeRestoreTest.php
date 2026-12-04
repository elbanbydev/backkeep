<?php

declare(strict_types=1);

use Backkeep\Database\UnknownTables;
use Backkeep\Destinations\DestinationResolver;
use Backkeep\Exceptions\BackkeepException;
use Backkeep\Exceptions\RestoreFailedException;
use Backkeep\Facades\Backkeep;
use Backkeep\Models\Backup;
use Backkeep\Support\OperationLock;
use Backkeep\Support\ProtectedCopy;
use Backkeep\Support\RestoreState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('previews a restore without touching the data', function (): void {
    Schema::create('orders', function ($table): void {
        $table->id();
        $table->string('number');
    });

    DB::table('orders')->insert(['number' => 'A-1']);

    $backup = Backkeep::run('database');

    DB::table('orders')->insert(['number' => 'A-2']);

    $preview = Backkeep::restorePreview($backup->getKey(), 'database');

    expect($preview['statements'])->toBeGreaterThan(0)
        ->and(DB::table('orders')->count())->toBe(2);
});

it('restores behind the lock and comes back out of maintenance', function (): void {
    $backup = Backkeep::run('database');

    Backkeep::restore($backup->getKey(), 'database', true);

    expect(app()->isDownForMaintenance())->toBeFalse();
});

it('takes a full protected copy of the live state before replacing anything', function (): void {
    $backup = Backkeep::run('database');

    $result = Backkeep::restore($backup->getKey(), 'database', true);

    $copies = app(ProtectedCopy::class)->all();

    expect($copies)->toHaveCount(1)
        ->and($copies[0]['reason'])->toBe('pre-restore')
        ->and(is_file($copies[0]['path']))->toBeTrue()
        ->and($copies[0]['size'])->toBeGreaterThan(0)
        ->and($result->protectedCopy)->toBe($copies[0]['name'])
        ->and(app(RestoreState::class)->read())->toBeNull();
});

it('does not start a restore when the protected copy cannot be taken', function (): void {
    $backup = Backkeep::run('database');

    $blocker = sys_get_temp_dir().'/backkeep-blocker-'.bin2hex(random_bytes(4));
    file_put_contents($blocker, 'not a directory');

    config()->set('backkeep.restore.safety_path', $blocker.'/inside');

    expect(fn () => Backkeep::restore($backup->getKey(), 'database', true))
        ->toThrow(RestoreFailedException::class);

    @unlink($blocker);

    $marker = app(RestoreState::class)->read();

    // Nothing was replaced: the app never went down and no copy exists.
    expect(app()->isDownForMaintenance())->toBeFalse()
        ->and($marker['protected_name'] ?? null)->toBeNull();
});

it('fails before taking anything when the stored artifact is gone', function (): void {
    $backup = Backkeep::run('database');

    $destinations = app(DestinationResolver::class)->all();
    $destinations['local']->delete($backup->fileName());

    expect(fn () => Backkeep::restore($backup->getKey(), 'database', true))
        ->toThrow(RestoreFailedException::class);

    $marker = app(RestoreState::class)->read();

    // Nothing was read, nothing was replaced, and no protected copy was spent
    // on a restore that could never have started.
    expect(app()->isDownForMaintenance())->toBeFalse()
        ->and($marker)->toBeArray()
        ->and($marker['failed'])->toBeTrue()
        ->and($marker['protected_name'] ?? null)->toBeNull()
        ->and(app(ProtectedCopy::class)->all())->toBe([]);
});

it('lifts maintenance and clears the marker with backkeep:recover', function (): void {
    Artisan::call('down');

    expect(app()->isDownForMaintenance())->toBeTrue();

    app(RestoreState::class)->start(1, 'database_backup_x', 'database', [
        'name' => 'backkeep-protected_x',
        'path' => '/tmp/backkeep-protected_x.zip',
        'size' => 1024,
    ], true);

    $this->artisan('backkeep:recover', ['--lift' => true])->assertSuccessful();

    expect(app()->isDownForMaintenance())->toBeFalse()
        ->and(app(RestoreState::class)->read())->toBeNull();
});

it('recovers from a throwaway copy and leaves the protected copy alone', function (): void {
    Schema::create('invoices', function ($table): void {
        $table->id();
        $table->string('number');
    });

    DB::table('invoices')->insert(['number' => 'INV-1']);
    $backup = Backkeep::run('database');
    DB::table('invoices')->insert(['number' => 'INV-2']);

    // The protected copy now holds INV-1 and INV-2; the restore puts back INV-1.
    Backkeep::restore($backup->getKey(), 'database', true);
    DB::purge('testing');

    $copy = app(ProtectedCopy::class)->all()[0];
    $sizeBefore = (int) $copy['size'];

    DB::table('invoices')->insert(['number' => 'INV-3']);

    app(RestoreState::class)->start($backup->getKey(), $backup->name, 'database', [
        'name' => $copy['name'],
        'path' => $copy['path'],
        'size' => $copy['size'],
    ], false);

    $this->artisan('backkeep:recover', ['--restore-safety' => true, '--force' => true])->assertSuccessful();

    DB::purge('testing');

    expect(DB::table('invoices')->count())->toBe(2)
        ->and(DB::table('invoices')->pluck('number')->all())->toBe(['INV-1', 'INV-2']);

    $after = app(ProtectedCopy::class)->find($copy['name']);

    expect($after)->not->toBeNull()
        ->and((int) $after['size'])->toBe($sizeBefore)
        // One command: the marker is cleared and the site is back up too.
        ->and(app(RestoreState::class)->read())->toBeNull()
        ->and(app()->isDownForMaintenance())->toBeFalse();
});

it('deletes a protected copy only when asked, and never through retention', function (): void {
    $backup = Backkeep::run('database');
    Backkeep::restore($backup->getKey(), 'database', true);

    $copy = app(ProtectedCopy::class)->all()[0];

    // Cleanup and retention work on destinations; the protected copy is not one.
    Backkeep::clean();
    config()->set('backkeep.retention.max_count', 1);
    Backkeep::run('database');

    expect(is_file($copy['path']))->toBeTrue();

    $this->artisan('backkeep:protected', ['action' => 'list'])->assertSuccessful();
    $this->artisan('backkeep:protected', ['action' => 'delete', 'name' => $copy['name']])->assertSuccessful();

    expect(is_file($copy['path']))->toBeFalse()
        ->and(app(ProtectedCopy::class)->all())->toBe([]);
});

it('keeps the backup list intact when a database restore runs', function (): void {
    Schema::create('notes', function ($table): void {
        $table->id();
        $table->string('body');
    });

    DB::table('notes')->insert(['body' => 'one']);
    $first = Backkeep::run('database');
    DB::table('notes')->insert(['body' => 'two']);
    $second = Backkeep::run('database');

    Backkeep::restore($first->getKey(), 'database', true);
    DB::purge('testing');

    expect(DB::table('notes')->count())->toBe(1)
        ->and(Backup::query()->count())->toBe(2)
        ->and(Backup::query()->findOrFail($first->getKey())->isCompleted())->toBeTrue()
        ->and(Backup::query()->findOrFail($second->getKey())->isCompleted())->toBeTrue();

    // The backup that was restored can be restored again.
    Backkeep::restore($first->getKey(), 'database', true);
});

it('is not left locked when the cache store lives in the database that was restored', function (): void {
    config()->set('cache.default', 'database');
    config()->set('cache.stores.database.connection', 'testing');
    config()->set('cache.stores.database.lock_connection', 'testing');
    app('cache')->forgetDriver('database');
    app()->forgetInstance(Backkeep\Support\OperationLock::class);
    app()->forgetInstance(Backkeep\BackkeepManager::class);

    Schema::create('cache', function ($table): void {
        $table->string('key')->primary();
        $table->mediumText('value');
        $table->integer('expiration');
    });
    Schema::create('cache_locks', function ($table): void {
        $table->string('key')->primary();
        $table->string('owner');
        $table->integer('expiration');
    });

    Schema::create('notes', function ($table): void {
        $table->id();
        $table->string('body');
    });

    // The backup is taken while Backkeep holds its own lock, so the dump holds it too.
    $backup = Backkeep::run('database');
    Backkeep::restore($backup->getKey(), 'database', true);
    DB::purge('testing');

    // A second operation can start straight away.
    expect(fn () => Backkeep::run('database'))->not->toThrow(Backkeep\Exceptions\BackkeepException::class);
});

it('leaves sessions and cache out of database dumps by default', function (): void {
    $defaults = require __DIR__.'/../../config/backkeep.php';

    expect($defaults['database']['exclude_tables'])->toEqualCanonicalizing(['sessions', 'cache', 'cache_locks']);
});

it('does not drop tables by default, and never on a driver that replaces the whole file', function (): void {
    $defaults = require __DIR__.'/../../config/backkeep.php';

    expect($defaults['restore']['drop_unknown_tables'])->toBeFalse();

    Schema::create('kept', function ($table): void {
        $table->id();
    });

    $dump = tempnam(sys_get_temp_dir(), 'backkeep-dump-');
    file_put_contents($dump, "CREATE TABLE `other` (`id` int);\n");

    // SQLite restores swap the file, so there is nothing to drop afterwards.
    expect(UnknownTables::find(DB::connection(), $dump, []))->toBe([]);

    config()->set('backkeep.restore.drop_unknown_tables', true);
    $backup = Backkeep::run('database');
    Schema::create('made_later', function ($table): void {
        $table->id();
    });

    Backkeep::restore($backup->getKey(), 'database', true);
    DB::purge('testing');

    // SQLite: the file swap already removed it. The MySQL path is covered by the demo run.
    expect(Schema::hasTable('made_later'))->toBeFalse();
    @unlink($dump);
});

it('drops the lock a dead process left behind, and only when asked', function (): void {
    $lock = app(OperationLock::class);
    $lock->acquire(600);

    expect(fn () => Backkeep::run('database'))->toThrow(BackkeepException::class);

    $this->artisan('backkeep:unlock')->assertSuccessful();

    expect(Backkeep::run('database')->isCompleted())->toBeTrue();
});
