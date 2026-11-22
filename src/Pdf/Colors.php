<?php

declare(strict_types=1);

namespace LifeAstroApi\Pdf;

/**
 * Colour maths for branded reports: read a CSS colour and keep it readable on paper. A port of
 * the Node.js SDK's src/pdf/colors.ts: integer where it prints, so every SDK prints the same bytes.
 *
 * @internal
 */
final class Colors
{
    /** The CSS named colours. */
    private const NAMED_COLORS = [
        'aliceblue' => 'f0f8ff',
        'antiquewhite' => 'faebd7',
        'aqua' => '00ffff',
        'aquamarine' => '7fffd4',
        'azure' => 'f0ffff',
        'beige' => 'f5f5dc',
        'bisque' => 'ffe4c4',
        'black' => '000000',
        'blanchedalmond' => 'ffebcd',
        'blue' => '0000ff',
        'blueviolet' => '8a2be2',
        'brown' => 'a52a2a',
        'burlywood' => 'deb887',
        'cadetblue' => '5f9ea0',
        'chartreuse' => '7fff00',
        'chocolate' => 'd2691e',
        'coral' => 'ff7f50',
        'cornflowerblue' => '6495ed',
        'cornsilk' => 'fff8dc',
        'crimson' => 'dc143c',
        'cyan' => '00ffff',
        'darkblue' => '00008b',
        'darkcyan' => '008b8b',
        'darkgoldenrod' => 'b8860b',
        'darkgray' => 'a9a9a9',
        'darkgreen' => '006400',
        'darkgrey' => 'a9a9a9',
        'darkkhaki' => 'bdb76b',
        'darkmagenta' => '8b008b',
        'darkolivegreen' => '556b2f',
        'darkorange' => 'ff8c00',
        'darkorchid' => '9932cc',
        'darkred' => '8b0000',
        'darksalmon' => 'e9967a',
        'darkseagreen' => '8fbc8f',
        'darkslateblue' => '483d8b',
        'darkslategray' => '2f4f4f',
        'darkslategrey' => '2f4f4f',
        'darkturquoise' => '00ced1',
        'darkviolet' => '9400d3',
        'deeppink' => 'ff1493',
        'deepskyblue' => '00bfff',
        'dimgray' => '696969',
        'dimgrey' => '696969',
        'dodgerblue' => '1e90ff',
        'firebrick' => 'b22222',
        'floralwhite' => 'fffaf0',
        'forestgreen' => '228b22',
        'fuchsia' => 'ff00ff',
        'gainsboro' => 'dcdcdc',
        'ghostwhite' => 'f8f8ff',
        'gold' => 'ffd700',
        'goldenrod' => 'daa520',
        'gray' => '808080',
        'green' => '008000',
        'greenyellow' => 'adff2f',
        'grey' => '808080',
        'honeydew' => 'f0fff0',
        'hotpink' => 'ff69b4',
        'indianred' => 'cd5c5c',
        'indigo' => '4b0082',
        'ivory' => 'fffff0',
        'khaki' => 'f0e68c',
        'lavender' => 'e6e6fa',
        'lavenderblush' => 'fff0f5',
        'lawngreen' => '7cfc00',
        'lemonchiffon' => 'fffacd',
        'lightblue' => 'add8e6',
        'lightcoral' => 'f08080',
        'lightcyan' => 'e0ffff',
        'lightgoldenrodyellow' => 'fafad2',
        'lightgray' => 'd3d3d3',
        'lightgreen' => '90ee90',
        'lightgrey' => 'd3d3d3',
        'lightpink' => 'ffb6c1',
        'lightsalmon' => 'ffa07a',
        'lightseagreen' => '20b2aa',
        'lightskyblue' => '87cefa',
        'lightslategray' => '778899',
        'lightslategrey' => '778899',
        'lightsteelblue' => 'b0c4de',
        'lightyellow' => 'ffffe0',
        'lime' => '00ff00',
        'limegreen' => '32cd32',
        'linen' => 'faf0e6',
        'magenta' => 'ff00ff',
        'maroon' => '800000',
        'mediumaquamarine' => '66cdaa',
        'mediumblue' => '0000cd',
        'mediumorchid' => 'ba55d3',
        'mediumpurple' => '9370db',
        'mediumseagreen' => '3cb371',
        'mediumslateblue' => '7b68ee',
        'mediumspringgreen' => '00fa9a',
        'mediumturquoise' => '48d1cc',
        'mediumvioletred' => 'c71585',
        'midnightblue' => '191970',
        'mintcream' => 'f5fffa',
        'mistyrose' => 'ffe4e1',
        'moccasin' => 'ffe4b5',
        'navajowhite' => 'ffdead',
        'navy' => '000080',
        'oldlace' => 'fdf5e6',
        'olive' => '808000',
        'olivedrab' => '6b8e23',
        'orange' => 'ffa500',
        'orangered' => 'ff4500',
        'orchid' => 'da70d6',
        'palegoldenrod' => 'eee8aa',
        'palegreen' => '98fb98',
        'paleturquoise' => 'afeeee',
        'palevioletred' => 'db7093',
        'papayawhip' => 'ffefd5',
        'peachpuff' => 'ffdab9',
        'peru' => 'cd853f',
        'pink' => 'ffc0cb',
        'plum' => 'dda0dd',
        'powderblue' => 'b0e0e6',
        'purple' => '800080',
        'rebeccapurple' => '663399',
        'red' => 'ff0000',
        'rosybrown' => 'bc8f8f',
        'royalblue' => '4169e1',
        'saddlebrown' => '8b4513',
        'salmon' => 'fa8072',
        'sandybrown' => 'f4a460',
        'seagreen' => '2e8b57',
        'seashell' => 'fff5ee',
        'sienna' => 'a0522d',
        'silver' => 'c0c0c0',
        'skyblue' => '87ceeb',
        'slateblue' => '6a5acd',
        'slategray' => '708090',
        'slategrey' => '708090',
        'snow' => 'fffafa',
        'springgreen' => '00ff7f',
        'steelblue' => '4682b4',
        'tan' => 'd2b48c',
        'teal' => '008080',
        'thistle' => 'd8bfd8',
        'tomato' => 'ff6347',
        'turquoise' => '40e0d0',
        'violet' => 'ee82ee',
        'wheat' => 'f5deb3',
        'white' => 'ffffff',
        'whitesmoke' => 'f5f5f5',
        'yellow' => 'ffff00',
        'yellowgreen' => '9acd32',
    ];

