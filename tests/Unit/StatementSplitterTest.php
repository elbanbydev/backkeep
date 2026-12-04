<?php

declare(strict_types=1);

use Hifz\Support\StatementSplitter;

it('splits plain statements', function (): void {
    $statements = StatementSplitter::split("CREATE TABLE a (id int);\nINSERT INTO a VALUES (1);");

    expect($statements)->toHaveCount(2)
        ->and($statements[0])->toBe('CREATE TABLE a (id int)')
        ->and($statements[1])->toBe('INSERT INTO a VALUES (1)');
});

it('keeps a semicolon that lives inside a string', function (): void {
    $statements = StatementSplitter::split("INSERT INTO a VALUES ('one; two');");

    expect($statements)->toHaveCount(1)
        ->and($statements[0])->toContain("'one; two'");
});

it('handles an escaped quote inside a string', function (): void {
    $statements = StatementSplitter::split("INSERT INTO a VALUES ('it\\'s; fine');");

    expect($statements)->toHaveCount(1);
});

it('ignores semicolons in comments', function (): void {
    $sql = "-- a comment; with a semicolon\nINSERT INTO a VALUES (1);\n/* block; comment */\nINSERT INTO a VALUES (2);";

    expect(StatementSplitter::split($sql))->toHaveCount(2);
});

it('returns nothing for empty input', function (): void {
    expect(StatementSplitter::split('   '))->toBe([]);
});
