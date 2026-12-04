<?php

declare(strict_types=1);

use Backkeep\Database\PgsqlDumper;

function fakeBinary(string $log): string
{
    $path = sys_get_temp_dir().'/backkeep-fake-'.bin2hex(random_bytes(4)).'.sh';
    file_put_contents($path, "#!/bin/sh\necho \"\$@\" >> ".escapeshellarg($log)."\ntouch \"\$(echo \"\$@\" | sed -n 's/.*-f \\([^ ]*\\).*/\\1/p')\"\n");
    chmod($path, 0755);

    return $path;
}

it('dumps with clean statements and restores in one transaction, so a restore over a live database works and is all or nothing', function (): void {
    $log = sys_get_temp_dir().'/backkeep-pg-args-'.bin2hex(random_bytes(4)).'.log';
    $dumper = new PgsqlDumper(
        ['host' => 'h', 'port' => '5432', 'database' => 'd', 'username' => 'u', 'password' => 'p'],
        fakeBinary($log),
        fakeBinary($log),
    );

    $target = sys_get_temp_dir().'/backkeep-pg-dump-'.bin2hex(random_bytes(4)).'.sql';
    $dumper->dump($target);
    $dumper->restore($target);

    $lines = file($log, FILE_IGNORE_NEW_LINES) ?: [];

    expect($lines[0])->toContain('--clean')->toContain('--if-exists')->toContain('--no-owner')
        ->and($lines[1])->toContain('--single-transaction')->toContain('ON_ERROR_STOP=1');

    @unlink($target);
    @unlink($log);
});
