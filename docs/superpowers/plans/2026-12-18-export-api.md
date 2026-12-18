# Export-Schnittstelle und Herkunft „KI-Assistent“ – Implementierungsplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Eine standardmäßig abgeschaltete, per Token geschützte JSON-Schnittstelle je Site liefert fertige Tageszahlen; Besuche aus KI-Assistenten bekommen die Herkunft `ai`.

**Architecture:** Neue Frontend-Middleware `ExportApiMiddleware` (neben `collect`) prüft Zugang über `ExportApiAccess` (sys_registry) und liefert JSON aus `ExportDataBuilder`. Verwaltung im Analytics-Modul (neue Ansicht `view=api`, nur Admins, POST mit CSRF) und per CLI. `ReferrerClassifier` lernt `ai`; zwei Upgrade-Wizards pflegen Bestandsdaten nach, ohne Neuaggregation.

**Tech Stack:** TYPO3 14.1+, PHP 8.2+, Doctrine DBAL, Symfony RateLimiter, typo3/testing-framework 9 (PHPUnit), Fluid.

**Spec:** `docs/superpowers/specs/2026-12-18-export-api-design.md`

## Global Constraints

- Tests laufen im DDEV-Container der Demo-Instanz (Quell-Repo gemountet unter `/var/www/analytics-src`), aus `~/Entwicklung/dm-analytics-demo`:
  - Unit: `ddev exec -d /var/www/analytics-src ".Build/bin/phpunit -c .Build/vendor/typo3/testing-framework/Resources/Core/Build/UnitTests.xml Tests/Unit"`
  - Functional: `ddev exec -d /var/www/analytics-src "typo3DatabaseDriver=mysqli typo3DatabaseName=func_test typo3DatabaseUsername=root typo3DatabasePassword=root typo3DatabaseHost=db .Build/bin/phpunit -c .Build/vendor/typo3/testing-framework/Resources/Core/Build/FunctionalTests.xml Tests/Functional"`
  - JS: `ddev exec -d /var/www/analytics-src "node --test Tests/JavaScript/*.test.mjs"`
- Änderungen nur im Quell-Repo `~/Entwicklung/datamints_analytics`, Branch `feature/export-api`. Nie unter `vendor/`. Nach DI-Änderungen in der Demo `ddev console cache:flush` und PHP-FPM-Reload (siehe Demo-CLAUDE.md).
- Kein Sprung von `AGGREGATION_VERSION`. Keine Änderung an `tx_analytics_visitor_seen`.
- Token nie im Klartext gespeichert, geloggt oder in einer URL; Vergleich `hash_equals(hash('sha256', $token), $stored)`.
- Schnittstelle aus = Request unverändert an `$handler` weiterreichen.
- Backend-Ansichten in Light **und** Dark Mode; Benutzer-Doku englisch in `Documentation/`.
- Code-Stil wie vorhanden: `declare(strict_types=1)`, Tests mit `#[Test]`, Commands per `console.command`-Tag in `Services.yaml`.
- Commits enden mit `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Kein Push, kein Tag, kein Release.

## Review Focus

1. Request mit Token in der Query (`?token=…`) und ohne Header → 401, Token taucht nicht im Log auf (Task 6).
2. Hinter einem Proxy ohne `reverseProxySSL` → 403 mit verständlichem `error`, kein 500 (Task 6).
3. Abschalten im Backend, während ein Abruf läuft/ein Cache existiert → nächster Abruf sofort 404-Durchreichung (kein Caching der Registry über Requests hinweg) (Task 4/6).
4. Seite gelöscht oder Router kann keine URL bauen → `url: null`, kein Abbruch der ganzen Antwort (Task 5).
5. Mehrsprachige Site: Übersetzung hat eigenen `url_path`; `entry_pages` nur je `page_id` mit Standardsprachen-URL (Task 3/5).

---

### Task 1: Herkunft `ai` im Classifier, in Tracking und Anzeige

**Files:**
- Modify: `Classes/Service/ReferrerClassifier.php`, `Classes/Middleware/TrackingMiddleware.php` (l.113), `Classes/Dashboard/DimensionLabels.php` (l.22), `Classes/Command/GenerateFakeDataCommand.php` (Herkunftsliste l.364ff. um einen `ai`-Eintrag `chatgpt.com` ergänzen)
- Test: `Tests/Unit/Service/ReferrerClassifierTest.php`, `Tests/Functional/Middleware/TrackingMiddlewareTest.php`

**Interfaces:**
- Produces: `ReferrerClassifier::classify(?string $referrerUrl, string $currentHost, ?string $utmSource = null): array{type: string, host: ?string}`; `ReferrerClassifier::AI_ASSISTANTS` (public const, list<string> Hosts); `ReferrerClassifier::isAiHost(string $host): bool` (public static, Host gleich Eintrag oder endet auf `.`+Eintrag).

- [ ] **Step 1: Failing unit tests**
  - `chatgptReferrerIsAi`: `classify('https://chatgpt.com/', 'www.example.com')` → `['type' => 'ai', 'host' => 'chatgpt.com']`.
  - `geminiIsAiNotSearch`: `https://gemini.google.com/app` → `ai`.
  - `hostSuffixOnly`: `https://notchatgpt.com.evil.de/` → `external`; `https://sub.perplexity.ai/` → `ai`.
  - `utmSourceWithoutReferrer`: `classify(null, 'www.example.com', 'chatgpt.com')` → `['type' => 'ai', 'host' => 'chatgpt.com']`.
  - `utmSourceUnknownKeepsDirect`: `classify(null, …, 'newsletter')` → `direct`.
  - `utmSourceDoesNotOverrideInternal`: interner Referer + `utm_source=chatgpt.com` → `internal`.
  - Bestehende Tests bleiben unverändert grün.
