# Engagement- und Event-Tracking – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ein optionales, consent-blockierbares Vanilla-JS-Script ergänzt serverseitig gezählte Pageviews um aktive Verweildauer, Scrolltiefe und eigene Events. Die Werte werden aggregiert und im Analytics-Modul angezeigt.

**Architecture:** Das Script sendet einen gebündelten Beacon an `POST <site-base>/_analytics/collect`. Eine neue PSR-15-Middleware ordnet ihn über den serverseitig berechneten `visitor_hash` dem bestehenden `tx_analytics_event` zu und schreibt per `GREATEST()`. Eigene Events landen in einer neuen Rohtabelle. Der bestehende `AggregationTask` baut daraus neue Summary-Spalten und -Tabellen. Das Backend erhält einen Engagement-Abschnitt in der Seitenansicht und eine neue Ansicht „Events“.

**Tech Stack:** PHP 8.2, TYPO3 14.1 (Site Sets, PSR-15, PSR-14, AssetCollector, `RateLimiterFactory`), Doctrine DBAL 4, Fluid, Chart.js aus EXT:dashboard, Vanilla JS (ES2017, klassisches Script, kein Build), `node --test` ohne Pakete.

**Spec:** `docs/superpowers/specs/2026-12-04-engagement-and-events-design.md` (Mockup: `docs/superpowers/specs/2026-12-04-engagement-and-events-mockup.html`)

## Global Constraints

