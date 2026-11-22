<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Support;

/** A small xref-table PDF shaped like Chromium's, for the tests that need no browser. */
final class MiniPdf
{
    /**
     * @param int $pages Number of pages.
     * @param array<string, int> $links URI => the 1-based page its link annotation is on.
     * @param string $stream Data of one binary stream object, written before the pages.
     */
    public static function build(int $pages, array $links = [], string $stream = ''): string
    {
        $bodies = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => ''];
        $next = 3;
        if ($stream !== '') {
            $length = \strlen($stream);
            $bodies[$next++] = "<< /Length {$length} >>\nstream\n{$stream}\nendstream";
        }
        $annots = [];
        foreach ($links as $uri => $page) {
            $bodies[$next] = "<< /Subtype /Link /A << /S /URI /URI ({$uri}) >> >>";
            $annots[$page][] = "{$next} 0 R";
            $next++;
        }
        $kids = [];
        for ($i = 1; $i <= $pages; $i++) {
            $refs = isset($annots[$i]) ? ' /Annots [' . implode(' ', $annots[$i]) . ']' : '';
            $bodies[$next] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842]{$refs} >>";
            $kids[] = "{$next} 0 R";
            $next++;
        }
        $bodies[$next] = "<< /Title (Report) /Producer (\x80\x99\xFF) >>";
        $info = $next++;
        $bodies[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . "] /Count {$pages} >>";

        $pdf = "%PDF-1.4\n";
        $xref = "0000000000 65535 f \n";
        foreach ($bodies as $number => $body) {
            $xref .= sprintf("%010d 00000 n \n", \strlen($pdf));
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }
        $at = \strlen($pdf);

        return $pdf . "xref\n0 {$next}\n{$xref}"
            . "trailer\n<< /Size {$next} /Root 1 0 R /Info {$info} 0 R >>\nstartxref\n{$at}\n%%EOF\n";
    }
}
