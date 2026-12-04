<?php

declare(strict_types=1);

use Backkeep\Exceptions\RestoreFailedException;
use Backkeep\Facades\Backkeep;
use Backkeep\Models\Backup;
use Backkeep\Support\Checksum;
use Backkeep\Tests\Integration\IntegrationTestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(IntegrationTestCase::class);

function snapshot(): array
{
    $rows = DB::table('it_edge')->orderBy('id')->get()->map(function ($row): array {
        $row = (array) $row;
        $row['bin'] = bin2hex(is_resource($row['bin']) ? (string) stream_get_contents($row['bin']) : (string) $row['bin']);
        $row['j'] = json_decode((string) $row['j'], true);
        $row['amount'] = (float) $row['amount'];
        $row['flag'] = (bool) $row['flag'];

        return $row;
    })->all();

    $hash = hash_init('md5');
    DB::table('it_big')->orderBy('id')->chunkById(2000, function ($chunk) use ($hash): void {
        foreach ($chunk as $row) {
            hash_update($hash, json_encode($row));
        }
    });

    return [
        'edge' => md5((string) json_encode($rows)),
        'big' => hash_final($hash),
        'count' => DB::table('it_big')->count(),
        'view' => DB::table('it_view')->count(),
    ];
}

it('backs up and restores a live database with awkward data, a view and a large table', function (): void {
    $pg = DB::connection()->getDriverName() === 'pgsql';

    foreach (['it_view'] as $view) {
        DB::statement('DROP VIEW IF EXISTS '.$view);
    }

    // A rerun against the same server starts from the same place, not from
    // whatever the last run left behind.
    if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
        DB::statement('DROP TRIGGER IF EXISTS it_trg');
        DB::statement('DROP PROCEDURE IF EXISTS it_proc');
        DB::statement('DROP FUNCTION IF EXISTS it_double');
        Schema::dropIfExists('it_audit');
    }

    Schema::dropIfExists('it_late');
    Schema::dropIfExists('it_big');
    Schema::dropIfExists('it_edge');

    Schema::create('it_edge', function (Blueprint $t): void {
        $t->id();
        $t->string('name');
        $t->binary('bin');
        $t->json('j');
        $t->boolean('flag');
        $t->string('n')->nullable();
        $t->decimal('amount', 12, 4);
        $t->text('body');
    });
    Schema::create('it_big', function (Blueprint $t): void {
        $t->id();
        $t->string('a');
        $t->integer('c');
    });

    for ($i = 0; $i < 20; $i++) {
        $bin = random_bytes(48);
        DB::table('it_edge')->insert([
            'name' => "حفظ ✓ O'Brien \"q\" back\\slash\nnewline;semi $i",
            'bin' => $pg ? DB::raw("decode('".bin2hex($bin)."','hex')") : $bin,
            'j' => json_encode(['ar' => 'مرحبا', 'n' => null, 'i' => $i]),
            'flag' => $i % 2 === 0,
            'n' => $i % 3 === 0 ? null : "x'$i",
            'amount' => $i * 1.2345,
            'body' => str_repeat("line;\n'quote' \\ ", 200),
        ]);
    }

    for ($start = 0; $start < 20000; $start += 2000) {
        $rows = [];
        for ($i = 1; $i <= 2000; $i++) {
            $rows[] = ['a' => 'row '.($start + $i).' '.md5((string) ($start + $i)), 'c' => $start + $i];
        }
        DB::table('it_big')->insert($rows);
    }

    DB::statement('CREATE VIEW it_view AS SELECT id, name FROM it_edge');

    // Objects that live beside the tables. A dump that leaves them out
    // silently deletes them on the next restore over a live database.
    $mysql = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

    if ($mysql) {
        Schema::create('it_audit', function (Blueprint $t): void {
            $t->id();
            $t->string('note')->nullable();
        });

        DB::statement('CREATE TRIGGER it_trg AFTER INSERT ON it_edge FOR EACH ROW INSERT INTO it_audit (note) VALUES (NEW.name)');
        DB::statement('CREATE PROCEDURE it_proc(OUT total INT) BEGIN SELECT COUNT(*) INTO total FROM it_big; END');
        DB::statement('CREATE FUNCTION it_double(x INT) RETURNS INT DETERMINISTIC RETURN x * 2');
    }

    $before = snapshot();
    $backup = Backkeep::run('database');

    expect($backup->status->value)->toBe('completed');

    DB::table('it_edge')->where('id', '<=', 10)->delete();
    DB::table('it_big')->where('id', '<=', 500)->delete();
    Schema::create('it_late', function (Blueprint $t): void {
        $t->id();
    });

    if ($mysql) {
        // Worse than a changed table: the view, the trigger and the routines
        // are gone before the restore starts.
        DB::statement('DROP VIEW IF EXISTS it_view');
        DB::statement('DROP TRIGGER IF EXISTS it_trg');
        DB::statement('DROP PROCEDURE IF EXISTS it_proc');
        DB::statement('DROP FUNCTION IF EXISTS it_double');
    }

    Backkeep::restore((int) $backup->getKey(), 'database', true);
    DB::purge();

    expect(snapshot())->toBe($before)
        ->and(DB::table((string) config('backkeep.tables.backups'))->count())->toBeGreaterThanOrEqual(1);

    if ($mysql) {
        DB::statement('CALL it_proc(@backkeep_total)');

        expect((int) DB::selectOne('SELECT @backkeep_total AS t')->t)->toBe(20000)
            ->and((int) DB::selectOne('SELECT it_double(21) AS d')->d)->toBe(42)
            ->and((int) DB::selectOne("SELECT COUNT(*) AS c FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'it_view'")->c)->toBe(1)
            ->and((int) DB::selectOne("SELECT COUNT(*) AS c FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'it_trg'")->c)->toBe(1)
            ->and((int) DB::selectOne('SELECT COUNT(*) AS c FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()')->c)->toBe(2);

        $audit = (int) DB::table('it_audit')->count();
        DB::table('it_edge')->insert(['name' => 'trigger check', 'bin' => 'x', 'j' => '{}', 'flag' => true, 'amount' => 1, 'body' => 'b']);

        expect((int) DB::table('it_audit')->count())->toBe($audit + 1);
    }
});

