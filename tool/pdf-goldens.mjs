// Golden files for the PHP port of the PDF report templates.
//
// The PHP renderers (src/Pdf/, `Reports::render*Html`) are a port of the Node SDK's
// src/pdf/. This script renders the same inputs with the Node TypeScript
// sources and writes the expected HTML, so tests/Pdf/PdfGoldenTest.php can check
// that the PHP output is byte-for-byte identical. It is the same tool as the Dart SDK's
// tool/pdf_goldens.mjs, writing to tests/fixtures/pdf/ instead.
//
// Inputs:
//   1. every render*Html call made by the Node SDK's own PDF tests
//      (test/pdf.test.ts, test/pdf-south-locales.test.ts), recorded while the
//      tests run against a stubbed `vitest`;
//   2. the real report responses in the website's examples.json, rendered in
//      all 10 locales, with and without a branding override;
//   3. EDGE_CASES below: what real reports rarely hold and a port gets wrong easily.
//
// The full, untrimmed reports are checked by tests/Pdf/PdfDeepParityTest.php.
//
//   node tool/pdf-goldens.mjs          (or: composer pdf-goldens)
//
// Environment: LIFEASTRO_NODE_SDK, LIFEASTRO_EXAMPLES (as tool/generate.mjs).
// Needs the Node SDK's dev dependencies (esbuild): `npm install` in that repo.
import { createHash } from "node:crypto";
import { createRequire } from "node:module";
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { dirname, join, resolve } from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const NODE_SDK = resolve(process.env.LIFEASTRO_NODE_SDK ?? join(ROOT, "..", "lifeastroapi-node"));
const EXAMPLES = resolve(
  process.env.LIFEASTRO_EXAMPLES ??
    join(ROOT, "..", "LifeAstroAPI", "LifeAstroApiWebsite", "lib", "generated", "examples.json"),
);
const OUT = join(ROOT, "tests", "fixtures", "pdf");
const TMP = join(ROOT, "build", "pdf-goldens");

const require = createRequire(join(NODE_SDK, "package.json"));
const esbuild = require("esbuild");
const PDF_INDEX = join(NODE_SDK, "src", "pdf", "index.ts");

const RENDERERS = [
  "renderKundliLiteHtml",
  "renderKundliDetailedHtml",
  "renderKundliBrihadHtml",
  "renderMatchMakingHtml",
  "renderDashaAnalysisHtml",
  "renderNumerologyHtml",
  "renderSadeSatiHtml",
  "renderVarshaphalHtml",
  "renderHoroscopeHtml",
  "renderMangalDoshaHtml",
];

// A bundle that exposes the real templates plus a recorder around them.
const recorderSrc = `
import * as real from ${JSON.stringify(PDF_INDEX)};
export * from ${JSON.stringify(PDF_INDEX)};
globalThis.__pdfCalls = globalThis.__pdfCalls ?? [];
const rec = (name, fn) => (...args) => {
  globalThis.__pdfCalls.push({ fn: name, args: JSON.parse(JSON.stringify(args.map((a) => a ?? null))) });
  return fn(...args);
};
${RENDERERS.map((n) => `export const ${n} = rec(${JSON.stringify(n)}, real.${n});`).join("\n")}
`;

const stubVitest = `
const chain = new Proxy(function () {}, { get: () => chain, apply: () => chain });
const run = (fn) => { try { const r = fn?.(); if (r && typeof r.catch === "function") r.catch(() => {}); } catch {} };
export const describe = (_n, fn) => run(fn);
export const it = (_n, fn) => run(fn);
it.each = () => (_n, fn) => {};
export const test = it;
export const expect = () => chain;
export const vi = chain;
export const beforeAll = () => {}, afterAll = () => {}, beforeEach = () => {}, afterEach = () => {};
`;

const plugin = {
  name: "pdf-goldens",
  setup(build) {
    build.onResolve({ filter: /^vitest$/ }, () => ({ path: "vitest", namespace: "stub" }));
    build.onLoad({ filter: /.*/, namespace: "stub" }, () => ({ contents: stubVitest, loader: "js" }));
    build.onResolve({ filter: /src\/pdf\/index\.js$/ }, () => ({ path: "recorder", namespace: "rec" }));
    build.onLoad({ filter: /.*/, namespace: "rec" }, () => ({
      contents: recorderSrc,
      loader: "js",
      resolveDir: join(NODE_SDK, "src", "pdf"),
    }));
  },
};

