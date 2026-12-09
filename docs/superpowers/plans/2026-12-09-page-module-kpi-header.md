# Kompakte KPI-Übersicht im Seitenmodul – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Der Header im Seitenmodul zeigt statt einer reinen Pageviews-Linie eine kompakte KPI-Zeile mit Trends, zwei Linien (Pageviews, Besucher), Markierungen „Seite geändert“ und einen Umschalter 7 T / 30 T ohne Reload.

**Architecture:** Ein neuer `PageHeaderDataBuilder` stellt pro Zeitraum (7, 30) KPIs, Serien und Markierungs-Indizes zusammen – ausschließlich aus Summary-Tabellen und `sys_history`. Der Listener rendert beide Zeiträume in ein Template; ein kleines ES-Modul schaltet die Panels um. Die Trend-Logik wird aus dem Controller in einen geteilten `TrendBuilder` ausgelagert.

**Tech Stack:** PHP 8.2+/TYPO3 14, Doctrine DBAL 4 (`TYPO3\CMS\Core\Database\Connection::PARAM_*`), Fluid via `BackendViewFactory`, Chart.js aus EXT:dashboard (Import-Map `chart.js`), PHPUnit (testing-framework).

**Spec:** `docs/superpowers/specs/2026-12-09-page-module-kpi-header-design.md`

## Global Constraints

- Ansicht kompakt: eine Kartenhöhe, Graph ca. 60 px (`.analytics-chart-xs` bleibt die Höhe).
- KPIs ohne Daten entfallen (kein Engagement → keine Verweildauer; keine GSC-Impressions → keine Google-Zahlen).
- Nur Summary-Tabellen / `sys_history`, keine Scans über `tx_analytics_event`.
- Light- und Dark-Mode: nur bestehende CSS-Variablen (`--analytics-*`) und die Palette aus `analytics-charts.js` verwenden.
- Backend-Texte deutsch (wie alle übrigen Backend-Views), Zahlen deutsch formatiert (`1.234`, `41,2 %`).
- Keine neuen Abhängigkeiten, kein neues Chart.js-Plugin-Paket.
- Nur Branch `main` (2.x), kein v11-Backport.

## Review Focus

1. **Neue Seite ohne jegliche Daten** → Header erscheint trotzdem, zeigt `0` Pageviews/Besucher ohne Trend-Pfeil („kein Vergleich“), leeres Diagramm im Stil von `.analytics-chart-empty`, kein PHP-Fehler.
2. **Tage ohne Aufrufe mitten im Zeitraum** → Serie enthält `0` für diese Tage; Länge ist immer `days + 1` (heute inklusive), sonst rutschen Markierungen auf den falschen Tag.
3. **Viele Änderungen (z. B. 40 Saves an einem Tag, auch an gelöschten Inhaltselementen oder Übersetzungen)** → eine Markierung pro Tag mit Anzahl; Workspace-Änderungen (`workspace <> 0`) zählen nicht.
4. **Umschalten auf 30 T** → Diagramm im zuvor versteckten Panel hat die volle Breite (Chart.js-Resize nach dem Einblenden), `aria-pressed` wechselt.
5. **Vorperiode mit 0 Sessions bzw. 0 Engagement** → kein Division-by-zero, Trend entfällt statt „+∞ %“.

---

## File Structure

| Datei | Verantwortung |
|---|---|
| `Classes/Service/TrendBuilder.php` (neu) | Trend-Arrays (`label`, `direction`, `sentiment`) – aus Controller extrahiert |
| `Classes/Controller/AnalyticsModuleController.php` | nutzt `TrendBuilder` statt privater Methoden |
| `Classes/Domain/Repository/ChangeHistoryRepository.php` (neu) | Änderungstage einer Seite aus `sys_history` |
| `Classes/Domain/Repository/SummaryRepository.php` | neue `getDailySeriesForPage()`, `getSearchConsoleSummaryForPage()` bekommt `$offsetDays` |
| `Classes/Service/PageHeaderDataBuilder.php` (neu) | baut das View-Modell pro Zeitraum |
| `Classes/EventListener/PageModuleAnalyticsHeaderListener.php` | ruft Builder für 7 und 30, lädt JS-Modul |
| `Resources/Private/Templates/PageModule/HeaderChart.html` | neues Markup |
| `Resources/Public/JavaScript/analytics-charts.js` | Typ `multi-line` + Markierungen |
| `Resources/Public/JavaScript/page-header.js` (neu) | Umschalter 7 T / 30 T |
| `Resources/Public/Css/Analytics.css` | KPI-Zeile, Umschalter |
| `Documentation/Backend.md` | Abschnitt „Page module“ |

