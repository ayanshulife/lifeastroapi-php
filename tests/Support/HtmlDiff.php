<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Support;

/** Failure messages for the byte-parity tests (a report is too long for assertSame's diff). */
final class HtmlDiff
{
    /** A readable message around the first byte that differs. */
    public static function firstDifference(string $id, string $expected, string $actual): string
    {
        $at = strspn($expected ^ $actual, "\0");
        $line = substr_count(substr($expected, 0, $at), "\n") + 1;
        $from = max(0, $at - 150);

        return sprintf(
            "%s differs from Node at byte %d (line %d).\n--- expected (Node) ---\n%s\n--- actual (PHP) ---\n%s\n",
            $id,
            $at,
            $line,
            mb_strcut($expected, $from, 400, 'UTF-8'),
            mb_strcut($actual, $from, 400, 'UTF-8'),
        );
    }
}
