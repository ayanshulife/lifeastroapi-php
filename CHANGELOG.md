# Changelog

## 1.4.0

- Kundli Facts supports complete divisional charts with `include=varga_charts` and
  `vargas=D9,D10`. Set the optional `reference` to `lagna`, `moon`, `sun`, or
  `karakamsha`. Requests that omit the new option retain the existing default.

## 1.3.0 (2026-11-29)

Aspect strength in degrees, dignity in every divisional chart, and charts from the Moon, the Sun or the Karakamsha.
Nothing changes for code written against 1.2.0 with named arguments.

- `chart->divisional()` and `chart->navamsa()` take `reference`: `'lagna'` (default), `'moon'` (Chandra kundli),
  `'sun'` (Surya kundli) or `'karakamsha'` (the Atmakaraka's navamsa sign; with D1 the Karakamsha chakra, with D9
  the Swamsha chakra). Houses are counted from that sign.
- Positional calls: the new optional `reference` argument sits just before `lang`. Calls with named arguments, as
  the README recommends, need no change.
- PDF reports: every North-Indian chart in the Brihad Kundli marks each planet with `*` retrograde, `^` combust,
  `□` vargottama, `↑` exalted and `↓` debilitated, with a one-line legend under the chart in the report language
  (all 10 languages). The flags come from the API report data (`combust`, `vargottama`, `dignity`).

Results from the API (server side, so every SDK version gets them):

- Corrected: in `/v1/chart/astro-details`, `birth_panchang.vara` (with `vara_index` and `vara_lord`) is now the Vedic
  weekday, which runs from sunrise to sunrise. A birth after midnight and before sunrise now gets the previous day's
  vara. New `civil_vara` and `civil_vara_index` keep the calendar weekday; `sunrise_local` and `ishtakaal` (ghati,
  pal, vipal and decimal `ghatikas`, time from that sunrise to birth) are added.
- Corrected: Shadbala Drik Bala and the drishti part of Bhava Bala now use the aspect strength by degrees (sphuta
  drishti, Brihat Parashara Hora Shastra 26 and 27.19, 27.29) instead of counting by house; `shadbala_version` is
  `v3_bphs`. Shadbala totals of a chart can move by up to about half a rupa.
- Corrected: `avakhada.tatva` is the element of the janma rashi (Agni, Prithvi, Vayu, Jal), as shown in the
  avakhada chakra. It came from a per-nakshatra table before.
- Corrected: sidereal positions use the true ayanamsa (mean ayanamsa plus nutation), as Swiss Ephemeris' sidereal
  mode does. Every sidereal longitude moves by up to about 17 arc-seconds; `ayanamsa_value` changes by the same
  amount, dasha dates by about a day, sankranti times by a few minutes.
- `/v1/chart/divisional/{varga}` returns the chart symbols for each planet: `is_retro` (Rahu and Ketu always),
  `is_combust` (as `/v1/chart/combustion`) and `is_vargottama` (same sign in D1 and D9). With `dignity` this is
  everything a chart needs to mark vakri, ast, vargottama, uchcha and neecha.
- `chart->aspects()` returns `planet_aspects`: for each graha (Sun to Saturn) and every other planet, Rahu and Ketu
  included, the `angle` in degrees and the sphuta drishti strength as `virupa` (0 to 60) and `strength_pct`,
  with the special aspects of Mars, Jupiter and Saturn (Brihat Parashara Hora Shastra, chapter 26).
- `chart->divisional()` returns `dignity` for each planet (exalted, debilitated, own_sign, friend, neutral, enemy;
  in a varga it is judged by sign alone, for D1 it matches `chart->dignity()`), and `reference`, `reference_sign`,
  `lagna_house` for the chart. With `reference: 'karakamsha'` it also returns `atmakaraka`.

## 1.2.0 (2026-11-28)

More control over the Western time-lord methods. Nothing changes for code written against 1.1.0.

- `western->firdaria()` takes `diurnal`. Night births follow their own Firdaria order (Moon, Saturn, Jupiter, Mars,
  Sun, Venus, Mercury, then the nodes), so pass `diurnal: false` for a night birth. Without it the day order is
  used, as before. `includeAllMajors` lists every major period of the life.
