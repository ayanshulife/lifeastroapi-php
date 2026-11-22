<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Pdf;

use LifeAstroApi\Pdf\Engine\PaperFormat;
use LifeAstroApi\Pdf\Engine\PdfException;
use LifeAstroApi\Pdf\Engine\PdfMargin;
use LifeAstroApi\Pdf\Engine\PdfOptions;
use LifeAstroApi\Pdf\Engine\PrintCss;
use LifeAstroApi\Pdf\Reports;
use LifeAstroApi\Tests\Support\FakeDevTools;
use LifeAstroApi\Tests\Support\MiniPdf;
use LifeAstroApi\Tests\Support\RecordingEngine;
use PHPUnit\Framework\TestCase;

/** Every print option reaches the paper, through every engine. */
final class PdfPrintOptionsTest extends TestCase
{
    private const BRIHAD = [
        'Locale' => 'en',
        'Branding' => ['CompanyName' => 'Json Co', 'FooterText' => 'Json footer', 'PrimaryColor' => '#0b5cad'],
        'Ascendant' => ['sign' => 'Leo'],
        'Yogas' => [['NameEN' => 'Gaja Kesari', 'Effect' => 'Good']],
    ];

    /** What the Brihad wrapper gives an engine for its first print. */
    private static function brihadOptions(?PdfOptions $options = null, mixed $branding = null): PdfOptions
    {
        self::assertTrue($branding === null || \is_array($branding));
        $fields = [];
        foreach ($branding ?? [] as $key => $value) {
            $fields[(string) $key] = $value;
        }
        $engine = new RecordingEngine();
        Reports::kundliBrihadPdf(self::BRIHAD, $fields === [] ? null : $fields, $options, $engine);
        $given = $engine->options[0] ?? null;
        self::assertNotNull($given);

        return $given;
    }

    public function testThePrintCssMatchesNode(): void
    {
        $file = __DIR__ . '/../fixtures/pdf/brihad.json';
        $golden = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($golden);
        self::assertIsArray($golden['printCss'] ?? null);
        self::assertNotEmpty($golden['printCss']);
        foreach ($golden['printCss'] as $row) {
            self::assertIsArray($row);
            $o = $row['options'] ?? null;
            self::assertIsArray($o);
            $m = $o['margin'] ?? null;
            $side = static fn (string $key): ?string => \is_array($m) && \is_string($m[$key] ?? null) ? $m[$key] : null;
            $bool = static fn (string $key): ?bool => \is_bool($o[$key] ?? null) ? $o[$key] : null;
            $format = $o['format'] ?? 'A4';
            self::assertIsString($format);
            $options = new PdfOptions(
                format: PaperFormat::from($format),
                landscape: $bool('landscape') ?? false,
                printBackground: $bool('printBackground') ?? true,
                preferCssPageSize: $bool('preferCSSPageSize'),
                margin: \is_array($m)
                    ? new PdfMargin($side('top'), $side('bottom'), $side('left'), $side('right'))
                    : null,
                displayHeaderFooter: $bool('displayHeaderFooter'),
                footerTemplate: \is_string($o['footerTemplate'] ?? null) ? $o['footerTemplate'] : null,
            );
            self::assertSame($row['css'] ?? null, PrintCss::css($options), json_encode($o, JSON_THROW_ON_ERROR));
        }
    }

    public function testNoBackgroundsLeavesNoFillOverTheWatermark(): void
    {
        $rule = 'body *, body *::before, body *::after '
            . "{ background: transparent !important; box-shadow: none !important; }\n";
        $css = PrintCss::css(new PdfOptions(printBackground: false));
        self::assertStringStartsWith($rule, $css, 'first in the block');
        $css = PrintCss::css(new PdfOptions(printBackground: false, margin: new PdfMargin(top: '1in')));
        self::assertStringStartsWith("@page { margin-top: 1in !important; }\n" . $rule, $css);
        self::assertStringNotContainsString('transparent', PrintCss::css(new PdfOptions()));
    }

    public function testDefaultOptionsLeaveTheHtmlUntouched(): void
    {
        $engine = new RecordingEngine();
        Reports::htmlToPdf('<p>x</p>', null, $engine);
        Reports::htmlToPdf('<p>x</p>', new PdfOptions(), $engine);
        Reports::htmlToPdf('<p>x</p>', new PdfOptions(displayHeaderFooter: false, timeout: 90), $engine);
        self::assertSame(['<p>x</p>', '<p>x</p>', '<p>x</p>'], $engine->html);
        self::assertSame('', PrintCss::css(new PdfOptions()));
    }