rmSync(TMP, { recursive: true, force: true });
mkdirSync(TMP, { recursive: true });
// The Node tests' htmlToPdf cases reject without Puppeteer; only the render
// calls matter here.
process.on("unhandledRejection", () => {});

async function bundle(entry, outfile) {
  await esbuild.build({
    entryPoints: [entry],
    bundle: true,
    format: "esm",
    platform: "node",
    outfile,
    plugins: [plugin],
    logLevel: "error",
  });
  return import(pathToFileURL(outfile).href + `?t=${Date.now()}`);
}

// 1. Record the Node tests' calls.
for (const t of ["pdf.test.ts", "pdf-south-locales.test.ts"]) {
  await bundle(join(NODE_SDK, "test", t), join(TMP, t.replace(/\.ts$/, ".mjs")));
}
await new Promise((r) => setTimeout(r, 50)); // let async test bodies settle
const recorded = globalThis.__pdfCalls ?? [];

// The real templates (and the Brihad TOC helpers), bundled from the TS source.
const helpersEntry = join(TMP, "helpers.ts");
writeFileSync(
  helpersEntry,
  `export * from ${JSON.stringify(PDF_INDEX)};
export { brihadHeaderTemplate, brihadFooterTemplate, buildBrihadToc, tagBrihadSectionsForToc } from ${JSON.stringify(
    join(NODE_SDK, "src", "pdf", "templates", "kundliBrihadSections.ts"),
  )};
export { printOptionsCss, mergeMargin } from ${JSON.stringify(join(NODE_SDK, "src", "pdf", "render.ts"))};
export * as colors from ${JSON.stringify(join(NODE_SDK, "src", "pdf", "colors.ts"))};
export { TOC_HEADING } from ${JSON.stringify(join(NODE_SDK, "src", "pdf", "locales.ts"))};
`,
);
const pdf = await bundle(helpersEntry, join(TMP, "helpers.mjs"));