- `western->zodiacalReleasing` fortune and spirit take `includeAllL1` to list every Level 1 period. Spirit also takes
  `fortuneSign`, so `is_angular` is counted from the Lot of Fortune.

Results from the API (server side, so every SDK version gets them):

- Zodiacal Releasing follows Valens: each sign has its own period (Capricorn 27 years, Aquarius 30), years are
  360 days, `is_lb_peak` marks a period that begins with the Loosing of the Bond and `is_angular` is counted from
  Fortune. New fields `start_utc`, `end_utc` and `fortune_sign`.
- Firdaria sub-periods run in descending Chaldean order, and night births follow Abu Ma'shar's order.
- Muhurta `warnings` is always a list, `[]` when there are none.
- `muhurta->panchakaRahita()` returns `dosha_type` ("Panchaka" in the requested language) while Panchaka applies.

## 1.1.0 (2026-11-28)

New methods. Nothing changes for code written against 1.0.0 with named arguments.

- `dasha->ashtottari()`: the full Ashtottari dasha (108-year cycle of 8 lords) with the balance at birth and whether
  the chart meets the classical conditions. Arguments `depth` (1-3), `scheme` (`28` default or `27`) and `antarStart`
  (`'maha_lord'` default or `'next_lord'`). 10 credits.
- `dasha->ashtottariCurrent()`: the Ashtottari mahadasha and antardasha running now, or at `at`. Same arguments.
  10 credits.
- `chart->arudhaPadas()`: the twelve arudha padas (A1 to A12, with AL and UL) and how each was counted. Arguments
  `exception` (`'parashari'` default or `'none'`), `scorpioLord` (`'mars'` or `'ketu'`) and `aquariusLord`
  (`'saturn'` or `'rahu'`). 10 credits.
- `chart->upapada()`: the Upapada Lagna with its lord, the planets in it and the planets that aspect it. Same
  arguments as `chart->arudhaPadas()`. 10 credits.
- `chart->argala()`: argala and its obstruction on every house, or on one `house`. Arguments `includeEighth`,
  `nodeReversal` (`'ketu'` default, `'rahu_ketu'` or `'none'`) and `vipareetaMinMalefics` (default 3). 10 credits.
- `muhurta->vahan()`: score a moment for buying a vehicle or its first use. 20 credits.
- `muhurta->bhoomiPujan()`: score a moment for ground-breaking or laying a foundation. 20 credits.
- `muhurta->upanayan()`: score a moment for the sacred thread ceremony. 20 credits.
- `muhurta->annaprashan()`: score a moment for a child's first solid food. Optional `birthDate` and `sex` add a note
  on the child's age. 20 credits.
- `muhurta->vidyarambh()`: score a moment for a child's first letters. Optional `birthDate` adds an age note.
  20 credits.
- `muhurta->karnavedha()`: score a moment for ear piercing. Optional `birthDate` adds an age note. 20 credits.

Changes to existing methods (all optional, nothing to change in your code):

- `muhurta->bestTime()` takes the purposes `'vyapar'`, `'yatra'`, `'vahan'` and `'bhoomi_pujan'`, next to
  `'general'`, `'vivah'`, `'graha_pravesh'` and `'naamkaran'`, and a new `direction` argument (N, NE, E, SE, S, SW,
  W, NW) for `'yatra'`.
- `muhurta->yatra()` takes a `direction` argument. When you leave it out, the API no longer assumes travel to the
  East: there is then no direction check.
- Every muhurta score now has `prohibited_by` in its `result`: the classical prohibitions that apply, as English ids
  such as `Bhadra`, `GuruShukraAsta` or `AdhikaMasa`. When the list is not empty, `grade` is `inauspicious` and
  `is_acceptable` is false. `muhurta->bestTime()` never returns a window under a prohibition, so it can return fewer
  windows than `topN`.
- `muhurta->upanayan()`, `muhurta->annaprashan()`, `muhurta->vidyarambh()` and `muhurta->karnavedha()` also return
  `result.notes`: information such as the child's age by tradition or a festival on that day. Notes never change the
  score.
