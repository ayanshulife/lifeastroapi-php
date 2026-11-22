<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Pdf;

use LifeAstroApi\Pdf\Engine\PdfEngine;
use LifeAstroApi\Pdf\Engine\PdfOptions;
use LifeAstroApi\Pdf\Reports;
use LifeAstroApi\Tests\Support\MiniPdf;
use PHPUnit\Framework\TestCase;

/** The Brihad two-pass print, with an engine that answers with made-up PDFs instead of a browser. */
final class PdfBrihadPrintTest extends TestCase
{
    private const DATA = [
        'Locale' => 'pa',
        'Branding' => ['CompanyName' => 'From The Report', 'FooterText' => 'report footer'],
        'Ascendant' => ['sign' => 'ਸਿੰਘ'],
        'Yogas' => [['NameEN' => 'Gaja Kesari', 'NameLocal' => 'ਗਜਕੇਸਰੀ ਯੋਗ', 'Effect' => 'ਫਲ']],
    ];

    /**
     * @param \Closure(string): string $answer HTML to PDF.
     */
    private static function engine(\Closure $answer): PdfEngine
    {
        return new class ($answer) implements PdfEngine {
            /** @var list<array{html: string, options: PdfOptions}> */
            public array $prints = [];

            /** @param \Closure(string): string $answer */
            public function __construct(private readonly \Closure $answer)
            {
            }

            public function htmlToPdf(string $html, ?PdfOptions $options = null): string
            {
                $this->prints[] = ['html' => $html, 'options' => $options ?? new PdfOptions()];

                return ($this->answer)($html);
            }

            public function close(): void
            {
            }
        };
    }

    /** @return list<array{html: string, options: PdfOptions}> */
    private static function prints(PdfEngine $engine): array
    {
        self::assertTrue(property_exists($engine, 'prints'));

        /** @var list<array{html: string, options: PdfOptions}> */
        return get_object_vars($engine)['prints'];
    }

    public function testPrintsTwiceAndPutsThePagesInTheTableOfContentsAndTheBookmarks(): void
    {
        $engine = self::engine(static function (string $html): string {
            preg_match_all('#href="(https://toc\.lifeastroapi\.invalid/T([0-9]+))"#', $html, $m, PREG_SET_ORDER);
            $links = [];
            foreach ($m as $link) {
                $links[$link[1]] = 3 + (int) $link[2] * 2;
            }

            return MiniPdf::build(20, $links);
        });
        $pdf = Reports::kundliBrihadPdf(self::DATA, ['companyName' => 'Acme & Co'], engine: $engine);

        [$first, $second] = self::prints($engine);
        self::assertStringContainsString('href="https://toc.lifeastroapi.invalid/T0"', $first['html']);
        self::assertStringNotContainsString('href="https://toc.lifeastroapi.invalid/', $second['html']);
        self::assertStringContainsString('<div class="toc-banner">ਵਿਸ਼ਾ-ਸੂਚੀ</div>', $second['html']);
        self::assertSame(4, substr_count($first['html'], '>⟦T'));
        self::assertStringNotContainsString('⟦T', $second['html'], 'the markers are only for the first print');
        self::assertSame(4, substr_count($second['html'], '<span style="color:#fff;font-size:1px;">&nbsp;</span>'));
        // Part 1, the chart, Part 3, the yogas: pages 3, 5, 7, 9.
        preg_match_all('/class="(toc-row [a-z-]+)">|class="toc-page"[^>]*>([0-9]+)</', $second['html'], $rows);
        self::assertSame(['3', '5', '7', '9'], array_values(array_filter($rows[2])));
        self::assertSame(
            ['toc-row toc-part', 'toc-row toc-sub', 'toc-row toc-part', 'toc-row toc-sub'],
            array_values(array_filter($rows[1])),
        );

        $options = $second['options'];
        self::assertTrue($options->displayHeaderFooter);
        self::assertFalse($options->effectivePreferCssPageSize());
        self::assertStringContainsString('Acme &amp; Co', (string) $options->headerTemplate);
        self::assertStringContainsString('report footer', (string) $options->footerTemplate);
        self::assertSame('26mm', $options->margin?->top);

        self::assertStringContainsString('/Type /Outlines', $pdf);
        self::assertStringContainsString('/Info ', substr($pdf, (int) strrpos($pdf, 'trailer')));
        self::assertSame(4, substr_count($pdf, "/Title (\xFE\xFF"));
        self::assertSame(4, substr_count($pdf, '/Dest ['));
    }

    public function testALocaleNamedLikeAnObjectMemberGetsTheEnglishContentsHeading(): void
    {
        $engine = self::engine(static function (string $html): string {
            preg_match_all('#href="(https://toc\.lifeastroapi\.invalid/T[0-9]+)"#', $html, $m);

            return MiniPdf::build(9, array_fill_keys($m[1], 5));
        });
        Reports::kundliBrihadPdf(['Locale' => '__proto__'] + self::DATA, engine: $engine);
        $html = self::prints($engine)[1]['html'];
        self::assertStringContainsString('<html lang="en">', $html);
        self::assertStringContainsString('<div class="toc-banner">Table of Contents</div>', $html);
    }

    public function testPrintsWithoutATableOfContentsRatherThanWithWrongPages(): void
    {
        $engine = self::engine(static fn (string $html): string => '%PDF-unreadable');
        self::assertSame('%PDF-unreadable', Reports::kundliBrihadPdf(self::DATA, engine: $engine));
        $prints = self::prints($engine);
        self::assertCount(2, $prints);
        self::assertStringNotContainsString('<div class="toc-banner">', $prints[1]['html']);
        self::assertStringContainsString('From The Report', (string) $prints[1]['options']->headerTemplate);
    }
}