---

### Task 1: TrendBuilder extrahieren

**Files:**
- Create: `Classes/Service/TrendBuilder.php`
- Modify: `Classes/Controller/AnalyticsModuleController.php` (private `buildTrend`, `buildRateTrend`, `trend`, `trendOfNullable` ~Z. 331, 440–490 entfernen; Konstruktor um `TrendBuilder $trendBuilder` ergänzen)
- Test: `Tests/Unit/Service/TrendBuilderTest.php`

**Interfaces:**
- Produces: `final class TrendBuilder` mit
  - `relative(int $current, int $previous, bool $higherIsBetter = true): ?array` (= bisheriges `buildTrend`)
  - `relativeOfNullable(?int $current, ?int $previous, bool $higherIsBetter = true): ?array`
  - `points(float $current, float $previous, bool $higherIsBetter): array` (= bisheriges `buildRateTrend`)
  - Rückgabe jeweils `array{label: string, direction: 'up'|'down'|'flat', sentiment: 'positive'|'negative'|'neutral'}`

- [ ] **Step 1: Failing test** – `TrendBuilderTest`:
  - `relative(112, 100)` → `['label' => '+12 %', 'direction' => 'up', 'sentiment' => 'positive']`
  - `relative(90, 100)` → label `'−10 %'` (echtes Minus U+2212), direction `down`, sentiment `negative`
  - `relative(5, 0)` → `null`
  - `relative(100, 100)` → label `'±0 %'`, direction `flat`, sentiment `neutral`
  - `points(41.2, 44.5, false)` → label `'−3,3 Pp.'`, direction `down`, sentiment `positive`
  - `relativeOfNullable(null, 10)` → `null`
- [ ] **Step 2:** `.Build/bin/phpunit -c .Build/vendor/typo3/testing-framework/Resources/Core/Build/UnitTests.xml Tests/Unit/Service/TrendBuilderTest.php` → FAIL (Klasse fehlt)
- [ ] **Step 3:** Klasse anlegen (Logik 1:1 aus dem Controller verschieben), sofort `git add Classes/Service/TrendBuilder.php`; Controller auf `$this->trendBuilder->…` umstellen.
- [ ] **Step 4:** Unit-Test PASS; Functional `Tests/Functional/Controller/AnalyticsModuleControllerTest.php` weiterhin PASS (Aufruf siehe `Documentation/Development.md`).
- [ ] **Step 5: Commit** `refactor: Trend-Berechnung in TrendBuilder auslagern`

### Task 2: Datenquellen – Tagesserie, GSC-Vorperiode, Änderungshistorie

**Files:**
- Modify: `Classes/Domain/Repository/SummaryRepository.php`
- Create: `Classes/Domain/Repository/ChangeHistoryRepository.php`
- Test: `Tests/Functional/Domain/Repository/SummaryRepositoryTest.php`, `Tests/Functional/Domain/Repository/ChangeHistoryRepositoryTest.php`

**Interfaces:**
- Produces:
  - `SummaryRepository::getDailySeriesForPage(int $pageId, int $days): array{labels: list<string>, pageviews: list<int>, visitors: list<int>}` – Labels `Y-m-d` (UTC-Tagesbuckets wie `getDailyPageviewsSeriesForPage`), **genau `$days + 1` Einträge** von `daysAgoTimestamp($days)` bis heute, Lücken = 0; Summen über alle Sprachen/Content-Identifier.
  - `SummaryRepository::getSearchConsoleSummaryForPage(int $pageId, int $days, int $offsetDays = 0): array` – gleiche Rückgabe wie bisher, Fenster über `periodBounds($days, $offsetDays)`; bei `$offsetDays = 0` identisches Verhalten wie heute.
  - `ChangeHistoryRepository::getChangeCountsByDay(int $pageId, int $fromTimestamp): array<string,int>` – `Y-m-d` (UTC) ⇒ Anzahl `sys_history`-Einträge mit `tstamp >= $fromTimestamp`, `workspace = 0`, und (`tablename = 'pages'` AND `recuid` = `$pageId` oder eine Übersetzung mit `l10n_parent = $pageId`) ODER (`tablename = 'tt_content'` AND `recuid` IN uids aus `tt_content` mit `pid = $pageId`, **ohne** Deleted-Restriction). Aufsteigend nach Tag sortiert.

