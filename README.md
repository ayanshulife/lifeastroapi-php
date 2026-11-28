# lifeastroapi/lifeastroapi

Official **PHP SDK** for [LifeAstroAPI](https://lifeastroapi.com): a REST
[astrology API](https://lifeastroapi.com/apis/) for Vedic astrology, panchang, Hindu festivals,
kundli, kundli matching, muhurat, dashas, horoscopes, numerology, tarot and Western charts, with
location-aware calculations and pay-per-call billing. Free tier: 1,500 credits a month, no card.
[Get a key](https://lifeastroapi.com/signup/).

- **Every endpoint**: all 333 endpoints (334 methods, with a shortcut for the navamsa chart) across 23 resource groups (panchang, chart, dasha, milan,
  transit, horoscope, numerology, muhurta, reports, narrative, remedies, a complete Western
  module and more). Same methods as the official Node.js SDK, generated from the same manifest.
- **No third-party runtime packages**: the default transport uses `ext-curl` and keeps the
  connection open between calls. Bring your own PSR-18 client (Guzzle, Symfony) if you prefer.
- **10 languages**: Vedic methods answer in `en`, `hi`, `mr`, `gu`, `bn`, `te`, `ta`, `kn`, `ml`
  and `pa` with `lang:`.
- **Branded PDF reports**: every report in all 10 languages, rendered by this package on your side
  (Chrome, Edge or Gotenberg), or as HTML for an app to print. See [PDF reports](#pdf-reports).
- **Typed**: PHP 8 named arguments, native types, enums for languages, ayanamsas and house
  systems, and a PHPDoc block on every method (description, credit cost, array shapes). Passes
  PHPStan at level max.
- Typed exceptions, automatic retries (429, 5xx and network errors) that honour `Retry-After`,
  timeouts, and an escape hatch for any endpoint.
- PHP 8.1 and later. Works in Laravel, Symfony, WordPress or plain PHP.

```bash
composer require lifeastroapi/lifeastroapi
```

Get an API key at **https://lifeastroapi.com/dashboard/keys**.

## Quick start

```php
require 'vendor/autoload.php';   // plain PHP; Laravel and Symfony load it for you

use LifeAstroApi\Lang;
use LifeAstroApi\LifeAstro;

$client = new LifeAstro(apiKey: 'dv_live_...');
// or: new LifeAstro()  reads the LIFEASTRO_API_KEY environment variable

// Today's panchang for Ahmedabad, in Gujarati
$day = $client->panchang->basic(lat: 23.0225, lon: 72.5714, tz: 'Asia/Kolkata', lang: Lang::Gu);
echo $day['tithi']['name'], ' ', $day['nakshatra']['name'], ' ', $day['vara']['weekday'];
// for example: પંચમી પૂર્વાષાઢા શનિવાર

// A Vedic birth chart
$chart = $client->chart->planets(date: '1990-01-15', time: '10:30', tz: 'Asia/Kolkata', lat: 19.076, lon: 72.8777);
foreach ($chart['planets'] as $planet) {
    echo $planet['name'], ' ', $planet['house'], ' ', $planet['dms_in_sign'], "\n";
}

// Kundli matching score
$match = $client->milan->ashtakootaTotal(
    boy: ['date' => '1990-01-15', 'time' => '10:30', 'tz' => 'Asia/Kolkata', 'lat' => 19.076, 'lon' => 72.8777],
    girl: ['date' => '1992-03-20', 'time' => '08:15', 'tz' => 'Asia/Kolkata', 'lat' => 28.6139, 'lon' => 77.209],
);
echo $match['total'], ' / ', $match['max'];   // 8.5 / 36
```

More in [examples/](https://github.com/ayanshulife/lifeastroapi-php/tree/main/examples): quick
start, error handling, a PSR-18 client, and a Laravel app.

## Laravel

Put the key in `.env`, register one client, and inject it where you need it:

```dotenv
LIFEASTRO_API_KEY=dv_live_...
```

```php
// config/services.php
'lifeastro' => [
    'key' => env('LIFEASTRO_API_KEY'),
],

// app/Providers/AppServiceProvider.php, in register()
$this->app->singleton(LifeAstro::class, fn () => new LifeAstro(apiKey: config('services.lifeastro.key')));
```

```php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use LifeAstroApi\Exception\LifeAstroException;
use LifeAstroApi\LifeAstro;

class PanchangController extends Controller
{
    public function __construct(private readonly LifeAstro $astro)
    {
    }

    public function show(Request $request)
    {
        $input = $request->validate(['lat' => 'required|numeric', 'lon' => 'required|numeric', 'lang' => 'nullable|string']);

        try {
            $day = $this->astro->panchang->basic(
                lat: (float) $input['lat'],
                lon: (float) $input['lon'],
                tz: 'Asia/Kolkata',
                lang: $input['lang'] ?? 'en',
            );
        } catch (LifeAstroException $e) {
            report($e);
            return response()->json(['error' => 'Panchang is not available right now.'], 503);
        }

        return response()->json(['tithi' => $day['tithi'], 'nakshatra' => $day['nakshatra']]);
    }
}
```

The full example, with validation and the route, is in
[examples/laravel/](https://github.com/ayanshulife/lifeastroapi-php/tree/main/examples/laravel).

## Authentication

Your API key (`dv_live_...`) is sent as an `Authorization: Bearer ...` header on every request.

```php
new LifeAstro(apiKey: 'dv_live_...');   // 1. explicit
new LifeAstro('dv_live_...');           // 2. first argument
new LifeAstro();                        // 3. reads LIFEASTRO_API_KEY ($_ENV, $_SERVER or getenv())
```

Without a key the constructor throws `LifeAstroException` (error code `missing_api_key`).
`var_dump($client)` shows the key masked.

> **Keep the key on your server.** A `dv_live_...` key carries your account's full billing
> access. Load it from an environment variable or a secrets manager, never from code that ships to
> browsers or apps, and never commit it.

## Configuration

```php
$client = new LifeAstro(
    apiKey: 'dv_live_...',                    // or set LIFEASTRO_API_KEY
    baseUrl: 'https://api.lifeastroapi.com',  // e.g. http://localhost:8080 for local work
    timeout: 30.0,                            // seconds per request (default 30)
    maxRetries: 2,                            // retries on 429 / 5xx / network errors (default 2)
    defaultHeaders: ['X-Request-Source' => 'my-app'],  // extra headers on every request
    onResponse: null,                         // see "Credits, rate limit and request id"
);
```

Create one client and reuse it: it keeps the HTTP connection open between calls.

## Arguments

Every method takes **named arguments**. The SDK turns them into the exact query parameters the
API expects (`birth.lat`, `boy.date`, `start_date`, ...).

> Pass arguments by name. Their order is not part of the SDK's contract: a later version may add
> an optional argument in the middle of the list.

| Input | Used by | Arguments |
|-------|---------|-----------|
| **Moment** | `panchang->*`, `muhurta->*` (one date), `prashna->*`, `narrative->prashna` | `lat, lon, tz, date: null, time: null` |
| **Instant** | `transit->positions`, `transit->doubleTransit`, `meta->ayanamsas` | `date: null, time: null, tz: null` |
| **Birth** | `chart->*`, `dasha->*`, narratives, reports | `date, time, tz, lat, lon` |
| **Boy / girl** | `milan->*`, `reports->matchMaking` | `boy: [...], girl: [...]` |
| **Two people** | `western->synastry->*`, `western->composite->*` | `personA: [...], personB: [...]` |
| **Rashi** | `horoscope->*` | `rashi: 'aries', date: null, lang: null` |
| **Date range** | `eclipses->*`, `western->ingresses` | `startDate, endDate` |
| **Muhurta search** | `muhurta->bestTime` | `lat, lon, tz, startDate, endDate, purpose: null, topN: null, birthDate: null, direction: null` |
| **Natal + window** | `transit->sadeSatiWindows`, `transit->windows` | `birth: [...], from: null, tz: null` |
| **Natal + transit** | `transit->tarabala`, `transit->vedha`, `transit->smallPanoti`, `ashtakavarga->kaksha`, `western->transits->toNatal`, `narrative->transitPhal`, `narrative->dashaPhal`, ... | `birth: [...], date, time, tz` |

`boy`, `girl`, `personA`, `personB` and `birth` are arrays with `date` (`YYYY-MM-DD`), `time`
(`HH:MM`), `tz` (IANA name such as `Asia/Kolkata`, or an offset such as `+05:30`), `lat` and
`lon`. Keep a birth in one array and spread it into the flat methods:

```php
$arjun = ['date' => '1990-01-15', 'time' => '10:30', 'tz' => 'Asia/Kolkata', 'lat' => 19.076, 'lon' => 72.8777];

$client->chart->planets(...$arjun);            // date, time, tz, lat, lon unprefixed
$client->milan->mangalDosha(...$arjun);        // sent as birth.date, birth.time, ...
$client->transit->tarabala(birth: $arjun, date: '2027-01-15', time: '06:00', tz: 'Asia/Kolkata');
$client->chart->planets(...$arjun, lang: Lang::Ta);   // the spread comes first, then named arguments
```

**Names.** Method and argument names are the Node SDK's names: `ashtakootaTotal`, `houseSystem`,
`startDate`. Most arguments have the same name as their query parameter. Where they differ, the
method's PHPDoc lists the wire name; for example `narrative->horoscopeDailyByLagna(onDate: ...)`
sends `transit_date`.

**Dates.** The API needs a `date` on every moment endpoint. Where the argument is optional, the
SDK sends today's date in the `tz` you gave (`transit->positions()` with no arguments uses UTC).

**Settings.** Vedic methods accept `ayanamsa` (Lahiri when left out) and chart methods
`houseSystem`, each as an enum case or its string value:

```php
use LifeAstroApi\Ayanamsa;
use LifeAstroApi\HouseSystem;

$client->chart->planets(...$arjun, ayanamsa: Ayanamsa::Krishnamurti, houseSystem: HouseSystem::Placidus);
$client->chart->planets(...$arjun, ayanamsa: 'raman', houseSystem: 'whole-sign');
```

**Data endpoints** (`chart->kundliFacts`, `chart->yogas`, `chart->doshas`, `chart->sensitivity`,
`transit->sadeSatiWindows`, `transit->windows`, `remedies->forGraha`, `milan->overlay`,
`milan->summary`) return ids and numbers, no prose: planet ids `sun` ... `ketu`, `sign_index`
0-based (0 = Aries), `house` 1-based whole-sign from the lagna, every instant as `*_local`
(RFC 3339) plus `*_jd` (Julian Day, UT).

## Languages

Every Vedic method whose response carries names or text takes an optional `lang`. The same fields
come back in that language; ids, dates, numbers and explicit `*_en` / `*_hi` fields do not change.

```php
$day = $client->panchang->basic(lat: 19.076, lon: 72.8777, tz: 'Asia/Kolkata', date: '2027-01-15', lang: Lang::Mr);
$chart = $client->chart->planets(...$arjun, lang: 'ta');   // the plain code works too
```

| `lang` | Enum | Language | Coverage |
|--------|------|----------|----------|
| `en` | `Lang::En` | English (default) | complete |
| `hi` | `Lang::Hi` | Hindi | complete |
| `mr` | `Lang::Mr` | Marathi | complete |
| `gu` | `Lang::Gu` | Gujarati | complete |
| `bn` | `Lang::Bn` | Bengali | complete |
| `te` | `Lang::Te` | Telugu | complete |
| `ta` | `Lang::Ta` | Tamil | complete |
| `kn` | `Lang::Kn` | Kannada | complete |
| `ml` | `Lang::Ml` | Malayalam | complete |
| `pa` | `Lang::Pa` | Punjabi | complete |

- `Lang::cases()` lists the codes; `$lang->isComplete()` is true for all ten.
- **Where it works:** `panchang`, `calendar`, `festivals`, `eclipses`, `planetMoments`, `transit`,
  `milan`, `muhurta`, `chart`, `prashna`, `numerology`, `dasha`, `varshaphal`, `ashtakavarga`,
  `lalkitab`, `horoscope`, `reports`, `narrative` and `remedies`. The SDK sends it as both `lang`
  and `locale`. `festivals->*`, `panchang->monthly` and some `remedies->*` methods also accept the
  older `locale` argument; `lang` wins when both are given.
- **Methods without `lang`:** those that return only times, numbers or ids, such as
  `panchang->rahuKaal`, `panchang->sunriseSunset`, `chart->yogas`, `chart->doshas`,
  `transit->windows` and `milan->overlay`. There is nothing in them to translate.
- **English only:** `western->*`, `tarot->*`, `geo->*` and `meta->*`. The `western->narrative->*`
  methods take `lang` for `en`, `hi` and `mr`.

## Resource groups

`$client-><group>-><method>(...)` returns the response as a decoded JSON array.

| Group | What it covers |
|-------|----------------|
| `panchang` | tithi, nakshatra, yoga, karana, vara, sunrise/sunset, rahu kaal, choghadiya, hora, muhurtas, monthly calendar, composite `basic` / `advanced` |
| `chart` | planets, ascendant, houses, divisional (D1-D60), dignity, aspects, shadbala, ashtakvarga, avakhada, KP (sub lords, ruling planets, significators, 4-step chain), astro details; Jaimini `arudhaPadas`, `upapada`, `argala`; data bundles `kundliFacts`, `yogas`, `doshas`, birth-time `sensitivity` |
| `dasha` | Vimshottari (full, current, 5-level drill-down), Yogini, Chara and Ashtottari (`ashtottari`, `ashtottariCurrent`) dashas |
| `milan` | Ashtakoota (total, full, per koota), mangal / nadi / shani dosha, navamsa and dasha compatibility, `overlay`, `summary` |
| `transit` | positions, sade sati, ashtakavarga, tarabala, vedha, double transit, small panoti, `sadeSatiWindows`, `windows` |
| `horoscope` | daily, weekly, monthly by rashi |
| `numerology` | driver, conductor, soul, personality, destiny, full, advanced, challenges, personal periods |
| `muhurta` | score a moment: vivah, naamkaran, griha pravesh, vyapar, yatra, vahan, bhoomi pujan, upanayan, annaprashan, vidyarambh, karnavedha; best time windows in a date range; chandra / tara bala |
| `varshaphal` | annual chart, lord, muntha, mudda dasha, harsha bala, tajika yogas |
| `prashna` | horary answer, chart, arudha, significators, KP horary (1-249) |
| `eclipses` | solar, lunar, all (date range, local contacts and sutak) |
| `calendar` | Hindu month, ritu, samvatsara, adhik maas, solstices |
| `festivals` | Hindu festivals by month, on a date, or by vrat family; `lang`, `monthSystem` (amanta / purnimanta) |
| `planetMoments` | retrograde windows, ingress, combustion window, speed |
| `ashtakavarga` | sarva, bhinna (per planet), kaksha, transit score |
| `geo` | place search, reverse geocoding, time zone, place by id |
| `tarot` | cards, one card, daily card, spread, yes / no |
| `reports` | JSON reports: kundli (lite, detailed, brihad), match making, mangal dosha, sade sati, varshaphal, numerology, horoscopes |
| `narrative` | authored Vedic readings (lagna, planets, yogas, doshas, dasha phal, transit phal, prashna, horoscopes, ...) |
| `remedies` | remedies by rule id, `forGraha`, mantra, pooja, vrat, daan, rudraksha, yantra, Lal Kitab |
| `lalkitab` | Lal Kitab chart and dasha |
| `meta` | free catalogs: `endpoints` (credit cost of every route), `ayanamsas`, `vedicYogas`, `vedicDoshas`, `vedicLocales`, `version` |
| `western` | the full tropical module (below) |

### Western (tropical)

```php
$priya = ['date' => '1992-03-20', 'time' => '08:15', 'tz' => 'Asia/Kolkata', 'lat' => 28.6139, 'lon' => 77.209];

$client->western->natal->chart(...$arjun, houseSystem: HouseSystem::Placidus);
$client->western->synastry->score(personA: $arjun, personB: $priya);
$client->western->transits->toNatal(birth: $arjun, date: '2026-06-16', time: '12:00', tz: 'UTC');
$client->western->returns->solar(...$arjun, returnYear: 2026);
$client->western->profections->annual(birthDate: '1990-01-15', ascSign: 'capricorn');
```

Sub-groups: `natal`, `horoscope`, `synastry`, `composite`, `davison`, `transits`, `progressions`,
`solarArc`, `returns`, `dignities`, `profections`, `zodiacalReleasing`, `primaryDirections`,
`interpretation`, `narrative`, `heliocentric`, `astrocartography`, `eclipses`, `lunar`,
`compatibility`, plus `firdaria`, `ingresses` and `retrogradeWindow` on `western` itself.

Each method's PHPDoc has the endpoint description, its credit cost and its path. The costs are a
snapshot taken when this version was built; `$client->meta->endpoints()` returns the live cost of
every route.

## Error handling

Every non-2xx response throws a typed exception carrying the API's error code, the HTTP status and
the request id:

```php
use LifeAstroApi\Exception\LifeAstroException;
use LifeAstroApi\Exception\PaymentRequiredException;
use LifeAstroApi\Exception\RateLimitException;

try {
    $client->chart->planets(...$arjun);
} catch (PaymentRequiredException $e) {
    // 402: out of credits
} catch (RateLimitException $e) {
    echo 'retry after ', $e->getRetryAfter(), " s\n";
} catch (LifeAstroException $e) {
    echo $e->getErrorCode(), ' ', $e->getStatus(), ' ', $e->getMessage(), ' ', $e->getRequestId();
}
```

| Exception (`LifeAstroApi\Exception\`) | When |
|-----------|------|
| `BadRequestException` | 400: a parameter is missing, malformed or out of range |
| `AuthenticationException` | 401: missing or invalid key |
| `PaymentRequiredException` | 402: out of credits |
| `PermissionException` | 403: key not allowed (plan, IP allow-list, suspended) |
| `NotFoundException` | 404: unknown path or id |
| `RateLimitException` | 429: rate limit or daily quota; `getRetryAfter()` in seconds |
| `ServerException` | 5xx |
| `ConnectionException` | network failure, no response (`getStatus()` is 0) |
| `TimeoutException` | the request timed out (a `ConnectionException`) |

All of them extend `LifeAstroException` (a `RuntimeException`); `getCode()` is the HTTP status
too, and `getBody()` the decoded response body. Requests are retried automatically (`maxRetries`,
default 2) on 408, 425, 429, 500, 502, 503, 504, network errors and timeouts, with exponential
backoff (0.5 s, 1 s, 2 s, ... up to 8 s) or the server's `Retry-After` (up to 30 s).

A response that is not JSON (an HTML page from a proxy or firewall in between, for example) throws
the exception of its status with error code `non_json_response`; the message carries the HTTP
status and the start of the body.

### Troubleshooting

**`SSL certificate problem: unable to get local issuer certificate`** (common on Windows with XAMPP
or WAMP): PHP has no CA bundle. Download `cacert.pem` from https://curl.se/docs/caextract.html, then
set its full path in `php.ini` and restart the web server:

```ini
curl.cainfo = "C:\xampp\php\extras\ssl\cacert.pem"
openssl.cafile = "C:\xampp\php\extras\ssl\cacert.pem"
```

## Responses

Methods return the decoded JSON body as an array (`json_decode($body, true)`). The API has hundreds
of response shapes and they grow over time, so the SDK does not wrap them in classes. If the API
ever wraps a response in a `{ data, meta }` envelope, the SDK returns `data`.

## Per-call options

```php
use LifeAstroApi\RequestOptions;

$client->chart->planets(...$arjun, requestOptions: new RequestOptions(timeout: 5));
$client->request('/v1/panchang/tithi', [...], new RequestOptions(raw: true));
```

`timeout` overrides the client timeout for one call; `raw` returns the body exactly as received;
`onResponse` is the hook below, for one call.

## Credits, rate limit and request id

Every response carries your credit balance, your plan's rate limit and a request id in its
headers. `onResponse` hands them to you as a `ResponseInfo`, for every call (client argument) or
for one call (`RequestOptions`):

```php
use LifeAstroApi\LifeAstro;
use LifeAstroApi\RequestOptions;
use LifeAstroApi\ResponseInfo;

$client = new LifeAstro(onResponse: function (ResponseInfo $info): void {
    if ($info->creditsRemaining !== null && $info->creditsRemaining < 5_000) {
        error_log("LifeAstroAPI credits low: {$info->creditsRemaining}");
    }
});

$client->panchang->basic(
    lat: 19.076,
    lon: 72.8777,
    tz: 'Asia/Kolkata',
    requestOptions: new RequestOptions(
        onResponse: fn (ResponseInfo $info) => error_log($info->requestId . ' ' . $info->rateLimit?->remaining),
    ),
);
```

| Property | From header | Meaning |
|---|---|---|
| `status` | | HTTP status |
| `path` | | Endpoint path, e.g. `/v1/panchang/basic` |
| `requestId` | `X-Request-ID` | Quote it to support |
| `creditsRemaining` | `X-Credits-Remaining` | Balance after the call; unchanged after a failed call (failed calls are free). Null on the free tier, whose allowance is daily/monthly rather than a balance |
| `rateLimit` | `X-RateLimit-*` | `RateLimit` with `limit`, `remaining` and `resetAt` (a `DateTimeImmutable` in UTC), per minute for your plan |
| `cache` | `X-Cache` | `HIT` when the API answered from its cache (billed the same) |
| `language` | `Content-Language` | Language of the answer |

A property is null when the API did not send its header. Any callable works as the hook (a
closure, `[$logger, 'method']`, a first-class callable). It runs once per call with the final
response, success or error (not for retried attempts or network failures); the client-level hook
runs first, then the per-call one. An exception thrown inside it is ignored, so logging can never
break a call.

## Escape hatch

Call any `/v1/*` endpoint by its path and wire parameter names, for example one that is newer
than your SDK version:

```php
$tithi = $client->request('/v1/panchang/tithi', [
    'lat' => 28.6139, 'lon' => 77.209, 'tz' => 'Asia/Kolkata', 'date' => '2027-01-15',
]);
// $client->get(...) is an alias
```

## Your own HTTP client (PSR-18)

The built-in transport needs only `ext-curl`. To send requests through a client you already use
(for its proxy, logging or middleware), pass any [PSR-18](https://www.php-fig.org/psr/psr-18/)
client as `transport` and a PSR-17 request factory as `requestFactory`:

```php
// Guzzle 7: composer require guzzlehttp/guzzle
$client = new LifeAstro(
    transport: new \GuzzleHttp\Client(['timeout' => 30]),
    requestFactory: new \GuzzleHttp\Psr7\HttpFactory(),
);

// Symfony: composer require symfony/http-client nyholm/psr7
// Psr18Client is its own request factory.
$client = new LifeAstro(transport: new \Symfony\Component\HttpClient\Psr18Client());
```

With a PSR-18 client, its own timeout setting applies (PSR-18 has no per-request timeout);
retries, `Retry-After` and error mapping work the same. You can also implement
`LifeAstroApi\Http\Transport` (one `get()` method) for anything else.

## PDF reports

Turn the JSON of any `reports->*` method into a branded, print-ready PDF (kundli, match making,
mangal dosha, sade sati, varshaphal, numerology, dasha analysis, horoscopes) in any of the 10
languages. Pass what the client returned: there is nothing to convert.

**Where the PDF is made.** On your own server, by this package. LifeAstroAPI only returns the
report JSON (that call costs the report's credits); turning it into HTML and PDF costs nothing and
sends nothing to LifeAstroAPI.

```php
use LifeAstroApi\Lang;
use LifeAstroApi\Pdf\Reports;

$report = $client->reports->kundliDetailed(...$arjun, name: 'Arjun Mehta', place: 'Mumbai', lang: Lang::Hi);

$pdf = Reports::kundliDetailedPdf($report, ['companyName' => 'Acme Astro', 'logoUrl' => 'https://acme.example/logo.png']);
file_put_contents('kundli.pdf', $pdf);
```

### Two layers

| Layer | Methods | Needs |
|-------|---------|-------|
| **HTML** | `Reports::render*Html($report, $branding)` | Nothing: plain PHP. The HTML is a complete, self-contained document (the same bytes as the Node.js SDK). |
| **PDF** | `Reports::*Pdf($report, $branding, $options, $engine)`, `Reports::htmlToPdf($html)` | A PDF engine: a headless Chrome / Chromium / Edge on your server, or a Gotenberg service. |

| Report (`$client->reports->...`) | HTML | PDF |
|--------|------|-----|
| `kundliLite` | `renderKundliLiteHtml` | `kundliLitePdf` |
| `kundliDetailed` | `renderKundliDetailedHtml` | `kundliDetailedPdf` |
| `kundliBrihad` | `renderKundliBrihadHtml` | `kundliBrihadPdf` (table of contents, running header, bookmarks) |
| `matchMaking` | `renderMatchMakingHtml` | `matchMakingPdf` |
| `mangalDosha` | `renderMangalDoshaHtml` | `mangalDoshaPdf` |
| `sadeSati` | `renderSadeSatiHtml` | `sadeSatiPdf` |
| `varshaphal` | `renderVarshaphalHtml` | `varshaphalPdf` |
| `numerology` | `renderNumerologyHtml` | `numerologyPdf` |
| `dashaAnalysis` | `renderDashaAnalysisHtml` | `dashaAnalysisPdf` |
| `horoscopeDaily`, `horoscopeWeekly`, `horoscopeMonthly` | `renderHoroscopeHtml` | `horoscopePdf` |

The report's language is the `lang` you requested it in; the PDF needs nothing extra for it.

### Choose a PDF engine

**1. Chrome on your server (default).** With no engine given, `*Pdf()` starts a headless Chrome,
Chromium or Edge for that one call. Only the browser is needed, no Node.js or Composer package:

```bash
# Debian (also the php:8.x Docker images): the browser and fonts for every Indic script
apt-get install -y chromium fonts-noto-core
```

The browser is looked up in `LIFEASTRO_CHROME`, `CHROME_PATH`, `PUPPETEER_EXECUTABLE_PATH`, then the
usual install locations (`PATH` on Linux, Applications on macOS, Program Files on Windows). To pick
one yourself, set one of those variables or pass `launch(executablePath: ...)`. Starting it takes
about a second, so for more than one PDF start it once and pass it to every call:

```php
use LifeAstroApi\Pdf\Engine\ChromePdfEngine;

$engine = ChromePdfEngine::launch();          // or launch(executablePath: '/usr/bin/chromium')
try {
    foreach ($reports as $id => $report) {
        file_put_contents("{$id}.pdf", Reports::kundliLitePdf($report, engine: $engine));
    }
} finally {
    $engine->close();
}
```

When PHP runs as root (a Docker container), Chrome needs `--no-sandbox`; the SDK adds it then, and
only then. Each engine has its own temporary browser profile, removed by `close()`. An engine
belongs to one PHP process: after a fork (queue workers, for example) launch one in the child.
`ChromePdfEngine::connect('ws://...')` uses a browser that is already running (for example a
`chromedp/headless-shell` container).

In Docker, add both to your image:

```dockerfile
FROM php:8.4-fpm
RUN apt-get update && apt-get install -y --no-install-recommends chromium fonts-noto-core
```

**2. Gotenberg (no browser on your PHP server).** On shared hosting or a small container, run
[Gotenberg](https://gotenberg.dev) anywhere you control and print through it:

```bash
docker run --rm -p 3000:3000 gotenberg/gotenberg:8
```

```php
use LifeAstroApi\Pdf\Engine\GotenbergPdfEngine;

$engine = new GotenbergPdfEngine('http://localhost:3000');   // optional: headers for basic auth
$pdf = Reports::matchMakingPdf($report, engine: $engine);
```

**3. HTML only.** `render*Html()` uses no browser, process, file or network. Send the HTML to the
browser and let your user save it as PDF (`window.print()` → "Save as PDF"), or convert it with any
tool you already use. The HTML sets A4 pages and margins in its own CSS.

```php
return response(Reports::renderKundliLiteHtml($report))->header('Content-Type', 'text/html; charset=utf-8');
```

**4. Desktop and mobile apps.** Let your PHP backend call the API and render, and let the app print
the HTML with the platform's web view. The API key stays on your server. For a print API that
ignores the CSS `@page` rule (iOS), send the page geometry along:

```php
echo json_encode([
    'html' => Reports::renderKundliLiteHtml($report, $branding),
    'print' => Reports::A4_PRINT_OPTIONS,   // width 595, height 842 and the margins, in points
]);
```

### Branding

Every field is optional; what you pass wins over the branding inside the report JSON. A blank or
whitespace-only value counts as not set.

```php
use LifeAstroApi\Pdf\Branding;

$branding = new Branding(
    companyName: 'Acme Astro',
    logoUrl: 'https://acme.example/logo.png',   // or a data:image/... URI
    primaryColor: '#6b21a8',                    // headings, banners, table headers, charts
    secondaryColor: '#9333ea',                  // accents, meta text, footer
    footerText: 'Acme Astro · www.acme.example',
    watermarkText: 'SAMPLE',                    // on every page, behind the content
);
// An array with the same keys works too: ['companyName' => 'Acme Astro', ...]
```

- A colour too pale to read prints as a darker shade of itself; a word that is not a colour gives
  the default.
- The Brihad kundli follows the brand too: headings, banners, table heads, contents, charts, header
  and footer. With the API's default colours it keeps its saffron design.
- Company and footer text print as you wrote them. A long watermark is sized to stay on the page.

### Options

```php
use LifeAstroApi\Pdf\Engine\PaperFormat;
use LifeAstroApi\Pdf\Engine\PdfMargin;
use LifeAstroApi\Pdf\Engine\PdfOptions;

Reports::numerologyPdf($report, options: new PdfOptions(
    format: PaperFormat::A4,      // A3, A4, A5, Letter, Legal, Tabloid
    margin: new PdfMargin(top: '18mm', bottom: '22mm'),
    timeout: 60,                  // seconds to load; printing may take four times as long
));
```

| Option | Default | Effect |
|--------|---------|--------|
| `format` | A4 | Anything but A4 wins over the page's CSS size. |
| `landscape` | false | Wins over the page's CSS size. |
| `preferCssPageSize` | null | `true` keeps the CSS size whatever `format` and `landscape` say. |
| `margin` | the report's own | A side you set wins; the others keep the report's. |
| `printBackground` | true | `false` prints no fills, with dark text where it was white. |
| `displayHeaderFooter`, `headerTemplate`, `footerTemplate` | off | Your running header and footer. Your footer replaces the report's footer line. |
| `scale` | 1 | 0.1 to 2. |
| `timeout` | 30 | Seconds to load; printing may take four times as long. |

`kundliBrihadPdf()` has its running header and footer on unless you pass
`displayHeaderFooter: false`. A header or footer template of your own wins over its templates, and
your margins are merged side by side over 26mm top, 16mm bottom, 0 left and right. Give a Brihad
kundli more time with `new PdfOptions(timeout: 120)`.

### Laravel: a PDF download

```php
public function kundli(Request $request, LifeAstro $astro)
{
    $report = $astro->reports->kundliLite(...$request->validated(), lang: 'hi');
    $pdf = Reports::kundliLitePdf($report, ['companyName' => config('app.name')]);

    return response($pdf, 200, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'attachment; filename="kundli.pdf"',
    ]);
}
```

Brihad kundli PDFs are long (about 270 to 350 pages) and print twice (the second time with the exact page of
every section in the table of contents): make them in a queued job, not in the web request.

### Good to know

- **Fonts.** The text is shaped with the fonts of the machine that prints. Missing fonts show as
  empty boxes.

  | Where it prints | Fonts for the Indic scripts |
  |-----------------|-----------------------------|
  | Debian, Ubuntu, Docker | `fonts-noto-core` |
  | Other Linux | Noto Sans for Devanagari, Bengali, Gujarati, Gurmukhi, Tamil, Telugu, Kannada and Malayalam |
  | macOS | the system fonts, or Noto Sans when installed |
  | Windows | the system's Nirmala UI, or Noto Sans when installed |
  | Gotenberg | the fonts inside its image |
- **Logo URL.** The browser fetches it while printing. Use your own HTTPS URL or a `data:image/...`
  URI. `//host/logo.png` is fetched over HTTPS. A relative URL is for HTML that your own site
  serves, because a PDF has no base URL. Other schemes are dropped.
- **Time.** With a running engine, a kundli or match-making PDF takes well under a second; starting
  the browser takes about one more.

## Development

```bash
composer install
composer generate      # regenerate src/Resources from the Node SDK's manifest (needs node)
composer goldens       # record the Node SDK's request for every method (needs node)
composer pdf-goldens   # record the Node SDK's report HTML for every PDF test case (needs node)
composer test          # PHPUnit: mock transport, a local cURL server, Node parity for all methods
composer analyse       # PHPStan, level max, checked against PHP 8.1
composer cs            # PSR-12 (composer cs-fix to fix)
```

`tool/generate.mjs` reads the endpoint manifest of the Node SDK (`../lifeastroapi-node`, through
its `scripts/manifest.mjs`), so the SDKs always have the same methods, names and `lang` rules.
`--costs-url <base url>` refreshes the credit costs (`tool/costs.json`) from
`GET /v1/meta/endpoints`. After regenerating, run `composer goldens` and `composer test`:
`tests/NodeParityTest.php` checks that every method sends the same path and query string as the
Node SDK.

The PDF templates in `src/Pdf/Templates/` are a port of the Node SDK's `src/pdf/templates/`.
`composer pdf-goldens` renders 378 small cases (every report, every language, with and without
branding) with the Node sources; `tests/Pdf/PdfGoldenTest.php` checks that the PHP output is the
same, byte for byte. `tests/Pdf/PdfDeepParityTest.php` does the same for 432 full reports when
their folder exists (`LIFEASTRO_PDF_WORK`, default `../LifeAstroAPI/pdf_work`) and is skipped
otherwise. After a template changes in the Node SDK, copy its label tables and CSS with
`node tool/ts-tables.mjs <file> <NAME>` (never retype Indic text), port the code, rerun
`composer pdf-goldens` and the tests. The tests that print real PDFs (`--group chrome`) are skipped
when no Chrome is found.

`tool/live-sweep.php` calls every method once against a real server and lists the calls the API
rejects. It spends credits (one call per endpoint) and has no default URL:

```bash
LIFEASTRO_API_KEY=dv_test_... php tool/live-sweep.php --base-url=http://localhost:8080
```

## Links

- Documentation: https://lifeastroapi.com/docs/
- API reference: https://lifeastroapi.com/docs/reference/
- Node.js / TypeScript SDK: `npm install lifeastroapi`

## License

MIT
