<?php

declare(strict_types=1);

namespace Backkeep\Support;

/**
 * Splits a SQL dump into single statements.
 *
 * Restoring a dump means running it one statement at a time, and splitting on
 * ";" alone breaks the moment a semicolon appears inside a string, a quoted
 * identifier or a comment. This walks the text once, tracking quotes, escapes
 * and comments, and only breaks outside all of them.
 *
 * It also honours the mysql client's `DELIMITER` command, because a stored
 * procedure, function, trigger or event has semicolons inside its body and a
 * dump has to wrap those in a different delimiter to keep them whole.
 */
final class StatementSplitter
{
    /**
     * @return list<string>
     */
    public static function split(string $sql): array
    {
        return iterator_to_array(self::walk(static function () use ($sql): iterable {
            yield $sql;
        }), false);
    }

    /**
     * Statements from a file, one at a time, reading it in small pieces.
     *
     * A restore of a large database must not hold the whole dump in memory:
     * only the statement being built is kept.
     *
     * @return \Generator<int, string>
     */
    public static function fromFile(string $path, int $chunkBytes = 262144): \Generator
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new \RuntimeException(sprintf('Could not read the dump [%s].', $path));
        }

        try {
            yield from self::walk(static function () use ($handle, $chunkBytes): iterable {
                while (! feof($handle)) {
                    $piece = fread($handle, max(1, $chunkBytes));

                    if ($piece === false) {
                        return;
                    }

                    if ($piece !== '') {
                        yield $piece;
                    }
                }
            });
        } finally {
            fclose($handle);
        }
    }

    public static function countInFile(string $path): int
    {
        $count = 0;

        foreach (self::fromFile($path) as $unused) {
            $count++;
        }

        return $count;
    }

    /**
     * @param  callable(): iterable<string>  $chunks
     * @return \Generator<int, string>
     */
    private static function walk(callable $chunks): \Generator
    {
        $buffer = '';
        $delimiter = ';';
        $readingDelimiter = false;
        $delimiterLine = '';
        $atLineStart = true;
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inLineComment = false;
        $inBlockComment = false;
        $pending = '';

        $pieces = (static function () use ($chunks): \Generator {
            yield from $chunks();
            yield null;
        })();

        foreach ($pieces as $piece) {
            $final = $piece === null;
            $sql = $pending.($piece ?? '');
            $pending = '';
            $length = strlen($sql);

            for ($i = 0; $i < $length; $i++) {
                $char = $sql[$i];

                // A two character token can straddle two pieces: wait for the next one.
                if (! $final && $i + 1 >= $length && in_array($char, ['-', '/', '*', '\\', "'", '"', '`'], true)) {
                    $pending = $char;

                    break;
                }

                // The mysql client's DELIMITER command is a whole line, and it
                // changes what ends a statement from here on.
                if ($atLineStart && trim($buffer) === '' && ! $inSingle && ! $inDouble && ! $inBacktick && ! $inLineComment && ! $inBlockComment) {
                    if (! $final && $length - $i < 12) {
                        $pending = substr($sql, $i);

                        break;
                    }

                    if (strcasecmp(substr($sql, $i, 9), 'DELIMITER') === 0
                        && $i + 9 < $length
                        && ($sql[$i + 9] === ' ' || $sql[$i + 9] === "\t")) {
                        $readingDelimiter = true;
                        $delimiterLine = '';
                    }
                }

                if ($readingDelimiter) {
                    if ($char === "\n") {
                        $parsed = trim(substr($delimiterLine, 9));

                        if ($parsed !== '') {
                            $delimiter = $parsed;
                        }

                        $readingDelimiter = false;
                        $atLineStart = true;
                        $buffer = '';

                        continue;
                    }

                    $delimiterLine .= $char;

                    continue;
                }

                $atLineStart = $char === "\n";

                $next = $i + 1 < $length ? $sql[$i + 1] : '';

                if ($inLineComment) {
                    if ($char === "\n") {
                        $inLineComment = false;
                        $atLineStart = true;
                        $buffer .= $char;
                    }

                    continue;
                }

                if ($inBlockComment) {
                    if ($char === '*' && $next === '/') {
                        $inBlockComment = false;
                        $i++;
                    }

                    continue;
                }

                if ($inSingle || $inDouble || $inBacktick) {
                    $buffer .= $char;

                    if ($char === '\\' && $next !== '' && ! $inBacktick) {
                        $buffer .= $next;
                        $i++;

                        continue;
                    }

                    $quote = $inSingle ? "'" : ($inDouble ? '"' : '`');

                    if ($char === $quote) {
                        if ($next === $quote) {
                            $buffer .= $next;
                            $i++;

                            continue;
                        }

                        $inSingle = $inDouble = $inBacktick = false;
                    }

                    continue;
                }

                if ($char === '-' && $next === '-') {
                    $inLineComment = true;
                    $i++;

                    continue;
                }

                if ($char === '#') {
                    $inLineComment = true;

                    continue;
                }

                if ($char === '/' && $next === '*') {
                    $inBlockComment = true;
                    $i++;

                    continue;
                }

                if ($char === "'") {
                    $inSingle = true;
                    $buffer .= $char;

                    continue;
                }

                if ($char === '"') {
                    $inDouble = true;
                    $buffer .= $char;

                    continue;
                }

                if ($char === '`') {
                    $inBacktick = true;
                    $buffer .= $char;

                    continue;
                }

                if (substr_compare($sql, $delimiter, $i, strlen($delimiter)) === 0) {
                    $statement = trim($buffer);
                    if ($statement !== '') {
                        yield $statement;
                    }
                    $buffer = '';
                    $i += strlen($delimiter) - 1;

                    continue;
                }

                $buffer .= $char;
            }
        }

        $statement = trim($buffer);

        if ($statement !== '') {
            yield $statement;
        }
    }
}
