# datamints_analytics – Cookielose Request-Analytics für TYPO3

Erfasst Frontend-Seitenaufrufe **serverseitig und ohne Cookies**, ohne JavaScript-Tracker
und ohne Drittanbieter. Die Rohdaten werden täglich zu Kennzahlen verdichtet und im
TYPO3-Backend ausgewertet: im eigenen Modul **Web > Analytics**, als Kopfzeile im
Seitenmodul und über Dashboard-Widgets.

| | |
|---|---|
| Extension-Key | `datamints_analytics` |
| Composer-Name | `datamints/analytics` |
| Namespace | `Datamints\Analytics\` |
| TYPO3 | 14 LTS, Composer-Mode (benötigt `backend`, `dashboard` und `scheduler`) |
| PHP | ≥ 8.2 |
| Version | 2.0.0 (Branch `V14`; TYPO3 11.5: Branch `main`, 1.x) |

## Funktionen

- **Tracking per PSR-15-Middleware**: kein Cookie, kein Client-Skript, kein Consent-Banner nötig.
- **Datensparsame Besuchererkennung**: Besucher werden nur über einen Hash aus IP und User-Agent
  gezählt. Der Hash wird täglich neu gesalzen, IP-Adressen werden nicht gespeichert
  (siehe [Datenschutz](#datenschutz)).
- **RouteEnhancer-Auswertung**: Detailseiten von Extbase-Plugins (z. B. News, Produkte,
  Veranstaltungen) werden mit dem Titel des Datensatzes ausgewiesen, nicht nur mit der Seiten-ID.
- **Klassifizierung** jedes Aufrufs nach Gerätetyp, Browser (inkl. In-App-Browser von Instagram,
  Facebook, TikTok und Snapchat), Referrer-Typ (`direct`, `internal`, `search`, `social`,
  `external`), Sprache und Bot/Mensch.
- **Bot-Erkennung** anhand der Musterliste
  [crawler-user-agents](https://github.com/monperrus/crawler-user-agents). Bots werden
  gespeichert, aber getrennt ausgewiesen.
- **Tägliche Aggregation** per Scheduler-Task. Sie ist idempotent und baut jeden Tag aus den
  Rohdaten neu auf. Rohdaten werden nach einer einstellbaren Frist gelöscht.
- **Auswertungen**: Pageviews, Unique Visitors, Bounce-Rate, neue und wiederkehrende Besucher,
  Folgeseiten, Top-Referrer, Unterseiten-Ranking, Seiten mit wenig Traffic, Ausreißer-Tage und
  ein Jahresbericht.

## Installation

1. Repository in der Projekt-`composer.json` eintragen und die Extension installieren:
   ```json
   { "type": "vcs", "url": "https://github.com/datamintsGmbH/datamints_analytics.git" }
   ```
   ```bash
   composer require "datamints/analytics:14.x-dev"
   ```
2. Datenbank-Schema anlegen: `vendor/bin/typo3 extension:setup`
   (oder *Admin Tools > Maintenance > Analyze Database Structure*).
3. Tracking pro Site einschalten (siehe [Konfiguration](#konfiguration)).
4. Scheduler-Task **„Analytics: Aggregation“** anlegen, z. B. täglich nachts. Ohne diesen
   Task bleiben Modul und Widgets leer, weil sie nur aggregierte Daten lesen.

## Konfiguration

### Site-Konfiguration (`config/sites/<site>/config.yaml`)

Das Tracking ist pro Site **standardmäßig aus** und muss ausdrücklich eingeschaltet werden:

```yaml
analytics:
  enabled: true
  # optional – Standard: [254, 199, 4, 7] (Ordner, Spacer, Shortcut, Mount Point)
  excludeDoktypes: [254, 199, 4, 7]
  # optional – einzelne Seiten vom Tracking ausnehmen
  excludePageIds: [123, 456]
```

Shortcuts und Mount Points sind standardmäßig ausgeschlossen, weil sie keinen eigenen Inhalt
haben. Die Zielseite wird ohnehin separat gezählt, sonst würde ein Besuch doppelt erfasst.

### Extension-Konfiguration

| Option | Standard | Bedeutung |
|---|---|---|
| `retentionDays` | `30` | Tage, nach denen Rohdaten (`tx_analytics_event`) und die Wiedererkennungstabelle (`tx_analytics_visitor_seen`) gelöscht werden. Aggregierte Kennzahlen bleiben erhalten. |

Einstellbar unter *Admin Tools > Settings > Extension Configuration* oder über
`$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['datamints_analytics']['retentionDays']`.

### Voraussetzung

`$GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey']` muss gesetzt sein. Daraus wird der Salt
für die Besucher-Hashes abgeleitet. Wird der Schlüssel geändert, gelten alle Besucher ab dann
als „neu“.