    public function testTheOptionsReachAnEngineOfTheCallersOwn(): void
    {
        $engine = new RecordingEngine();
        $options = new PdfOptions(format: PaperFormat::A5, margin: new PdfMargin(top: '40mm', left: '0'));
        Reports::numerologyPdf([], null, $options, $engine);
        $css = '@page { margin-top: 40mm !important; margin-left: 0px !important; '
            . "size: 148mm 210mm !important; }\n";
        self::assertSame(Reports::renderNumerologyHtml([]) . "\n<style>{$css}</style>", $engine->html[0] ?? null);
        self::assertSame($options, $engine->options[0] ?? null);
    }

    public function testChromeGetsThePrintCssOnceAndTheNormalPrintParameters(): void
    {
        $this->needsUnixSockets();
        $options = new PdfOptions(landscape: true, printBackground: false);
        foreach (['direct', 'through Reports'] as $how) {
            $fake = new FakeDevTools();
            $pdf = $how === 'direct'
                ? $fake->engine->htmlToPdf('<p>x</p>', $options)
                : Reports::htmlToPdf('<p>x</p>', $options, $fake->engine);
            self::assertSame('%PDF-fake', $pdf);
            $sent = $fake->sent();
            $html = $sent['Page.setDocumentContent']['html'] ?? null;
            self::assertSame("<p>x</p>\n<style>" . PrintCss::css($options) . '</style>', $html, $how);
            self::assertStringContainsString('size: 297mm 210mm !important;', $html);
            self::assertStringContainsString('print-color-adjust: economy !important', $html);
            $print = $sent['Page.printToPDF'] ?? [];
            self::assertFalse($print['printBackground'] ?? null);
            self::assertSame(11.6929, $print['paperWidth'] ?? null);
        }

        $fake = new FakeDevTools();
        $fake->engine->htmlToPdf('<p>x</p>');
        self::assertSame('<p>x</p>', $fake->sent()['Page.setDocumentContent']['html'] ?? null);
    }

    /** `timeout` is the time to load; printing may take four times as long. */
    public function testPrintingMayTakeFourTimesTheTimeout(): void
    {
        $this->needsUnixSockets();
        $fake = new FakeDevTools(printAnswers: false);
        $start = microtime(true);
        try {
            $fake->engine->htmlToPdf('<p>x</p>', new PdfOptions(timeout: 0.3));
            self::fail('printing must time out');
        } catch (PdfException $e) {
            self::assertStringContainsString('Timed out', $e->getMessage());
        }
        $waited = microtime(true) - $start;
        self::assertGreaterThanOrEqual(1.1, $waited);
        self::assertLessThan(6.0, $waited);
    }

    public function testALongBrihadCanBeAllowedMoreTime(): void
    {
        self::assertSame(120.0, self::brihadOptions(new PdfOptions(timeout: 120))->timeout);
    }

    public function testMarginsMergeSideBySideOverBrihads(): void
    {
        $margin = self::brihadOptions()->margin;
        self::assertEquals(new PdfMargin('26mm', '16mm', '0mm', '0mm'), $margin);

        $given = new PdfMargin(top: '40mm', bottom: ' ', left: '0', right: "\u{00A0}");
        $options = self::brihadOptions(new PdfOptions(margin: $given));
        self::assertEquals(new PdfMargin('40mm', '16mm', '0', '0mm'), $options->margin);
        self::assertSame(0.0, $options->marginInches()['left'], '"0" is zero');
        self::assertEqualsWithDelta(40 / 25.4, $options->marginInches()['top'], 1e-12);

        $defaults = new PdfMargin('26mm', '16mm', '0mm', '0mm');
        self::assertEquals($defaults, PrintCss::mergeMargin($defaults, null));
    }

    public function testBrihadsHeaderAndFooterAreOnUnlessTheCallerSaidFalse(): void
    {
        self::assertTrue(self::brihadOptions()->displayHeaderFooter);
        self::assertTrue(self::brihadOptions(new PdfOptions())->displayHeaderFooter);
        self::assertTrue(self::brihadOptions(new PdfOptions(displayHeaderFooter: true))->displayHeaderFooter);

        $off = self::brihadOptions(new PdfOptions(displayHeaderFooter: false));
        self::assertFalse($off->displayHeaderFooter);
        self::assertTrue($off->effectivePreferCssPageSize());
        self::assertStringNotContainsString('@bottom-center', PrintCss::css($off));
    }

    public function testOffMeansNoTemplatesReachChrome(): void
    {
        $this->needsUnixSockets();
        $fake = new FakeDevTools();
        $fake->engine->htmlToPdf('<p>x</p>', self::brihadOptions(new PdfOptions(displayHeaderFooter: false)));
        $print = $fake->sent()['Page.printToPDF'] ?? [];
        self::assertFalse($print['displayHeaderFooter'] ?? null);
        self::assertArrayNotHasKey('headerTemplate', $print);
        self::assertArrayNotHasKey('footerTemplate', $print);
    }