- [ ] **Step 2:** Unit-Tests laufen lassen → FAIL.
- [ ] **Step 3:** Implementieren. `AI_ASSISTANTS = ['chatgpt.com', 'chat.openai.com', 'perplexity.ai', 'copilot.microsoft.com', 'gemini.google.com', 'claude.ai', 'you.com', 'chat.mistral.ai', 'chat.deepseek.com', 'meta.ai', 'poe.com']`. Reihenfolge: direct/leer → internal → ai → search → social → external; ohne Referer: `utm_source` (lowercase, getrimmt) gegen `isAiHost` prüfen.
- [ ] **Step 4: Failing functional test** in `TrackingMiddlewareTest`: Request `…/?utm_source=chatgpt.com` ohne Referer → Zeile in `tx_analytics_event` mit `referrer_type = 'ai'`, `referrer_host = 'chatgpt.com'`, `url_path` ohne Query.
- [ ] **Step 5:** FAIL sehen; `TrackingMiddleware` übergibt `$request->getQueryParams()['utm_source'] ?? null` (nur wenn String).
- [ ] **Step 6:** `DimensionLabels::REFERRER` um `'ai' => 'KI-Assistent'` **vor** `'internal'` ergänzen (bekommt damit einen eigenen Farbslot über `ChartColors::forKeys`). Unit- und Functional-Suite grün. In der Demo `ddev analytics-demo-data 30` und Modul öffnen: „KI-Assistent“ erscheint in Light und Dark Mode.
- [ ] **Step 7:** Commit `feat: Herkunft KI-Assistent für ChatGPT, Perplexity & Co.`

### Task 2: Upgrade-Wizard für Bestandsdaten (`ai`)

**Files:**
- Create: `Classes/Upgrades/AiReferrerUpgradeWizard.php`
- Test: `Tests/Functional/Upgrades/AiReferrerUpgradeWizardTest.php`

**Interfaces:**
- Consumes: `ReferrerClassifier::isAiHost`
- Produces: Wizard-Identifier `datamintsAnalytics_aiReferrer` (Attribut `#[UpgradeWizard('datamintsAnalytics_aiReferrer')]`, implementiert `UpgradeWizardInterface`).