- [ ] **Step 1: Failing tests**
  - `getDailySeriesForPageFillsMissingDaysWithZero`: Fixture-Seite mit Daten heute (10/8) und vor 2 Tagen (4/3), `$days = 6` → `count(labels) === 7`, `pageviews === [0,0,0,0,4,0,10]`, `visitors === [0,0,0,0,3,0,8]`, letztes Label = heute.
  - `getDailySeriesForPageReturnsZerosForPageWithoutData`: Seite 999 → 7 Nullen je Serie.
  - `getSearchConsoleSummaryForPageWithOffsetUsesPreviousWindow`: GSC-Zeilen heute (clicks 5) und vor 10 Tagen (clicks 7) → `($id, 6, 0)['clicks'] === 5`, `($id, 6, 7)['clicks'] === 7`.
  - `ChangeHistoryRepositoryTest::countsPageAndContentChangesPerDay`: `sys_history`-Fixture: 2× pages/recuid 8 heute, 1× tt_content (uid 30, pid 8, deleted=1) heute, 1× tt_content (uid 31, pid 9) heute, 1× pages/8 mit `workspace = 1` heute, 1× pages/8 vor 40 Tagen → `getChangeCountsByDay(8, today-30d) === [today => 3]`.
  - `ChangeHistoryRepositoryTest::countsChangesOfPageTranslations`: pages uid 80 mit `l10n_parent = 8`, Historie auf 80 → zählt für Seite 8.
- [ ] **Step 2:** Functional-Tests laufen lassen → FAIL.
- [ ] **Step 3:** Implementieren; `ChangeHistoryRepository` sofort `git add`. Subquery für tt_content-/pages-uids als zwei vorgeschaltete Queries (uid-Listen) statt SQL-Subselect, damit DBAL-portabel; Restrictions per `getRestrictions()->removeAll()`.
- [ ] **Step 4:** Tests PASS, bestehende `SummaryRepositoryTest` weiterhin grün.
- [ ] **Step 5: Commit** `feat: Tagesserie, GSC-Vorperiode und Änderungshistorie für den Seitenheader`

### Task 3: PageHeaderDataBuilder

**Files:**
- Create: `Classes/Service/PageHeaderDataBuilder.php`
- Test: `Tests/Unit/Service/PageHeaderDataBuilderTest.php` (Repositories als Stubs)

**Interfaces:**
- Consumes: Task 1 `TrendBuilder`, Task 2 Methoden, bestehend `getPreviousPeriodKpisForPage`, `getBounceStatsForPage`, `getEngagementForPage(int, int, int $offsetDays)`.
- Produces: `build(int $pageId, int $days): array` mit
  ```
  [
    'days' => int,
    'kpis' => list<array{key: string, label: string, value: string, note: ?string, trend: ?array}>,
    'chart' => array{labels: list<string>, series: list<array{name: string, data: list<int>}>, markers: list<array{index: int, count: int}>},
    'hasData' => bool,   // pageviews > 0 im Zeitraum
  ]
  ```
  KPI-Reihenfolge und Regeln:
  | key | label | value | note | trend | weglassen wenn |
  |---|---|---|---|---|---|
  | `pageviews` | Pageviews | `1.234` | – | `relative(cur, prev.pageviews)` | nie |
  | `visitors` | Besucher | `812` | – | `relative(cur, prev.unique_visitors)` | nie |
  | `bounceRate` | Absprung | `41,2 %` | – | `points(cur, prev.rate, false)`, `null` wenn prev.sessions = 0 | sessions = 0 |
  | `engagedTime` | Ø Verweildauer | `0:52` (m:ss, Median) | – | `relativeOfNullable(cur median, prev median)` | median `null` |
  | `searchClicks` | Google-Klicks | `38` | `Ø Pos. 7,4` | `relative(cur clicks, prev clicks)` | impressions = 0 |

  Vorperiode: `getPreviousPeriodKpisForPage($pageId, $days)` bzw. `offsetDays = $days + 1` für Engagement und GSC. Serien-Namen: `Pageviews`, `Besucher`. Markierungen: Index = Position des Tages-Labels in `chart.labels`; Tage außerhalb der Labels verwerfen. Änderungen ab `daysAgo($days)` (UTC-Mitternacht, gleich wie die Labels).