it('refuses a dump that is garbage, and the protected copy brings the data back', function (): void {
    Schema::dropIfExists('it_garbage');

    Schema::create('it_garbage', function (Blueprint $t): void {
        $t->id();
        $t->string('label');
    });

    DB::table('it_garbage')->insert(['label' => 'before']);
    $backup = Backkeep::run('database');

    // What a restore has to survive: a valid archive whose dump is not a dump.
    // Nothing in it can be applied, so the client stops, but only after the
    // protected copy has already been taken.
    DB::table('it_garbage')->insert(['label' => 'after']);

    $path = (string) $backup->path;
    $zip = new ZipArchive;

    expect($zip->open($path))->toBeTrue();

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);

        if (str_ends_with($name, '.sql')) {
            $zip->addFromString($name, "THIS IS NOT SQL AT ALL;\n");
        }
    }

    $zip->close();

    Backup::query()->whereKey($backup->getKey())->update(['checksum' => Checksum::ofFile($path)]);

    expect(fn () => Backkeep::restore((int) $backup->getKey(), 'database', true))
        ->toThrow(RestoreFailedException::class);

    expect(Artisan::call('backkeep:recover', ['--restore-safety' => true, '--force' => true]))->toBe(0);

    DB::purge();

    expect(DB::table('it_garbage')->orderBy('id')->pluck('label')->all())->toBe(['before', 'after'])
        ->and(app()->isDownForMaintenance())->toBeFalse();
});

it('leaves out a view whose definition no longer runs, so the backup still restores', function (): void {
    Schema::dropIfExists('it_dangling_base');
    Schema::dropIfExists('it_kept');

    Schema::create('it_dangling_base', function (Blueprint $t): void {
        $t->id();
        $t->string('label');
    });

    Schema::create('it_kept', function (Blueprint $t): void {
        $t->id();
        $t->string('label');
    });

    DB::table('it_kept')->insert(['label' => 'kept']);

    if (DB::connection()->getDriverName() !== 'pgsql') {
        DB::statement('DROP VIEW IF EXISTS it_dangling');
        DB::statement('CREATE VIEW it_dangling AS SELECT id FROM it_dangling_base');
        Schema::drop('it_dangling_base');
    }

    $backup = Backkeep::run('database');

    // The view is not in the backup, and the backup still applies: a view that
    // cannot be created must not take the whole restore down with it.
    Backkeep::restore((int) $backup->getKey(), 'database', true);
    DB::purge();

    expect(DB::table('it_kept')->pluck('label')->all())->toBe(['kept']);
});