- [ ] **Step 1: Failing test:** Zeilen in `tx_analytics_summary_referrer` und `tx_analytics_event` mit `referrer_type = 'external'` und Host `chatgpt.com`, `www.perplexity.ai`, `example.org` → nach `executeUpdate()` die ersten beiden `ai`, `example.org` bleibt `external`; `updateNecessary()` vorher `true`, nachher `false`; `tx_analytics_summary_visitor_type` und `tx_analytics_visitor_seen` unverändert (Zeilenzahl/Inhalt vorher = nachher).
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implementieren: je Tabelle `SELECT DISTINCT referrer_host WHERE referrer_type = 'external'`, in PHP mit `isAiHost` filtern, dann `UPDATE … SET referrer_type = 'ai' WHERE referrer_type = 'external' AND referrer_host IN (…)`. `getPrerequisites()`: `DatabaseUpdatedPrerequisite`.
- [ ] **Step 4:** grün, commit `feat: Upgrade-Wizard ordnet KI-Assistenten in Bestandsdaten zu`.

### Task 3: Adresse je Tageszeile (`url_path`)

**Files:**
- Modify: `ext_tables.sql` (`tx_analytics_summary_page`: `url_path varchar(2048) NOT NULL DEFAULT ''`), `Classes/Domain/Repository/SummaryRepository.php` (nach dem INSERT für summary_page in `rebuildDayInCurrentTransaction`, l.1437-1455)
- Create: `Classes/Upgrades/SummaryUrlPathUpgradeWizard.php`
- Test: `Tests/Functional/Task/AggregationTaskTest.php`, `Tests/Functional/Upgrades/SummaryUrlPathUpgradeWizardTest.php`, `Documentation/DataModel.md`

**Interfaces:**
- Produces: `SummaryRepository::fillUrlPaths(int $day, string $siteIdentifier): int` (public, schreibt in jede summary_page-Zeile des Tages den häufigsten `url_path` der Rohdaten mit gleicher `page_id, language_uid, content_namespace, content_identifier`, `is_bot = 0`; bei Gleichstand der alphabetisch kleinste; gibt Anzahl geänderter Zeilen zurück). Wizard `datamintsAnalytics_summaryUrlPath`.

- [ ] **Step 1: Failing tests**
  - `AggregationTaskTest::aggregationStoresMostFrequentUrlPath`: 3 Events `/news/a` und 1 Event `/news/a?x` (Pfad identisch) plus 1 Event `/en/news/a` mit `language_uid 1` → zwei Zeilen, `url_path` `/news/a` bzw. `/en/news/a`.
  - Wizard-Test: summary_page-Zeilen mit leerem `url_path`, Rohdaten nur für einen der beiden Tage → nur dieser Tag wird gefüllt; `tx_analytics_summary_visitor_type`, `tx_analytics_summary_bounce`, `sys_registry` (`aggregatedUntil:*`) unverändert; `updateNecessary()` danach `false` (prüft: gibt es Rohdaten-Tage mit leeren summary_page-Pfaden).
- [ ] **Step 2:** FAIL (`ddev console extension:setup` in der Demo ist für die neue Spalte nötig; Functional-Tests legen das Schema selbst an).
- [ ] **Step 3:** Implementieren; `rebuildDayInCurrentTransaction` ruft `fillUrlPaths` direkt nach dem summary_page-INSERT; Wizard iteriert `getDaysNeedingAggregation`-ähnlich über alle Tage mit Rohdaten je Site und ruft nur `fillUrlPaths`.
- [ ] **Step 4:** grün; `Documentation/DataModel.md` Tabelle ergänzen; commit `feat: Tageszahlen speichern die Adresse der Seite`.

### Task 4: Zugangsverwaltung `ExportApiAccess` und CLI

**Files:**
- Create: `Classes/ExportApi/ExportApiAccess.php`, `Classes/ExportApi/ApiAccessState.php`, `Classes/Command/ApiDisableCommand.php`, `Classes/Command/ApiStatusCommand.php`
- Modify: `Configuration/Services.yaml` (zwei `console.command`-Tags: `analytics:api:disable`, `analytics:api:status`, `schedulable: false`)
- Test: `Tests/Functional/ExportApi/ExportApiAccessTest.php`, `Tests/Functional/Command/ApiCommandsTest.php`