- [ ] **Step 1: Failing tests**
  - `buildOmitsEngagementAndSearchKpisWithoutData` → `array_column($result['kpis'], 'key') === ['pageviews', 'visitors', 'bounceRate']` (sessions > 0, median null, impressions 0)
  - `buildFormatsValuesInGerman` → pageviews 1234 ⇒ `'1.234'`, rate 41.2 ⇒ `'41,2 %'`, median 52000 ms ⇒ `'0:52'`, median 125000 ⇒ `'2:05'`, Position 7.43 ⇒ note `'Ø Pos. 7,4'`
  - `buildHasNoTrendWhenPreviousPeriodIsEmpty` → alle `trend === null` bei Vorperiode 0
  - `buildMapsChangeDaysToLabelIndexes` → Labels 7 Tage, Änderungen `{label[2]: 3, '1999-01-01': 1}` ⇒ `markers === [['index' => 2, 'count' => 3]]`
  - `buildReportsNoDataForEmptyPage` → `hasData === false`, kpis pageviews/visitors mit `'0'`
- [ ] **Step 2:** FAIL
- [ ] **Step 3:** Implementieren, `git add`.
- [ ] **Step 4:** PASS
- [ ] **Step 5: Commit** `feat: Datenmodell für die KPI-Zeile im Seitenmodul`

### Task 4: Listener, Template, CSS

**Files:**
- Modify: `Classes/EventListener/PageModuleAnalyticsHeaderListener.php` – Konstruktor: `SummaryRepository` ersetzen durch `PageHeaderDataBuilder`; `render()` übergibt `ranges => [7 => build(id, 6), 30 => build(id, 29)]`, `defaultRange => 7`, lädt zusätzlich `@datamints/analytics/page-header.js`. Hinweis: „7 Tage“ = `$days = 6` (heute + 6 Tage = 7 Buckets), entsprechend 30 → 29.
- Modify: `Resources/Private/Templates/PageModule/HeaderChart.html`
- Modify: `Resources/Public/Css/Analytics.css` (Abschnitt „Page module header“)
- Modify: `Tests/Unit/EventListener/PageModuleAnalyticsHeaderListenerTest.php` (Stub umstellen; bestehende 5 Tests bleiben)

Markup-Vorgaben (Klassen sind die Schnittstelle zu Task 5):
- Header-Zeile: Titel „Analytics“, Umschalter `<div class="btn-group btn-group-sm analytics-range-toggle" role="group" aria-label="Zeitraum">` mit `<button type="button" class="btn btn-default" data-analytics-range="7" aria-pressed="true">7 T</button>` / `30 T`, rechts Link „Details →“ (bestehende URL).
- Pro Zeitraum `<div class="analytics-range-panel" data-analytics-range-panel="7">` (30er mit `hidden`).
- KPI-Zeile `<dl class="analytics-header-kpis">` – je KPI `<div class="analytics-header-kpi"><dt>label</dt><dd>value + kompakter Trend</dd></div>`; Trend als Pfeil + Label mit `analytics-kpi-trend-{sentiment}`, `title="vs. Vorperiode"`; `note` klein dahinter. Kein Kartenraster wie im Modul – eine umbrechende Zeile (`display:flex; flex-wrap:wrap; gap`).
- Canvas: `data-analytics-chart='1' data-chart-type='multi-line' data-chart-dict='{range.chart -> f:format.json()}'`, `aria-label` „Liniendiagramm: Pageviews und Besucher der letzten N Tage“, in `.analytics-chart.analytics-chart-xs`.
- Card-Footer entfällt (Link wandert in den Header) – spart Höhe.

