<?php

declare(strict_types=1);

use Backkeep\Support\StatementSplitter;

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

it('gives the same statements however the file is cut into pieces', function (): void {
    $sql = "-- c\nINSERT INTO t VALUES ('a;b', 'it''s', \"x\\\"y\");/* ; */\nINSERT INTO `t;1` VALUES (1);\nSELECT 2 -- tail ;\n;SELECT '--'; SELECT 3";
    $expected = StatementSplitter::split($sql);
    $path = tempnam(sys_get_temp_dir(), 'backkeep-split-');
    file_put_contents($path, $sql);

    foreach ([1, 2, 3, 5, 7, 13, 1000] as $size) {
        expect(iterator_to_array(StatementSplitter::fromFile($path, $size), false))->toBe($expected);
    }

    @unlink($path);
});

it('keeps a routine whole when the dump changes the delimiter', function (): void {
    $sql = "CREATE TABLE a (id int);\n"
        ."DELIMITER $$\n"
        ."CREATE PROCEDURE p_total(OUT total INT)\nBEGIN\n  SELECT COUNT(*) INTO total FROM a;\n  SELECT 1;\nEND$$\n"
        ."DELIMITER ;\n"
        ."INSERT INTO a VALUES (1);\n";

    $statements = StatementSplitter::split($sql);

    expect($statements)->toHaveCount(3)
        ->and($statements[0])->toBe('CREATE TABLE a (id int)')
        ->and($statements[1])->toContain('CREATE PROCEDURE p_total')
        ->and($statements[1])->toContain('SELECT COUNT(*) INTO total FROM a;')
        ->and($statements[1])->toContain('SELECT 1;')
        ->and($statements[1])->not->toContain('DELIMITER')
        ->and($statements[2])->toBe('INSERT INTO a VALUES (1)');
});

it('reads a delimiter change however the file is cut into pieces', function (): void {
    $sql = "DELIMITER $$\nCREATE TRIGGER t BEFORE INSERT ON a FOR EACH ROW SET @x = 1$$\nDELIMITER ;\nSELECT 1;\n";

    $path = sys_get_temp_dir().'/backkeep-splitter-'.bin2hex(random_bytes(4)).'.sql';
    file_put_contents($path, $sql);

    $statements = iterator_to_array(StatementSplitter::fromFile($path, 3), false);

    expect($statements)->toHaveCount(2)
        ->and($statements[0])->toContain('CREATE TRIGGER t')
        ->and($statements[1])->toBe('SELECT 1');

    @unlink($path);
});

it('treats the delimiter line as a command, not as SQL', function (): void {
    $statements = StatementSplitter::split("DELIMITER ;;\nSELECT 1;;\nDELIMITER ;\n");

    expect($statements)->toBe(['SELECT 1']);
});

it('never invents or drops a character, whatever it is given', function (): void {
    mt_srand(20261204);

    $alphabet = ["'", '"', '`', ';', '-', '#', '/', '*', '\\', "\n", ' ', 'a', '1', '$', 'DELIMITER', 'BEGIN', 'END'];

    for ($round = 0; $round < 300; $round++) {
        $sql = '';

        for ($i = 0, $length = mt_rand(1, 120); $i < $length; $i++) {
            $sql .= $alphabet[mt_rand(0, count($alphabet) - 1)];
        }

        $statements = StatementSplitter::split($sql);
        $flat = preg_replace('/\s+/', '', $sql) ?? '';
        $position = 0;

        foreach ($statements as $statement) {
            // Every character a statement carries comes from the input, in the
            // order it was written. Comments are dropped on purpose, so this is
            // a subsequence check and not a substring one; anything invented,
            // reordered or duplicated fails it.
            $piece = preg_replace('/\s+/', '', $statement) ?? '';

            foreach (str_split($piece) as $character) {
                $found = strpos($flat, $character, $position);

                expect($found)->not->toBeFalse();

                $position = (int) $found + 1;
            }
        }

        // The same input cut into small pieces gives the same statements.
        $path = sys_get_temp_dir().'/backkeep-fuzz-'.bin2hex(random_bytes(4)).'.sql';
        file_put_contents($path, $sql);

        $chunked = iterator_to_array(StatementSplitter::fromFile($path, 7), false);

        expect($chunked)->toBe($statements);

        @unlink($path);
    }
});
