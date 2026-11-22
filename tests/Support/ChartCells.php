<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Support;

/** Which planets a report's North Indian charts draw, and where, whatever the language of the labels. */
final class ChartCells
{
    /**
     * For each chart, its rows as "x,y,size: colours": every planet has a colour of its own, the
     * same in every language.
     *
     * @return list<list<string>>
     */
    public static function of(string $html): array
    {
        $charts = [];
        foreach (\array_slice(explode('<div class="north-chart"', $html), 1) as $chart) {
            $svg = substr($chart, 0, (int) strpos($chart, '</svg>'));
            $text = '/<text x="([^"]+)" y="([^"]+)" font-size="([^"]+)" font-weight="bold"[^>]*>(.*?)<\/text>/';
            preg_match_all($text, $svg, $found, PREG_SET_ORDER);
            $rows = [];
            foreach ($found as [, $x, $y, $size, $cells]) {
                preg_match_all('/<tspan fill="([^"]+)"/', $cells, $colours);
                $rows[] = "{$x},{$y},{$size}: " . implode(' ', $colours[1]);
            }
            $charts[] = $rows;
        }

        return $charts;
    }

    /**
     * @param list<list<string>> $charts As returned by {@see self::of()}.
     */
    public static function planets(array $charts): int
    {
        $count = 0;
        foreach ($charts as $rows) {
            foreach ($rows as $row) {
                $count += substr_count($row, '#');
            }
        }

        return $count;
    }
}
