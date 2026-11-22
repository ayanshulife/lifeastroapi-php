<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Pdf;

use LifeAstroApi\Pdf\Engine\PdfException;
use LifeAstroApi\Pdf\Engine\PdfOutline;
use LifeAstroApi\Tests\Support\MiniPdf;
use PHPUnit\Framework\TestCase;

/** The bookmark writer and the link reader, without a browser. */
final class PdfOutlineTest extends TestCase
{
    public function testWritesTheSameBytesAsNode(): void
    {
        $file = __DIR__ . '/../fixtures/pdf/brihad.json';
        $golden = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($golden);
        $o = $golden['outline'] ?? null;
        self::assertIsArray($o);
        self::assertIsString($o['pdf'] ?? null);
        self::assertIsString($o['result'] ?? null);
        self::assertIsArray($o['items'] ?? null);
        $items = [];
        foreach ($o['items'] as $item) {
            self::assertIsArray($item);
            self::assertIsString($item['title'] ?? null);
            self::assertIsInt($item['page'] ?? null);
            self::assertIsInt($item['level'] ?? null);
            $items[] = ['title' => $item['title'], 'page' => $item['page'], 'level' => $item['level']];
        }
        $out = PdfOutline::addOutline((string) base64_decode($o['pdf'], true), $items);
        self::assertSame($o['result'], base64_encode($out));
    }

    public function testKeepsTheOriginalBytesAndWritesCorrectOffsets(): void
    {
        $pdf = MiniPdf::build(3);
        self::assertSame($pdf, PdfOutline::addOutline($pdf, []));
        $out = PdfOutline::addOutline($pdf, [
            ['title' => 'ਭਾਗ 1', 'page' => 1, 'level' => 1],
            ['title' => 'A (B)', 'page' => 2, 'level' => 2],
        ]);
        self::assertSame($pdf, substr($out, 0, \strlen($pdf)));
        self::assertSame(3, PdfOutline::pageCount($out));
        $xref = substr($out, (int) strrpos($out, "\nxref\n") + 1);
        if (preg_match('/^xref\n1 1\n([0-9]{10})/', $xref, $m) !== 1) {
            self::fail('The appended xref does not start with the Catalog: ' . $xref);
        }
        self::assertStringStartsWith("1 0 obj\n", substr($out, (int) $m[1]));
        self::assertStringContainsString('/PageMode /UseOutlines', substr($out, (int) $m[1]));
    }

    /** A long report embeds megabytes of fonts; regexes over them hit pcre.backtrack_limit. */
    public function testReadsPastLargeBinaryStreams(): void
    {
        $stream = str_repeat("ab12 cd \0\xFF\r\n(", 300000) . ' 99 0 obj << /Type /Page >> endobj stream ';
        $pdf = MiniPdf::build(4, ['https://x.invalid/T0' => 2, 'https://x.invalid/T1' => 4], $stream);
        self::assertSame(4, PdfOutline::pageCount($pdf));
        self::assertSame(
            ['https://x.invalid/T0' => 2, 'https://x.invalid/T1' => 4],
            PdfOutline::linkTargetPages($pdf),
        );
        $out = PdfOutline::addOutline($pdf, [['title' => 'T', 'page' => 4, 'level' => 1]]);
        self::assertSame(4, PdfOutline::pageCount($out));
        self::assertStringContainsString('/Type /Outlines', substr($out, \strlen($pdf)));
    }

    /** A bare CR byte in a literal string reads as LF, which turned U+0Dxx titles into U+0Axx ones. */
    public function testTitlesKeepTheirScriptWhenAReaderReadsThemBack(): void
    {
        $titles = ['ഭാഗം 1: അടിസ്ഥാനം', 'ജന്മജാതക സംഗ്രഹം', 'ਭਾਗ 2: ਤੁਹਾਡਾ ਜੀਵਨ-ਦਰਸ਼ਨ', 'ഊ ਊ (a) \\'];
        $items = [];
        foreach ($titles as $title) {
            $items[] = ['title' => $title, 'page' => 1, 'level' => 1];
        }
        $pdf = MiniPdf::build(1);
        $appended = substr(PdfOutline::addOutline($pdf, $items), \strlen($pdf));

        preg_match_all('/\/Title \((.*?)\) \/Parent/s', $appended, $m);
        $read = [];
        foreach ($m[1] as $literal) {
            self::assertStringNotContainsString("\r", $literal);
            self::assertStringNotContainsString("\n", $literal);
            // As ISO 32000-1 (7.3.4.2) says a reader decodes a literal string.
            $bytes = preg_replace_callback(
                '/\\\\(.)|\r\n?/s',
                static fn (array $e): string => match ($e[0]) {
                    '\\r' => "\r",
                    '\\n', "\r", "\r\n" => "\n",
                    default => substr($e[0], 1),
                },
                $literal,
            );
            $read[] = mb_convert_encoding(substr((string) $bytes, 2), 'UTF-8', 'UTF-16BE');
        }
        self::assertSame($titles, $read);
    }

    public function testQpdfReadsMalayalamTitlesBack(): void
    {
        $qpdf = \DIRECTORY_SEPARATOR === '/' ? trim((string) shell_exec('command -v qpdf 2>/dev/null')) : '';
        if ($qpdf === '') {
            self::markTestSkipped('qpdf is not installed.');
        }
        $title = 'ഭാഗം 1: അടിസ്ഥാനം';
        $file = tempnam(sys_get_temp_dir(), 'lifeastro-test-');
        self::assertIsString($file);
        try {
            file_put_contents(
                $file,
                PdfOutline::addOutline(MiniPdf::build(1), [['title' => $title, 'page' => 1, 'level' => 1]]),
            );
            $json = shell_exec(escapeshellarg($qpdf) . ' --json --json-key=outlines ' . escapeshellarg($file));
            $read = json_decode((string) $json, true);
        } finally {
            unlink($file);
        }
        self::assertIsArray($read);
        $outlines = $read['outlines'] ?? null;
        self::assertIsArray($outlines);
        self::assertIsArray($outlines[0] ?? null);
        self::assertSame($title, $outlines[0]['title'] ?? null);
    }

    /** The trailer that is appended last is the one readers use, so it must name the document information. */
    public function testKeepsTheDocumentInformation(): void
    {
        $pdf = MiniPdf::build(2);
        self::assertSame(1, preg_match('/\/Info [0-9]+ 0 R/', $pdf, $info));
        $out = PdfOutline::addOutline($pdf, [['title' => 'T', 'page' => 1, 'level' => 1]]);
        self::assertStringContainsString($info[0] ?? '-', substr($out, (int) strrpos($out, 'trailer')));
    }

    /** 7 MB and 40,000 objects without a stream: searching for `stream` from each of them took 3 seconds. */
    public function testTheScanIsLinear(): void
    {
        $padding = str_repeat('p', 120);
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        for ($i = 3; $i < 40003; $i++) {
            $type = $i < 303 ? '/Type /Page' : '/Type /StructElem';
            $pdf .= "{$i} 0 obj\n<< {$type} /X ({$padding}) >>\nendobj\n";
        }
        $pdf .= "trailer\n<< /Root 1 0 R >>\nstartxref\n9\n%%EOF\n";
        $start = microtime(true);
        self::assertSame(300, PdfOutline::pageCount($pdf));
        self::assertLessThan(1.5, microtime(true) - $start);
    }

    public function testBytesThatAreNotAPdfThrow(): void
    {
        $this->expectException(PdfException::class);
        PdfOutline::pageCount('not a pdf');
    }
}
