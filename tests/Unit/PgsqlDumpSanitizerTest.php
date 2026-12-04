<?php

declare(strict_types=1);

use Backkeep\Database\PgsqlDumpSanitizer;

function pgDumpFixture(string $body): string
{
    $path = sys_get_temp_dir().'/backkeep-pg-fixture-'.bin2hex(random_bytes(4)).'.sql';
    file_put_contents($path, $body);

    return $path;
}

it('drops a session setting the target server does not have and keeps every other one', function (): void {
    $dump = pgDumpFixture(implode("\n", [
        '--',
        '-- PostgreSQL database dump',
        '--',
        '',
        'SET statement_timeout = 0;',
        'SET lock_timeout = 0;',
        'SET transaction_timeout = 0;',
        "SET client_encoding = 'UTF8';",
        'SET standard_conforming_strings = on;',
        "SELECT pg_catalog.set_config('search_path', '', false);",
        '',
        'CREATE TABLE public.people (id integer);',
    ])."\n");

    $cleaned = PgsqlDumpSanitizer::clean($dump, [
        'statement_timeout',
        'lock_timeout',
        'client_encoding',
        'standard_conforming_strings',
        'search_path',
    ]);

    expect($cleaned)->not->toBeNull();

    $sql = (string) file_get_contents((string) $cleaned);

    expect($sql)->not->toContain('transaction_timeout')
        ->and($sql)->toContain('SET statement_timeout = 0;')
        ->and($sql)->toContain('SET lock_timeout = 0;')
        ->and($sql)->toContain("SET client_encoding = 'UTF8';")
        ->and($sql)->toContain("SELECT pg_catalog.set_config('search_path', '', false);")
        ->and($sql)->toContain('CREATE TABLE public.people (id integer);');

    @unlink($dump);
    @unlink((string) $cleaned);
});

it('leaves a dump alone when the server knows every setting it sets', function (): void {
    $dump = pgDumpFixture("SET statement_timeout = 0;\nSET transaction_timeout = 0;\nCREATE TABLE t (id int);\n");

    $cleaned = PgsqlDumpSanitizer::clean($dump, ['statement_timeout', 'transaction_timeout']);

    expect($cleaned)->toBeNull();

    @unlink($dump);
});

it('never rewrites data, even when a stored line looks like a setting', function (): void {
    $dump = pgDumpFixture(implode("\n", [
        'SET transaction_timeout = 0;',
        'COPY public.notes (body) FROM stdin;',
        'SET transaction_timeout = 0;',
        '\\\\.',
    ])."\n");

    $cleaned = PgsqlDumpSanitizer::clean($dump, ['statement_timeout']);

    expect($cleaned)->not->toBeNull();

    $lines = file((string) $cleaned, FILE_IGNORE_NEW_LINES) ?: [];

    expect($lines[0])->toBe('COPY public.notes (body) FROM stdin;')
        ->and($lines[1])->toBe('SET transaction_timeout = 0;')
        ->and($lines[2])->toBe('\\\\.');

    @unlink($dump);
    @unlink((string) $cleaned);
});