- TYPO3 `^14.1`, PHP `^8.2`; keine neuen Composer- oder npm-Abhängigkeiten.
- Frontend-Script: Vanilla JS, kein Build-Tool, keine Libraries, Ziel 2–4 KB minifiziert. Ausgeliefert als **klassisches Script** (kein `type="module"`), weil Consent-Manager `type="text/plain"` auf `text/javascript` zurücksetzen. Kein Cookie, kein localStorage, kein sessionStorage.
- Vor dem Consent ist das Script vollständig inaktiv: keine Observer, keine Listener, keine Zeitmessung, keine Pufferung. `track`-Aufrufe vor dem Consent werden verworfen.
- Endpunkt antwortet **immer `204`** ohne Body. Er legt nie einen `tx_analytics_event` an.
- Slug-Regex für Kategorie und Name: `^[a-z0-9-]{1,40}$`. Standardkategorie: `default`.
- Limits: Body ≤ 4096 Bytes · `t` ≤ 14 400 000 ms · `s` 0–100 · `d` ≤ 14 400 000 ms · ≤ 20 Events pro Pageview (über alle Beacons) · `maxEventTypesPerDay` Standard 50 · Rate-Limit 30 Beacons/Minute pro Site + `visitor_hash`.
- Zuordnungstoleranz: 10 s (`request_time` ∈ `[loadTime − 10, now]`, `loadTime = now − ceil(d/1000)`).
- „Gelesen“-Schwellen: `engaged_ms ≥ 30000` **oder** `max_scroll ≥ 75`.
- `engaged_ms`/`max_scroll` sind `NULL` = kein Beacon. Nie mit 0 vermischen.
- Alle Engagement- und Event-Kennzahlen beziehen sich nur auf gemessene Views/Besucher (Formeln: Spec, Abschnitt „Kennzahlen-Definitionen“).
- Die Events-Ansicht zeigt immer genau eine Site; Event-Namen verschiedener Sites werden nie zusammengefasst.
- Backend: Texte Deutsch; Light und Dark Mode über `--typo3-*`-Variablen, `light-dark()` und `PALETTE`/`NEUTRAL` in `analytics-charts.js`, live umschaltbar.
- Engagement aktiv nur bei `analytics.enabled: true` (config.yaml) **und** eingebundenem Site Set mit `analytics.engagement.enabled = true`.
- Commits: Deutsch, im Stil des Repos, mit `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Neu angelegte Dateien sofort `git add`.

## Review Focus

1. **Beacon nach Mitternacht** (Pageview 23:59:50, Beacon 00:00:20): Der Hash muss mit dem Datum von `loadTime` berechnet werden, nicht mit `now`, sonst geht jeder solche Beacon verloren. → Test in Task 4.
2. **Zwei Tabs derselben Seite** (gleicher Besucher, Pageviews 60 s auseinander): Ein Beacon mit `d` = 100 s muss den älteren Pageview treffen, nicht den neueren. → Test in Task 4.
3. **Mehrfache Beacons pro Pageview** (Tab-Wechsel): Werte werden nie kleiner, Events über alle Beacons zusammen ≤ 20. → Test in Task 4.
4. **Gecachte Seite**: Das Script-Tag inkl. `data-page-id` muss auch beim zweiten, aus dem Page-Cache ausgelieferten Aufruf vorhanden sein. → Test in Task 5.
5. **Consent-Widerruf** (`['consent', false]` nach Messung): Beim nächsten `pagehide` wird nichts gesendet. → Test in Task 5.

---

## File Structure

| Datei | Verantwortung |
|---|---|
| `ext_tables.sql` (Modify) | neue Spalten und Tabellen |
| `Classes/Domain/Repository/EngagementRepository.php` (Create) | Schreibzugriffe des Endpunkts: Zuordnung, Engagement-Update, Custom Events, Limits |
| `Configuration/Sets/Analytics/{config.yaml,settings.definitions.yaml}` (Create) | Site Set mit den Engagement-Settings |
| `Classes/Configuration/EngagementSettings.php` (Create) | liest Site Settings in ein Value Object |
| `Classes/Engagement/CollectPayload.php` (Create) | parst und validiert den Beacon-Body (pure) |
| `Classes/Middleware/CollectMiddleware.php` (Create) | Endpunkt: Filter, Rate-Limit, Zuordnung, Schreiben |
| `Configuration/RequestMiddlewares.php` (Modify) | Registrierung |
| `Resources/Public/JavaScript/Frontend/engagement.js` (Create) | Frontend-Script (Core + Module) |
| `Tests/JavaScript/engagement.test.mjs` (Create) | `node --test` mit Minimal-DOM-Stubs |
| `Classes/Engagement/ScriptTagBuilder.php` (Create) | Script-Tag-Attribute je Consent-Modus (pure) |
| `Classes/EventListener/EngagementScriptListener.php` (Create) | bindet das Script über den AssetCollector ein |
| `Classes/Service/PageTransitionAggregator.php` (Modify) | Bounce-Stats um gemessene/engaged Werte |
| `Classes/Domain/Repository/SummaryRepository.php` (Modify) | Aggregation, Purge und Lesemethoden |
| `Classes/Controller/AnalyticsModuleController.php` (Modify) | Engagement-Abschnitt und Ansicht „Events“ |
| `Resources/Private/Templates/AnalyticsModule/{Index.html,Events.html}`, `Resources/Private/Partials/Engagement.html` | Templates |
| `Resources/Public/Css/Analytics.css`, `Resources/Public/JavaScript/analytics-charts.js` (Modify) | Scroll-Trichter, Tabellen, gestapeltes Balkendiagramm, Dark Mode |
| `Classes/Command/GenerateFakeDataCommand.php` (Modify) | Testdaten für Engagement und Events |
| `Documentation/*.md`, `README.md` (Modify) | Doku |

Testbefehle (aus `Documentation/Development.md`):

```bash
UNIT='.Build/bin/phpunit -c .Build/vendor/typo3/testing-framework/Resources/Core/Build/UnitTests.xml'
FUNC='typo3DatabaseDriver=mysqli typo3DatabaseName=func_test typo3DatabaseUsername=root typo3DatabasePassword=root typo3DatabaseHost=db .Build/bin/phpunit -c .Build/vendor/typo3/testing-framework/Resources/Core/Build/FunctionalTests.xml'
```

Die Functional Tests brauchen eine MySQL/MariaDB-Instanz. Ist keine erreichbar, muss der Implementierer das melden, statt die Tests auszulassen.

---

### Task 1: Datenmodell und EngagementRepository

**Files:**
- Modify: `ext_tables.sql`
- Create: `Classes/Domain/Repository/EngagementRepository.php`
- Test: `Tests/Functional/Domain/Repository/EngagementRepositoryTest.php`

**Interfaces:**
- Produces:
  - Spalten:
    - `tx_analytics_event.engaged_ms int(11) unsigned DEFAULT NULL`, `max_scroll tinyint(3) unsigned DEFAULT NULL`
    - Index `KEY match_lookup (site_identifier, page_id, visitor_hash, request_time)` auf `tx_analytics_event`
  - Tabelle `tx_analytics_custom_event (uid, event_uid int unsigned, site_identifier varchar(255), category varchar(40), name varchar(40), created int unsigned, KEY event (event_uid), KEY site_created (site_identifier, created))`
  - Summary:
    - `tx_analytics_summary_page` + `engaged_views`, `engaged_ms_sum`, `engaged_ms_median`, `scroll_25`, `scroll_50`, `scroll_75`, `scroll_100`, `measured_visitors` (alle `int unsigned NOT NULL DEFAULT 0`)
    - `tx_analytics_summary_site` + `measured_visitors`, `engaged_views`, `event_visitors`
    - `tx_analytics_summary_bounce` + `sessions_measured`, `bounces_measured`, `bounces_engaged`
  - Neue Tabelle `tx_analytics_summary_custom_event (uid, day, site_identifier, page_id, category, name, hits, unique_visitors, KEY day_site (day, site_identifier))`
  - `EngagementRepository`:
    - `findMatchingEventUid(string $siteIdentifier, int $pageId, int $languageUid, string $visitorHash, int $fromTime, int $toTime): ?int`: neuester Treffer (`ORDER BY request_time DESC, uid DESC LIMIT 1`), `is_bot = 0`
    - `applyEngagement(int $eventUid, int $engagedMs, int $maxScroll): void`: `GREATEST(COALESCE(col, 0), :v)`
    - `countCustomEventsForEvent(int $eventUid): int`
    - `countDistinctEventTypesSince(string $siteIdentifier, int $since): int`
    - `isKnownEventTypeSince(string $siteIdentifier, int $since, string $category, string $name): bool`
    - `insertCustomEvent(int $eventUid, string $siteIdentifier, string $category, string $name, int $created): void`

- [ ] **Step 1: Failing tests** in `EngagementRepositoryTest` (Fixture: per `insert` angelegte Events, Site `main`):
  - `findMatchingEventUidReturnsNewestEventInWindow`: Events uid 1 @1000 und uid 2 @1060, gleicher Hash/Seite. Fenster `[1000, 1100]` → `2`; Fenster `[990, 1050]` → `1`.
  - `findMatchingEventUidIgnoresOtherPageLanguageHashAndBots`: Je ein Feld abweichend bzw. `is_bot = 1` → `null`.
  - `applyEngagementNeverDecreasesValues`: `applyEngagement(1, 5000, 50)`, dann `(1, 3000, 75)` → Zeile hat `engaged_ms = 5000`, `max_scroll = 75`.
  - `unmatchedEventsKeepNullEngagement`: Ein neu eingefügter Event hat `engaged_ms IS NULL` und `max_scroll IS NULL`.
  - `countsDistinctEventTypesAndKnownTypes`: Drei Inserts (`cta/a`, `cta/a`, `cta/b`) → `countDistinctEventTypesSince = 2`, `isKnownEventTypeSince('cta','b') = true`, `('cta','c') = false`. `countCustomEventsForEvent = 3`.
- [ ] **Step 2: Run** `$FUNC Tests/Functional/Domain/Repository/EngagementRepositoryTest.php` → FAIL (Klasse/Spalten fehlen).
- [ ] **Step 3: Implement** Schema und `EngagementRepository` (QueryBuilder bzw. `executeStatement` wie in `SummaryRepository`, Typen via `TYPO3\CMS\Core\Database\Connection::PARAM_INT`).
- [ ] **Step 4: Run** → PASS. Zusätzlich die bestehende Suite `$FUNC Tests/Functional` → PASS.
- [ ] **Step 5: Commit** `Engagement: Datenmodell und Repository für Beacon-Zuordnung`

### Task 2: Site Set und EngagementSettings

**Files:**
- Create: `Configuration/Sets/Analytics/config.yaml` (`name: datamints/analytics`, `label: 'Analytics (datamints)'`)
- Create: `Configuration/Sets/Analytics/settings.definitions.yaml`
- Create: `Classes/Configuration/EngagementSettings.php`
- Test: `Tests/Unit/Configuration/EngagementSettingsTest.php`

**Interfaces:**
- Produces:
  - Settings (Kategorie `analytics.engagement`, mit deutschen Labels):
    - `analytics.engagement.enabled` (bool, `false`)
    - `analytics.engagement.modules` (stringlist, `['engagement','events']`)
    - `analytics.engagement.consentMode` (string, enum `none|cookiebot|usercentrics|custom|manual`, `manual`)
    - `analytics.engagement.consentService` (string, `''`)
    - `analytics.engagement.consentAttributes` (string, `''`; Format `attr="wert" attr2="wert"`)
    - `analytics.engagement.maxEventTypesPerDay` (int, `50`)
  - `final class EngagementSettings` mit public readonly `bool $enabled`, `array $modules`, `string $consentMode`, `string $consentService`, `array $consentAttributes` (geparst zu `array<string,string>`), `int $maxEventTypesPerDay`
  - `EngagementSettings::fromSite(\TYPO3\CMS\Core\Site\Entity\Site $site): self`: `enabled` ist nur `true`, wenn `AnalyticsSiteSettings::fromSiteConfiguration(...)->enabled` **und** das Setting `true` ist. Ohne Set liefert `getSettings()->get()` den Default `null` → behandelt wie `false`.

- [ ] **Step 1: Failing tests:**
  - `disabledWhenSiteAnalyticsDisabled`
  - `disabledWhenSetNotIncluded` (Site ohne Settings)
  - `enabledWithBothFlags`
  - `unknownConsentModeFallsBackToManual`
  - `parsesCustomConsentAttributes`: `'data-ccm-loader-group="stats" data-x="1"'` → `['data-ccm-loader-group' => 'stats', 'data-x' => '1']`
  - `dropsInvalidAttributeNames`: Name nicht `^[a-z][a-z0-9-]*$` oder `on*`/`src`/`type` → verworfen
  - `unknownModulesAreDropped`

  Sites werden mit `new Site('main', 1, ['analytics' => [...]], new SiteSettings(...))` erzeugt (TYPO3-14-Signatur prüfen).
- [ ] **Step 2: Run** `$UNIT Tests/Unit/Configuration/EngagementSettingsTest.php` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `Engagement: Site Set und Settings`

### Task 3: CollectPayload

**Files:**
- Create: `Classes/Engagement/CollectPayload.php`
- Test: `Tests/Unit/Engagement/CollectPayloadTest.php`

**Interfaces:**
- Produces: `final class CollectPayload` mit readonly `int $pageId`, `int $languageId`, `int $engagedMs`, `int $maxScroll`, `int $sinceLoadMs`, `array $events` (`list<array{0: string, 1: string}>`); `static fromJson(string $body): ?self`.
  - JSON-Keys: `p`, `l`, `t`, `s`, `d`, `e` (Spec).
  - `null` bei: Body > 4096 Bytes, ungültigem JSON, fehlendem oder nicht-positivem `p`, fehlendem `d`.
  - Clamping: `t` → 0…14 400 000, `s` → 0…100, `d` → 0…14 400 000, `l` ≥ 0.
  - `e`: nur Paare aus zwei Slugs (`^[a-z0-9-]{1,40}$`), Rest verwerfen, maximal die ersten 20.

- [ ] **Step 1: Failing tests:**
  - `parsesValidPayload`: `{"p":12,"l":1,"t":84210,"s":75,"d":90000,"e":[["download","broschuere"]]}`
  - `rejectsOversizedBody`: 4097 Bytes
  - `rejectsInvalidJson`
  - `rejectsMissingPageId`
  - `clampsOutOfRangeValues`: `t=-5` → 0, `t=99999999` → 14400000, `s=250` → 100
  - `dropsInvalidEventSlugs`: `["CTA","x"]`, `["cta","<script>"]`, `["cta"]` werden verworfen
  - `limitsEventsTo20`: 25 gültige → 20
- [ ] **Step 2: Run** `$UNIT Tests/Unit/Engagement/CollectPayloadTest.php` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `Engagement: Beacon-Payload parsen und validieren`

### Task 4: CollectMiddleware (Endpunkt)

**Files:**
- Create: `Classes/Middleware/CollectMiddleware.php`
- Modify: `Configuration/RequestMiddlewares.php`
- Test: `Tests/Functional/Middleware/CollectMiddlewareTest.php`

**Interfaces:**
- Consumes:
  - `EngagementRepository` (Task 1), `EngagementSettings::fromSite` (Task 2), `CollectPayload::fromJson` (Task 3)
  - `VisitorHashService::hash()`, `BotDetectionService::isBot()`
  - `TYPO3\CMS\Core\RateLimiter\RateLimiterFactory::createLimiter(['id' => 'analytics-collect', 'policy' => 'fixed_window', 'limit' => 30, 'interval' => '1 minute'], $site . ':' . $hash)`
- Produces: Middleware `datamints/analytics/collect`; `after`: `typo3/cms-frontend/site`, `typo3/cms-frontend/backend-user-authentication`, `typo3/cms-frontend/authentication`; `before`: `typo3/cms-frontend/base-redirect-resolver`, `typo3/cms-frontend/page-resolver`. Endpunkt-URL = `rtrim((string)$site->getBase()->getPath(), '/') . '/_analytics/collect'`.

Ablauf: Pfad passt nicht → `$handler->handle()`. Sonst wird **immer** `new Response('php://temp', 204)` zurückgegeben, Exceptions werden geloggt.

Ein Beacon wird verworfen, wenn eine dieser Bedingungen zutrifft (Reihenfolge = billig → teuer):
1. Methode ≠ POST
2. Settings nicht aktiv
3. Backend-User eingeloggt
4. Bot
5. `Sec-Fetch-Site` gesetzt und ≠ `same-origin`
6. Host aus `Origin` (Fallback `Referer`) ≠ Site-Host
7. `fromJson` liefert `null`
8. Rate-Limit erschöpft

Danach:
- `loadTime = now − ceil(d/1000)`
- **Hash mit `new DateTimeImmutable('@' . loadTime)` in der Server-Zeitzone** (wie die `TrackingMiddleware`)
- `findMatchingEventUid(site, p, l, hash, loadTime − 10, now)` → `null` = verwerfen
- `applyEngagement`, nur wenn `t > 0 || s > 0`
- Events: freie Plätze = `20 − countCustomEventsForEvent`. Je Event: Ist die Kombination unbekannt und `countDistinctEventTypesSince(site, Tagesbeginn UTC) ≥ maxEventTypesPerDay`, wird sie übersprungen, sonst eingefügt.

- [ ] **Step 1: Failing tests.** Request-Builder analog zu `TrackingMiddlewareTest`. Die Site wird mit aktivierten Settings erzeugt, der Event per Insert mit dem korrekt berechneten Hash vorbereitet.
  - `passesThroughOtherPaths`
  - `alwaysReturns204`: auch bei kaputtem JSON
  - `updatesMatchingPageview`
  - `neverCreatesPageviews`: kein Treffer → `tx_analytics_event` unverändert
  - `rejectsGetRequests`
  - `rejectsForeignOrigin`
  - `rejectsCrossSiteFetchMetadata`
  - `rejectsBots`
  - `ignoresWhenEngagementDisabled`
  - `matchesPageviewAcrossMidnight` (Review Focus 1): Event um 23:59:50, Beacon „jetzt“ = 00:00:20 mit `d` = 30 000. Die Zeit wird über einen injizierbaren `ClockInterface` gesteuert: Konstruktor-Parameter `?\Psr\Clock\ClockInterface $clock = null`, Default ist eine System-Clock.
  - `matchesOlderTabByLoadTime` (Review Focus 2): Events @T und @T+60, Beacon bei T+100 mit `d` = 100 000 → Event @T aktualisiert, @T+60 unverändert
  - `repeatedBeaconsNeverDecreaseAndCapEventsAt20` (Review Focus 3): zwei Beacons mit je 15 Events → 20 Zeilen
  - `skipsNewEventTypesAboveDailyLimit`: Limit 2, drei verschiedene Typen → 2 Typen gespeichert, ein bekannter Typ wird weiter gezählt
  - `rateLimitsPerVisitor`: 31. Beacon in derselben Minute wird nicht verarbeitet
- [ ] **Step 2: Run** `$FUNC Tests/Functional/Middleware/CollectMiddlewareTest.php` → FAIL.
- [ ] **Step 3: Implement** und in `RequestMiddlewares.php` registrieren.
- [ ] **Step 4: Run** → PASS, dann `$FUNC Tests/Functional` → PASS.
- [ ] **Step 5: Commit** `Engagement: Collect-Endpunkt mit Zuordnung, Limits und Rate-Limit`

### Task 5: Frontend-Script und Einbindung

**Files:**
- Create: `Resources/Public/JavaScript/Frontend/engagement.js`
- Create: `Tests/JavaScript/engagement.test.mjs`
- Create: `Classes/Engagement/ScriptTagBuilder.php`
- Create: `Classes/EventListener/EngagementScriptListener.php`
- Test: `Tests/Unit/Engagement/ScriptTagBuilderTest.php`, `Tests/Functional/EventListener/EngagementScriptListenerTest.php`

**Interfaces:**
- Consumes: `EngagementSettings` (Task 2); Endpunkt-URL-Regel (Task 4)
- Produces:
  - Script-Tag `<script defer src="…/engagement.js" id="dm-analytics" data-endpoint data-page-id data-language-id data-modules="engagement,events" [data-consent="manual"]>`, dazu je nach Modus die Consent-Attribute.
  - `ScriptTagBuilder::build(EngagementSettings $settings, string $endpoint, int $pageId, int $languageId): array<string,string>`
  - JS-API: `window.dmAnalytics.push(['track', category, name])`, `['use', fn(core)]`, `['consent', bool]`; `core = { track(category, name), onFlush(fn: () => object), config }`
  - Beacon-Keys `p`, `l`, `t`, `s`, `d`, `e`

**Consent-Modi → Attribute:**

| Modus | Attribute |
|---|---|
| `none` | keine |
| `cookiebot` | `type="text/plain"`, `data-cookieconsent="statistics"` |
| `usercentrics` | `type="text/plain"`, `data-usercentrics=<consentService>` |
| `custom` | `type="text/plain"` + `consentAttributes` |
| `manual` | `data-consent="manual"` |

**JS-Struktur:** IIFE, am Ende `if (typeof module === 'object') module.exports = { createCore, isSlug };`, damit `node --test` die reinen Teile testen kann. Der Start erfolgt nur, wenn `document.currentScript` bzw. `#dm-analytics` existiert.

Ablauf:
- Die Queue wird abgearbeitet.
- `manual` → inaktiv bis `consent true`. Andere Modi → sofort aktiv: Wird das Script ausgeführt, hat der Consent-Manager es freigegeben.
- `consent false` → Listener und Observer abbauen, Puffer leeren.
- Modul `engagement`:
  - aktive Zeit nur bei `visibilityState === 'visible'`
  - Scrolltiefe: 4 absolut positionierte 1-px-Marker bei 25/50/75/100 % von `document.documentElement.scrollHeight`, beobachtet per `IntersectionObserver`
  - Passt die Seite in den Viewport, gilt 100 %
- Modul `events`: ein passiver, delegierter `click`-Listener für `[data-analytics-event]` und `data-analytics-category`.
- Flush bei `visibilitychange → hidden` und `pagehide`:
  - `navigator.sendBeacon(endpoint, new Blob([json], {type: 'text/plain'}))`, Fallback `fetch(..., {method: 'POST', keepalive: true, credentials: 'omit'})`
  - Gesendete Events werden aus dem Puffer entfernt.
  - `d = Math.round(performance.now())`
- Start in `requestIdleCallback` (Fallback `setTimeout(…, 1)`).

**Einbindung:** `EngagementScriptListener` auf `BeforeJavaScriptsRenderingEvent`, nur wenn `!$event->isInline() && !$event->isPriority()`.
- Request aus `$GLOBALS['TYPO3_REQUEST']`, Frontend-Kontext, Settings aktiv
- `pageId` aus dem `routing`-Attribut, Sprache aus `language`
- `$event->getAssetCollector()->addJavaScript('datamints-analytics-engagement', 'EXT:datamints_analytics/Resources/Public/JavaScript/Frontend/engagement.js', $attributes)`

- [ ] **Step 1: Failing PHP tests:**
  - `ScriptTagBuilderTest`: eine Datenreihe pro Modus mit den exakten Attributen aus der Tabelle oben. Zusätzlich: `data-endpoint`, `data-page-id` und `data-modules` sind immer gesetzt.
  - `EngagementScriptListenerTest`: Frontend-Request auf eine Seite mit aktivierter Site (Testing-Framework `executeFrontendSubRequest`, minimales TypoScript `page = PAGE`):
    - `scriptTagIsRendered`
    - `scriptTagIsRenderedFromPageCache` (Review Focus 4): zweiter identischer Request liefert das Tag mit gleicher `data-page-id`
    - `noScriptWhenDisabled`
- [ ] **Step 2: Failing JS tests** `node --test Tests/JavaScript/` mit Stubs für `document`, `navigator.sendBeacon`, `IntersectionObserver`, `performance`:
  - `manualModeDoesNothingBeforeConsent`: kein Listener registriert, kein Beacon bei `pagehide`
  - `trackBeforeConsentIsDropped`
  - `sendsBeaconOnPagehideAfterConsent`: Body enthält `p`, `l`, `t`, `s`, `d`, `e`
  - `revokedConsentSendsNothing` (Review Focus 5)
  - `eventsAreSentOnlyOnce`: zwei Flushes, Event nur im ersten
  - `isSlugRejectsInvalid`
  - `useRegistersCustomModuleContributingToFlush`
- [ ] **Step 3: Run** `$UNIT …ScriptTagBuilderTest.php`, `$FUNC …EngagementScriptListenerTest.php`, `node --test Tests/JavaScript/` → FAIL.
- [ ] **Step 4: Implement** und den Listener in `Services.yaml` registrieren (bzw. `#[AsEventListener]`).
- [ ] **Step 5: Run** alle drei → PASS. Größe mit `gzip -c Resources/Public/JavaScript/Frontend/engagement.js | wc -c` messen und melden (Richtwert ≤ 2500 Bytes; kein Minifier, da keine Abhängigkeiten erlaubt).
- [ ] **Step 6: Commit** `Engagement: Frontend-Script, Consent-Modi und Einbindung`

### Task 6: Aggregation

**Files:**
- Modify: `Classes/Service/PageTransitionAggregator.php`
- Modify: `Classes/Domain/Repository/SummaryRepository.php` (`rebuildDay`, `fetchNonBotEventsForDay`, `rebuildBounceStatsForDay`, Purge)
- Modify: `Classes/Task/AggregationTask.php` (Purge-Aufruf)
- Test: `Tests/Unit/Service/PageTransitionAggregatorTest.php` (erweitern), `Tests/Functional/Domain/Repository/SummaryRepositoryTest.php` (erweitern)

**Interfaces:**
- Consumes: Spalten und Tabellen aus Task 1
- Produces:
  - Event-Array-Form wird erweitert um `engaged_ms: ?int`, `max_scroll: ?int`
  - `buildEntryPageStats()` liefert `array{sessions, bounces, sessions_measured, bounces_measured, bounces_engaged}`. Maßgeblich sind `engaged_ms`/`max_scroll` des **ersten** Events der Sequenz; aufeinanderfolgende Reloads werden wie bisher zusammengefasst, die Werte per `max()` über die zusammengefassten Events.
  - `purgeCustomEventsOlderThan(string $siteIdentifier, int $retentionDays): void`, gleiche Schwelle wie `purgeEventsOlderThan`

**Aggregation pro Tag** (nur `is_bot = 0`):
- `summary_page`:
  - `engaged_views = COUNT(engaged_ms)`
  - `engaged_ms_sum = SUM(engaged_ms)`
  - `scroll_X = SUM(max_scroll >= X)`
  - `measured_visitors = COUNT(DISTINCT CASE WHEN engaged_ms IS NOT NULL THEN visitor_hash END)`
  - `engaged_ms_median` wird in PHP pro Gruppe berechnet (MySQL 5.7 ohne Window Functions, wie `PageTransitionAggregator`). Gerade Anzahl → abgerundeter Mittelwert der beiden mittleren Werte.
- `summary_site`: `measured_visitors`, `engaged_views`, `event_visitors` (= `COUNT(DISTINCT visitor_hash)` der Pageviews des Tages mit mindestens einem Custom Event)
- `summary_custom_event`: `JOIN tx_analytics_event` über `event_uid`, `GROUP BY page_id, category, name`, `hits = COUNT(*)`, `unique_visitors = COUNT(DISTINCT visitor_hash)`. Der Tag ergibt sich aus der `request_time` des Pageviews.

- [ ] **Step 1: Failing tests:**
  - `entryStatsCountMeasuredAndEngagedBounces`, mit genau diesen Fällen:
    - Absprung ohne Beacon → nur `bounces`
    - Absprung mit 40 s → `bounces_engaged`
    - Absprung mit 10 s und 80 % → `bounces_engaged`
    - Absprung mit 10 s und 50 % → nur `bounces_measured`
    - Mehrseiten-Session mit Beacon → `sessions_measured` + 1, kein Bounce
  - `rebuildDayAggregatesEngagementPerPage`: Views mit `engaged_ms` 10 000/20 000/40 000/NULL → `engaged_views = 3`, `sum = 70000`, `median = 20000`, Scroll-Buckets korrekt
  - `rebuildDayAggregatesCustomEventsPerPage`
  - `rebuildDayIsIdempotentForNewTables`: zweimal aufrufen ergibt dieselben Zahlen
  - `purgeRemovesOldCustomEvents`
- [ ] **Step 2: Run** `$UNIT Tests/Unit/Service/PageTransitionAggregatorTest.php` und `$FUNC Tests/Functional/Domain/Repository/SummaryRepositoryTest.php` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** → PASS, gesamte Suite (Unit + Functional) → PASS.
- [ ] **Step 5: Commit** `Engagement: Aggregation von Verweildauer, Scrolltiefe, Bounces und Events`

### Task 7: Seitenansicht – Abschnitt „Engagement“

**Files:**
- Modify: `Classes/Domain/Repository/SummaryRepository.php`
- Modify: `Classes/Controller/AnalyticsModuleController.php` (`indexAction`)
- Create: `Resources/Private/Partials/Engagement.html`
- Modify: `Resources/Private/Templates/AnalyticsModule/Index.html`, `Resources/Public/Css/Analytics.css`
- Test: `Tests/Functional/Domain/Repository/SummaryRepositoryTest.php`, `Tests/Functional/Controller/AnalyticsModuleControllerTest.php`

**Interfaces:**
- Consumes: Summary-Spalten aus Task 6; `buildTrend`/`buildRateTrend` im Controller
- Produces:
  - `getEngagementForPage(int $pageId, int $days, int $offsetDays = 0): array{pageviews, engaged_views, engaged_ms_avg: ?int, engaged_ms_median: ?int, scroll: array{25:int,50:int,75:int,100:int}, sessions_measured, bounces_measured, bounces_engaged}`
    - `offsetDays` liefert die Vorperiode für die Trends.
    - Der Median über mehrere Tage ist der **nach `engaged_views` gewichtete Mittelwert der Tagesmediane**. Das ist eine Näherung; im Template steht deshalb „Median (Näherung)“ als `title`-Tooltip.
  - `getCustomEventsForPage(int $pageId, int $days): list<array{category, name, hits, unique_visitors, share: float}>`, `share = unique_visitors / measured_visitors` der Seite

**Anzeige** gemäß Mockup (rechte Spalte):
- KPIs:
  - „Ø aktive Zeit“ (`m:ss`)
  - „Median“
  - „Absprungrate (gemessen)“, Trend mit `higherIsBetter = false`
  - „davon gelesen“
- Messbasis: „nur Besucher mit Consent · Basis: X % der Aufrufe“
- Scroll-Trichter: 4 Balken
- Tabelle „Events auf dieser Seite“
- `engaged_views = 0` → Abschnitt zeigt nur „Noch keine Engagement-Daten – Script aktiv? (Site Settings › Analytics)“

- [ ] **Step 1: Failing tests:**
  - `getEngagementForPageComputesRates`
  - `getEngagementForPageReturnsNullAveragesWithoutData`
  - `getCustomEventsForPageComputesShare`
  - Controller-Test: Die Response enthält „Absprungrate (gemessen)“ bei vorhandenen Daten und den Hinweistext ohne Daten.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.** Der Scroll-Trichter wird als reines HTML/CSS (`<div>`-Balken) gebaut. Farben über `--typo3-*`/`light-dark()`, keine fest codierten Hex-Werte außerhalb von `light-dark()`.
- [ ] **Step 4: Run** → PASS. Danach manuell im Projekt-Backend in Light und Dark Mode prüfen (Testdaten erst nach Task 9 vorhanden; bis dahin per SQL-Insert) und das Ergebnis melden.
- [ ] **Step 5: Commit** `Engagement: Abschnitt in der Seitenansicht`

### Task 8: Ansicht „Events“

**Files:**
- Modify: `Classes/Domain/Repository/SummaryRepository.php`
- Modify: `Classes/Controller/AnalyticsModuleController.php` (`addViewMenu`, `indexAction` → `renderEventsView`)
- Create: `Resources/Private/Templates/AnalyticsModule/Events.html`
- Modify: `Resources/Public/JavaScript/analytics-charts.js`, `Resources/Public/Css/Analytics.css`
- Test: `Tests/Functional/Domain/Repository/SummaryRepositoryTest.php`, `Tests/Functional/Controller/AnalyticsModuleControllerTest.php`

**Interfaces:**
- Consumes: `summary_custom_event`, `summary_site.measured_visitors` (Task 6); `AccessibleSiteResolver::getAccessibleSiteIdentifiers()`
- Produces:
  - View-Key `events`, Menüeintrag „Events“ (Reihenfolge: Übersicht, Jahresbericht, Events)
  - Query-Parameter: `site` (nur ohne `id`), `days` ∈ `DAYS_OPTIONS`, `event` (`category:name`, optional)
  - Repository-Methoden:
    - `getCustomEventTotalsForSite(string $siteIdentifier, int $days, int $offsetDays = 0): list<array{category, name, hits, unique_visitors}>`
    - `getVisitorsWithEventForSite(string $siteIdentifier, int $days, int $offsetDays = 0): int`: Summe von `summary_site.event_visitors` (Tageswerte summiert, wie die bestehenden Unique-Visitor-Summen)
    - `getMeasuredVisitorsForSite(string $siteIdentifier, int $days, int $offsetDays = 0): int`
    - `getDailyCustomEventSeriesByCategory(string $siteIdentifier, int $days): array<string, array<string,int>>` (Kategorie → `Y-m-d` → hits)
    - `getPagesForCustomEvent(string $siteIdentifier, string $category, string $name, int $days): list<array{page_id, hits, share}>`

**Site-Auswahl:**
- Mit `id` gilt die Site der Seite.
- Ohne `id` gilt `site` aus der Query, sonst die erste zugängliche Site.
- Eine Site, die nicht in `getAccessibleSiteIdentifiers()` steht, wird ignoriert; dann gilt die erste.
- Mehr als eine zugängliche Site → Dropdown.

**Anzeige** gemäß Mockup (linke Spalte):
- KPIs: Events gesamt, Anteil Besucher mit Event, die Top-2-Kategorien, jeweils mit Trend
- Gestapeltes Balkendiagramm: neuer `data-chart-type='stacked-bar'` in `analytics-charts.js`, Farben aus `PALETTE[mode]` in Kategorie-Reihenfolge, Re-Theming wie bei den bestehenden Charts
- Tabelle Kategorie → Events, aufklappbar per `<details>`, ohne JS
- Klick auf ein Event lädt die Seite mit `event=` neu und zeigt die Seitenrangliste, Seitentitel über `PageRepository`. Ein Klick auf einen Seitentitel führt zur Seitenansicht (`id`, `view=overview`).
- Leer → „Noch keine Events erfasst.“ und ein Kurz-Snippet `data-analytics-event`

- [ ] **Step 1: Failing tests:**
  - Repository-Methoden, inklusive „zwei Sites mit gleichem Event-Namen werden getrennt gezählt“
  - Controller:
    - `eventsViewUsesSiteOfSelectedPage`
    - `eventsViewIgnoresInaccessibleSiteParameter`
    - `eventsViewShowsPageRankingForSelectedEvent`
    - `eventsViewShowsEmptyState`
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** → PASS. Manuell in Light und Dark Mode prüfen, inklusive Live-Umschalten des Charts, und das Ergebnis melden.
- [ ] **Step 5: Commit** `Engagement: Backend-Ansicht „Events“`

### Task 9: Testdaten und Dokumentation

**Files:**
- Modify: `Classes/Command/GenerateFakeDataCommand.php`
- Modify:
  - `Documentation/Privacy.md`
  - `Documentation/Configuration.md`
  - `Documentation/Installation.md`
  - `Documentation/Backend.md`
  - `Documentation/Extending.md`
  - `Documentation/DataModel.md`
  - `Documentation/Development.md` (JS-Tests)
  - `README.md`

**Interfaces:**
- Consumes: alle vorherigen Tasks

**Testdaten:**
- Neue Option `--with-engagement`. Etwa 60 % der Nicht-Bot-Views bekommen `engaged_ms` (log-normal, Median ca. 45 s, maximal 15 min) und `max_scroll` (25/50/75/100, mit längerer Zeit tendenziell tiefer).
- Etwa 8 % bekommen 1–2 Custom Events aus diesem Katalog:
  - `download/projektbroschuere-pdf`
  - `download/referenzliste`
  - `kontakt/kontakt-cta`
  - `projekt/galerie-oeffnen`
  - `karriere/stellenanzeige`
- Danach wird wie bisher aggregiert.

**Doku:**
- Privacy:
  - zusätzlich erfasste Felder
  - kein Speichern auf dem Gerät
  - Messung erst ab Consent
  - Empfehlung zu Consent und § 25 TDDDG
  - Bedrohungsmodell als Kurzfassung
- Configuration: Settings-Tabelle und die Consent-Modi mit Beispielen; CCM19-Beispiel erst nach Prüfung von dessen Blockier-Mechanismus, sonst als „über `custom`“ kennzeichnen
- Installation: Set als Site-Abhängigkeit eintragen
- Extending: `data-analytics-event`/`-category`, JS-API, eigenes Modul per `use`
- README: Known Limitation zu „time on page / scroll depth“ ersetzen, Feature-Liste ergänzen

- [ ] **Step 1:** Test `generateFakeDataWithEngagementFillsColumns` (Functional, falls für das Command schon eine Test-Infrastruktur existiert; sonst Command-Test analog zu `SearchConsoleImportCommandTest`) → FAIL.
- [ ] **Step 2: Implement** → PASS.
- [ ] **Step 3:** Doku schreiben. In `GenerateFakeDataCommand` gilt weiterhin der Hinweis „nur lokal“.
- [ ] **Step 4:** Gesamte Suite laufen lassen: `$UNIT Tests/Unit`, `$FUNC Tests/Functional`, `node --test Tests/JavaScript/` → alles PASS.
- [ ] **Step 5: Commit** `Engagement: Testdaten und Dokumentation`
