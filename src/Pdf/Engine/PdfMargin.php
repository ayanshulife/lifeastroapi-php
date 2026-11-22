<?php

declare(strict_types=1);

namespace LifeAstroApi\Pdf\Engine;

/**
 * Page margins as CSS lengths: '10mm', '1cm', '0.5in', '20px', '20' (pixels). A side you leave
 * unset keeps the page's own CSS margin (0 for HTML that sets none).
 */
final class PdfMargin
{
    public function __construct(
        public readonly ?string $top = null,
        public readonly ?string $bottom = null,
        public readonly ?string $left = null,
        public readonly ?string $right = null,
    ) {
    }
}
