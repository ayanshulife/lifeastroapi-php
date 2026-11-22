<?php

declare(strict_types=1);

namespace LifeAstroApi\Pdf;

use LifeAstroApi\Http\Query;

/**
 * JavaScript semantics used by the report templates.
 *
 * The templates are a port of the Node.js SDK's TypeScript templates and must produce
 * byte-identical HTML (tests/Pdf/PdfGoldenTest.php). These helpers give the JS behaviours that
 * differ from PHP: truthiness, `||`, `String(x)`, `Math.round`, `toFixed`, `Object.keys` order and
 * loose JSON access.
 *
 * Regex note for ports: PHP's `/u` modifier also turns on Unicode `\w`, `\d` and `\b`, while
 * JavaScript keeps them ASCII. Write `[0-9]`, `[A-Za-z0-9_]` and {@see self::WB} instead. `\s` is
 * Unicode in both, but not the same set (PHP adds U+0085 and U+180E, JavaScript adds U+FEFF):
 * write {@see self::SPACE} inside a class, or pass the pattern through {@see self::pattern()}.
 *
 * @internal
 */
final class Js
{
    /** JavaScript's ASCII `\b` (word boundary), for patterns that also use the `u` modifier. */
    public const WB = '(?:(?<=[A-Za-z0-9_])(?![A-Za-z0-9_])|(?<![A-Za-z0-9_])(?=[A-Za-z0-9_]))';

    /** The characters of JavaScript's `\s` (and of `trim()`), for use inside a `/u` character class. */
    public const SPACE = '\t\n\x{000B}\f\r \x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}'
        . '\x{205F}\x{3000}\x{FEFF}';

    /** The non-ASCII characters of {@see self::SPACE} as UTF-8 bytes. */
    private const WIDE_SPACES = [
        "\u{00A0}", "\u{1680}", "\u{2000}", "\u{2001}", "\u{2002}", "\u{2003}", "\u{2004}", "\u{2005}",
        "\u{2006}", "\u{2007}", "\u{2008}", "\u{2009}", "\u{200A}", "\u{2028}", "\u{2029}", "\u{202F}",
        "\u{205F}", "\u{3000}", "\u{FEFF}",
    ];

    private function __construct()
    {
    }

    /** JS truthiness: null, false, 0, NaN and '' are falsy; every array (object) is truthy. */
    public static function truthy(mixed $v): bool
    {
        if ($v === null || $v === false || $v === '') {
            return false;
        }
        if (\is_int($v)) {
            return $v !== 0;
        }
        if (\is_float($v)) {
            return $v != 0.0 && !is_nan($v);
        }

        return true;
    }

    /** JS `a || b`. */
    public static function or(mixed $a, mixed $b): mixed
    {
        return self::truthy($a) ? $a : $b;
    }

    /**
     * JS `String(v)` (and a template literal's `${v}`). A missing JSON field (null here) prints as
     * `undefined` in JS; pass `$nullAs` when the original printed something else.
     */
    public static function str(mixed $v, string $nullAs = 'undefined'): string
    {
        return match (true) {
            $v === null => $nullAs,
            \is_string($v) => $v,
            \is_bool($v) => $v ? 'true' : 'false',
            // A JS number is a double: integers beyond 2^53 print rounded.
            \is_int($v) => $v > 2 ** 53 || $v < -(2 ** 53) ? Query::formatFloat((float) $v) : (string) $v,
            \is_float($v) => Query::formatFloat($v),
            \is_array($v) => array_is_list($v)
                ? implode(',', array_map(static fn (mixed $e): string => $e === null ? '' : self::str($e), $v))
                : '[object Object]',
            default => '',
        };
    }

    /** JS `Math.round`: a half goes up (-0.5 to 0), and 0.49999999999999994 down. */
    public static function round(float|int $x): int
    {
        $down = floor((float) $x);

        return (int) ($x - $down >= 0.5 ? $down + 1 : $down);
    }

    /** JS `s.length`: UTF-16 code units. */
    public static function length(string $s): int
    {
        return intdiv(\strlen(mb_convert_encoding($s, 'UTF-16LE', 'UTF-8')), 2);
    }