- Positional calls: the new optional `direction` argument of `muhurta->bestTime()` and `muhurta->yatra()` sits just
  before `lang`. Calls with named arguments, as the README recommends, need no change.

## 1.0.0 (2026-11-27)

This is the first stable release. From 1.0.0 on, a change that needs a code change on your side only comes with a
new major version.

0.6.0 reported `0.5.0` in the `User-Agent` header; 1.0.0 reports its own version.

New:

- The API key is trimmed of spaces and line breaks around it, so a key read from a file or a quoted `.env` value
  works as it is. A key that is only whitespace is reported as missing.
- A reply that is not JSON did not come from the API: a proxy, firewall or CDN in between answered, usually with an
  HTML page. It now throws the exception of its HTTP status with error code `non_json_response`; the message gives
  the status and the start of the body.
- README: the `require 'vendor/autoload.php'` line for plain PHP, the `non_json_response` error, and how to fix
  `SSL certificate problem: unable to get local issuer certificate` on Windows.

Changes that may need a code change:

- A 200 reply with a body that is not JSON now throws instead of returning the text.
  Before: `$text = $client->request($path);` gave you the body as a string.
  Now: `catch (LifeAstroException $e) { if ($e->getErrorCode() === 'non_json_response') { /* ... */ } }`
- `numerology->full()` requires `dob`. The API always required it.
  Before: `$client->numerology->full(name: 'Arjun Mehta');` was accepted by the SDK and the API answered 400.
  Now: `$client->numerology->full(dob: '1990-01-15', name: 'Arjun Mehta');`
- **Positional calls of `numerology->full()`: the order changed.** `$dob` is now the first parameter, before `$name`
  (PHP puts a required parameter before the optional ones). A positional call with the old order still runs but sends
  the name as the date of birth, so change it. Calls with named arguments need no change.
  Before: `$client->numerology->full('Arjun Mehta', '1990-01-15');`
  Now: `$client->numerology->full('1990-01-15', 'Arjun Mehta');` or, better, the named form above.

## 0.5.0 (2026-11-22)

- Punjabi (`Lang::Pa`) is now a complete language: readings, horoscopes, reports and the PDF reports.
  `Lang::Pa->isComplete()` is now true.
- Numbers in query strings no longer depend on the server's `serialize_precision` setting.

PDF reports (the same templates as the Node.js SDK 0.14.0, with byte-identical HTML):

- Punjabi in Gurmukhi in all ten reports: labels, charts, table of contents and bookmarks.
- Marathi Brihad kundli: the navamsa and divisional charts show all nine planets (Mars, Jupiter, Saturn, Rahu
  and Ketu were left out).
- Brihad bookmarks keep Malayalam script, the PDF keeps its title, and the hidden page markers are no longer in
  the PDF's text. The table of contents and bookmarks also work when the PDF embeds megabytes of fonts or images.
- Brihad follows your brand colours, or the report's: headings, banners, table heads, contents, charts, header
  and footer. The API's default colours keep the saffron design.
- Brihad prints `watermarkText` on every page, behind the content. In every report a long watermark is sized
  to stay on the page.
- In every report a colour too pale to read prints as a darker shade of itself, a word that is not a colour
  falls back to the default, and the footer takes every colour format the headings take.
- Company and footer text print as written. A logo URL is never reworded, and `//host/logo.png` is fetched
  over HTTPS.
- Print options work on the report templates: `margin` (side by side), `format`, `landscape`,
  `printBackground: false` and a `footerTemplate` of yours in place of the report's footer line.
  Without backgrounds no block is painted over, so the watermark stays whole.
  **Changed behaviour:** `margin`, `landscape` or a `format` other than A4 now also win over `@page` in your own
  HTML given to `htmlToPdf()` (`preferCssPageSize: true` keeps the CSS size). The options travel to every engine
  as a `<style>` after the HTML.
- `kundliBrihadPdf()` takes your `headerTemplate`, `footerTemplate` and margins side by side.
  **Changed behaviour:** `displayHeaderFooter: false` now turns its header and footer off. The argument is
  nullable (unset means on for Brihad, off elsewhere); the property still reads as a bool.
