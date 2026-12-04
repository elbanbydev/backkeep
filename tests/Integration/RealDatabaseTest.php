<?php

declare(strict_types=1);

use Hifz\Facades\Hifz;
use Hifz\Tests\Integration\IntegrationTestCase;
use Illuminate\Database\Schema\Blueprint;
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

    $before = snapshot();
    $backup = Hifz::run('database');

    expect($backup->status->value)->toBe('completed');

    DB::table('it_edge')->where('id', '<=', 10)->delete();
    DB::table('it_big')->where('id', '<=', 500)->delete();
    Schema::create('it_late', function (Blueprint $t): void {
        $t->id();
    });

    Hifz::restore((int) $backup->getKey(), 'database', true);
    DB::purge();

    expect(snapshot())->toBe($before)
        ->and(DB::table((string) config('hifz.tables.backups'))->count())->toBeGreaterThanOrEqual(1);
});