## Was wird erfasst – und was nicht

Die Middleware `datamints/analytics/tracking` läuft nach `typo3/cms-frontend/page-argument-validator`
und vor `typo3/cms-frontend/prepare-tsfe-rendering` (also nur für aufgelöste Seiten mit gültigen
Argumenten). Sie schreibt **einen Datensatz pro Seitenaufruf**, aber nur, wenn

- die Site Analytics aktiviert hat,
- **kein Backend-Benutzer** eingeloggt ist (Redakteure verfälschen die Zahlen nicht),
- die Seite weder über `excludePageIds` noch über `excludeDoktypes` ausgeschlossen ist.

Fehler beim Tracking werden geloggt und unterbrechen den Request nie.

Gespeichert werden pro Aufruf (`tx_analytics_event`): Zeitpunkt, Site, Seiten-ID, Sprache,
URL-Pfad (ohne Query-String), Besucher-Hash, Referrer-Host und -Typ, Gerätetyp, Browser-Kategorie,
RouteEnhancer-Kontext (Plugin-Namespace + Datensatz-ID) und das Bot-Flag.

**Nicht** gespeichert werden: IP-Adresse, vollständiger User-Agent, Query-Parameter, Cookies
oder sonstige Client-Kennungen.

## Datenschutz

- **`visitor_hash`** = `sha256(IP + User-Agent + Site + Tages-Salt)`. Der Tages-Salt wird per
  HMAC aus dem aktuellen Datum und dem `encryptionKey` gebildet. Dadurch kann derselbe Besucher
  nur **innerhalb eines Tages** wiedererkannt werden (Unique Visitors, Bounce-Rate, Folgeseiten).
- **`stable_visitor_hash`** = `HMAC-SHA256(IP + User-Agent + Site, encryptionKey)`. Dieser Hash
  wird nur für die Unterscheidung „neu oder wiederkehrend“ verwendet. „Wiederkehrend“ heißt:
  in den letzten `retentionDays` Tagen schon einmal gesehen.
- Es werden keine Cookies und kein Local Storage verwendet und keine Daten an Dritte übertragen.

### Löschung

Gelöscht wird **ausschließlich beim Lauf des Scheduler-Tasks** „Analytics: Aggregation“. Läuft der
Task nicht, wächst `tx_analytics_event` unbegrenzt.

| Daten | Gelöscht, wenn … |
|---|---|
| Rohdaten (`tx_analytics_event`) | der Aufruf vor dem Beginn des Tages *heute − `retentionDays`* (UTC) liegt. Bei 30 Tagen und täglichem Lauf bleiben Rohdaten also höchstens ca. 31 Tage erhalten. |
| Wiedererkennung (`tx_analytics_visitor_seen`) | der Besucher seit `retentionDays` Tagen **nicht mehr** gesehen wurde (`last_seen_day`). Bei jedem Besuch rückt das Datum nach – ein regelmäßig wiederkehrender Besucher behält seinen Eintrag also unbegrenzt. |
| Aggregierte Kennzahlen (`tx_analytics_summary_*`) | nie. Sie enthalten keine Besucher-Hashes, nur Summen pro Tag. |

Gelöscht wird pro Site aus der aktuellen Site-Konfiguration. Daten einer Site, die aus der
Konfiguration entfernt wurde, werden nicht mehr automatisch bereinigt.

> Die rechtliche Bewertung (z. B. Hinweis in der Datenschutzerklärung) bleibt Aufgabe des
> Betreibers. Diese Extension trifft nur die technischen Maßnahmen.

## Aggregation

Der Scheduler-Task `Datamints\Analytics\Task\AggregationTask` („Analytics: Aggregation“) arbeitet
für jede Site:

1. Er ermittelt **alle** Tage, für die noch Rohdaten vorhanden sind, und verarbeitet sie
   **chronologisch aufsteigend**. Die Reihenfolge ist nötig, damit „neu oder wiederkehrend“
   korrekt bestimmt wird. Eine neue Statistik wird so automatisch für den gesamten
   Aufbewahrungszeitraum nachberechnet, ältere Tage bleiben leer.
2. Für jeden dieser Tage löscht er die Summary-Zeilen und baut sie aus `tx_analytics_event` neu
   auf. Mehrfaches Ausführen ist deshalb unbedenklich und zählt nichts doppelt.
