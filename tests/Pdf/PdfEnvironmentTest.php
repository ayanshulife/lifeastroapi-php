<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Pdf;

use LifeAstroApi\Pdf\Js;
use LifeAstroApi\Pdf\Reports;
use LifeAstroApi\Pdf\Shared;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The HTML does not depend on the server: locale, time zone, php.ini limits or the size of a text. */
final class PdfEnvironmentTest extends TestCase
{
    private const DIR = __DIR__ . '/../fixtures/pdf';

    /** @return iterable<string, array{list<string>, string, array<string, string>}> */
    public static function environments(): iterable
    {
        yield 'German' => [['de_DE.ISO8859-1', 'de_DE.iso88591', 'de_DE.UTF-8'], 'America/Los_Angeles', []];
        yield 'Arabic' => [['ar_SA.UTF-8', 'ar_SA.utf8', 'ar_SA'], 'Asia/Riyadh', []];
        yield 'Turkish' => [['tr_TR.ISO8859-9', 'tr_TR.iso88599', 'tr_TR.UTF-8'], 'Pacific/Kiritimati', []];
        yield 'php.ini of an older server' => [['C'], 'Asia/Kolkata', [
            'serialize_precision' => '17',
            'precision' => '6',
            'pcre.backtrack_limit' => '100000',
        ]];
        yield 'no PCRE JIT' => [['C'], 'UTC', ['pcre.jit' => '0']];
    }

    /**
     * @param list<string> $locales Names of the same locale; where none is installed, the rest still runs.
     * @param array<string, string> $ini
     */
    #[DataProvider('environments')]
    public function testTheHtmlIsTheSame(array $locales, string $timeZone, array $ini): void
    {
        $cases = json_decode((string) file_get_contents(self::DIR . '/cases.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($cases);
        $zone = date_default_timezone_get();
        $encoding = mb_internal_encoding();
        $saved = [];
        try {
            foreach ($ini as $key => $value) {
                $before = ini_set($key, $value);
                if ($before !== false) {
                    $saved[$key] = $before;
                }
            }
            setlocale(LC_ALL, $locales);
            date_default_timezone_set($timeZone);
            mb_internal_encoding('ISO-8859-1');
            $differ = [];
            foreach ($cases as $case) {
                self::assertIsArray($case);
                self::assertIsString($case['id'] ?? null);
                self::assertIsString($case['fn'] ?? null);
                $render = [Reports::class, $case['fn']];
                self::assertTrue(\is_callable($render));
                $html = $render($case['data'] ?? [], $case['branding'] ?? null);
                if ($html !== file_get_contents(self::DIR . "/golden/{$case['id']}.html")) {
                    $differ[] = $case['id'];
                }
            }
            self::assertSame([], $differ);
            self::assertSame('19.076', Js::str(19.076));
            self::assertSame('7.3', Js::toFixed(7.25, 1));
        } finally {
            foreach ($saved as $key => $value) {
                ini_set($key, $value);
            }
            setlocale(LC_ALL, 'C');
            date_default_timezone_set($zone);
            mb_internal_encoding($encoding);
        }
    }

    /** About 1 MB each: what pcre.backtrack_limit (1,000,000 steps by default) used to cut short. */
    public function testVeryLongTextsAreCleanedLikeShortOnes(): void
    {
        $english = str_repeat('Saturn gives slow — steady results, and the native learns. ', 17000);
        self::assertSame(
            rtrim(str_repeat('Saturn gives slow, steady results, and you learns. ', 17000)),
            Shared::escBody($english),
        );

        // One sentence with no danda, which JavaScript's pattern strips whole.
        $clause = str_repeat('जातक को फल मिलते हैं, ', 17000) . 'इन तीन स्तरों पर देख कर फल है। बाकी';
        self::assertSame('बाकी', Shared::cleanNarrative($clause, 'hi'));

        $filler = 'यह कुंडली ' . str_repeat('क ', 250000) . 'तीन स्तरों पर ' . str_repeat('ख ', 100000)
            . 'शास्त्र है। बाकी';
        self::assertSame('बाकी', Shared::cleanNarrative($filler, 'hi'));

        $punjabi = str_repeat('ਤੁਸੀਂ ਮਿਹਨਤ ਨਾਲ ਫਲ ਪਾਉਂਦੇ ਹੋ। ', 12000);
        self::assertSame(rtrim($punjabi), Shared::escBody($punjabi, 'pa'));
    }

    public function testObjectKeysKeepTheJavaScriptOrder(): void
    {
        $map = ['b' => 1, '4294967295' => 2, '2147483648' => 3, '10' => 4, '2' => 5, 'a' => 6];
        self::assertSame(['2', '10', '2147483648', 'b', '4294967295', 'a'], Js::keys($map));
    }

    /** HTML rendering needs no browser, process, file or network. */
    public function testTheRenderersArePure(): void
    {
        $dir = \dirname(__DIR__, 2) . '/src/Pdf';
        $templates = glob($dir . '/Templates/*.php') ?: [];
        $files = [...$templates, "{$dir}/Js.php", "{$dir}/Shared.php", "{$dir}/Colors.php", "{$dir}/Locales.php"];
        self::assertGreaterThan(12, \count($files));
        $io = '/(?<![A-Za-z0-9_>:])(proc_open|exec|shell_exec|passthru|system|curl_\w+|fopen|fsockopen|file_\w+'
            . '|stream_\w+|readfile|unlink|mkdir|getenv)\s*\(/';
        foreach ($files as $file) {
            self::assertSame(0, preg_match($io, (string) file_get_contents($file), $m), basename($file));
        }
    }
}