- Brihad pages: Part 1 starts on a page of its own after the contents and keeps its planet table on it, very
  short sections share a page, a section's last lines no longer get a page of their own, the contents take
  fewer pages, and the running header and footer print in a sans-serif face.
- The English and Malayalam Brihad print at full size. A wide friendship table made Chrome shrink the whole
  report to about 91%, so their text is now larger and those two reports are longer.
- Cleaner pages in every report: no cut-off letter tops at the foot of a page, no heading alone at the end of a
  page, long dasha level names keep clear of the planet name, and Gujarati, Bengali and Punjabi text is no
  longer letter-spaced.
- North Indian charts lay out 1 to 9 planets by the shape of the cell, inside it and clear of the sign number.
- Numerology prints the person's name and shows each label above its own value.
- Varshaphal prints the solar return readably: local time when the report has `SolarReturnLocal`, else UTC.
- Match making says 36 guna in hi, mr, gu, bn and pa, and the column headings line up with the numbers.
- Mangal Dosha leaves out the "Mars in House(s)" row when there is no dosha, instead of printing a dash.
- The English Brihad prints "Temporary friend", "Temporary enemy" and "Graha shanti" instead of the API's
  codes (`TempFriend`, `TempEnemy`, `graha_shanti`).
- The Brihad gem note in English, Hindi and Marathi asks the reader to check their chart, as the other seven
  languages already did, instead of sending them to an astrologer.
- Where a list is expected, a lone text or number prints as it is (the rajyoga planets and KP significators
  left it out); another value that is not a list prints nothing (Sade Sati printed `[object Object]` or `true`).
- A null item inside a list no longer prints an empty row or block: it is left out, or holds an empty place
  among plain values.
- Values in two Brihad sections are now HTML-escaped, and the HTML carries no CSS comments.
- The HTML no longer depends on the server's php.ini limits or locale, and very long texts are cleaned in full.
- New `Reports::A4_PRINT_OPTIONS`: the A4 page and margins in points, for apps that print the report HTML with
  the platform's web view.