- [ ] **Step 1:** Listener-Unit-Test an neuen Konstruktor anpassen → zunächst FAIL (Konstruktor-Signatur).
- [ ] **Step 2:** Listener + Template + CSS umsetzen.
- [ ] **Step 3:** Unit-Tests PASS.
- [ ] **Step 4: Commit** `feat: kompakte KPI-Zeile im Seitenmodul-Header`

### Task 5: Diagrammtyp `multi-line` mit Markierungen + Umschalter

**Files:**
- Modify: `Resources/Public/JavaScript/analytics-charts.js`
- Create: `Resources/Public/JavaScript/page-header.js` (sofort `git add`)

**Interfaces:**
- Consumes: `chart`-Struktur aus Task 3, Markup aus Task 4.

- [ ] **Step 1:** `buildMultiLineConfig(canvas, chartData, t)` in `analytics-charts.js`: je Serie ein Dataset in Palette-Slot-Reihenfolge (`t.palette[0]`, `t.palette[1]`), zweite Serie `borderDash: [4, 3]`, keine Fläche, `pointRadius: 0` (kompakt), Legende unten klein (wie stacked-bar, `pointStyle: 'line'`); x-Ticks wie `buildLineConfig` (Datum `dd.MM.`), y max. 3 Ticks. Tooltip-Footer: wenn Marker auf dem Index ⇒ `Seite geändert (n Änderungen)` bzw. `(1 Änderung)`.
- [ ] **Step 2:** Markierungen als **lokales** Inline-Plugin im Config-Objekt (`plugins: [{ id: 'analyticsChangeMarkers', afterDatasetsDraw(chart) {...} }]`): gestrichelte senkrechte Linie bei `chart.scales.x.getPixelForValue(index)` in `t.textVariant`, Breite 1. Kein globales `Chart.register`.
- [ ] **Step 3:** `buildConfig()` und `hasData()` um `'multi-line'` erweitern (`hasData`: irgendein Wert > 0 in irgendeiner Serie). Re-Theming funktioniert über bestehendes `rethemeCharts()` – prüfen, dass Inline-Plugins beim Ersetzen von `chart.options`/`config` erhalten bleiben (sonst in `rethemeCharts` auch `chart.config.plugins` setzen).
- [ ] **Step 4:** `page-header.js`: Klick auf `[data-analytics-range]` in `.analytics-page-header` ⇒ alle Panels `hidden` außer dem gewählten, `aria-pressed` setzen, danach `Chart.getChart(canvas)?.resize()` für Canvases im eingeblendeten Panel (Import `Chart` aus `chart.js`). Event-Delegation am Dokument, damit es nach Seitenmodul-Reloads funktioniert.
- [ ] **Step 5: Manuelle Verifikation in der Demo** (`ddev typo3 cache:flush`, Fake-Daten mit `--with-engagement`, eine Seite ein paarmal speichern): Seitenmodul öffnen, prüfen: KPI-Zeile in einer Zeile, Markierung auf heute mit Tooltip-Anzahl, Umschalten 7/30 mit voller Diagrammbreite, Light und Dark Mode (Benutzereinstellungen → Farbschema), Seite ohne Daten (Review Focus 1). `node --test Tests/JavaScript/*.test.mjs` bleibt grün.
- [ ] **Step 6: Commit** `feat: Diagrammtyp multi-line mit Änderungsmarkierungen und Zeitraum-Umschalter`

### Task 6: Doku

**Files:**
- Modify: `Documentation/Backend.md` (Abschnitt „Page module“, Z. 72–77)

- [ ] **Step 1:** Text ersetzen: KPI-Zeile (welche Werte, wann sie fehlen, Trend gegenüber dem vorherigen gleich langen Zeitraum), zwei Linien, Markierungen „page changed“ (aus der Änderungshistorie der Seite und ihrer Inhaltselemente, ohne Workspaces), Umschalter 7/30 Tage. Englisch.
- [ ] **Step 2:** Screenshot `Documentation/Images/page-module-header.png` aus der Demo-Instanz neu erstellen (Light Mode).
- [ ] **Step 3:** Komplette Suite: Unit, Functional, JavaScript → alle grün.
- [ ] **Step 4: Commit** `docs: KPI-Zeile im Seitenmodul`
