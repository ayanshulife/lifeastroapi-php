<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Pdf;

use LifeAstroApi\LifeAstro;
use LifeAstroApi\Http\TransportResponse;
use LifeAstroApi\Pdf\Reports;
use LifeAstroApi\Tests\Support\ChartCells;
use LifeAstroApi\Tests\Support\HtmlDiff;
use LifeAstroApi\Tests\Support\MockTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Byte parity with Node on the shared reference: full, untrimmed reports (3 people x 12 report
 * endpoints x 10 languages, plus branded cases: 432 in all).
 *
 * The reference lives outside this repository, in the folder named by LIFEASTRO_PDF_WORK (default
 * ../LifeAstroAPI/pdf_work). Without it the test is skipped, so CI runs on the committed goldens.
 * Each report goes through the SDK's own client first, as in an application.
 */
#[Group('deep')]
final class PdfDeepParityTest extends TestCase
{
    private const CASES = 432;

    private const METHODS = [
        'kundli-lite' => 'kundliLite',
        'kundli-detailed' => 'kundliDetailed',
        'kundli-brihad' => 'kundliBrihad',
        'match-making' => 'matchMaking',
        'dasha-analysis' => 'dashaAnalysis',
        'numerology' => 'numerology',
        'sade-sati' => 'sadeSati',
        'varshaphal' => 'varshaphal',
        'mangal-dosha' => 'mangalDosha',
        'horoscope-daily' => 'horoscopeDaily',
        'horoscope-weekly' => 'horoscopeWeekly',
        'horoscope-monthly' => 'horoscopeMonthly',
    ];

    private static function dir(): string
    {
        $env = getenv('LIFEASTRO_PDF_WORK');

        return \is_string($env) && $env !== '' ? $env : \dirname(__DIR__, 3) . '/LifeAstroAPI/pdf_work';
    }

    /** @return list<array<mixed>>|null Null when there is no reference on this machine. */
    private static function manifest(): ?array
    {
        $file = self::dir() . '/manifest.json';
        if (!is_file($file)) {
            return null;
        }
        $manifest = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertIsArray($manifest['cases'] ?? null);
        $cases = [];
        foreach ($manifest['cases'] as $case) {
            self::assertIsArray($case);
            $cases[] = $case;
        }

        return $cases;
    }

    private static function skipWithoutReference(): never
    {
        self::markTestSkipped('No pdf_work reference: set LIFEASTRO_PDF_WORK to run the deep parity test.');
    }

    public function testTheReferenceIsComplete(): void
    {
        $cases = self::manifest() ?? self::skipWithoutReference();
        self::assertCount(self::CASES, $cases);
        self::assertCount(self::CASES, self::distinct($cases, 'id'));
        self::assertCount(\count(Reports::RENDERERS), self::distinct($cases, 'renderer'));
        self::assertCount(10, self::distinct($cases, 'lang'));
    }

    /**
     * @param list<array<mixed>> $cases
     *
     * @return array<string, true>
     */
    private static function distinct(array $cases, string $key): array
    {
        $out = [];
        foreach ($cases as $case) {
            self::assertIsString($case[$key] ?? null);
            $out[$case[$key]] = true;
        }

        return $out;
    }

    /** @return iterable<string, array{array<mixed>|null}> */
    public static function cases(): iterable
    {
        $cases = self::manifest();
        if ($cases === null) {
            yield 'no reference' => [null];

            return;
        }
        foreach ($cases as $case) {
            self::assertIsString($case['id'] ?? null);
            yield $case['id'] => [$case];
        }
    }

    /** @param array<mixed>|null $case */
    #[DataProvider('cases')]
    public function testRendersTheSameBytesAsNode(?array $case): void
    {
        if ($case === null) {
            self::skipWithoutReference();
        }
        ['id' => $id, 'input' => $input, 'renderer' => $renderer, 'lang' => $lang, 'sha256' => $sha] = $case;
        self::assertIsString($id);
        self::assertIsString($input);
        self::assertIsString($renderer);
        self::assertIsString($lang);
        self::assertIsString($sha);
        $body = (string) file_get_contents(self::dir() . "/inputs/{$input}");
        $report = explode('.', $input)[1];
        $data = self::throughTheClient($body, self::METHODS[$report] ?? self::fail("unknown report {$report}"), $lang);

        $render = [Reports::class, "render{$renderer}Html"];
        self::assertTrue(\is_callable($render));
        $html = $render($data, $case['branding'] ?? null);
        self::assertIsString($html);
        if (hash('sha256', $html) !== $sha) {
            $expected = (string) file_get_contents(self::dir() . "/expected/{$id}.html");
            self::fail(HtmlDiff::firstDifference($id, $expected, $html));
        }
        $this->addToAssertionCount(1);
    }

    /** A person's charts are the same in every language: each one draws what the English report draws. */
    public function testEveryLanguageDrawsTheSamePlanetsInTheSameCells(): void
    {
        if (self::manifest() === null) {
            self::skipWithoutReference();
        }
        $english = glob(self::dir() . '/inputs/*.kundli-brihad.en.json') ?: [];
        self::assertCount(3, $english);
        foreach ($english as $file) {
            $expected = self::chartCells($file);
            self::assertGreaterThan(9 * 15, ChartCells::planets($expected), basename($file));
            foreach (['hi', 'mr', 'te', 'ta', 'kn', 'ml', 'gu', 'bn', 'pa'] as $lang) {
                $other = substr($file, 0, -\strlen('en.json')) . "{$lang}.json";
                self::assertSame($expected, self::chartCells($other), basename($other));
            }
        }
    }

    /** @return list<list<string>> */
    private static function chartCells(string $file): array
    {
        $report = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($report);

        return ChartCells::of(Reports::renderKundliBrihadHtml($report));
    }

    /** The body as `$client->reports-><method>()` returns it. */
    private static function throughTheClient(string $body, string $method, string $lang): mixed
    {
        $transport = new MockTransport(
            static fn (): TransportResponse => new TransportResponse(
                200,
                ['Content-Type' => 'application/json'],
                $body,
            ),
        );
        $client = new LifeAstro(apiKey: 'dv_live_test', baseUrl: 'https://api.test', transport: $transport);
        $person = [
            'date' => '1990-01-15',
            'time' => '10:30',
            'tz' => 'Asia/Kolkata',
            'lat' => 19.076,
            'lon' => 72.8777,
        ];
        $samples = $person + [
            'name' => 'Arjun Mehta',
            'fullName' => 'Arjun Mehta',
            'dob' => '1990-01-15',
            'birth' => $person,
            'boy' => $person,
            'girl' => $person,
            'year' => 2027,
            'month' => '2027-01',
            'rashi' => 'mesh',
            'lang' => $lang,
        ];
        $args = [];
        foreach ((new \ReflectionMethod($client->reports, $method))->getParameters() as $parameter) {
            $name = $parameter->getName();
            if ($parameter->isOptional() && $name !== 'lang') {
                continue;
            }
            $args[$name] = $samples[$name] ?? self::fail("{$method}: no sample for \${$name}");
        }
        $call = [$client->reports, $method];
        self::assertTrue(\is_callable($call));

        return $call(...$args);
    }
}
