<?php

declare(strict_types=1);

namespace Hifz\Support;

/**
 * Splits a SQL dump into single statements.
 *
 * Restoring a dump means running it one statement at a time, and splitting on
 * ";" alone breaks the moment a semicolon appears inside a string, a quoted
 * identifier or a comment. This walks the text once, tracking quotes, escapes
 * and comments, and only breaks outside all of them.
 */
final class StatementSplitter
{
    /**
     * @return list<string>
     */
    public static function split(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $length = strlen($sql);

        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inLineComment = false;
        $inBlockComment = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($char === "\n") {
                    $inLineComment = false;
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

            if ($char === ';') {
                $statement = trim($buffer);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';

                continue;
            }

            $buffer .= $char;
        }

        $statement = trim($buffer);
        if ($statement !== '') {
            $statements[] = $statement;
        }

        return $statements;
    }
}