    private const HEX_COLOR = '/^#([0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/D';

    private const COLOR_FUNCTION = '/^(rgb|rgba|hsl|hsla)\([' . Js::SPACE . ']*([0-9.]+%?)'
        . '(?:[' . Js::SPACE . ']*,[' . Js::SPACE . ']*|[' . Js::SPACE . ']+)([0-9.]+%?)'
        . '(?:[' . Js::SPACE . ']*,[' . Js::SPACE . ']*|[' . Js::SPACE . ']+)([0-9.]+%?)'
        . '(?:[' . Js::SPACE . ']*[,\/][' . Js::SPACE . ']*([0-9.]+%?))?[' . Js::SPACE . ']*\)$/uD';

    private const CSS_NUMBER = '/^([0-9]+(?:\.[0-9]+)?|\.[0-9]+)%?$/D';

    /** Longer than any real colour; also keeps the patterns above fast. */
    private const MAX_COLOR_LENGTH = 64;

    /** Below this against white, text in the colour and white text on it can no longer be read. */
    private const TOO_PALE = 3.0;

    private const READABLE = 4.5;

    private function __construct()
    {
    }

    /**
     * A CSS colour (hex, name, rgb / hsl) as it looks on white paper. Null for anything that is
     * not a colour a printer can show: an unknown word, a keyword such as `inherit`, a fully
     * transparent colour.
     *
     * @return array{int, int, int}|null
     */
    public static function parseColor(mixed $value): ?array
    {
        if (!\is_string($value)) {
            return null;
        }
        $v = Js::trim($value);
        if ($v === '' || Js::length($v) > self::MAX_COLOR_LENGTH) {
            return null;
        }
        $alpha = 1.0;
        if (preg_match(self::HEX_COLOR, $v, $hex) === 1) {
            $h = $hex[1];
            if (\strlen($h) <= 4) {
                $h = implode('', array_map(static fn (string $c): string => $c . $c, str_split($h)));
            }
            $rgb = self::fromHex($h);
            if (\strlen($h) === 8) {
                $alpha = (int) hexdec(substr($h, 6, 2)) / 255;
            }
        } elseif (preg_match('/^[a-zA-Z]+$/D', $v) === 1) {
            $named = self::NAMED_COLORS[Js::asciiLower($v)] ?? null;
            if ($named === null) {
                return null;
            }
            $rgb = self::fromHex($named);
        } else {
            if (preg_match(self::COLOR_FUNCTION, $v, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
                return null;
            }
            [$a, $b, $c] = [(string) $m[2], (string) $m[3], (string) $m[4]];
            $d = $m[5] ?? null;
            foreach ($d === null ? [$a, $b, $c] : [$a, $b, $c, $d] as $part) {
                if (preg_match(self::CSS_NUMBER, $part) !== 1) {
                    return null;
                }
            }
            if (str_starts_with((string) $m[1], 'rgb')) {
                $rgb = [
                    Js::round(255 * self::fraction($a, 255)),
                    Js::round(255 * self::fraction($b, 255)),
                    Js::round(255 * self::fraction($c, 255)),
                ];
            } else {
                if (str_ends_with($a, '%') || !str_ends_with($b, '%') || !str_ends_with($c, '%')) {
                    return null;
                }
                $rgb = self::hslToRgb((float) $a, self::fraction($b, 100), self::fraction($c, 100));
            }
            if ($d !== null) {
                $alpha = self::fraction($d, 1);
            }
        }
        if ((float) $alpha === 0.0) {
            return null;
        }
        if ((float) $alpha === 1.0) {
            return $rgb;
        }
        $onWhite = static fn (int $channel): int => Js::round(255 - (255 - $channel) * $alpha);

        return [$onWhite($rgb[0]), $onWhite($rgb[1]), $onWhite($rgb[2])];
    }

    /**
     * WCAG contrast against white: 1 (white) to 21 (black).
     *
     * @param array{int, int, int} $rgb
     */
    public static function contrastOnWhite(array $rgb): float
    {
        $linear = static function (int $channel): float {
            $x = $channel / 255;

            return $x <= 0.04045 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4;
        };
        $luminance = 0.2126 * $linear($rgb[0]) + 0.7152 * $linear($rgb[1]) + 0.0722 * $linear($rgb[2]);

        return 1.05 / ($luminance + 0.05);
    }

    /**
     * The same hue, darkened in 1% steps only as far as `$minContrast` against white needs.
     *
     * @param array{int, int, int} $rgb
     *
     * @return array{int, int, int}
     */
    public static function darkenToContrast(array $rgb, float $minContrast): array
    {
        for ($percent = 100; $percent > 0; $percent--) {
            $next = [
                intdiv($rgb[0] * $percent, 100),
                intdiv($rgb[1] * $percent, 100),
                intdiv($rgb[2] * $percent, 100),
            ];
            if (self::contrastOnWhite($next) >= $minContrast) {
                return $next;
            }
        }

        return [0, 0, 0];
    }

    /**
     * `$percent` of the colour mixed into white.
     *
     * @param array{int, int, int} $rgb
     *
     * @return array{int, int, int}
     */
    public static function tintOnWhite(array $rgb, int $percent): array
    {
        $mix = static fn (int $channel): int => intdiv(255 * (100 - $percent) + $channel * $percent + 50, 100);

        return [$mix($rgb[0]), $mix($rgb[1]), $mix($rgb[2])];
    }

    /** @param array{int, int, int} $rgb */
    public static function toHex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2]);
    }

    /**
     * A light fill as a see-through colour that looks the same on white paper, so a watermark
     * behind it still shows. White itself becomes "transparent".
     *
     * @param array{int, int, int} $rgb
     */
    public static function seeThrough(array $rgb): string
    {
        $depth = 255 - min($rgb[0], $rgb[1], $rgb[2]);
        if ($depth === 0) {
            return 'transparent';
        }
        $unmix = static fn (int $channel): int => 255 - intdiv((255 - $channel) * 510 + $depth, 2 * $depth);

        return self::toHex([$unmix($rgb[0]), $unmix($rgb[1]), $unmix($rgb[2])]) . sprintf('%02x', $depth);
    }

    /**
     * The colour a report prints: as given, or a darker shade of it when it is too pale to read,
     * or `$fallback` when it is not a colour at all.
     */
    public static function printableColor(string $value, string $fallback): string
    {
        $rgb = self::parseColor($value);
        if ($rgb === null) {
            return $fallback;
        }

        return self::contrastOnWhite($rgb) < self::TOO_PALE
            ? self::toHex(self::darkenToContrast($rgb, self::READABLE))
            : Js::trim($value);
    }

    /** @return array{int, int, int} */
    private static function fromHex(string $h): array
    {
        return [(int) hexdec(substr($h, 0, 2)), (int) hexdec(substr($h, 2, 2)), (int) hexdec(substr($h, 4, 2))];
    }

    /** A number or percentage of a colour function, as a fraction of `$full`, held to 0..1. */
    private static function fraction(string $value, int $full): float
    {
        $percent = str_ends_with($value, '%');
        $n = (float) ($percent ? substr($value, 0, -1) : $value);

        return min(1.0, $n / ($percent ? 100 : $full));
    }

    /** @return array{int, int, int} */
    private static function hslToRgb(float $hue, float $saturation, float $lightness): array
    {
        $spread = $saturation * min($lightness, 1 - $lightness);
        $channel = static function (int $n) use ($hue, $spread, $lightness): int {
            $k = fmod($n + fmod($hue, 360) / 30, 12);

            return Js::round(255 * ($lightness - $spread * max(-1, min($k - 3, 9 - $k, 1))));
        };

        return [$channel(0), $channel(8), $channel(4)];
    }
}
