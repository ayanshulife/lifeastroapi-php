<?php

declare(strict_types=1);

namespace LifeAstroApi\Pdf\Engine;

use LifeAstroApi\Pdf\Js;

/**
 * The options a page's own print CSS would otherwise win over, as CSS that wins over it. A port
 * of the Node.js SDK's `printOptionsCss` and `mergeMargin` (src/pdf/render.ts).
 *
 * @internal
 */
final class PrintCss
{
    /** Paper sizes of the `format` option: width, height, unit. */
    private const PAPER = [
        'a3' => ['297', '420', 'mm'],
        'a4' => ['210', '297', 'mm'],
        'a5' => ['148', '210', 'mm'],
        'letter' => ['8.5', '11', 'in'],
        'legal' => ['8.5', '14', 'in'],
        'tabloid' => ['11', '17', 'in'],
    ];

    /** Spelt out instead of `/i`, which follows the process's setlocale() for a byte pattern. */
    private const CSS_LENGTH = '/^([0-9]+(?:\.[0-9]+)?|\.[0-9]+)([Pp][Xx]|[Ii][Nn]|[Cc][Mm]|[Mm][Mm])?$/D';

    private function __construct()
    {
    }

    /**
     * The margins and paper the caller names, no backgrounds, and the caller's footer in place of
     * the report's. '' when none is set.
     */
    public static function css(PdfOptions $options): string
    {
        $page = [];
        $margin = $options->margin;
        $sides = [
            'top' => $margin?->top,
            'right' => $margin?->right,
            'bottom' => $margin?->bottom,
            'left' => $margin?->left,
        ];
        foreach ($sides as $side => $value) {
            $length = self::cssLength($value);
            if ($length !== null) {
                $page[] = "margin-{$side}: {$length} !important;";
            }
        }
        // An explicit preferCssPageSize keeps its meaning: true = the CSS size, false = scale to the paper.
        // Portrait A4 is the default, so it never overrides a CSS size.
        $format = Js::asciiLower($options->format->value);
        if ($options->preferCssPageSize === null && ($format !== 'a4' || $options->landscape)) {
            [$w, $h, $unit] = self::PAPER[$format];
            $size = $options->landscape ? "{$h}{$unit} {$w}{$unit}" : "{$w}{$unit} {$h}{$unit}";
            $page[] = "size: {$size} !important;";
        }
        if ($options->displayHeaderFooter && $options->footerTemplate !== null) {
            $page[] = '@bottom-center { content: none !important; }';
        }
        $css = $page === [] ? '' : '@page { ' . implode(' ', $page) . " }\n";
        if (!$options->printBackground) {
            // The reports ask for exact colours, which prints backgrounds anyway; without them white text needs ink.
            // Economy printing paints a see-through fill solid white, which would cut the watermark into strips.
            $css .= 'body *, body *::before, body *::after '
                . "{ background: transparent !important; box-shadow: none !important; }\n"
                . "html { -webkit-print-color-adjust: economy !important; print-color-adjust: economy !important; }\n"
                . 'th, .part-banner .part-h2, .toc-banner, .summary-card, .num-chip, .number-block .number, '
                . '.moon-sign-badge, .year-badge, .remedy-block .category, .dosha-block .severity, '
                . ".yoga-block .name::before { color: #1a1a1a !important; }\n";
        }

        return $css;
    }

    /**
     * `$html` with the options' CSS after it, untouched when there is none. Reports applies it for
     * every engine and both built-in engines for a direct call, so a second pass adds nothing.
     */
    public static function apply(string $html, PdfOptions $options): string
    {
        $css = self::css($options);
        if ($css === '') {
            return $html;
        }
        $style = "\n<style>{$css}</style>";

        return str_ends_with($html, $style) ? $html : $html . $style;
    }

    /** The defaults, side by side replaced by what the caller set (null or blank keeps the default). */
    public static function mergeMargin(PdfMargin $defaults, ?PdfMargin $given): PdfMargin
    {
        $side = static fn (?string $value, ?string $default): ?string => $value !== null && !Js::isBlank($value)
            ? $value
            : $default;

        return new PdfMargin(
            $side($given?->top, $defaults->top),
            $side($given?->bottom, $defaults->bottom),
            $side($given?->left, $defaults->left),
            $side($given?->right, $defaults->right),
        );
    }

    /** A margin as Puppeteer reads it (no unit means px), or null when it is not set or not a length. */
    private static function cssLength(?string $value): ?string
    {
        if ($value === null || preg_match(self::CSS_LENGTH, Js::trim($value), $m) !== 1) {
            return null;
        }

        return $m[1] . Js::asciiLower($m[2] ?? 'px');
    }
}