- `ChromePdfEngine`: a signal (a queue worker's SIGTERM or SIGALRM) no longer aborts a print, and no browser,
  profile or log is left behind when the browser cannot start, a signal handler's exception cancels the work,
  or PHP stops on a fatal error. It is safe in forked processes, reports a connection broken by a timeout
  instead of misreading it, and says what to install when the browser cannot be started.
- The clean-up after a fatal error keeps your `max_execution_time` for your own shutdown functions: the limit
  starts again at your value (at least 10 seconds), and no limit stays no limit.
- Tests, fixtures and tools are left out of the Composer package.

## 0.4.0 (2026-11-15)

- New `$client->prashna->kpHorary(number: 23, lat: ..., lon: ..., tz: ..., date: ..., time: ...)`:
  the KP horary chart for a number from 1 to 249, cast for the moment and place of judgement.
  Returns the horary ascendant (the first degree of that number's part), the 12 Placidus cusps
  with star, sub and sub-sub lords and significators, the planets with KP lords and houses, planet
  significators, the KP 4-step chain and the ruling planets. Uses the Krishnamurti ayanamsa unless
  `ayanamsa` is sent. 30 credits. Same method as the Node.js SDK 0.13.0.
- `chart->kpSublord()` now also returns the KP ruling planets (`ruling_planets`), and
  `chart->kpHouseSignificator()` returns each cusp's significator planets, the houses every planet
  signifies and the 4-step chain (new fields from the API; nothing removed).
- `chart->kpSublord()`'s `planet` and `chart->kpHouseSignificator()`'s `cusp` are now optional. The
  API never read them: it always returns every planet and all 12 cusps. Code that passes them
  keeps working.
- Parameter docs refreshed from the API reference (for example `$month` on the monthly horoscope is
  `YYYY-MM`).
- 323 methods (322 endpoints).

## 0.3.0 (2026-11-15)

- New `onResponse` hook, as a client argument (`new LifeAstro(onResponse: ...)`) and per call
  (`new RequestOptions(onResponse: ...)`): receives a `ResponseInfo` with the request id,
  `creditsRemaining`, the rate limit (`RateLimit` with `limit`, `remaining` and `resetAt`), the cache
  result and the answer's language for every call, success or error. See "Credits, rate limit and
  request id" in the README. Same as the Node.js SDK 0.10.0 `onResponse`.
- The API (deployed separately) now sends the real balance in `X-Credits-Remaining` on a failed call
  (it showed the balance with the failed call's cost still held), and no longer sends a misleading
  `0` on free-tier accounts.

## 0.2.0 (2026-11-15)

Branded PDF reports, made on your own server.

- `LifeAstroApi\Pdf\Reports::render*Html($report, $branding)` for all ten report renderers (kundli
  lite, detailed and brihad, match making, mangal dosha, sade sati, varshaphal, numerology, dasha
  analysis, horoscopes): the report JSON from `$client->reports->...` as a complete, branded HTML
  document. Pure PHP, a port of the Node.js SDK's `lifeastroapi/pdf-html` templates with
  byte-identical output in every language (checked against the Node templates in 313 cases).
- `Reports::*Pdf(...)` and `Reports::htmlToPdf(...)`: PDF bytes, printed by a `PdfEngine`:
  - `ChromePdfEngine`: a headless Chrome, Chromium or Edge on your server, driven over the DevTools
    protocol with no extra Composer package (the default when no engine is passed);
  - `GotenbergPdfEngine`: a Gotenberg service, for servers that cannot run a browser.
- `Reports::kundliBrihadPdf()` adds a running header and footer, a table of contents with the exact
  page of every section, and PDF bookmarks.
- `Branding` (company name, logo, colours, footer, watermark), `PdfOptions` (paper size, margins,
  orientation, scale, timeout).
- `ext-mbstring` is now required.

## 0.1.0 (2026-11-14)

First release of the official PHP SDK.

- `LifeAstro` client for PHP 8.1 and later. The API key comes from `apiKey:` or the
  `LIFEASTRO_API_KEY` environment variable (also read from `$_ENV` / `$_SERVER`, as filled by
  .env loaders).
- 322 methods in 23 resource groups (`$client->panchang->basic(...)`, `$client->chart->planets(...)`,
  `$client->western->natal->chart(...)`, ...): one method per endpoint, generated from the same
  manifest as the Node.js SDK 0.9.1, with the Node method and argument names.
- PHP 8 named arguments mapped to the API's wire names: unprefixed `date` / `time` / `tz` / `lat` /
  `lon` for a chart, `birth: [...]` for the natal chart of transit-style methods, `boy: [...]` /
  `girl: [...]` for kundli matching and `personA: [...]` / `personB: [...]` for Western pairs.
  Moment methods send today's date in the given `tz` when `date` is left out.
- `lang` on every Vedic method whose response carries names or text, sent as `lang` and `locale`.
  The `Lang` enum lists the 10 codes (`Lang::Gu`); a plain string (`'gu'`) works too. `Ayanamsa`
  and `HouseSystem` enums for the calculation settings.
- Typed exceptions with `getStatus()`, `getErrorCode()`, `getMessage()` and `getRequestId()`:
  `BadRequestException`, `AuthenticationException`, `PaymentRequiredException`,
  `PermissionException`, `NotFoundException`, `RateLimitException` (`getRetryAfter()`),
  `ServerException`, `ConnectionException` and `TimeoutException`, all extending
  `LifeAstroException`.
- Automatic retries with exponential backoff on 408, 425, 429, 500, 502, 503, 504, network errors
  and timeouts, honouring `Retry-After`; per-call `RequestOptions(timeout: ..., raw: ...)`.
- No third-party runtime packages: the default transport uses `ext-curl` and keeps the connection
  open between calls. Any PSR-18 client (Guzzle, Symfony, ...) can be passed as `transport:`.
- `$client->request($path, $query)` / `$client->get(...)` to call any `/v1/*` endpoint directly.
- Responses are the decoded JSON as arrays. Every method has native types and a PHPDoc block with
  the endpoint description, credit cost, path and array shapes; the package passes PHPStan at
  level max.