3. Er löscht abgelaufene Rohdaten und `tx_analytics_visitor_seen`-Einträge (siehe [Löschung](#löschung)).

### Tabellen

| Tabelle | Inhalt |
|---|---|
| `tx_analytics_event` | Rohdaten, ein Datensatz pro Aufruf (wird nach `retentionDays` gelöscht) |
| `tx_analytics_summary_site` | Pageviews und Unique Visitors pro Tag und Site |
| `tx_analytics_summary_page` | Pageviews und Unique Visitors pro Tag, Seite, Sprache und RouteEnhancer-Kontext |
| `tx_analytics_summary_referrer` | Treffer pro Referrer-Typ und -Host |
| `tx_analytics_summary_device` | Treffer pro Gerätetyp (`desktop`, `mobile`, `tablet`) |
| `tx_analytics_summary_browser` | Treffer pro Browser-Kategorie |
| `tx_analytics_summary_language` | Treffer pro Sprache |
| `tx_analytics_summary_traffic` | Treffer getrennt nach Bot und Mensch |
| `tx_analytics_summary_bounce` | Einstiege („sessions“) und Absprünge pro Einstiegsseite |
| `tx_analytics_summary_visitor_type` | neue und wiederkehrende Besucher |
| `tx_analytics_summary_transition` | Seitenübergänge (von Seite → zu Seite) |
| `tx_analytics_visitor_seen` | erster und letzter Besuchstag pro `stable_visitor_hash` (wird gelöscht, wenn der Besucher `retentionDays` Tage nicht mehr da war) |

## Backend

### Modul „Web > Analytics“

- **Übersicht ohne gewählte Seite**: Kennzahlen über alle für den Benutzer zugänglichen Sites
  und eine Liste der Seiten mit dem wenigsten Traffic (30 Tage).
- **Übersicht mit gewählter Seite** (Zeitraum über `days` wählbar, Standard 7 Tage):
  Pageviews-Verlauf mit markierten Ausreißer-Tagen, Kreisdiagramme für Geräte, Browser und
  Referrer, Sprachverteilung, Bounce-Rate, neue und wiederkehrende Besucher, Top-Referrer-Hosts,
  Folgeseiten, Bot-Anteil, RouteEnhancer-Detailaufrufe mit Datensatztitel und ein Ranking der
  direkten Unterseiten (auch solcher mit 0 Aufrufen).
- **Jahresbericht** (`view=yearly`): Besucherentwicklung, Top-Seiten, „Gewinner“ (stärkstes Wachstum) und besondere Peaks eines Kalenderjahres.

Nicht-Admins sehen nur Sites, deren Root-Seite in ihren Webmounts liegt.

### Seitenmodul

Der Event-Listener `PageModuleAnalyticsHeaderListener` (PSR-14, `ModifyPageLayoutContentEvent`)
zeigt über der Spaltenansicht der Seite ein kompaktes Pageviews-Diagramm der letzten 7 Tage.

### Dashboard-Widgets (Gruppe „Analytics“)

| Widget | Zeitraum |
|---|---|
| Pageviews heute | heute |
| Unique Visitors | 7 Tage |
| Pageviews (Balkendiagramm) | 30 Tage |
| Top-Seiten | 7 Tage |
| Top organische Landingpages (Referrer-Typ `search`) | 30 Tage |
| Geräte-Verteilung | 30 Tage |
| Browser-Verteilung | 30 Tage |

Alle Widgets fassen die für den Benutzer zugänglichen Sites zusammen.

## Erweitern: eigene RouteEnhancer-Titel

Für Detailseiten wird der Kontext (`content_namespace`, `content_identifier`) aus den
Routing-Argumenten gelesen. Zuständig für die Titel sind Resolver, die
`Datamints\Analytics\ContentContext\ContentContextResolverInterface` implementieren:

```php
interface ContentContextResolverInterface
{
    public function supports(string $pluginNamespace): bool;
    public function resolveLabel(string $pluginNamespace, string $identifier): ?string;
}
```

Mitgeliefert sind:

- `NewsContentContextResolver` (Priorität `10`) für `tx_news_pi1` mit dem Präfix „News: “.
- `GenericTcaLabelContentContextResolver` (Priorität `-100`) als Fallback für **jeden**
  RouteEnhancer, dessen Aspekt eine `tableName` hat. Er liest die Site-Konfiguration aus,
  berücksichtigt die `_arguments`-Umbenennungen und nimmt die Spalte aus `TCA[...]['ctrl']['label']`.
  Hat die Tabelle keine TCA, greift er auf eine vorhandene `title`-Spalte zurück.

Ein eigener Resolver wird in `Configuration/Services.yaml` registriert:

```yaml
Vendor\MyExt\Analytics\MyResolver:
  tags:
    - name: datamints.analytics.content_context_resolver
      priority: 20   # höher = wird zuerst gefragt
```

## Entwicklung

### Testdaten erzeugen

```bash
vendor/bin/typo3 analytics:generate-fake-data --site=main --days=30 [--page=12 --page=34]
```

Das Kommando erzeugt realistische Fake-Events für die angegebenen (oder automatisch ermittelten)
Seiten und aggregiert sie sofort. Es ist **nur für lokale Umgebungen** gedacht.

Hinweis zum manuellen Testen per `curl`: Ohne `-A "<Browser-UA>"` wird der Aufruf wegen des
Standard-User-Agents `curl/…` korrekt als Bot eingestuft.

### Tests

Die Extension bringt ein eigenes Composer-Setup für die Tests mit (`.Build/`):

```bash
cd typo3conf/ext/datamints_analytics
composer install

# Unit-Tests
.Build/bin/phpunit -c .Build/vendor/typo3/testing-framework/Resources/Core/Build/UnitTests.xml Tests/Unit

# Functional-Tests (benötigt eine MySQL/MariaDB-Instanz, z. B. in DDEV)
typo3DatabaseDriver=mysqli typo3DatabaseName=func_test \
typo3DatabaseUsername=root typo3DatabasePassword=root typo3DatabaseHost=db \
.Build/bin/phpunit -c .Build/vendor/typo3/testing-framework/Resources/Core/Build/FunctionalTests.xml Tests/Functional
```

## Bekannte Einschränkungen

- Es gibt weder Verweildauer noch Scroll-Tiefe. Das Tracking ist rein serverseitig, dafür wären
  ein Client-Skript und ein öffentlicher Endpunkt nötig.
- Komplett aus dem Cache ausgelieferte Seiten (z. B. statischer File-Cache oder ein CDN vor TYPO3)
  erreichen die Middleware nicht und werden nicht gezählt.
- Gleiche IP und gleicher User-Agent (z. B. Klassenraum hinter einem NAT mit identischen Geräten)
  zählen als ein Besucher.

## Hinweise zur TYPO3-14-Migration

Version 2.0 ist die Portierung von TYPO3 11.5 auf 14. Die wichtigsten Entscheidungen:

| Thema | v11 | v14 |
|---|---|---|
| Backend-Modul | `addModule()` in `ext_tables.php` | `Configuration/Backend/Modules.php` (Route-Target, kein Extbase), Templates über `ModuleTemplate::renderResponse()` mit dem Core-Layout `Module` |
| Seitenmodul-Kopfzeile | `drawHeaderHook` | PSR-14-Listener auf `ModifyPageLayoutContentEvent` |
| Scheduler-Tasks | `SC_OPTIONS['scheduler']['tasks']` | native Task-Typen per TCA (`Configuration/TCA/Overrides/tx_scheduler_task.php`, `addRecordType()`) – die alte Registrierung ist seit v14 deprecated |
| Diagramme | RequireJS-Modul | ES-Modul `@datamints/analytics/analytics-charts.js` (Import-Map in `Configuration/JavaScriptModules.php`), nutzt das von EXT:dashboard bereitgestellte `chart.js` |
| Fluid-Views | `StandaloneView` (in v14 entfernt) | `BackendViewFactory`; die eigenen Widgets implementieren `RequestAwareWidgetInterface` |
| DBAL-Parametertypen | `\PDO::PARAM_*`, `Doctrine\DBAL\Connection::PARAM_*_ARRAY` | `TYPO3\CMS\Core\Database\Connection::PARAM_*` (Doctrine DBAL 4) |

Die Site-Konfiguration (`analytics:` in `config.yaml`) ist unverändert geblieben; sie wird
weiterhin roh aus `Site::getConfiguration()` gelesen.

## Lizenz

GPL-2.0-or-later, siehe [`LICENSE.txt`](LICENSE.txt).

Die Bot-Musterliste `Resources/Private/Data/crawler-user-agents.json` stammt aus
[monperrus/crawler-user-agents](https://github.com/monperrus/crawler-user-agents) (MIT-Lizenz).

## Autor

Klaus Seher, datamints GmbH