    /** JS `s.toLowerCase()` for ASCII, whatever the process locale. */
    public static function asciiLower(string $s): string
    {
        return strtr($s, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
    }

    /**
     * JS `n.toFixed(digits)`: the exact binary value rounded half up (PHP's sprintf rounds half to
     * even, so `0.25` would print `0.2` instead of JS's `0.3`).
     */
    public static function toFixed(float|int $n, int $digits): string
    {
        $n = (float) $n;
        if (is_nan($n)) {
            return 'NaN';
        }
        if (is_infinite($n)) {
            return $n > 0 ? 'Infinity' : '-Infinity';
        }
        if (abs($n) >= 1e21) {
            return self::str($n);
        }
        $negative = $n < 0;
        // The exact decimal expansion (a double has at most 52 fraction bits, so 53 places are exact
        // for |n| >= 1 and plenty to decide the rounding below that).
        $exact = sprintf('%.53F', abs($n));
        [$int, $frac] = explode('.', $exact);
        $keep = $int . substr($frac, 0, $digits);
        $next = $frac[$digits] ?? '0';
        if ($next >= '5') {
            // Round half up on the digit string.
            $chars = str_split($keep);
            for ($i = \count($chars) - 1; $i >= 0; $i--) {
                if ($chars[$i] === '9') {
                    $chars[$i] = '0';
                    continue;
                }
                $chars[$i] = (string) ((int) $chars[$i] + 1);
                break;
            }
            $keep = ($i < 0 ? '1' : '') . implode('', $chars);
        }
        $intLen = \strlen($keep) - $digits;
        $out = $digits > 0 ? substr($keep, 0, $intLen) . '.' . substr($keep, $intLen) : $keep;

        // JS keeps the sign of any negative number, even when it rounds to zero ("-0.00").
        return ($negative ? '-' : '') . $out;
    }

    /** A pattern written with JS `\s` / `\S` (outside a class, or as `[\s\S]`) as a PCRE pattern. */
    public static function pattern(string $re): string
    {
        return strtr($re, [
            '[\s\S]' => '[\s\S]',
            '\s' => '[' . self::SPACE . ']',
            '\S' => '[^' . self::SPACE . ']',
        ]);
    }

    /** JS `s.trim()`, without a regex, so a long text never runs into a PCRE limit. */
    public static function trim(string $s): string
    {
        $start = self::skipSpace($s, 0);
        $end = \strlen($s);
        while ($end > $start) {
            $c = $s[$end - 1];
            if (str_contains(" \n\t\r\x0B\f", $c)) {
                $end--;
                continue;
            }
            if (\ord($c) < 0x80) {
                break;
            }
            foreach (self::WIDE_SPACES as $space) {
                $at = $end - \strlen($space);
                if ($at >= $start && substr($s, $at, \strlen($space)) === $space) {
                    $end = $at;
                    continue 2;
                }
            }
            break;
        }

        return substr($s, $start, $end - $start);
    }

    /** The byte offset after the run of JS `\s` characters that starts at `$i`. */
    public static function skipSpace(string $s, int $i): int
    {
        $n = \strlen($s);
        while ($i < $n) {
            $c = $s[$i];
            if (str_contains(" \n\t\r\x0B\f", $c)) {
                $i++;
                continue;
            }
            if (\ord($c) < 0xC2) {
                break;
            }
            foreach (self::WIDE_SPACES as $space) {
                if (substr($s, $i, \strlen($space)) === $space) {
                    $i += \strlen($space);
                    continue 2;
                }
            }
            break;
        }

        return $i;
    }

    /** JS `s.trim().length === 0`. */
    public static function isBlank(string $s): bool
    {
        return self::skipSpace($s, 0) === \strlen($s);
    }

    /**
     * JS `Object.keys` order: integer-like keys first (ascending), then the rest in insertion order.
     *
     * @param array<mixed> $m
     *
     * @return list<string>
     */
    public static function keys(array $m): array
    {
        $ints = [];
        $rest = [];
        foreach (array_keys($m) as $k) {
            $s = (string) $k;
            // An array index in JS: up to 2^32 - 2.
            if (preg_match('/^(0|[1-9][0-9]{0,9})$/D', $s) === 1 && (float) $s < 4294967295.0) {
                $ints[] = $s;
            } else {
                $rest[] = $s;
            }
        }
        usort($ints, static fn (string $a, string $b): int => (int) $a <=> (int) $b);

        return [...$ints, ...$rest];
    }

    /**
     * What JS `Object.keys(v)` and `v[key]` see: an object or array as it is, a string as its
     * UTF-16 code units (half an emoji prints as U+FFFD), anything else nothing.
     *
     * @return array<mixed>
     */
    public static function indexable(mixed $v): array
    {
        if (\is_array($v)) {
            return $v;
        }
        if (!\is_string($v)) {
            return [];
        }
        $units = [];
        foreach (mb_str_split($v, 1, 'UTF-8') as $char) {
            if (\strlen($char) === 4) {
                $units[] = "\u{FFFD}";
                $units[] = "\u{FFFD}";
            } else {
                $units[] = $char;
            }
        }

        return $units;
    }

    /**
     * The value as a JSON object (string keys), or an empty array.
     *
     * @return array<string, mixed>
     */
    public static function map(mixed $v): array
    {
        if (!\is_array($v) || ($v !== [] && array_is_list($v))) {
            return [];
        }
        $out = [];
        foreach ($v as $k => $value) {
            $out[(string) $k] = $value;
        }

        return $out;
    }

    /**
     * The value as a JSON object, or null when it is not one.
     *
     * @return array<string, mixed>|null
     */
    public static function mapOrNull(mixed $v): ?array
    {
        return \is_array($v) && ($v === [] || !array_is_list($v)) ? self::map($v) : null;
    }

    /**
     * The value as a JSON array, or an empty list.
     *
     * @return list<mixed>
     */
    public static function list(mixed $v): array
    {
        return \is_array($v) && array_is_list($v) ? $v : [];
    }

    /** JS `Array.isArray(v)`. An empty JSON object also decodes to [] in PHP and counts as an array. */
    public static function isList(mixed $v): bool
    {
        return \is_array($v) && array_is_list($v);
    }

    /** JS `Array.isArray(v) && v.length > 0`. */
    public static function nonEmptyList(mixed $v): bool
    {
        return \is_array($v) && $v !== [] && array_is_list($v);
    }

    /** The value when it is a string, else null. */
    public static function strOrNull(mixed $v): ?string
    {
        return \is_string($v) ? $v : null;
    }

    /** The value when it is a number, else null. */
    public static function numOrNull(mixed $v): int|float|null
    {
        return \is_int($v) || \is_float($v) ? $v : null;
    }

    /** JS `typeof v === "number"`. */
    public static function isNum(mixed $v): bool
    {
        return \is_int($v) || \is_float($v);
    }

    /**
     * `new Date(iso)` for ISO-8601 strings (what the API sends), with the limits of JavaScript's
     * parser: day 1..31 rolls over (30 February is 2 March), hour 24 only as 24:00:00, seconds
     * up to 59, no offset on a date alone. A time with no zone is read as UTC (Node's
     * `parseTimestamp`), so the output does not depend on the server's time zone. Null when the
     * string is not such a date.
     */
    public static function parseDate(string $iso): ?\DateTimeImmutable
    {
        $re = '/^([0-9]{4})(?:-([0-9]{2})(?:-([0-9]{2}))?)?'
            . '([Tt ]([0-9]{2}):([0-9]{2})(?::([0-9]{2})(?:\.([0-9]+))?)?)?'
            . '(?:[Zz]|([+-])([0-9]{2}):?([0-9]{2}))?$/D';
        if (preg_match($re, $iso, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }
        $month = (int) ($m[2] ?? '1');
        $day = (int) ($m[3] ?? '1');
        $hour = (int) ($m[5] ?? '0');
        $minute = (int) ($m[6] ?? '0');
        $second = (int) ($m[7] ?? '0');
        $sign = $m[9] ?? null;
        $offsetHours = (int) ($m[10] ?? '0');
        $offsetMinutes = (int) ($m[11] ?? '0');
        if (
            $month < 1 || $month > 12 || $day < 1 || $day > 31 || $minute > 59 || $second > 59
            || $offsetHours > 23 || $offsetMinutes > 59
            || (($m[4] ?? null) === null && $sign !== null)
            || $hour > 24 || ($hour === 24 && ($minute + $second > 0 || trim($m[8] ?? '', '0') !== ''))
        ) {
            return null;
        }
        $offset = ($sign === '-' ? -60 : 60) * ($offsetHours * 60 + $offsetMinutes);
        $local = (new \DateTimeImmutable('@0'))
            ->setDate((int) $m[1], $month, $day)
            ->setTime($hour, $minute, $second);

        return $local->setTimestamp($local->getTimestamp() - ($sign === null ? 0 : $offset));
    }

    /**
     * The templates' `formatGenerated`: `YYYY-MM-DD HH:MM UTC` from an ISO-8601 timestamp, '' for
     * an empty value, the input when it is not a date. The year is not padded, as in JS
     * (`0001-01-01T00:00:00Z` gives `1-01-01 00:00 UTC`).
     */
    public static function formatGenerated(mixed $iso): string
    {
        if (!self::truthy($iso)) {
            return '';
        }
        $s = self::str($iso);
        $d = self::parseDate($s);

        return $d === null ? $s : (int) $d->format('Y') . $d->format('-m-d H:i') . ' UTC';
    }
}
