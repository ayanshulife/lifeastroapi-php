<?php

declare(strict_types=1);

namespace LifeAstroApi\Pdf;

/**
 * Shared building blocks for the report -> HTML templates. A port of the Node.js SDK's
 * src/pdf/shared.ts; the output is byte-identical (tests/Pdf/PdfGoldenTest.php).
 *
 * @internal
 */
final class Shared
{
    /** How deep withoutNullItems() looks, as in Node. */
    private const MAX_DEPTH = 32;

    public const DEFAULT_PRIMARY = '#1a1a1a';
    public const DEFAULT_SECONDARY = '#666666';
    private const DEFAULT_FOOTER = 'Generated using LifeAstroAPI';

    /** A CSS colour value goes unescaped into a `:root` rule, so only this grammar is allowed. */
    private const SAFE_COLOR = '/^(#([0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})|[a-zA-Z]+'
        . '|(?:rgb|rgba|hsl|hsla)\([0-9.,%\/' . Js::SPACE . ']+\))$/uD';

    /** pcre.backtrack_limit for the second try of a replace on a very long text. */
    private const RETRY_BACKTRACK_LIMIT = '1000000000';

    private const ESC = ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&#39;'];

    /** The shared CSS skeleton of every report. */
    public const BASE_CSS = "
* { box-sizing: border-box; }
/* Form controls and headings do not always inherit font-family in print, so
   the Indic stack is set on them explicitly too. */
h1, h2, h3, h4, th, td, li, dt, dd, input, button { font-family: inherit; }
html, body {
  font-family: " . Locales::INDIC_FONT_STACK . ";
  color: #1a1a1a;
  font-size: 11pt;
  line-height: 1.45;
  margin: 0;
}
@page { size: A4; margin: 18mm 15mm 22mm 15mm; }
/* Print the brand colours (table headers, cards) as designed. Chromium does so
   with printBackground; the iOS and Android print engines drop backgrounds
   unless the page asks for exact colours. */
html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
h2 {
  color: var(--brand-primary);
  border-bottom: 2px solid var(--brand-primary);
  padding-bottom: 2mm;
  font-size: 16pt;
  margin-top: 6mm;
  padding-top: 2mm;
}
h3 { font-size: 12pt; margin: 4mm 0 2mm; padding-top: 2mm; }
/* The padding keeps tall Indic glyph tops inside the heading's own box: at a page break they used to print
   at the foot of the page before. A heading also never ends a page. */
h2, h3 { page-break-after: avoid; }
p { margin: 2mm 0; }
table { width: 100%; border-collapse: collapse; margin: 4mm 0; }
th, td { text-align: left; padding: 2mm 3mm; border-bottom: 1px solid #e5e5e5; vertical-align: top; }
th { background: var(--brand-primary); color: #fff; font-weight: 600; font-size: 10pt; }
.cover { page-break-after: always; text-align: center; padding: 40mm 0 0; }
.cover img.logo { max-height: 24mm; max-width: 60mm; margin-bottom: 8mm; }
.cover h1 { color: var(--brand-primary); font-size: 28pt; margin: 0 0 4mm; }
.cover .company { color: var(--brand-secondary); font-size: 14pt; margin-bottom: 16mm; }
.cover .subject { font-size: 16pt; margin-bottom: 4mm; }
.cover .meta { color: var(--brand-secondary); font-size: 11pt; }
.cover .generated { margin-top: 32mm; color: var(--brand-secondary); font-size: 9pt; }
.narrative-section { margin-top: 6mm; page-break-inside: avoid; }
.narrative-section .body { margin: 2mm 0; white-space: pre-wrap; }
.narrative-section ul { margin: 1mm 0 2mm 6mm; padding: 0; }
.narrative-section .citations { color: var(--brand-secondary); font-size: 9pt; font-style: italic; }
.cards { display: flex; gap: 4mm; margin: 4mm 0; flex-wrap: wrap; }
.card { flex: 1 1 0; min-width: 40mm; border: 1px solid #e5e5e5; border-radius: 2mm; padding: 3mm; }
.card .label { color: var(--brand-secondary); font-size: 9pt; text-transform: uppercase; letter-spacing: .04em; }
.card .value { font-size: 14pt; color: var(--brand-primary); font-weight: 600; margin-top: 1mm; }
/* On screen the footer is an ordinary block after the content. In print it
   is hidden and the same text is drawn in the page's bottom margin instead
   (see footerCss): a position:fixed footer is laid out against the page
   CONTENT box, so it prints on top of the last lines of body text. */
footer {
  text-align: center; color: var(--brand-secondary); font-size: 8pt;
  margin-top: 10mm;
}
@media print { footer { display: none; } }
/* Telugu and Kannada stack vowel signs and conjuncts above and below the
   line and Tamil has tall marks too, so their lines get a little more height
   (Devanagari keeps the 1.45 it was tuned for). Letter-spacing and uppercase are Latin
   typography; spacing splits Indic clusters apart, so drop it.
   :where() keeps the specificity of a plain \"body\" rule, so a report's own
   body line-height (Brihad sets 1.8) still wins. */
:where(html:lang(te), html:lang(ta), html:lang(kn), html:lang(ml)) body { line-height: 1.6; }
:where(html:lang(hi), html:lang(mr), html:lang(te), html:lang(ta), html:lang(kn), html:lang(ml), "
        . "html:lang(gu), html:lang(bn), html:lang(pa)) * { letter-spacing: normal !important; }
";

    /** The names every JavaScript object has (`Object.prototype`): as a locale, none of them is a language. */
    private const OBJECT_PROTOTYPE_NAMES = [
        'constructor', '__defineGetter__', '__defineSetter__', 'hasOwnProperty', '__lookupGetter__',
        '__lookupSetter__', 'isPrototypeOf', 'propertyIsEnumerable', 'toString', 'valueOf', '__proto__',
        'toLocaleString',
    ];

    private function __construct()
    {
    }

    /**
     * Merge caller branding over the branding embedded in the report JSON, then apply defaults.
     * Caller fields win one by one.
     *
     * @return array{companyName: string, logoUrl: string, primaryColor: string, secondaryColor: string,
     *     footerText: string, watermarkText: string}
     */
    public static function resolveBranding(mixed $raw, ?Branding $override): array
    {
        $r = Js::map($raw);
        $rawStr = static fn (string $key): ?string => isset($r[$key]) && \is_string($r[$key]) ? $r[$key] : null;

        return [
            'companyName' => self::firstNonEmpty($override?->companyName, $rawStr('CompanyName')),
            'logoUrl' => self::safeUrl(self::firstNonEmpty($override?->logoUrl, $rawStr('LogoURL'))),
            'primaryColor' => self::safeColor(
                self::firstNonEmpty($override?->primaryColor, $rawStr('PrimaryColor')),
                self::DEFAULT_PRIMARY,
            ),
            'secondaryColor' => self::safeColor(
                self::firstNonEmpty($override?->secondaryColor, $rawStr('SecondaryColor')),
                self::DEFAULT_SECONDARY,
            ),
            'footerText' => self::firstNonEmpty($override?->footerText, $rawStr('FooterText'), self::DEFAULT_FOOTER),
            'watermarkText' => self::firstNonEmpty($override?->watermarkText, $rawStr('WatermarkText')),
        ];
    }

    public static function firstNonEmpty(?string ...$values): string
    {
        foreach ($values as $v) {
            if ($v !== null && Js::trim($v) !== '') {
                return $v;
            }
        }

        return '';
    }

    private static function safeColor(string $value, string $fallback): string
    {
        $v = Js::trim($value);

        return preg_match(self::SAFE_COLOR, $v) === 1 ? $v : $fallback;
    }

    /** Only http(s), `data:image/...` and relative logo URLs are kept; a protocol-relative one becomes https. */
    private static function safeUrl(string $value): string
    {
        $v = Js::trim($value);
        if ($v === '') {
            return '';
        }
        // The PDF is printed from about:blank, where "//cdn/logo.png" has no scheme to borrow.
        if (str_starts_with($v, '//')) {
            return 'https:' . $v;
        }
        // Spelt out instead of `/i`, which follows the process's setlocale() for a byte pattern.
        if (preg_match('/^([A-Za-z][A-Za-z0-9+.-]*):/', $v, $m) !== 1) {
            return $v;
        }
        $scheme = strtolower($m[1]);
        if ($scheme === 'http' || $scheme === 'https') {
            return $v;
        }

        return preg_match('/^data:image\//iu', $v) === 1 ? $v : '';
    }

    /** Escape a value for a CSS string literal (`content: "..."`). */
    public static function cssString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        $s = (string) preg_replace_callback(
            '/[\\\\"<>]/',
            static fn (array $m): string => '\\' . dechex(\ord($m[0])) . ' ',
            Js::str($value),
        );

        return self::replace('/[\x{0000}-\x{001F}\x{2028}\x{2029}]/u', ' ', $s);
    }

    /**
     * Strip "AI-tell" punctuation (em / en dash, arrows) in favour of a comma, and tidy the
     * artefacts that leaves.
     */
    public static function humanize(string $text): string
    {
        $t = Js::trim($text);
        if ($t === '—' || $t === '–') {
            return $text;
        }
        $s = self::replace('/\s*(?:⟶|⇒|→|->|=>)\s*/u', ', ', $text);
        // JS `(\S)\s*[—–]\s*(\S)`. There `\S` is one UTF-16 unit, so of an emoji after a dash only the
        // first half is used up and the next match may start on it: here it is not used up at all.
        $s = self::replace('/(\S)\s*[—–]\s*(?:(?=[\x{10000}-\x{10FFFF}])|(\S))/u', '$1, $2', $s);
        $s = self::replace('/(\S)\s*[—–]\s*$/uD', '$1', $s);
        $s = self::replace('/^\s*[—–]\s*(\S)/u', '$1', $s);

        $s = self::replace('/\s+,/u', ',', $s);
        $s = self::replace('/,\s*,+/u', ', ', $s);
        $s = self::replace('/,\s*([।.!?])/u', '$1', $s);
        $s = self::replace('/([(\[])\s*,\s*/u', '$1', $s);
        $s = self::replace('/\s*,\s*([)\]])/u', '$1', $s);
        $s = self::replace('/^\s*,\s*/u', '', $s, 1);

        return self::replace('/,\s*$/uD', '', $s, 1);
    }

    /**
     * Make an authored narrative body read as a warm, second-person reading: drop the repeated
     * "three levels" filler paragraph and turn "the native" / "जातक" into "you" / "आप".
     */
    public static function cleanNarrative(string $text, string $locale = 'en'): string
    {
        $s = $text;
        // As in Node, each pattern runs only on a text that has its pivot words.
        if (preg_match(Js::pattern('/तीन\s*स्तर/u'), $s) === 1) {
            $s = self::replace(
                '/(?:वैदिक\s*ज्योतिष|यह\s*कुंडली|यह\s*स्थिति|शास्त्र)[^।]*?तीन\s*स्तर(?:ों|ां)[\s\S]*?'
                . '(?:शास्त्र\s*है।|शास्त्र\s*आहे\.?|दिशा\s*देने[^।]*।)/u',
                '',
                $s,
            );
            // JS `[^।]*इन...`, tried only where a sentence starts (or the search resumes): the same
            // matches, without the quadratic scan that hits pcre.backtrack_limit on a long text.
            $s = self::replace('/(?:\G|(?<=।))[^।]*इन\s*तीन\s*स्तर(?:ों|ां)[\s\S]*?देख[^।]*।/u', '', $s);
        }
        if (str_contains($s, 'three levels')) {
            $s = self::replace(
                '/(In Vedic astrology[^.]*three levels[\s\S]*?(?:guidance\.|direction to life\.))/u',
                '',
                $s,
            );
        }

        if ($locale === 'hi') {
            foreach (
                [
                    '/जातक\s*की/u' => 'आपकी',
                    '/जातक\s*को/u' => 'आपको',
                    '/जातक\s*के/u' => 'आपके',
                    '/जातक\s*का/u' => 'आपका',
                    '/जातक\s*में/u' => 'आपमें',
                    '/जातक\s*पर/u' => 'आप पर',
                    '/जातक\s*स्वयं/u' => 'आप स्वयं',
                    '/जातक/u' => 'आप',
                ] as $re => $to
            ) {
                $s = self::replace($re, $to, $s);
            }
        } elseif ($locale === 'mr') {
            $s = str_replace(
                ['जातकाच्या', 'जातकाला', 'जातकाचे', 'जातकाचा', 'जातक'],
                ['तुमच्या', 'तुम्हाला', 'तुमचे', 'तुमचा', 'तुम्ही'],
                $s,
            );
        } elseif (\in_array($locale, Locales::SOUTH_LOCALES, true)) {
            // Deliberately no rewrite: these locales carry the person in the verb ending, and the
            // corpus already writes them in the second person.
        } else {
            $b = Js::WB;
            foreach (
                [
                    "/{$b}the native's{$b}/u" => 'your',
                    "/{$b}The native's{$b}/u" => 'Your',
                    "/{$b}the native{$b}/u" => 'you',
                    "/{$b}The native{$b}/u" => 'You',
                    "/{$b}native's{$b}/u" => 'your',
                    "/{$b}native{$b}/u" => 'you',
                ] as $re => $to
            ) {
                $s = self::replace($re, $to, $s);
            }
        }

        $s = self::replace('/\n{3,}/u', "\n\n", $s);
        $s = self::replace('/[ \t]+\n/u', "\n", $s);

        return Js::trim($s);
    }

    /**
     * JS `s.replace(re, to)` for a pattern written with JS `\s` / `\S`. When PCRE gives up on a very
     * long text (pcre.backtrack_limit, the JIT stack), it runs again without JIT and with a higher
     * limit for that one call, so the result does not depend on the server's PCRE settings. A text
     * that is not valid UTF-8 is returned as it is, never lost.
     */
    private static function replace(string $pattern, string $replacement, string $subject, int $limit = -1): string
    {
        $re = Js::pattern($pattern);
        $out = preg_replace($re, $replacement, $subject, $limit);
        if ($out !== null) {
            return $out;
        }
        if (preg_last_error() === PREG_BAD_UTF8_ERROR) {
            return $subject;
        }
        $setting = 'pcre.backtrack_limit';
        $before = \function_exists('ini_set') ? @ini_set($setting, self::RETRY_BACKTRACK_LIMIT) : false;
        try {
            return preg_replace('/(*NO_JIT)' . substr($re, 1), $replacement, $subject, $limit) ?? $subject;
        } finally {
            if ($before !== false) {
                ini_set($setting, $before);
            }
        }
    }

    /** HTML-escape a value (after humanizing). null -> ''. */
    public static function esc(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        return strtr(self::humanize(Js::str($value)), self::ESC);
    }

    /** HTML-escape a narrative body: clean the tone first (locale-aware), then esc. */
    public static function escBody(mixed $value, string $locale = 'en'): string
    {
        if ($value === null) {
            return '';
        }

        return self::esc(self::cleanNarrative(Js::str($value), $locale));
    }

    /** Join a list of strings with a separator, escaping each. */
    public static function escList(mixed $items, string $sep = '; '): string
    {
        if (!Js::isList($items)) {
            return '';
        }

        return implode($sep, array_map(static fn (mixed $i): string => self::esc($i), Js::list($items)));
    }

    /**
     * The report without a null inside any list, as Node renders it. A null among plain values
     * becomes '' (it prints the same and the places of the others hold); any other null item is
     * dropped. The caller's array is never edited, also where it holds references.
     *
     * @param array<string, mixed> $report
     *
     * @return array<string, mixed>
     */
    public static function withoutNullItems(array $report): array
    {
        $out = [];
        foreach ($report as $key => $value) {
            $out[$key] = self::withoutNulls($value, 1);
        }

        return $out;
    }

    private static function withoutNulls(mixed $value, int $depth): mixed
    {
        if (!\is_array($value) || $depth > self::MAX_DEPTH) {
            return $value;
        }
        $items = $value;
        if (array_is_list($value) && \in_array(null, $value, true)) {
            $present = array_values(array_filter($value, static fn (mixed $x): bool => $x !== null));
            $plain = $present !== [];
            foreach ($present as $x) {
                $plain = $plain && \is_scalar($x);
            }
            $items = $plain ? array_map(static fn (mixed $x): mixed => $x ?? '', $value) : $present;
        }
        $copy = null;
        foreach ($items as $key => $item) {
            $next = self::withoutNulls($item, $depth + 1);
            if ($next !== $item) {
                // A fresh array: writing into a copy would write through the caller's references.
                $copy ??= array_map(static fn (mixed $x): mixed => $x, $items);
                $copy[$key] = $next;
            }
        }

        return $copy ?? $items;
    }

    /**
     * A list joined for print; a lone string or number as it is, so a malformed report cannot stop
     * the PDF. The caller escapes. (Node's `listOf` is {@see Js::list()}.)
     */
    public static function listText(mixed $value): string
    {
        if (Js::isList($value)) {
            return implode(', ', array_map(
                static fn (mixed $e): string => $e === null ? '' : Js::str($e),
                Js::list($value),
            ));
        }

        return \is_string($value) || Js::isNum($value) ? Js::str($value) : '';
    }

    /** A value, or a dash when it is empty. */
    public static function orDash(mixed $value): string
    {
        $s = self::esc($value);

        return $s === '' ? '—' : $s;
    }

    /**
     * Watermark size in points: up to 80, smaller for a long word or a long line, so it is not cut
     * at the page edge. Counted in code points.
     */
    private static function watermarkSize(string $text): int
    {
        $t = Js::trim($text);
        $words = preg_split(Js::pattern('/\s+/u'), $t);
        $longestWord = 1;
        foreach ($words === false ? [$t] : $words as $word) {
            $longestWord = max($longestWord, mb_strlen($word, 'UTF-8'));
        }
        $total = max(1, mb_strlen($t, 'UTF-8'));

        return max(10, min(80, intdiv(620, $longestWord), (int) floor(sqrt(80000 / $total))));
    }

    /** @param array{watermarkText: string} $b */
    private static function watermarkCss(array $b): string
    {
        if ($b['watermarkText'] === '') {
            return '';
        }

        return '
body::before {
  content: "' . self::cssString($b['watermarkText']) . '";
  position: fixed; top: 50%; left: 5%; right: 5%;
  transform: translateY(-50%) rotate(-30deg);
  text-align: center; line-height: 1.2; overflow-wrap: anywhere;
  font-size: ' . self::watermarkSize($b['watermarkText']) . 'pt; color: rgba(0,0,0,0.06); font-weight: 700;
  pointer-events: none; z-index: 0;
}';
    }

    /** @param array{footerText: string, secondaryColor: string} $b */
    private static function footerCss(array $b): string
    {
        if ($b['footerText'] === '') {
            return '';
        }

        return '
@page {
  @bottom-center {
    content: "' . self::cssString($b['footerText']) . '";
    font-family: ' . Locales::INDIC_FONT_STACK . ';
    font-size: 8pt;
    color: ' . Colors::printableColor($b['secondaryColor'], self::DEFAULT_SECONDARY) . ';
  }
}';
    }

    /** HTML-escape a value that must stay as written: a URL, the caller's branding text (no humanizing). */
    public static function escAttr(string $value): string
    {
        return strtr($value, self::ESC);
    }

    /** CSS without its comments: those are notes for maintainers, not for the customer's HTML. */
    private static function stripCssComments(string $css): string
    {
        return self::replace('/\/\*[\s\S]*?\*\//', '', $css);
    }

    /**
     * The logo + company-name block for a cover page.
     *
     * @param array{logoUrl: string, companyName: string} $b
     */
    public static function coverBrandingHtml(array $b): string
    {
        $html = '';
        if ($b['logoUrl'] !== '') {
            $html .= '<img src="' . self::escAttr($b['logoUrl']) . '" alt="" class="logo">';
        }
        if ($b['companyName'] !== '') {
            $html .= '<div class="company">' . self::escAttr($b['companyName']) . '</div>';
        }

        return $html;
    }

    /**
     * The footer line shown after the content on screen (print uses the page-margin footer).
     *
     * @param array{footerText: string} $b
     */
    public static function footerHtml(array $b): string
    {
        return $b['footerText'] !== '' ? '<footer>' . self::escAttr($b['footerText']) . '</footer>' : '';
    }

    /**
     * Wrap a report body in a complete, self-contained HTML document.
     *
     * @param array{companyName: string, logoUrl: string, primaryColor: string, secondaryColor: string,
     *     footerText: string, watermarkText: string} $branding
     */
    public static function layoutDocument(
        string $title,
        array $branding,
        string $bodyHtml,
        ?string $lang = 'en',
        string $extraCss = '',
        bool $pageFooter = true,
    ): string {
        $langAttr = self::esc($lang ?? 'en');
        $primary = Colors::printableColor($branding['primaryColor'], self::DEFAULT_PRIMARY);
        $secondary = Colors::printableColor($branding['secondaryColor'], self::DEFAULT_SECONDARY);

        return '<!doctype html>
<html lang="' . ($langAttr !== '' ? $langAttr : 'en') . '">
<head>
<meta charset="utf-8">
<title>' . self::esc($title) . '</title>
<style>
:root { --brand-primary: ' . $primary . '; --brand-secondary: ' . $secondary . '; }
' . self::stripCssComments(self::BASE_CSS) . '
' . self::watermarkCss($branding) . '
' . ($pageFooter ? self::footerCss($branding) : '') . '
' . self::stripCssComments($extraCss) . '
</style>
</head>
<body>
' . $bodyHtml . '
' . self::footerHtml($branding) . '
</body>
</html>';
    }

    /** Render a list of authored narrative sections (heading + body + bullets + citations). */
    public static function narrativeSectionsHtml(mixed $sections, string $sourcesLabel = 'Sources'): string
    {
        if (!Js::nonEmptyList($sections)) {
            return '';
        }
        $out = [];
        foreach (Js::list($sections) as $section) {
            $s = Js::map($section);
            $bullets = Js::nonEmptyList($s['Bullets'] ?? null)
                ? '<ul>' . implode('', array_map(
                    static fn (mixed $b): string => '<li>' . self::esc($b) . '</li>',
                    Js::list($s['Bullets']),
                )) . '</ul>'
                : '';
            $cites = Js::nonEmptyList($s['Citations'] ?? null)
                ? '<div class="citations">' . self::esc($sourcesLabel) . ': ' . self::escList($s['Citations'])
                    . '</div>'
                : '';
            $out[] = '<div class="narrative-section"><h3>' . self::esc($s['Heading'] ?? null)
                . '</h3><div class="body">'
                . self::esc($s['Body'] ?? null) . '</div>' . $bullets . $cites . '</div>';
        }

        return implode("\n", $out);
    }

    /**
     * Node's `safeLocale`: a report's locale, unless it is a name such as "toString", which renders
     * English (with lang="en").
     */
    public static function safeLocale(mixed $value): mixed
    {
        return \is_string($value) && \in_array($value, self::OBJECT_PROTOTYPE_NAMES, true) ? 'en' : $value;
    }

    /**
     * The report with {@see self::safeLocale()} applied, as each Node renderer does on entry.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function withSafeLocale(array $data, string $key = 'Locale'): array
    {
        if (isset($data[$key])) {
            $data[$key] = self::safeLocale($data[$key]);
        }

        return $data;
    }

    /**
     * A localized label lookup over a per-locale table, falling back to English.
     *
     * @param array<string, array<string, string>> $labels
     *
     * @return \Closure(string): string
     */
    public static function makeLabeler(array $labels, mixed $locale): \Closure
    {
        $loc = \is_string($locale) && $locale !== '' && isset($labels[$locale]) ? $locale : 'en';
        $table = $labels[$loc] ?? $labels['en'] ?? [];
        $fallback = $labels['en'] ?? [];

        return static fn (string $key): string => $table[$key] ?? $fallback[$key] ?? '';
    }
}