// 2. Real report responses in every locale.
// Port traps: un-padded years and Date limits, JS truthiness, JS \s, emoji next to a dash, crowded chart
// cells, values that must be escaped (or must not be humanized), timestamps without a zone, locales
// named like an Object.prototype member, brand colours and watermarks.
const BODIES = ["Sun", "Moon", "Mars", "Mercury", "Jupiter", "Venus", "Saturn", "Rahu", "Ketu", "Uranus", "Neptune"];
const MARATHI = ["सूर्य", "चंद्र", "मंगळ", "बुध", "बृहस्पती", "शुक्र", "शनी", "राहू", "केतू"];
const API_DEFAULTS = {
  CompanyName: "", LogoURL: "", PrimaryColor: "#1a1a1a", SecondaryColor: "#666666",
  FooterText: "Generated using LifeAstroAPI", WatermarkText: "",
};
const BLANK = { companyName: " ", logoUrl: "\t", primaryColor: "\u00a0", secondaryColor: "\ufeff", footerText: " ", watermarkText: "\n" };
const SECTIONS = {
  Planets: [{ name: "Sun", name_en: "Sun", house_num: 1 }],
  avakahada: { paya: "Silver" },
  panchang: { tithi: "Panchami" },
  lal_kitab: { rins: [{ name: "Pitru", present: true }] },
  ishta_devata: { deity: "Vishnu" },
  rajyoga_power: { percent: 50, swarnim_kaal: [{ lord: "Moon" }, { lord: "Mars" }] },
  maitri: { order: ["Sun", "Moon", "Mars"], tatkalik: [{ planet: "Sun", relations: { Sun: "TempFriend", Moon: "TempEnemy", Mars: "Neutral" } }] },
  Remedies: [{ Title: "A", Category: "graha_shanti" }, { Title: "B", Category: "charity" }, { Title: "C", Category: "Graha_shanti" }, { Title: "D", Category: "a__b" }, { Title: "E", Category: "mantra" }],
  gems: { stones: [{ stone: "Ruby" }] },
};
const NOT_LISTS = ["1, 5", { a: 1 }, 7, true];
const EDGE_CASES = [
  ["renderKundliBrihadHtml", SECTIONS],
  ["renderKundliBrihadHtml", { ...SECTIONS, Locale: "mr", ishta_devata: { deity: "Vishnu", body: "b" }, rajyoga_power: { swarnim_kaal: [{}, {}, {}] } }],
  ["renderKundliBrihadHtml", { ...SECTIONS, Branding: API_DEFAULTS }],
  ["renderKundliBrihadHtml", { ...SECTIONS, Branding: { ...API_DEFAULTS, PrimaryColor: " #1A1A1A", SecondaryColor: "rgb(102, 102, 102)" } }],
  ["renderKundliBrihadHtml", { ...SECTIONS, Branding: API_DEFAULTS }, { primaryColor: "#1a1a1a", secondaryColor: "#666666" }],
  ["renderKundliBrihadHtml", { ...SECTIONS, Branding: API_DEFAULTS }, { primaryColor: "#1a1a1a" }],
  ["renderKundliBrihadHtml", { ...SECTIONS, Branding: API_DEFAULTS }, { secondaryColor: "#0b6b36", watermarkText: "DRAFT FOR REVIEW ONLY" }],
  ["renderKundliBrihadHtml", { ...SECTIONS, Branding: { ...API_DEFAULTS, PrimaryColor: "Yellow" } }, { watermarkText: "SAMPLE" }],
  ["renderKundliBrihadHtml", { ...SECTIONS, Branding: { ...API_DEFAULTS, PrimaryColor: "#0b5cad", CompanyName: "Json Co" } }, BLANK],
  ["renderKundliLiteHtml", {}, { primaryColor: "#ffe14d", secondaryColor: "hsl(210, 100%, 50%)", watermarkText: "CONFIDENTIAL", logoUrl: "//cdn.example/l.png" }],
  ["renderKundliLiteHtml", {}, { primaryColor: "notacolour", secondaryColor: "rgba(0,0,0,0.5)", watermarkText: "x".repeat(500), companyName: "Acme — Astro", footerText: "© Acme — <private>" }],
  ["renderKundliLiteHtml", {}, { primaryColor: " rgb(255 250 240)", secondaryColor: "#0000", watermarkText: "\u00a0😀😀😀😀😀😀😀😀 ਨਮੂਨਾ\ufeff" }],
  ["renderMangalDoshaHtml", { Locale: "pa", HasDosha: false, Status: "none", HousesOccupied: null }],
  ["renderMangalDoshaHtml", { HasDosha: true, Status: "constructor", HousesOccupied: [-4] }],
  // Chart n of the divisional charts has n planets in every house (11: more than any layout holds).
  ["renderKundliBrihadHtml", {
    Locale: "pa",
    DivisionalCharts: BODIES.map((_, n) => ({
      varga: `D${n + 1}`,
      lagna_sign: "Aries",
      planets: Array.from({ length: 12 }, (_, h) => BODIES.slice(0, n + 1).map((name) => ({ name, house: h + 1 }))).flat(),
    })),
  }],
  // Marathi planet and sign names, with no name_en to fall back on.
  ["renderKundliBrihadHtml", {
    Locale: "mr",
    Ascendant: { sign: "तूळ" },
    Planets: MARATHI.map((name, i) => ({ name, house_num: i + 1 })),
    DivisionalCharts: [{ varga: "D9", lagna_sign: "तूळ", planets: MARATHI.map((name, i) => ({ name, house: 12 - (i % 4) })) }],
  }],
  ["renderVarshaphalHtml", { SolarReturnISO: "2027-01-15t16:39" }],
  ["renderVarshaphalHtml", { SolarReturnISO: "2027-01-15 16:39:17.5" }],
  ["renderKundliLiteHtml", { Locale: "toString", GeneratedAt: "2026-11-22T10:00" }],
  ["renderKundliDetailedHtml", { Locale: "constructor", GeneratedAt: "2026-11-22T10:00:00.5" }],
  ["renderKundliBrihadHtml", { Locale: "__proto__", GeneratedAt: "2026-11-22T10:00:59" }],
  ["renderMatchMakingHtml", { Locale: "valueOf", GeneratedAt: "2026-11-22T00:00" }],
  ["renderDashaAnalysisHtml", { Locale: "hasOwnProperty", GeneratedAt: "2026-11-22T23:59" }],
  ["renderNumerologyHtml", { Locale: "toLocaleString", GeneratedAt: "2026-11-22T24:00" }],
  ["renderSadeSatiHtml", { Locale: "isPrototypeOf", GeneratedAt: "2026-02-30T10:00" }],
  ["renderVarshaphalHtml", { Locale: "propertyIsEnumerable", SolarReturnISO: "2027-01-15T16:39:17" }],
  ["renderMangalDoshaHtml", { Locale: "__defineGetter__", GeneratedAt: "2026-11-22T25:00" }],
  ["renderHoroscopeHtml", { language: "toString", rashi: "Aries", period: "weekly" }],
  ["renderKundliLiteHtml", { Locale: "pa", GeneratedAt: "0001-01-01T00:00:00Z", Subject: { Name: "Arjun Mehta" } }],
  ["renderKundliLiteHtml", { GeneratedAt: "2026-02-30" }],
  ["renderKundliLiteHtml", { GeneratedAt: "2026-11-22T23:59:60Z" }],
  ["renderKundliLiteHtml", { GeneratedAt: "2026-11-22T11:12:01.123456789+05:30" }],
  ["renderKundliLiteHtml", { LagnaSummary: "a\ufeff,b c\u0085,d 😀–😀–e", Ascendant: { pada: 1e21 } }],
  ["renderKundliLiteHtml", { Subject: { Name: "x" } }, { primaryColor: "rgb(1,\ufeff2,3)", secondaryColor: "rgb(1,\u00852,3)", companyName: "\u0085", footerText: "\ufeff" }],
  ["renderDashaAnalysisHtml", { Locale: "pa", ActivePath: false }],
  ["renderDashaAnalysisHtml", { Locale: "pa", ActivePath: { Maha: "", MahaBody: "ਫਲ" }, YoginiDashas: [{ Lord: "Mangala", DurationY: 1.0 }] }],
  ["renderSadeSatiHtml", { Locale: "pa", CurrentStatus: { status: "peak", moon_sign: "ਕਰਕ", saturn_sign: "ਮੀਨ" }, Past: [{ DurationYears: 7.25, SignsTraversed: ["ਕਰਕ"] }] }],
  ["renderVarshaphalHtml", { Locale: "pa", TargetYear: 2027, Muntha: { house: 8 } }],
  ["renderVarshaphalHtml", { SolarReturnISO: "2027-01-15T16:39:17Z" }],
  ["renderVarshaphalHtml", { SolarReturnISO: "2027-01-15T16:39:17Z", SolarReturnLocal: "2027-01-15 22:09 IST" }],
  ["renderVarshaphalHtml", { SolarReturnISO: "not a date", SolarReturnLocal: "" }],
  ["renderNumerologyHtml", { Locale: "pa", name: "Arjun Mehta", Subject: { Name: "" }, driver: 6, driver_factors: { planet: "Venus", day: "Friday" } }],
  ["renderKundliBrihadHtml", {
    Locale: "pa",
    Ascendant: { sign: "ਕੁੰਭ" },
    Planets: ["Sun", "Moon", "Mars", "Mercury", "Jupiter", "Venus", "Saturn", "Rahu", "Ketu"].map((name, i) => ({ name, house_num: [2, 2, 2, 4, 4, 4, 4, 9, 11][i] })),
    DivisionalCharts: [{ varga: "D9", lagna_sign: "Aries", planets: [{ name: "Sun", house: 4.0 }, { name: "Moon", house: "4" }, { name: "Mars", house: "4" }, { name: "Venus", house: 3 }] }],
    rajyoga_power: { percent: 5, planets: ["<img src=x>", "Sun"] },
    kp: { cusps: [{ house: 1 }], planet_significators: [{ key: "Sun", values: ["<b>1</b>", 4] }] },
  }],
  ["renderKundliLiteHtml", {}, { logoUrl: "https://cdn.example/a,,b->c.png?x=1&y='2'", secondaryColor: "rgb(1 2 3 / 50%)", watermarkText: "A/*B*/C", footerText: "F/*G*/H" }],
  // A field that should be a list and is not: listOf and listText.
  ...NOT_LISTS.flatMap((v) => [
    ["renderKundliBrihadHtml", {
      Ascendant: { sign: "Leo" },
      Planets: [{ name: "Sun", house_num: 1 }],
      DivisionalCharts: [{ varga: "D9", lagna_sign: "Aries", planets: v }],
      narrative_chapters: v,
      gems: { stones: v },
      chalit: { houses: [{ house: 1 }], planets: v },
      kp: { cusps: [{ house: 1 }], planet_significators: [{ key: "Sun", values: v }] },
      jaimini: { charakarakas: v, arudha_padas: [{ label: "AL" }] },
      lal_kitab: { planets: v, rins: [{ name: "Pitru" }] },
      ashtakavarga: { sav: [1, 2], prastar: v },
      varshaphal: [{ year: 2027, sahams: v, panchavargeeya: v }],
      mudda_timeline: { periods: [{ areas: v }] },
      rajyoga_power: { percent: 5, planets: v, swarnim_kaal: v },
    }],
    ...["en", "hi", "pa"].map((Locale) => ["renderMatchMakingHtml", {
      Locale,
      MangalDoshaBoy: { Computed: true, HasDosha: true, Type: "mild", HousesOccupied: v },
    }]),
    ["renderSadeSatiHtml", { Past: [{ SignsTraversed: v }], Current: { SignsTraversed: v } }],
  ]),
  // A null inside a list: the cases of Node's "a null inside a list", then one per rule of withoutNullItems.
  ["renderKundliBrihadHtml", { Planets: [null] }],
  ["renderKundliBrihadHtml", { Planets: ["x", null] }],
  ["renderKundliBrihadHtml", { Planets: [7, null] }],
  ["renderKundliBrihadHtml", { narrative_chapters: [{ key: "outlook" }, null] }],
  ["renderKundliDetailedHtml", { Planets: [{}, null] }],
  ["renderDashaAnalysisHtml", { AllMahadashas: [null] }],
  ["renderHoroscopeHtml", { slow_movers: [null] }],
  ["renderKundliBrihadHtml", {
    ashtakavarga: { sav: [1, null, 3], prastar: [null, { planet: "Sun", total: 48 }] },
    maitri: { order: ["Sun", null, "Moon"], tatkalik: [null, { planet: "Sun", relations: { Sun: "Neutral" } }] },
    rajyoga_power: { percent: 5, planets: ["Sun", null, "Moon"], swarnim_kaal: [{}, null, {}] },
    kp: { cusps: [null, { house: 1 }], planet_significators: [{ key: "Sun", values: [null, 4] }, { key: "Moon", values: [null] }] },
    avasthas: [null],
    gems: { stones: [null, { stone: "Ruby" }] },
  }],
  ["renderKundliLiteHtml", { Planets: [null, { name: "Sun" }, null] }],
  ["renderNumerologyHtml", { compatible_drivers: [null, 3, true] }],
  ["renderVarshaphalHtml", { Planets: [null, { name: "Sun" }, [null]] }],
  ["renderMangalDoshaHtml", { HasDosha: true, Cancelled: true, HousesOccupied: [-4, null, 1], CancelReasons: [null, "Mars in own sign"] }],
  ["renderMatchMakingHtml", { MangalDoshaBoy: { Computed: true, HasDosha: true, HousesOccupied: [null, -4], Cancelled: true, CancelReasons: ["a", null] } }],
  ["renderSadeSatiHtml", { Past: [null, { SignsTraversed: [null, "Leo"] }], Current: { SignsTraversed: [null, null] } }],
  // Text where an object belongs: Object.keys gives its UTF-16 units.
  ["renderKundliBrihadHtml", { kp: { cusps: [{ house: 1 }], ruling_planets: "xਕ😀" } }],
  // Chart symbols (* retro, ^ combust, □ vargottama, ↑ exalted, ↓ debilitated) in D1 and a varga chart.
  // No Locale, so the print tests' example() (the last plain case of a language) never picks it.
  ["renderKundliBrihadHtml", {
    Ascendant: { sign: "Leo" },
    Planets: [
      { name: "Jupiter", house_num: 9, retro: true, vargottama: true },
      { name: "Mercury", house_num: 4, combust: true, dignity: "exalted" },
      { name: "Saturn", house_num: 7, retro: true, combust: true, vargottama: true, dignity: "debilitated" },
      { name: "Venus", house_num: 4, combust: 0, vargottama: "", dignity: "own_sign" },
    ],
    DivisionalCharts: [
      { varga: "D9", lagna_sign: "Leo", planets: [{ name: "Jupiter", house: 9, retro: true, vargottama: true, dignity: "exalted" }, { name: "Sun", house: 1, combust: 1, dignity: 5 }] },
      { varga: "D10", lagna_sign: "Aries", planets: [{ name: "Moon", house: 2, dignity: "debilitated", vargottama: "<b>" }] },
    ],
  }],
];
const LOCALES = ["en", "hi", "mr", "te", "ta", "kn", "ml", "gu", "bn", "pa"];
const BRANDING = {
  companyName: "Acme Astro",
  logoUrl: "https://cdn.example/acme/logo.png",
  primaryColor: "#6b21a8",
  secondaryColor: "#9333ea",
  footerText: "Acme Astro · confidential",
  watermarkText: "SAMPLE",
};
const REPORTS = {
  "/v1/reports/kundli/lite": "renderKundliLiteHtml",
  "/v1/reports/kundli/detailed": "renderKundliDetailedHtml",
  "/v1/reports/kundli/brihad": "renderKundliBrihadHtml",
  "/v1/reports/match-making": "renderMatchMakingHtml",
  "/v1/reports/dasha-analysis": "renderDashaAnalysisHtml",
  "/v1/reports/numerology": "renderNumerologyHtml",
  "/v1/reports/sade-sati": "renderSadeSatiHtml",
  "/v1/reports/varshaphal": "renderVarshaphalHtml",
  "/v1/reports/mangal-dosha": "renderMangalDoshaHtml",
};
const cases = [];
const seen = new Set();
function addCase(fn, args) {
  const key = fn + JSON.stringify(args);
  if (seen.has(key)) return;
  seen.add(key);
  cases.push({ fn, args });
}
for (const c of recorded) addCase(c.fn, c.args.length === 1 ? [c.args[0], null] : c.args);
// Horoscope reports have no example response (the examples run without a
// live corpus); render the Node test inputs in every locale instead.
for (const c of recorded.filter((r) => r.fn === "renderHoroscopeHtml")) {
  for (const loc of ["en", "hi", "mr", "te", "ta", "kn", "ml", "gu", "bn", "pa"]) {
    addCase(c.fn, [{ ...c.args[0], language: loc }, c.args[1] ?? null]);
  }
}
if (existsSync(EXAMPLES)) {
  const ex = JSON.parse(readFileSync(EXAMPLES, "utf8"));
  for (const [path, fn] of Object.entries(REPORTS)) {
    const resp = ex[path]?.response;
    if (!resp || typeof resp !== "object") continue;
    for (const loc of LOCALES) addCase(fn, [{ ...resp, Locale: loc }, null]);
    addCase(fn, [resp, BRANDING]);
    addCase(fn, [{ ...resp, Locale: "hi" }, BRANDING]);
  }
} else {
  console.warn(`examples.json not found at ${EXAMPLES}; only the Node test inputs are used.`);
}
for (const [fn, data, branding] of EDGE_CASES) addCase(fn, [data, branding ?? null]);