    /** `displayHeaderFooter` was a plain bool in 0.4.0: what reads it still gets one. */
    public function testDisplayHeaderFooterStillReadsAsABool(): void
    {
        self::assertFalse((new PdfOptions())->displayHeaderFooter);
        $type = (new \ReflectionProperty(PdfOptions::class, 'displayHeaderFooter'))->getType();
        self::assertSame('bool', (string) $type);

        // The positional order of 0.4.0.
        $positional = new PdfOptions(PaperFormat::A4, false, true, null, null, true, 'h', 'f', 1.5, 45.0);
        self::assertTrue($positional->displayHeaderFooter);
        self::assertSame(
            ['h', 'f', 1.5, 45.0],
            [$positional->headerTemplate, $positional->footerTemplate, $positional->scale, $positional->timeout],
        );
        $copy = (new PdfOptions())->withHeaderFooter('h', 'f', new PdfMargin('1mm'));
        self::assertTrue($copy->displayHeaderFooter);
        self::assertSame('1mm', $copy->margin?->top);
    }

    public function testTheCallersTemplatesWinOverBrihads(): void
    {
        $own = self::brihadOptions(new PdfOptions(headerTemplate: '<p>my header</p>', footerTemplate: '<p>mine</p>'));
        self::assertSame('<p>my header</p>', $own->headerTemplate);
        self::assertSame('<p>mine</p>', $own->footerTemplate);

        $empty = self::brihadOptions(new PdfOptions(headerTemplate: '', footerTemplate: ''));
        self::assertStringContainsString('Json Co', (string) $empty->headerTemplate);
        self::assertStringContainsString('Json footer', (string) $empty->footerTemplate);
    }

    public function testBlankCallerBrandingGivesTheHeaderAndFooterOfNoCallerBranding(): void
    {
        $plain = self::brihadOptions();
        $blank = self::brihadOptions(null, [
            'companyName' => ' ',
            'primaryColor' => "\u{00A0}",
            'secondaryColor' => "\u{FEFF}",
            'footerText' => "\n",
        ]);
        self::assertSame($plain->headerTemplate, $blank->headerTemplate);
        self::assertSame($plain->footerTemplate, $blank->footerTemplate);
        self::assertStringContainsString('color:#0b5cad', (string) $plain->headerTemplate, "the report's colour");
    }

    public function testTheWrapperKnowsTheColourCameFromTheCaller(): void
    {
        // The API's default black is no brand in the report, and a brand when the caller asks for it.
        $black = self::brihadOptions(null, ['primaryColor' => '#1a1a1a']);
        self::assertStringContainsString('color:#1a1a1a', (string) $black->headerTemplate);
    }

    public function testBrihadAddsItsFourMarginsAndTheFooterRule(): void
    {
        $engine = new RecordingEngine();
        Reports::kundliBrihadPdf(self::BRIHAD, null, new PdfOptions(format: PaperFormat::A5), $engine);
        $rule = '<style>@page { margin-top: 26mm !important; margin-right: 0mm !important; '
            . 'margin-bottom: 16mm !important; margin-left: 0mm !important; size: 148mm 210mm !important; '
            . "@bottom-center { content: none !important; } }\n</style>";
        self::assertCount(2, $engine->html);
        foreach ($engine->html as $html) {
            self::assertStringEndsWith($rule, $html);
            self::assertSame(1, substr_count($html, $rule));
        }
    }

    /** A short section shares its page, so equal page numbers in the contents and bookmarks are correct. */
    public function testTwoSectionsMayStartOnOnePage(): void
    {
        $engine = new RecordingEngine(static function (string $html): string {
            preg_match_all('#href="(https://toc\.lifeastroapi\.invalid/T[0-9]+)"#', $html, $m);

            return MiniPdf::build(3, array_fill_keys($m[1], 2));
        });
        $pdf = Reports::kundliBrihadPdf(self::BRIHAD, engine: $engine);
        preg_match_all('/class="toc-page"[^>]*>([0-9]+)</', $engine->html[1] ?? '', $m);
        self::assertSame(['2', '2', '2', '2'], $m[1]);
        preg_match_all('/\/Dest \[([0-9]+) 0 R/', $pdf, $dest);
        self::assertCount(4, $dest[1]);
        self::assertCount(1, array_unique($dest[1]));
    }

    private function needsUnixSockets(): void
    {
        if (\DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Uses a Unix socket pair.');
        }
    }
}
