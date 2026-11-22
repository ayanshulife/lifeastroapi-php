<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Pdf;

use LifeAstroApi\Pdf\Locales;
use LifeAstroApi\Pdf\Reports;
use LifeAstroApi\Pdf\Shared;
use LifeAstroApi\Pdf\Templates\BrihadSections;
use LifeAstroApi\Pdf\Templates\NorthIndianChart;
use LifeAstroApi\Tests\Support\ChartCells;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The template defects fixed in 0.5.0 (the Node.js SDK's test/pdf-fixes.test.ts, for PHP). */
final class PdfRegressionTest extends TestCase
{
    /** The planets as the API names them in Marathi. */
    private const MARATHI_PLANETS = [
        'Sun' => 'सूर्य',
        'Moon' => 'चंद्र',
        'Mars' => 'मंगळ',
        'Mercury' => 'बुध',
        'Jupiter' => 'बृहस्पती',
        'Venus' => 'शुक्र',
        'Saturn' => 'शनी',
        'Rahu' => 'राहू',
        'Ketu' => 'केतू',
    ];

    public function testValuesInRajyogaAndKpAreEscaped(): void
    {
        $tag = '<img src=x>';
        $html = Reports::renderKundliBrihadHtml([
            'rajyoga_power' => ['percent' => 5, 'planets' => [$tag]],
            'kp' => ['cusps' => [['house' => 1]], 'planet_significators' => [['key' => 'Sun', 'values' => [$tag]]]],
        ]);
        self::assertStringNotContainsString($tag, $html);
        self::assertSame(2, substr_count($html, '&lt;img src=x&gt;'));
    }

    public function testALogoUrlIsOnlyEscaped(): void
    {
        $html = Reports::renderKundliLiteHtml([], ['logoUrl' => 'https://cdn.example/a,,b->c.png?x=1&y=2']);
        self::assertStringContainsString('src="https://cdn.example/a,,b-&gt;c.png?x=1&amp;y=2"', $html);
    }

    public function testTheHtmlCarriesNoCssComments(): void
    {
        foreach (Reports::RENDERERS as $renderer) {
            $html = Reports::{$renderer}([]);
            self::assertStringNotContainsString('/*', $html, $renderer);
        }
    }

    public function testAWatermarkWithCommentMarkersIsKept(): void
    {
        $html = Reports::renderKundliLiteHtml([], ['watermarkText' => 'A/*B*/C']);
        self::assertStringContainsString('content: "A/*B*/C"', $html);
    }

    public function testEveryIndicLanguageDropsLatinLetterSpacing(): void
    {
        self::assertSame(1, preg_match('/^.*letter-spacing: normal.*$/m', Shared::BASE_CSS, $rule));
        foreach (['hi', 'mr', 'te', 'ta', 'kn', 'ml', 'gu', 'bn', 'pa'] as $lang) {
            self::assertStringContainsString("html:lang({$lang})", $rule[0] ?? '');
        }
    }

    public function testTheFooterTakesEveryColourTheHeadingsTake(): void
    {
        $html = Reports::renderKundliLiteHtml([], ['secondaryColor' => 'rgb(1 2 3 / 50%)']);
        self::assertStringContainsString('    color: rgb(1 2 3 / 50%);', $html);
    }

    public function testNumerologyPrintsTheTopLevelNameAndPairsEachLabelWithItsValue(): void
    {
        $html = Reports::renderNumerologyHtml(['name' => 'Arjun Mehta', 'driver' => 6]);
        self::assertStringContainsString('<div class="subject">Arjun Mehta</div>', $html);
        self::assertStringContainsString('grid-auto-flow: column', $html);
    }

    public function testVarshaphalPrintsAReadableSolarReturn(): void
    {
        $iso = ['SolarReturnISO' => '2027-01-15T16:39:17Z'];
        self::assertStringContainsString('2027-01-15 16:39 UTC', Reports::renderVarshaphalHtml($iso));

        $local = Reports::renderVarshaphalHtml($iso + ['SolarReturnLocal' => '2027-01-15 22:09 IST']);
        self::assertStringContainsString('2027-01-15 22:09 IST', $local);
        self::assertStringNotContainsString('16:39', $local);
    }

    public function testTheRunningHeaderAndFooterPrintInSansSerifAndTheChartKeepsItsStack(): void
    {
        $font = 'font-family:' . Locales::PRINT_MARGIN_FONT_STACK_ATTR . ';';
        self::assertStringContainsString('Helvetica, Arial, Liberation Sans, sans-serif', $font);
        self::assertStringContainsString($font, BrihadSections::brihadHeaderTemplate(null));
        self::assertStringContainsString($font, BrihadSections::brihadFooterTemplate(null));

        $chart = NorthIndianChart::northIndianChartSvg(0, []);
        self::assertStringContainsString('font-family:' . Locales::INDIC_FONT_STACK_ATTR . ';', $chart);
    }

    /** @return iterable<string, array{string}> */
    public static function objectMemberNames(): iterable
    {
        foreach (['toString', 'constructor', '__proto__'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('objectMemberNames')]
    public function testALocaleNamedLikeAnObjectMemberRendersEnglish(string $name): void
    {
        foreach (Reports::RENDERERS as $renderer) {
            $key = $renderer === 'renderHoroscopeHtml' ? 'language' : 'Locale';
            $html = Reports::{$renderer}([$key => $name]);
            self::assertSame(Reports::{$renderer}([$key => 'en']), $html, $renderer);
            self::assertStringContainsString('<html lang="en">', $html, $renderer);
        }
    }

    public function testATimeWithoutAZoneIsUtcInEveryTimeZone(): void
    {
        $zone = date_default_timezone_get();
        try {
            foreach (['UTC', 'Asia/Kolkata', 'America/Los_Angeles'] as $name) {
                date_default_timezone_set($name);
                $times = ['2027-01-15T16:39:17', '2027-01-15T16:39', '2027-01-15t16:39', '2027-01-15 16:39:17.5'];
                foreach ($times as $iso) {
                    $html = Reports::renderVarshaphalHtml(['SolarReturnISO' => $iso]);
                    self::assertStringContainsString('2027-01-15 16:39 UTC', $html, "{$iso} in {$name}");
                }
            }
        } finally {
            date_default_timezone_set($zone);
        }
    }

    /** @return iterable<string, array{int|float|string, int, list<string>}> */
    public static function crowdedCells(): iterable
    {
        // House, planets, and each row as "x,y,font-size,planets".
        yield 'diamond, 3' => [1, 3, ['50,26.5,4.6,3']];
        yield 'diamond, 9' => [4.0, 9, ['25,51,3.6,5', '25,56,3.6,4']];
        yield 'top, 2' => [2, 2, ['25.5,16.5,4,2']];
        yield 'top, 7, from the right' => [12, 7, ['74.5,15.5,2.8,3', '74.5,4.8,2.8,4']];
        yield 'bottom, 4' => [6, 4, ['25.5,91,3.1,4']];
        yield 'side, 5' => [3, 5, ['11.8,25.8,3.3,3', '9.7,30.6,3.3,2']];
        yield 'side, 11: the last row takes the rest' => [9, 11, [
            '87.8,75.2,2.8,4',
            '89.8,79.4,2.8,3',
            '92,83.6,2.8,4',
        ]];
        yield 'a house sent as text is a side cell, as in Node' => ['4', 1, ['28,51.5,4,1']];
    }

    /** @param list<string> $expected */
    #[DataProvider('crowdedCells')]
    public function testPlanetsAreLaidOutForTheShapeOfTheirCell(
        int|float|string $house,
        int $count,
        array $expected,
    ): void {
        $planets = [];
        for ($i = 0; $i < $count; $i++) {
            $planets[] = ['label' => "P{$i}", 'house' => $house];
        }
        $svg = NorthIndianChart::northIndianChartSvg(0, $planets);
        $text = '/<text x="([^"]+)" y="([^"]+)" font-size="([^"]+)" font-weight="bold"[^>]*>(.*?)<\/text>/';
        preg_match_all($text, $svg, $found, PREG_SET_ORDER);
        $rows = [];
        foreach ($found as [, $x, $y, $size, $cells]) {
            $rows[] = "{$x},{$y},{$size}," . substr_count($cells, '<tspan fill=');
        }
        self::assertSame($expected, $rows);
    }

    /** JS Math.round: a half goes toward +infinity. */
    public function testChartCoordinatesRoundLikeJavaScript(): void
    {
        $round = new \ReflectionMethod(NorthIndianChart::class, 'svgNumber');
        self::assertSame(2.3, $round->invoke(null, 2.25));
        self::assertSame(-2.2, $round->invoke(null, -2.25));
        self::assertSame(11.8, $round->invoke(null, 9 + 2.8));
        self::assertSame(0.0, $round->invoke(null, 0.049999999999999996));
    }

    public function testBrihadPart1StartsAfterTheContents(): void
    {
        self::assertMatchesRegularExpression(
            '/\.toc-section \{[^}]*page-break-after: always;/',
            Reports::renderKundliBrihadHtml([]),
        );
    }

    public function testAMarathiBrihadDrawsTheSamePlanetsInTheSameCellsAsTheEnglishOne(): void
    {
        $report = static function (string $lang): array {
            $planets = [];
            $charts = [];
            foreach (array_keys(self::MARATHI_PLANETS) as $i => $english) {
                $name = $lang === 'mr' ? self::MARATHI_PLANETS[$english] : $english;
                // Without name_en, so the charts and the glyph cards have only the localized name to go by.
                $planets[] = ['name' => $name, 'house_num' => $i + 1];
                $charts[] = ['name' => $name, 'house' => 12 - ($i % 4)];
            }
            $sign = $lang === 'mr' ? 'तूळ' : 'Libra';

            return [
                'Locale' => $lang,
                'Ascendant' => ['sign' => $sign],
                'Planets' => $planets,
                'DivisionalCharts' => [
                    ['varga' => 'D2', 'lagna_sign' => $sign, 'planets' => $charts],
                    ['varga' => 'D9', 'lagna_sign' => $sign, 'planets' => $charts],
                ],
            ];
        };
        $english = Reports::renderKundliBrihadHtml($report('en'));
        $marathi = Reports::renderKundliBrihadHtml($report('mr'));

        $cells = ChartCells::of($english);
        self::assertCount(4, $cells, 'lagna, navamsa, D2 and D9');
        self::assertSame(4 * 9, ChartCells::planets($cells));
        self::assertSame($cells, ChartCells::of($marathi));
        self::assertSame(9, substr_count($english, '<div class="graha-card">'));
        self::assertSame(9, substr_count($marathi, '<div class="graha-card">'));
    }

    /** @return iterable<string, array{string}> */
    public static function gunaLanguages(): iterable
    {
        foreach (['hi', 'mr', 'gu', 'bn', 'pa'] as $lang) {
            yield $lang => [$lang];
        }
    }

    #[DataProvider('gunaLanguages')]
    public function testAshtakootaSays36Guna(string $lang): void
    {
        $html = Reports::renderMatchMakingHtml(['Locale' => $lang]);
        self::assertSame(1, preg_match('/<h2>[^<]* 36 [^<]*<\/h2>/', $html), $lang);
        self::assertSame(2, substr_count($html, '<th class="score">'));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function notLists(): iterable
    {
        yield 'text' => ['1, 5', '1, 5'];
        yield 'number' => [7, '7'];
        yield 'object' => [['a' => 1], ''];
        yield 'bool' => [true, ''];
    }

    #[DataProvider('notLists')]
    public function testALoneValueWhereAListShouldBePrintsAsTextOrNothing(mixed $value, string $text): void
    {
        $brihad = static fn (mixed $list): string => Reports::renderKundliBrihadHtml([
            'rajyoga_power' => ['percent' => 5, 'planets' => $list],
            'kp' => ['cusps' => [['house' => 1]], 'planet_significators' => [['key' => 'Sun', 'values' => $list]]],
        ]);
        $sadeSati = static fn (mixed $list): string => Reports::renderSadeSatiHtml(
            ['Past' => [['SignsTraversed' => $list]], 'Current' => ['SignsTraversed' => $list]],
        );
        // Exactly what a list of that one text prints.
        self::assertSame($brihad([$text]), $brihad($value));
        self::assertSame($sadeSati([$text]), $sadeSati($value));
    }

    public function testAFieldThatShouldBeAListNeverStopsARender(): void
    {
        $renders = 0;
        foreach (self::largestReports() as $fn => $data) {
            $render = [Reports::class, $fn];
            self::assertTrue(\is_callable($render));
            foreach (['1, 5', ['a' => 1], 7] as $value) {
                foreach (self::withEachListReplaced($data, $value) as $broken) {
                    $html = $render($broken);
                    self::assertIsString($html);
                    self::assertStringContainsString('</html>', $html, $fn);
                    $renders++;
                }
            }
        }
        self::assertGreaterThan(50, $renders);
    }

    /** @return array<string, array<mixed>> The largest golden input of each renderer. */
    private static function largestReports(): array
    {
        $file = __DIR__ . '/../fixtures/pdf/cases.json';
        $cases = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($cases);
        $largest = [];
        foreach ($cases as $case) {
            self::assertIsArray($case);
            $fn = $case['fn'] ?? null;
            $data = $case['data'] ?? null;
            self::assertIsString($fn);
            self::assertIsArray($data);
            $size = \strlen((string) json_encode($data));
            if ($size > ($largest[$fn][0] ?? -1)) {
                $largest[$fn] = [$size, $data];
            }
        }
        self::assertCount(10, $largest);

        return array_map(static fn (array $entry): array => $entry[1], $largest);
    }

    /**
     * `$data` once for each list in it, with that list replaced by `$value`.
     *
     * @param array<mixed> $data
     *
     * @return iterable<array<mixed>>
     */
    private static function withEachListReplaced(array $data, mixed $value): iterable
    {
        foreach ($data as $key => $child) {
            if (!\is_array($child)) {
                continue;
            }
            if ($child !== [] && array_is_list($child)) {
                yield [$key => $value] + $data;
            }
            foreach (self::withEachListReplaced($child, $value) as $broken) {
                $copy = $data;
                $copy[$key] = $broken;
                yield $copy;
            }
        }
    }

    public function testWithoutNullItemsFollowsNodesRule(): void
    {
        $report = [
            'plain' => [1, null, 'x', false],
            'objects' => [null, ['a' => 1], null],
            'onlyNulls' => [null, null],
            'nestedLists' => [[null], null, [2, null]],
            'deep' => ['in' => [['list' => [null, 0]]]],
            'nullField' => null,
            'empty' => [],
        ];
        $before = $report;
        self::assertSame([
            'plain' => [1, '', 'x', false],
            'objects' => [['a' => 1]],
            'onlyNulls' => [],
            'nestedLists' => [[], [2, '']],
            'deep' => ['in' => [['list' => ['', 0]]]],
            'nullField' => null,
            'empty' => [],
        ], Shared::withoutNullItems($report));
        self::assertSame($before, $report);

        $clean = ['Planets' => [['name' => 'Sun', 'sign' => null]], 'sav' => [1, 2], 'none' => null];
        self::assertSame($clean, Shared::withoutNullItems($clean));
    }

    public function testWithoutNullItemsNeverEditsTheCallersArray(): void
    {
        $chart = ['planets' => [null, ['name' => 'Sun']], 'D' => ['sav' => [1, null]]];
        $expected = $chart;
        // A caller's array can hold references, which a plain copy would write through.
        $report = ['chart' => &$chart, 'sav' => &$chart['D']];
        Shared::withoutNullItems($report);
        Reports::renderKundliBrihadHtml($report);
        self::assertSame($expected['planets'], $chart['planets']);
        self::assertSame([1, null], $chart['D']['sav']);
    }

    public function testWithoutNullItemsStopsAtNodesDepth(): void
    {
        $nest = static function (int $depth): array {
            $value = [null, 1];
            for ($i = 1; $i < $depth; $i++) {
                $value = ['in' => $value];
            }

            return ['in' => $value];
        };
        // The list is at the depth of its nesting; 32 is the last one that is looked into.
        self::assertStringContainsString('"in":["",1]', (string) json_encode(Shared::withoutNullItems($nest(32))));
        self::assertStringContainsString('"in":[null,1]', (string) json_encode(Shared::withoutNullItems($nest(33))));
    }

    public function testANullInsideAnyListNeverStopsARender(): void
    {
        foreach (self::largestReports() as $fn => $data) {
            $render = [Reports::class, $fn];
            self::assertTrue(\is_callable($render));
            foreach ([[null], ['x', null], [7, null], [[null]], [['a' => 1], null]] as $value) {
                foreach (self::withEachListReplaced($data, $value) as $broken) {
                    $html = $render($broken);
                    self::assertIsString($html);
                    self::assertStringContainsString('</html>', $html, $fn);
                }
            }
        }
    }

    public function testCleanNarrativeIsLinear(): void
    {
        $start = microtime(true);
        Shared::cleanNarrative(str_repeat('planet in the house of gains ', 8000));
        Shared::cleanNarrative(str_repeat('शनि धीरे फल देते हैं, इन दिनों तीन स्तर ', 6000), 'hi');
        self::assertLessThan(1.5, microtime(true) - $start);
    }
}
