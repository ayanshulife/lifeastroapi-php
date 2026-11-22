<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Pdf;

use LifeAstroApi\Pdf\Branding;
use LifeAstroApi\Pdf\Colors;
use LifeAstroApi\Pdf\Locales;
use LifeAstroApi\Pdf\Reports;
use LifeAstroApi\Pdf\Shared;
use LifeAstroApi\Pdf\Templates\BrihadSections;
use LifeAstroApi\Pdf\Templates\PlanetGlyphs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every Branding field reaches the paper (the Node.js SDK's test/pdf-branding-options.test.ts). */
final class PdfBrandingTest extends TestCase
{
    private const API_DEFAULTS = [
        'CompanyName' => '',
        'LogoURL' => '',
        'PrimaryColor' => '#1a1a1a',
        'SecondaryColor' => '#666666',
        'FooterText' => 'Generated using LifeAstroAPI',
        'WatermarkText' => '',
    ];

    private const LANGS = ['en', 'hi', 'mr', 'te', 'ta', 'kn', 'ml', 'gu', 'bn', 'pa'];

    /** @return iterable<string, array{string, array{int, int, int}}> */
    public static function readableColours(): iterable
    {
        yield 'six digits' => ['#0B5CAD', [11, 92, 173]];
        yield 'three digits are doubled' => ['#05a', [0, 85, 170]];
        yield 'four digits are doubled' => ['#05af', [0, 85, 170]];
        yield 'eight digits' => ['#0b5cadff', [11, 92, 173]];
        yield 'a name in any case' => ['RebeccaPurple', [102, 51, 153]];
        yield 'commas' => ['rgb(11, 92, 173)', [11, 92, 173]];
        yield 'spaces' => ['rgb(11 92 173)', [11, 92, 173]];
        yield 'a half goes up' => ['rgba(0,0,0,0.5)', [128, 128, 128]];
        yield 'hsl' => ['hsl(210, 100%, 50%)', [0, 128, 255]];
        yield 'percentages' => ['rgb(100%, 0%, 0%)', [255, 0, 0]];
        yield 'JS white space' => ["rgb(1,\u{FEFF}2,\u{00A0}3)", [1, 2, 3]];
    }

    /** @param array{int, int, int} $rgb */
    #[DataProvider('readableColours')]
    public function testColoursReadEveryAcceptedCssForm(string $value, array $rgb): void
    {
        self::assertSame($rgb, Colors::parseColor($value));
    }

    /** @return iterable<string, array{string}> */
    public static function refusedColours(): iterable
    {
        $values = [
            '', '  ', 'constructor', 'toString', 'inherit', 'transparent', '#0000', 'rgb(1,2)', '#12345',
            'rgb(1.2.3, 4, 5)', 'hsl(1,2,3)', "red\u{0085}", "#\u{0663}\u{0663}\u{0663}", "\u{017F}ilver", "red\nx",
        ];
        foreach ($values as $i => $value) {
            yield "#{$i}" => [$value];
        }
        yield 'over 64 units' => ['rgb(1,2,' . str_repeat(' ', 64) . '3)'];
    }

    #[DataProvider('refusedColours')]
    public function testColoursRefuseWhatCannotBePrinted(string $value): void
    {
        self::assertNull(Colors::parseColor($value));
    }

    public function testColoursMatchNode(): void
    {
        $file = __DIR__ . '/../fixtures/pdf/brihad.json';
        $golden = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($golden);
        self::assertIsArray($golden['colours'] ?? null);
        self::assertNotEmpty($golden['colours']);
        foreach ($golden['colours'] as $row) {
            self::assertIsArray($row);
            self::assertIsString($row['value'] ?? null);
            $rgb = Colors::parseColor($row['value']);
            self::assertSame($row['rgb'] ?? null, $rgb, $row['value']);
            $printable = Colors::printableColor($row['value'], '#1a1a1a');
            self::assertSame($row['printable'] ?? null, $printable, $row['value']);
            if ($rgb !== null) {
                self::assertSame($row['seeThrough'] ?? null, Colors::seeThrough($rgb));
                self::assertSame($row['tint'] ?? null, Colors::tintOnWhite($rgb, 5));
            }
        }
    }

    public function testPrintableColourKeepsAReadableColourAndDarkensAPaleOne(): void
    {
        self::assertSame('rebeccapurple', Colors::printableColor('rebeccapurple', '#1a1a1a'));
        self::assertSame('RGB', Colors::printableColor('RGB', 'RGB'));
        self::assertSame('rgb( 1,2,3 )', Colors::printableColor("\u{FEFF}rgb( 1,2,3 )\u{00A0}", '#1a1a1a'));
        self::assertSame('#1a1a1a', Colors::printableColor('notacolour', '#1a1a1a'));
        $dark = Colors::parseColor(Colors::printableColor('#ffe14d', '#1a1a1a'));
        self::assertNotNull($dark);
        self::assertGreaterThanOrEqual(4.5, Colors::contrastOnWhite($dark));
        self::assertStringNotContainsString(
            '--brand-primary: #ffe14d',
            Reports::renderKundliLiteHtml([], ['primaryColor' => '#ffe14d']),
        );
        self::assertSame([0, 0, 0], Colors::darkenToContrast([255, 255, 255], 22));
    }

    public function testBrihadStaysReadableForAnyBrandColour(): void
    {
        $fills = [[250, 250, 250], [240, 253, 244], [254, 242, 242], [254, 252, 232]];
        $worstBanner = 21.0;
        $worstText = 21.0;
        for ($r = 0; $r < 256; $r += 15) {
            for ($g = 0; $g < 256; $g += 15) {
                for ($b = 0; $b < 256; $b += 15) {
                    $hex = Colors::toHex([$r, $g, $b]);
                    $brand = new Branding(primaryColor: $hex, secondaryColor: $hex);
                    $palette = BrihadSections::brihadPalette(null, $brand);
                    self::assertNotNull($palette);
                    $primary = $palette['primary'];
                    self::assertNotNull($primary);
                    $paper = [...$fills, Colors::tintOnWhite($primary, 5), Colors::tintOnWhite($primary, 3)];
                    $backgrounds = array_map(Colors::contrastOnWhite(...), $paper);
                    foreach ([$primary, $palette['accent'], $palette['muted']] as $ink) {
                        $contrast = Colors::contrastOnWhite($ink);
                        $worstBanner = min($worstBanner, $contrast);
                        $worstText = min($worstText, $contrast / max($backgrounds));
                    }
                }
            }
        }
        self::assertGreaterThanOrEqual(5.2, $worstBanner);
        self::assertGreaterThanOrEqual(4.5, $worstText);
    }

    public function testASeeThroughFillLooksTheSameOnWhitePaper(): void
    {
        self::assertSame('transparent', Colors::seeThrough([255, 255, 255]));
        foreach (['#fcf3e3', '#fffaf0', '#fafafa', '#f0fdf4', '#fef2f2', '#fefce8', '#f5f3ff', '#fff7e8'] as $hex) {
            $fill = Colors::parseColor($hex);
            self::assertNotNull($fill);
            $shown = Colors::parseColor(Colors::seeThrough($fill));
            self::assertNotNull($shown);
            for ($i = 0; $i < 3; $i++) {
                self::assertLessThanOrEqual(1, abs($fill[$i] - $shown[$i]), $hex);
            }
        }
    }

    /** @return iterable<string, array{string, int}> */
    public static function watermarks(): iterable
    {
        yield 'a word' => ['SAMPLE', 80];
        yield 'a long word' => ['CONFIDENTIAL', 51];
        yield 'a long line' => ['DRAFT FOR REVIEW ONLY', 61];
        yield 'very long' => [str_repeat('x', 500), 10];
        yield 'code points, not UTF-16 units' => [str_repeat("\u{1F600}", 12), 51];
        yield 'code points, not graphemes' => [str_repeat("\u{0A16}\u{0A3C}", 6), 51];
        yield 'JS white space around it' => ["\u{00A0}CONFIDENTIAL\u{FEFF}", 51];
        yield 'JS white space splits words' => ["SAMPLE\u{00A0}SAMPLE", 78];
    }

    #[DataProvider('watermarks')]
    public function testTheWatermarkShrinksForALongWordOrLine(string $text, int $size): void
    {
        $html = Reports::renderKundliLiteHtml([], ['watermarkText' => $text]);
        self::assertSame(1, preg_match('/body::before \{[^}]*font-size: ([0-9]+)pt/', $html, $m));
        self::assertSame((string) $size, $m[1] ?? '');
    }

    public function testTheWatermarkIsInEveryRendererAndLanguage(): void
    {
        foreach (Reports::RENDERERS as $renderer) {
            foreach (self::LANGS as $lang) {
                $html = Reports::{$renderer}(['Locale' => $lang, 'language' => $lang], ['watermarkText' => 'SAMPLE']);
                self::assertStringContainsString('content: "SAMPLE"', $html, "{$renderer} {$lang}");
            }
        }
    }

    public function testTheBrihadWatermarkPrintsBehindTheContentAndShowsThroughRows(): void
    {
        $through = 'tr:nth-child(even) td, .graha-card { background: transparent;';
        $html = Reports::renderKundliBrihadHtml([], ['watermarkText' => 'SAMPLE']);
        self::assertStringContainsString('body::before { z-index: -1; }', $html);
        self::assertDoesNotMatchRegularExpression('/body::before\s*\{[^}]*display:\s*none/', $html);
        self::assertStringContainsString($through, $html);
        self::assertStringNotContainsString($through, Reports::renderKundliBrihadHtml([]));
    }

    public function testBrihadStaysSaffronForTheApisDefaultColours(): void
    {
        $spaced = ['PrimaryColor' => '#1A1A1A', 'SecondaryColor' => ' #666666 '] + self::API_DEFAULTS;
        foreach ([null, self::API_DEFAULTS, $spaced] as $report) {
            self::assertNull(BrihadSections::brihadPalette($report));
        }
        $pair = new Branding(primaryColor: '#1a1a1a', secondaryColor: '#666666');
        self::assertNull(BrihadSections::brihadPalette(self::API_DEFAULTS, $pair), 'the pair passed on is no brand');
        self::assertSame(
            Reports::renderKundliBrihadHtml([]),
            Reports::renderKundliBrihadHtml(['Branding' => self::API_DEFAULTS]),
        );
        self::assertStringContainsString('#9e2b25', BrihadSections::brihadHeaderTemplate(self::API_DEFAULTS));
        self::assertStringContainsString('#c25e10', BrihadSections::brihadFooterTemplate(self::API_DEFAULTS));
    }

    public function testBrihadFollowsTheCallersColours(): void
    {
        $brand = ['primaryColor' => '#0b5cad', 'secondaryColor' => '#0b6b36'];
        $html = Reports::renderKundliBrihadHtml(['Branding' => self::API_DEFAULTS], $brand);
        self::assertStringContainsString('--as-teal:#0b5cad', $html);
        self::assertStringContainsString('--as-amber:#0b6b36', $html);
        self::assertStringContainsString('.toc-row .toc-page { color: #0b5cad !important; }', $html);
        foreach (
            [
                BrihadSections::brihadHeaderTemplate(self::API_DEFAULTS, $brand),
                BrihadSections::brihadFooterTemplate(self::API_DEFAULTS, $brand),
            ] as $template
        ) {
            self::assertStringContainsString('color:#0b5cad', $template);
            self::assertStringContainsString('color:#0b6b36', $template);
            self::assertDoesNotMatchRegularExpression('/#9e2b25|#c25e10/', $template);
        }
        $report = ['Branding' => ['PrimaryColor' => '#0b5cad'] + self::API_DEFAULTS];
        self::assertStringContainsString('--as-teal:#0b5cad', Reports::renderKundliBrihadHtml($report));
    }

    public function testACallersColourCountsAndASecondaryKeepsSaffronHeadings(): void
    {
        $black = BrihadSections::brihadPalette(self::API_DEFAULTS, new Branding(primaryColor: '#1a1a1a'));
        self::assertSame([26, 26, 26], $black['primary'] ?? null);
        $blue = BrihadSections::brihadPalette(null, new Branding(primaryColor: '#0b5cad'));
        self::assertSame([11, 92, 173], $blue['accent'] ?? null, 'the primary paints the gold details');

        $only = Reports::renderKundliBrihadHtml([], ['secondaryColor' => '#0b6b36']);
        self::assertStringContainsString('--as-amber:#0b6b36', $only);
        self::assertStringNotContainsString('--as-teal:#0b6b36', $only);
    }

    public function testBlankCallerFieldsAreNotSet(): void
    {
        $blank = [
            'companyName' => ' ',
            'logoUrl' => "\t",
            'primaryColor' => "\u{00A0}",
            'secondaryColor' => "\u{FEFF}",
            'footerText' => ' ',
            'watermarkText' => "\n",
        ];
        $own = [
            'CompanyName' => 'Json Co',
            'LogoURL' => 'https://j/l.png',
            'PrimaryColor' => '#0b5cad',
            'SecondaryColor' => '#0b6b36',
            'FooterText' => 'Json footer',
            'WatermarkText' => 'JSON',
        ];
        foreach (Reports::RENDERERS as $renderer) {
            $withOwn = Reports::{$renderer}(['Branding' => $own]);
            self::assertSame($withOwn, Reports::{$renderer}(['Branding' => $own], $blank), $renderer);
            self::assertSame(Reports::{$renderer}([]), Reports::{$renderer}([], $blank), $renderer);
        }
        self::assertSame(
            BrihadSections::brihadHeaderTemplate($own),
            BrihadSections::brihadHeaderTemplate($own, $blank),
        );
        self::assertSame(
            BrihadSections::brihadFooterTemplate($own),
            BrihadSections::brihadFooterTemplate($own, $blank),
        );
    }

    public function testBrandingTextPrintsAsTheCallerWroteIt(): void
    {
        $brand = ['companyName' => 'Acme — Astro', 'footerText' => '© Acme — <private>'];
        $html = Reports::renderKundliLiteHtml([], $brand);
        self::assertStringContainsString('<div class="company">Acme — Astro</div>', $html);
        self::assertStringContainsString('<footer>© Acme — &lt;private&gt;</footer>', $html);
        self::assertStringContainsString('Acme — Astro', BrihadSections::brihadHeaderTemplate(null, $brand));
        self::assertStringContainsString(
            '© Acme — &lt;private&gt;',
            BrihadSections::brihadFooterTemplate(null, $brand),
        );
    }

    public function testAProtocolRelativeLogoGetsHttps(): void
    {
        $resolved = Shared::resolveBranding(null, new Branding(logoUrl: ' //cdn.example/l.png'));
        self::assertSame('https://cdn.example/l.png', $resolved['logoUrl']);
    }

    /** @return iterable<string, array{string}> */
    public static function propertyNames(): iterable
    {
        foreach (['constructor', 'toString', '__proto__', 'valueOf', 'hasOwnProperty', 'isPrototypeOf'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('propertyNames')]
    public function testAValueNamedLikeAnObjectPropertyIsAnUnknownWord(string $v): void
    {
        self::assertSame('', PlanetGlyphs::planetGlyph($v));
        self::assertSame('', Locales::southPlanetToEn($v));
        self::assertSame($v, Locales::localizeLord('te', $v));
        self::assertSame('Sun', Locales::localizeLord($v, 'Sun'));
        self::assertSame('Sunday', Locales::localizeWeekday($v, 'Sunday'));
        self::assertSame('', BrihadSections::renderNorthChart($v, [], '', 'en', '#000'));
        $rows = [['name' => $v, 'house' => 1], ['name' => 'Sun', 'house' => $v]];
        $chart = BrihadSections::renderNorthChart('Aries', $rows, '', 'en', '#000');
        self::assertStringNotContainsString('<tspan fill', $chart);

        $brihad = Reports::renderKundliBrihadHtml([
            'Remedies' => [['Category' => $v]],
            'maitri' => ['order' => [$v], 'naisargik' => [['planet' => 'Sun', 'relations' => []]]],
        ]);
        self::assertStringContainsString('<td><strong>Sun</strong></td><td></td>', $brihad);
        $mangal = Reports::renderMangalDoshaHtml(['Status' => $v, 'HasDosha' => true]);
        self::assertSame(Reports::renderMangalDoshaHtml(['Status' => 'other', 'HasDosha' => true]), $mangal);
        $match = Reports::renderMatchMakingHtml(['Ashtakoota' => ['Verdict' => $v]]);
        self::assertStringContainsString(': ' . $v . '</h3>', $match);
    }

    public function testMangalWithoutADoshaHasNoHouseRow(): void
    {
        foreach (self::LANGS as $lang) {
            foreach ([null, []] as $houses) {
                $report = ['Locale' => $lang, 'HasDosha' => false, 'Status' => 'none', 'HousesOccupied' => $houses];
                $html = Reports::renderMangalDoshaHtml($report);
                self::assertStringNotContainsString('<dd>—</dd>', $html, $lang);
                self::assertSame(3, substr_count($html, '<dt>'), $lang);
            }
            $with = Reports::renderMangalDoshaHtml(['Locale' => $lang, 'HasDosha' => true, 'HousesOccupied' => [-4]]);
            self::assertSame(4, substr_count($with, '<dt>'), $lang);
        }
    }

    public function testTheGemNoteSendsNobodyToAnAstrologer(): void
    {
        foreach (self::LANGS as $lang) {
            $html = Reports::renderKundliBrihadHtml(['Locale' => $lang, 'gems' => ['stones' => [['stone' => 'x']]]]);
            self::assertSame(1, preg_match('/<p class="gems-note">(.+?)<\/p>/', $html, $m), $lang);
            self::assertDoesNotMatchRegularExpression('/astrologer|consult|ज्योतिष/iu', $m[1] ?? '', $lang);
        }
    }

    public function testEnglishPrintsWordsForTheApisCodes(): void
    {
        $html = Reports::renderKundliBrihadHtml([
            'maitri' => [
                'order' => ['Sun', 'Moon'],
                'tatkalik' => [['planet' => 'Sun', 'relations' => ['Sun' => 'TempFriend', 'Moon' => 'TempEnemy']]],
            ],
            'Remedies' => [['Category' => 'graha_shanti'], ['Category' => 'charity'], ['Category' => 'Not_a_code']],
        ]);
        foreach (['Temporary friend', 'Temporary enemy', 'Graha shanti', 'Charity', 'Not_a_code'] as $words) {
            self::assertStringContainsString(">{$words}<", $html);
        }
        self::assertDoesNotMatchRegularExpression('/TempFriend|TempEnemy|graha_shanti/', $html);
    }

    public function testTheFourSectionClasses(): void
    {
        $rows = static fn (int $n): string => Reports::renderKundliBrihadHtml([
            'rajyoga_power' => ['percent' => 50, 'swarnim_kaal' => array_fill(0, $n, ['lord' => 'Moon'])],
        ]);
        self::assertStringContainsString('<section class="section short-section">', $rows(2));
        self::assertStringNotContainsString('<section class="section short-section">', $rows(3));

        $html = Reports::renderKundliBrihadHtml([
            'avakahada' => ['paya' => 'Silver'],
            'panchang' => ['tithi' => 'Panchami'],
            'lal_kitab' => ['rins' => [['name' => 'Pitru', 'present' => true]]],
            'maitri' => ['order' => ['Sun'], 'naisargik' => [['planet' => 'Sun', 'relations' => []]]],
        ]);
        foreach (['short-section', 'compact-section', 'lalkitab-section', 'maitri-section'] as $class) {
            self::assertStringContainsString('<section class="section ' . $class . '">', $html);
        }
        self::assertStringContainsString('.short-section + .section { page-break-before: auto;', $html);
        self::assertStringContainsString(
            '.section.maitri-section table tbody td { padding-left: 1.2mm; padding-right: 1.2mm; }',
            $html,
        );
        self::assertStringContainsString('body { color: var(--as-ink); font-size: 11.5pt; line-height: 1.8; }', $html);
    }
}
