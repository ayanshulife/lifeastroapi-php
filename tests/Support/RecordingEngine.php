<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Support;

use LifeAstroApi\Pdf\Engine\PdfEngine;
use LifeAstroApi\Pdf\Engine\PdfOptions;

/** An engine of the caller's own: it records what it was given and answers with made-up PDF bytes. */
final class RecordingEngine implements PdfEngine
{
    /** @var list<string> */
    public array $html = [];

    /** @var list<PdfOptions|null> */
    public array $options = [];

    /** @param (\Closure(string): string)|null $answer HTML to PDF. */
    public function __construct(private readonly ?\Closure $answer = null)
    {
    }

    public function htmlToPdf(string $html, ?PdfOptions $options = null): string
    {
        $this->html[] = $html;
        $this->options[] = $options;

        return $this->answer !== null ? ($this->answer)($html) : '%PDF-recorded';
    }

    public function close(): void
    {
    }
}
