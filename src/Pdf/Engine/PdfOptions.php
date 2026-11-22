<?php

declare(strict_types=1);

namespace LifeAstroApi\Pdf\Engine;

use LifeAstroApi\Http\Query;
use LifeAstroApi\Pdf\Js;

/** Options for {@see PdfEngine::htmlToPdf()}, the same as the Node.js SDK's `htmlToPdf` options. */
final class PdfOptions
{
    /** Print `headerTemplate` / `footerTemplate` in the page margin. False unless it was asked for. */
    public readonly bool $displayHeaderFooter;

    /** What the caller said: null when nothing, which the Brihad wrapper reads as on. */
    private readonly ?bool $headerFooterChoice;

    /**
     * @param PaperFormat $format Paper size. Anything but A4 wins over the page's own CSS size.
     * @param bool $landscape Landscape orientation. It wins over the page's own CSS size.
     * @param bool $printBackground Print background colours and images (the templates are branded).
     * @param bool|null $preferCssPageSize Use the page's own `@page` size. Default true, except that
     *     `landscape` or a `format` other than A4 then set the paper, and a running header/footer
     *     turns it off. An explicit true keeps the CSS size.
     * @param PdfMargin|null $margin Page margins. A side you set wins over the page's own CSS; the
     *     others keep it (for the Brihad kundli 26mm top, 16mm bottom, 0 left and right).
     * @param bool|null $displayHeaderFooter Print `headerTemplate` / `footerTemplate` in the page
     *     margin. Default: off, and on for `Reports::kundliBrihadPdf()` (false turns it off there).
     *     With a footer template, the report's own footer line is left out.
     * @param string|null $headerTemplate Running header HTML (inline styles only). Chromium fills
     *     `<span class="pageNumber|totalPages|title|date|url">`.
     * @param string|null $footerTemplate Running footer HTML (inline styles only).
     * @param float|null $scale Render scale, 0.1 to 2.
     * @param float $timeout Seconds allowed for the page to load; printing may take four times as
     *     long (with Gotenberg, the whole request may). Raise it for a long Brihad kundli on a slow
     *     or busy server.
     */
    public function __construct(
        public readonly PaperFormat $format = PaperFormat::A4,
        public readonly bool $landscape = false,
        public readonly bool $printBackground = true,
        public readonly ?bool $preferCssPageSize = null,
        public readonly ?PdfMargin $margin = null,
        ?bool $displayHeaderFooter = null,
        public readonly ?string $headerTemplate = null,
        public readonly ?string $footerTemplate = null,
        public readonly ?float $scale = null,
        public readonly float $timeout = 30.0,
    ) {
        $this->headerFooterChoice = $displayHeaderFooter;
        $this->displayHeaderFooter = $displayHeaderFooter ?? false;
    }

    /**
     * A copy for the Brihad kundli, where what the caller set wins: the running header and footer
     * are on unless the caller said false, the caller's non-empty templates replace Brihad's, and
     * the margins are merged side by side over Brihad's.
     *
     * @internal
     */
    public function forBrihad(string $header, string $footer, PdfMargin $margin): self
    {
        return new self(
            $this->format,
            $this->landscape,
            $this->printBackground,
            $this->preferCssPageSize,
            PrintCss::mergeMargin($margin, $this->margin),
            $this->headerFooterChoice ?? true,
            $this->headerTemplate !== null && $this->headerTemplate !== '' ? $this->headerTemplate : $header,
            $this->footerTemplate !== null && $this->footerTemplate !== '' ? $this->footerTemplate : $footer,
            $this->scale,
            $this->timeout,
        );
    }

    /** A copy with a running header and footer (and the margin they need when none is set). */
    public function withHeaderFooter(string $header, string $footer, PdfMargin $defaultMargin): self
    {
        return new self(
            $this->format,
            $this->landscape,
            $this->printBackground,
            $this->preferCssPageSize,
            $this->margin ?? $defaultMargin,
            true,
            $header,
            $footer,
            $this->scale,
            $this->timeout,
        );
    }

    /**
     * Paper width and height in inches, after orientation.
     *
     * @return array{0: float, 1: float}
     */
    public function paperInches(): array
    {
        $w = $this->format->widthInches();
        $h = $this->format->heightInches();

        return $this->landscape ? [$h, $w] : [$w, $h];
    }

    /** Whether the template's `@page` size wins (never with a running header/footer). */
    public function effectivePreferCssPageSize(): bool
    {
        return $this->displayHeaderFooter ? false : ($this->preferCssPageSize ?? true);
    }

    /**
     * The margins in inches: top, bottom, left, right.
     *
     * @return array{top: float, bottom: float, left: float, right: float}
     */
    public function marginInches(): array
    {
        $m = $this->margin;

        return [
            'top' => self::cssLengthToInches($m?->top),
            'bottom' => self::cssLengthToInches($m?->bottom),
            'left' => self::cssLengthToInches($m?->left),
            'right' => self::cssLengthToInches($m?->right),
        ];
    }

    /**
     * A CSS length ('26mm', '1cm', '0.5in', '20px', '20') in inches, as Puppeteer reads it.
     * Null or empty gives 0.
     *
     * @throws \InvalidArgumentException For anything else.
     */
    public static function cssLengthToInches(?string $value): float
    {
        if ($value === null || Js::isBlank($value)) {
            return 0.0;
        }
        $length = Js::trim($value);
        if (preg_match('/^(-?[0-9]*\.?[0-9]+)\s*(px|in|cm|mm)?$/iuD', $length, $m) !== 1) {
            throw new \InvalidArgumentException("Not a CSS length: {$value}");
        }
        $n = (float) $m[1];

        return match (Js::asciiLower($m[2] ?? 'px')) {
            'in' => $n,
            'cm' => $n / 2.54,
            'mm' => $n / 25.4,
            default => $n / 96,
        };
    }

    /** A number as text for a form field or JSON, the way JavaScript prints it. */
    public static function number(float $n): string
    {
        return Query::formatFloat($n);
    }
}