**Interfaces:**
- Produces:
  - `ApiAccessState` (final readonly): `string $tokenHash, int $createdAt, string $createdBy, ?int $lastAccessAt, ?string $lastAccessIp, string $allowedIps` (kommagetrennt, leer = alle).
  - `ExportApiAccess::__construct(Registry $registry, ClockInterface $clock)`; Registry-Namespace `datamints_analytics`, Schlüssel `api:<site>`; liest bei jedem Aufruf frisch aus der Registry (kein Feld-Cache).
  - `get(string $site): ?ApiAccessState`
  - `enable(string $site, string $user): string` (erzeugt Token `bin2hex(random_bytes(32))`, speichert Hash, gibt Klartext zurück; wenn schon aktiv: wie `rotate`)
  - `rotate(string $site, string $user): string`
  - `disable(string $site): void`
  - `setAllowedIps(string $site, string $list): void` (validiert jeden Eintrag als IPv4/IPv6 oder CIDR, sonst `\InvalidArgumentException`)
  - `verify(string $site, string $token): bool` (`hash_equals`)
  - `recordAccess(string $site, string $ip): void`

- [ ] **Step 1: Failing tests:** enable → `get()` liefert Hash ≠ Token, Token 64 Hex-Zeichen, `verify` true; rotate → altes Token false, neues true; disable → `get()` null, `verify` false; `setAllowedIps('1.2.3.4, 10.0.0.0/8, ::1')` ok, `'foo'` wirft; `recordAccess` setzt Zeit/IP; die Registry enthält den Klartext nirgends (`serialize` des Eintrags enthält Token nicht).
  - CLI: `analytics:api:status` listet alle Sites mit `off`/`on since …, last access …`, nie den Hash; `analytics:api:disable main` schaltet nur `main` ab; ohne Argument alle; unbekannte Site → Exit 1.
- [ ] **Step 2:** FAIL. **Step 3:** implementieren. **Step 4:** grün, commit `feat: Zugangsverwaltung und CLI für die Export-Schnittstelle`.

### Task 5: `ExportDataBuilder`

**Files:**
- Create: `Classes/ExportApi/ExportDataBuilder.php`, `Classes/Service/AggregationState.php`
- Modify: `Classes/Task/AggregationTask.php` (Registry-Schlüssel über `AggregationState`, Verhalten unverändert)
- Test: `Tests/Functional/ExportApi/ExportDataBuilderTest.php`

**Interfaces:**
- Consumes: `SummaryRepository::getEarliestAggregatedDay(array $siteIdentifiers): ?int` (l.1291), `ContentContextResolverRegistry::resolveLabel`, `SiteFinder`
- Produces:
  - `AggregationState::lastCompleteDay(string $site): ?int` (Registry `aggregatedUntil:v1:<site>` minus 86400; 0/fehlend → `null`); `AggregationState::registryKey(string $site): string`.
  - `ExportDataBuilder::build(Site $site, \DateTimeImmutable $from, \DateTimeImmutable $to): array` – genau das JSON-Format der Spec (`api_version` 1, `site`, `base`, `data_since`, `aggregated_until`, `retention_days`, `days[]` mit `site`, `pages`, `entry_pages`, `channels`). Tage = UTC-Tagesbeginn wie in der Aggregation; `from`/`to` werden auf `[data_since, aggregated_until]` beschnitten.