// Render.
rmSync(OUT, { recursive: true, force: true });
mkdirSync(join(OUT, "golden"), { recursive: true });
const counters = {};
const index = [];
for (const c of cases) {
  const short = c.fn.replace(/^render/, "").replace(/Html$/, "");
  const name = short[0].toLowerCase() + short.slice(1);
  counters[name] = (counters[name] ?? 0) + 1;
  const id = `${name}-${String(counters[name]).padStart(3, "0")}`;
  const args = JSON.parse(JSON.stringify(c.args));
  const html = pdf[c.fn](args[0], args[1] ?? undefined);
  writeFileSync(join(OUT, "golden", `${id}.html`), html);
  index.push({ id, fn: c.fn, data: c.args[0], branding: c.args[1] });
}
writeFileSync(join(OUT, "cases.json"), JSON.stringify(index, null, 1) + "\n");

// Text helpers: every string in the inputs, through humanize / cleanNarrative / esc.
const strings = new Set();
const walk = (v) => {
  if (typeof v === "string") strings.add(v);
  else if (Array.isArray(v)) v.forEach(walk);
  else if (v && typeof v === "object") Object.values(v).forEach(walk);
};
for (const c of cases) walk(c.args);
for (const s of [
  "A — B", "x – y", "a -> b => c", "—", " – ", "word —", "— word", "a , , b", "(, x ,)",
  "In Vedic astrology the chart is read on three levels: birth, dasha and transit. It is about guidance.",
  "the native's career; The native is calm; native's luck; native",
  "जातक की कुंडली में जातक को लाभ। जातक",
  "जातकाच्या जीवनात जातकाला यश जातक",
  "ਤੁਸੀਂ ਮਿਹਨਤ — ਧੀਰਜ ਨਾਲ ਫਲ ਪਾਉਂਦੇ ਹੋ; native", "😀–😀–e", "x\u0085", "\ufeffx , y\u180e",
  "फल। यह कुंडली जीवन के तीन स्तरों पर है और यह शास्त्र है। अंत",
  "फल। जन्म और गोचर, इन तीन स्तरों पर देख कर कहिए। अंत",
]) strings.add(s);
const text = [];
for (const s of [...strings].sort()) {
  const row = { s, humanize: pdf.humanize(s), esc: pdf.esc(s), clean: {} };
  for (const loc of ["en", "hi", "mr", "te", "gu", "pa"]) row.clean[loc] = pdf.cleanNarrative(s, loc);
  text.push(row);
}
writeFileSync(join(OUT, "text.json"), JSON.stringify(text, null, 1) + "\n");

