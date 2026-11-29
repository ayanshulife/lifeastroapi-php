<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Pdf;

use LifeAstroApi\Pdf\Branding;
use LifeAstroApi\Pdf\Locales;
use LifeAstroApi\Pdf\Reports;
use LifeAstroApi\Pdf\Templates\BrihadSections;
use LifeAstroApi\Pdf\Templates\NorthIndianChart;
use PHPUnit\Framework\TestCase;

/**
 * The Brihad PDF helpers (running header / footer, table of contents, section tagging) give the
 * same output as the Node.js SDK (tests/fixtures/pdf/brihad.json, from tool/pdf-goldens.mjs).
 */
final class PdfBrihadTest extends TestCase
{
    private const DIR = __DIR__ . '/../fixtures/pdf';

    /** @return array<string, mixed> */
    private static function golden(): array
    {
        $g = json_decode((string) file_get_contents(self::DIR . '/brihad.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($g);

        /** @var array<string, mixed> $g */
        return $g;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $v): array
    {
        self::assertIsArray($v);
        $out = [];
        foreach ($v as $s) {
            self::assertIsString($s);
            $out[] = $s;
        }

        return $out;
    }

    public function testRunningHeaderAndFooter(): void
    {
        $pairs = self::golden()['headers'] ?? null;
        self::assertIsArray($pairs);
        self::assertNotEmpty($pairs);
        foreach ($pairs as $i => $pair) {
            self::assertIsArray($pair);
            $report = $pair['report'] ?? null;
            $caller = $pair['caller'] ?? null;
            $fields = [];
            foreach (\is_array($caller) ? $caller : [] as $key => $value) {
                $fields[(string) $key] = $value;
            }
            $override = \is_array($caller) ? Branding::fromArray($fields) : null;
            self::assertSame(
                $pair['header'] ?? null,
                BrihadSections::brihadHeaderTemplate($report, $override),
                "header #{$i}",
            );
            self::assertSame(
                $pair['footer'] ?? null,
                BrihadSections::brihadFooterTemplate($report, $override),
                "footer #{$i}",
            );
        }
    }

    public function testTableOfContents(): void
    {
        $toc = self::golden()['toc'] ?? null;
        self::assertIsArray($toc);
        self::assertNotEmpty($toc);
        foreach ($toc as $t) {
            self::assertIsArray($t);
            self::assertIsString($t['heading'] ?? null);
            self::assertIsString($t['html'] ?? null);
            self::assertIsArray($t['entries'] ?? null);
            $entries = [];
            foreach ($t['entries'] as $e) {
                self::assertIsArray($e);
                self::assertIsString($e['title'] ?? null);
                self::assertIsInt($e['page'] ?? null);
                $entries[] = ['title' => $e['title'], 'page' => $e['page']];
            }
            self::assertSame($t['html'], BrihadSections::buildBrihadToc($entries, $t['heading']), $t['heading']);
        }
        self::assertSame('', BrihadSections::buildBrihadToc([], 'Table of Contents'));
    }

    public function testSectionTagging(): void
    {
        $tagged = self::golden()['tagged'] ?? null;
        self::assertIsArray($tagged);
        self::assertNotEmpty($tagged);
        foreach ($tagged as $t) {
            self::assertIsArray($t);
            $id = $t['id'] ?? null;
            self::assertIsString($id);
            $html = (string) file_get_contents(self::DIR . "/golden/{$id}.html");
            $r = BrihadSections::tagBrihadSectionsForToc($html);
            self::assertSame(self::strings($t['titles'] ?? null), $r['titles'], "{$id} titles");
            self::assertSame($t['sha256'] ?? null, hash('sha256', $r['html']), "{$id} tagged html");
        }
    }

    public function testPrintGeometry(): void
    {
        self::assertEquals(self::golden()['a4'] ?? null, Reports::A4_PRINT_OPTIONS);
    }

    public function testEveryLanguageHasATableOfContentsHeading(): void
    {
        self::assertCount(10, Locales::TOC_HEADING);
        self::assertSame('ਵਿਸ਼ਾ-ਸੂਚੀ', Locales::TOC_HEADING['pa']);
    }

    public function testTocMarkerPattern(): void
    {
        $text = 'Part 1 ⟦T0⟧⟦T1⟧ page text ⟦T12⟧';
        self::assertSame(3, preg_match_all(BrihadSections::TOC_MARKER_RE, $text, $m));
        self::assertSame(['0', '1', '12'], $m[1]);
        self::assertSame(
            ['top' => '26mm', 'bottom' => '16mm', 'left' => '0mm', 'right' => '0mm'],
            BrihadSections::BRIHAD_PDF_MARGIN,
        );
    }

    public function testChartSymbolsMarkRetroCombustVargottamaAndDignity(): void
    {
        self::assertSame('', NorthIndianChart::chartSymbols([]));
        self::assertSame(
            '*□↓',
            NorthIndianChart::chartSymbols(['retro' => true, 'vargottama' => true, 'dignity' => 'debilitated']),
        );
        self::assertSame('^↑', NorthIndianChart::chartSymbols(['combust' => true, 'dignity' => 'exalted']));
        self::assertSame('', NorthIndianChart::chartSymbols(['dignity' => 'own_sign']));
        $svg = NorthIndianChart::northIndianChartSvg(4, [
            ['label' => 'श', 'house' => 9, 'retro' => true, 'vargottama' => true, 'dignity' => 'debilitated'],
        ]);
        self::assertStringContainsString('>श<tspan font-size="125%">*□↓</tspan></tspan>', $svg);
    }

    public function testChartLegendIsEscapedAndEmptyWithoutText(): void
    {
        self::assertSame('', BrihadSections::chartLegend(null));
        self::assertSame('', BrihadSections::chartLegend(''));
        self::assertStringContainsString('* वक्री   ^ अस्त', BrihadSections::chartLegend('* वक्री   ^ अस्त'));
        self::assertStringContainsString('&lt;b&gt;', BrihadSections::chartLegend('<b>'));
    }
}