- [ ] **Step 1: Failing tests** (Fixtures per Insert in summary_site/page/bounce/referrer, Site per YAML wie `SearchConsoleImportCommandTest`):
  - `buildsDaysInRange`: 2 Tage → Werte aus den Tabellen, `channels` ohne `internal`, alle fünf Schlüssel `direct, search, social, external, ai` vorhanden (0 wenn leer).
  - `clipsToDataSinceAndAggregatedUntil`: Anfrage über 10 Tage, Daten ab Tag 3, aggregiert bis Tag 7 → genau Tage 3–7; Tag 5 ohne Zeilen erscheint mit Nullen.
  - `noDataYet`: keine summary_site → `data_since: null`, `days: []`.
  - `urlFromStoredPathOrRouter`: Zeile mit `url_path '/kontakt'` → `https://host/kontakt`; Zeile ohne Pfad, normale Seite → Router-URL; Detailseite ohne Pfad → `null`; gelöschte Seite → `null`.
  - `entryPagesUseDefaultLanguageUrl`: `entry_pages[0].url` = Router-URL Sprache 0.
  - `contentTitle`: News-Zeile → `content {namespace, identifier}`, `title` = News-Titel (Fixture `tx_news_domain_model_news.csv`).
  - `sitesAreSeparated`: Zeilen einer zweiten Site erscheinen nicht.
- [ ] **Step 2:** FAIL. **Step 3:** implementieren (Abfragen je Tabelle für den ganzen Zeitraum, dann in PHP nach Tag gruppieren; Router-URLs je `page_id/language` im Builder zwischenspeichern; jede Router-Ausnahme → `null`).
- [ ] **Step 4:** `AggregationTaskTest` unverändert grün; neue Tests grün; commit `feat: Tageszahlen für die Export-Schnittstelle aufbereiten`.

### Task 6: `ExportApiMiddleware`

**Files:**
- Create: `Classes/Middleware/ExportApiMiddleware.php`
- Modify: `Configuration/RequestMiddlewares.php` (`datamints/analytics/export-api`, gleiche `after`/`before` wie `collect`)
- Test: `Tests/Functional/Middleware/ExportApiMiddlewareTest.php`

**Interfaces:**
- Consumes: `ExportApiAccess`, `ExportDataBuilder::build`, `RateLimitStorage`
- Produces: `ExportApiMiddleware::ENDPOINT_PATH = '/_analytics/api/v1/days'`; `endpointPath(Site $site): string` wie bei `CollectMiddleware`. Konstruktor `(ExportApiAccess, ExportDataBuilder, RateLimitStorage, ?ClockInterface $clock = null, int $failureLimit = 10, int $successLimit = 120)`.

Reihenfolge in `process()`: Pfad passt nicht oder kein Eintrag in `ExportApiAccess::get` → `$handler->handle($request)`. Sonst: Methode ≠ GET → 405 · kein HTTPS (`normalizedParams->isHttps()`, außer `Environment::getContext()->isDevelopment()`) → 403 `{"error":"HTTPS required"}` · IP nicht in `allowedIps` (`GeneralUtility::cmpIP`) → 403 · Fehlversuchs-Limit je `site:ip-hash` erschöpft → 429 mit `Retry-After` · Header fehlt/falsch → Fehlversuch verbrauchen, 401, Warnung ins Log (Site, IP, Grund) · Erfolgs-Limit je Site erschöpft → 429 · Parameter prüfen → 400 · sonst `recordAccess`, 200 mit JSON. Limiter wie in `CollectMiddleware::limiter()`, `fixed_window`, Intervall `1 hour`. Alle Antworten: `Cache-Control: no-store`, `X-Robots-Tag: noindex`, `Content-Type: application/json; charset=utf-8`.

- [ ] **Step 1: Failing tests** (Requests wie in `CollectMiddlewareTest`, Site in-memory):
  - `passesThroughWhenDisabled` (Handler-200 kommt zurück), `passesThroughOtherPaths`.
  - `returnsDataWithValidToken` (200, `api_version` 1, Header gesetzt, `lastAccessAt` gesetzt).
  - `rejectsTokenInQuery` (401), `rejectsWrongToken` (401), `rejectsPost` (405), `rejectsHttp` (403, Kontext Testing ≠ Development), `rejectsIpOutsideList` (403, auch mit gültigem Token), `locksAfterTenFailures` (11. Versuch 429, gültiges Token von **anderer** IP weiterhin 200), `rejectsBadRange` (400 für `from > to`, 32 Tage, falsches Format).
  - `logDoesNotContainToken`: Logger-Spy, falsches Token `secret123` taucht in keinem Log-Eintrag auf.
  - `disableTakesEffectImmediately`: Abruf 200, `disable()`, nächster Abruf durchgereicht.