// Brihad running header/footer, TOC, section tagging, print geometry and the outline writer.
const TOC_ENTRIES = [
  { title: "Part 1: Birth Details", page: 3 },
  { title: "Planets & <Houses>", page: 7 },
  { title: "भाग 2: दशा", page: 12 },
  { title: "ਭਾਗ 3: ਯੋਗ ਅਤੇ ਦੋਸ਼", page: 20 },
];
// A 3-page xref-table PDF, as in the Node SDK's outline test, with document information and binary bytes.
function minimalPdf() {
  const objs = ["<< /Type /Catalog /Pages 2 0 R >>", "<< /Type /Pages /Kids [3 0 R 4 0 R 5 0 R] /Count 3 >>"];
  for (let i = 0; i < 3; i++) objs.push("<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>");
  objs.push("<< /Title (Birth chart) /Creator (\u0080\u0099\u00ff) >>");
  let body = "%PDF-1.4\n%\u0080\u0099\u00ff\n";
  let xref = "0000000000 65535 f \n";
  objs.forEach((o, i) => {
    xref += `${String(body.length).padStart(10, "0")} 00000 n \n`;
    body += `${i + 1} 0 obj\n${o}\nendobj\n`;
  });
  const at = body.length;
  body += `xref\n0 7\n${xref}trailer\n<< /Size 7 /Root 1 0 R /Info 6 0 R >>\nstartxref\n${at}\n%%EOF\n`;
  return Buffer.from(body, "latin1");
}
const outlineItems = [
  { title: "ਭਾਗ 1: ਆਧਾਰ", page: 1, level: 1 },
  { title: "Planets (D1) \\ 😀", page: 2, level: 2 },
  { title: "ജനന വിവരം", page: 99, level: 2 },
  { title: " ", page: 2, level: 1 },
  { title: "பகுதி 2", page: 3, level: 1 },
];
// [report's Branding, caller's branding] for the running header and footer.
const PAIRS = [
  [null, null],
  [null, BRANDING],
  [API_DEFAULTS, null],
  [API_DEFAULTS, BRANDING],
  [API_DEFAULTS, BLANK],
  [API_DEFAULTS, { secondaryColor: "#0b6b36" }],
  [API_DEFAULTS, { primaryColor: "#1a1a1a" }],
  [API_DEFAULTS, { primaryColor: "#1a1a1a", secondaryColor: "#666666" }],
  [{ CompanyName: "Acme & Co", FooterText: "Json footer", PrimaryColor: "gold" }, BLANK],
  [null, { companyName: "Acme — Astro", footerText: "© Acme — <private>" }],
];
const COLOURS = [
  "#0B5CAD", "#05a", "#05af", "#0b5cadff", "#0b5cad80", "RebeccaPurple", "rgb(11, 92, 173)", "rgb(11 92 173)",
  "rgba(0,0,0,0.5)", "rgb(1 2 3 / 50%)", "hsl(210, 100%, 50%)", "hsl(725.5 33.3% 64.7%)", "rgb(100%, 0%, 0%)",
  "rgb(127.5,0,300)", "rgb(50%, 25%, 12.5%)", " #ffe14d ", "\ufeffred\u00a0", "red\u0085", "\u017filver",
  "rgb(1,\ufeff2,3)", "", "  ", "constructor", "toString", "inherit", "transparent", "#0000", "rgb(1,2)",
  "#12345", "rgb(1.2.3, 4, 5)", "hsl(1,2,3)", "red" + " ".repeat(70) + "x", "#\u0663\u0663\u0663",
];
const PRINT_OPTIONS = [
  {},
  { format: "A4", landscape: false, printBackground: true, displayHeaderFooter: false },
  { margin: { top: "40mm", left: "0" } },
  { margin: { top: "12", right: "1.5CM", bottom: ".5In", left: " 7mm\u00a0" } },
  { margin: { top: "1mm}body{display:none", bottom: " ", left: "-3mm", right: "1." } },
  { format: "A3" }, { format: "A5" }, { format: "Letter" }, { format: "Legal" }, { format: "Tabloid" },
  { landscape: true },
  { format: "A5", landscape: true },
  { format: "Letter", landscape: true, margin: { top: "1in" } },
  { format: "A5", preferCSSPageSize: true },
  { format: "A5", preferCSSPageSize: false },
  { printBackground: false },
  { displayHeaderFooter: true, footerTemplate: "<b>x</b>" },
  { displayHeaderFooter: true, footerTemplate: "" },
  { displayHeaderFooter: true },
  { footerTemplate: "<b>x</b>" },
  { margin: { top: "26mm", right: "0mm", bottom: "16mm", left: "0mm" }, displayHeaderFooter: true, footerTemplate: "f", printBackground: false },
];
const brihad = {
  colours: COLOURS.map((value) => {
    const rgb = pdf.colors.parseColor(value) ?? null;
    return {
      value,
      rgb,
      printable: pdf.colors.printableColor(value, "#1a1a1a"),
      seeThrough: rgb && pdf.colors.seeThrough(rgb),
      tint: rgb && pdf.colors.tintOnWhite(rgb, 5),
    };
  }),
  printCss: PRINT_OPTIONS.map((options) => ({ options, css: pdf.printOptionsCss(options) })),
  headers: PAIRS.map(([report, caller]) => ({
    report,
    caller,
    header: pdf.brihadHeaderTemplate(report ?? undefined, caller ?? undefined),
    footer: pdf.brihadFooterTemplate(report ?? undefined, caller ?? undefined),
  })),
  a4: pdf.A4_PRINT_OPTIONS,
  outline: {
    pdf: minimalPdf().toString("base64"),
    items: outlineItems,
    result: Buffer.from(pdf.addPdfOutline(new Uint8Array(minimalPdf()), outlineItems)).toString("base64"),
  },
  toc: LOCALES.filter((l) => pdf.TOC_HEADING[l]).map((l) => ({
    heading: pdf.TOC_HEADING[l],
    entries: TOC_ENTRIES,
    html: pdf.buildBrihadToc(TOC_ENTRIES, pdf.TOC_HEADING[l]),
  })),
  tagged: index
    .filter((c) => c.fn === "renderKundliBrihadHtml")
    .map((c) => {
      const { html, titles } = pdf.tagBrihadSectionsForToc(readFileSync(join(OUT, "golden", `${c.id}.html`), "utf8"));
      return { id: c.id, titles, sha256: createHash("sha256").update(html).digest("hex") };
    }),
};
writeFileSync(join(OUT, "brihad.json"), JSON.stringify(brihad, null, 1) + "\n");

const byFn = {};
for (const c of index) byFn[c.fn] = (byFn[c.fn] ?? 0) + 1;
console.log(`${index.length} golden HTML files (${recorded.length} calls recorded from the Node tests).`);
console.log(byFn);
console.log(`${text.length} text-helper rows.`);