- [ ] **Step 2:** FAIL. **Step 3:** implementieren. **Step 4:** grün; manuell in der Demo: per CLI kein Weg zum Token → erst nach Task 7 testen. Commit `feat: Export-Schnittstelle als Middleware`.

### Task 7: Verwaltung im Analytics-Modul

**Files:**
- Modify: `Classes/Controller/AnalyticsModuleController.php` (neue Ansicht `view=api`, Menüeintrag nur für Admins in `addViewMenu()`), `Configuration/Backend/Modules.php` (falls POST eine eigene Route braucht: `'api' => ['target' => …::apiAction']`)
- Create: `Resources/Private/Templates/AnalyticsModule/Api.html`
- Test: `Tests/Functional/Controller/AnalyticsModuleControllerTest.php`

**Interfaces:**
- Consumes: `ExportApiAccess`, `ExportApiMiddleware::endpointPath`, `AccessibleSiteResolver`
- Produces: Ansicht mit je Site: Status, Endpunkt-URL, erstellt am/von, letzter Zugriff (Zeit, IP), IP-Liste; Formulare (POST) „Activate“, „New token“, „Deactivate“, „Save IP list“ mit `FormProtectionFactory`-Token (`'datamints_analytics_api'`). Nach Aktivieren/Neu: Token **einmal** in einer Hinweisbox mit Kopier-Hinweis, danach nie wieder (nur in der Antwort dieser POST-Anfrage, nicht in Flash-Messages/Session).

- [ ] **Step 1: Failing tests:**
  - Admin, `view=api` → Ausgabe enthält „Export API“ und Status `off`.
  - POST activate mit gültigem CSRF-Token → Antwort enthält 64-Hex-Token, `ExportApiAccess::get` nicht null; erneutes GET zeigt das Token nicht.
  - POST ohne/mit falschem CSRF-Token → keine Änderung.
  - Nicht-Admin (zweiter User in `be_users.csv` ergänzen, `admin=0`) → `view=api` liefert keine Verwaltung (Übersicht oder 403), POST ändert nichts; Menüeintrag fehlt.
- [ ] **Step 2:** FAIL. **Step 3:** implementieren, Styles mit vorhandenen Karten/Variablen (Light/Dark).
- [ ] **Step 4:** grün; manuell in der Demo (Admin `admin`): aktivieren, Token kopieren, `curl -H "Authorization: Bearer <token>" -A "Mozilla/5.0" "https://dm-analytics-demo.ddev.site/_analytics/api/v1/days?from=…&to=…"` → JSON; neues Token → altes 401; deaktivieren → 404; Screenshot Light/Dark. Commit `feat: Export-Schnittstelle im Analytics-Modul verwalten`.

### Task 8: Dokumentation

**Files:**
- Create: `Documentation/ExportApi.md`
- Modify: `README.md` (Features + Tabelle: „Export API (optional, off by default)“, Herkunft „AI assistant“), `Documentation/Configuration.md` (Hinweis Proxy: `reverseProxyIP`/`reverseProxySSL`), `Documentation/Privacy.md` (Schnittstelle liefert nur Summen), `Documentation/Backend.md` (Ansicht Export API), `CHANGELOG`/Versionshinweis nur falls im Repo üblich

- [ ] **Step 1:** `ExportApi.md`: Zweck, Einschalten, Token wechseln/abschalten (Backend + CLI), Abruf mit `curl`-Beispiel, Parameter, Antwortformat (aus der Spec), Fehlercodes 400/401/403/405/429, `data_since`/`aggregated_until`, Einschränkung `entry_pages` je Seite, Sicherheitsmodell, Proxy-Hinweis.
- [ ] **Step 2:** Alle drei Test-Suiten grün (Unit, Functional, JS); commit `docs: Export-Schnittstelle und Herkunft KI-Assistent`.

Versionsnummer, Tag, Push und TER-Paket sind **nicht** Teil dieses Plans; das entscheidet der Auftraggeber nach dem Review.
