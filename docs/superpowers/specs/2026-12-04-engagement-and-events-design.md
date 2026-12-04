# Engagement- und Event-Tracking (optionales Client-Script)

Stand: 2026-12-04 · Basis: datamints/analytics 2.1.2 (TYPO3 14)

## Ziel und Hintergrund

Die Extension zählt heute nur serverseitig (`TrackingMiddleware`). Sie arbeitet ohne Cookies und
ohne JS, deshalb ist kein Consent nötig. Laut README fehlen ausdrücklich „time on page“ und
„scroll depth“. Neu dazukommen sollen:

1. **Verweildauer** (aktive Zeit) und ein aussagekräftigerer **Absprung**: Ein echter
   Absprung soll sich von „gelesen und zufrieden gegangen“ unterscheiden lassen.
2. **Scrolltiefe**.
3. **Eigene Events** mit Kategorie und Name, z. B. CTA-Klicks oder Downloads, für Marketing
   (Site-weit) und Redaktion (pro Seite).

Das Ganze muss **optional** sein, darf das **Frontend nicht verlangsamen**, soll **modular und
erweiterbar** sein, ohne **Drittanbieter-Abhängigkeiten** auskommen und sich durch
**Consent-Manager** wie Cookiebot, Usercentrics oder CCM19 **blockieren** lassen. Die
Integration soll einfach sein und pro Site (Microsite) erfolgen.

## Ziele

- Ein Vanilla-JS-Script ohne Build-Tool und ohne Libraries (Größenordnung 2–4 KB minifiziert).
- Engagement-Werte werden **dem serverseitig erfassten Pageview zugeordnet**, ohne Cookie und
  ohne Client-ID.
- Eigene Events gibt es per HTML-Attribut (für Redakteure) und per JS-API (für Entwickler).
- Neue Backend-Ansicht „Events“ und eine Erweiterung der Seitenansicht, mit Light und Dark Mode.
- Pro Site in den Site Settings ein- und ausschaltbar.

## Nicht-Ziele

- Kein Ersatz für den serverseitigen Pageview: Er wird weiter immer gezählt, mit oder ohne
  Consent.
- Keine Dashboard-Widgets für Events in dieser Ausbaustufe. Sie wurden angeboten, aber nicht
  gewählt.
- Keine frei wählbaren Event-Properties bzw. Payloads, nur Kategorie und Name.
- Kein Fix des News-Paginierungs-Kontext-Bugs (`currentPage:N` wird als News-uid beschriftet).
  Er ist bekannt und wird separat behandelt.
- Keine Migration der bestehenden `config.yaml`-Optionen (`analytics.enabled` usw.) in die Site
  Settings.

## Anti-Ziele (wäre ein Fehlschlag, auch wenn es technisch funktioniert)

- Messbare Verschlechterung von LCP oder INP oder blockierendes JS im `<head>`.
- Das Script lädt bzw. sendet, obwohl der Consent-Manager blockiert.
- Speicherung von Daten im Browser (Cookie, localStorage, sessionStorage) oder eine
  geräteübergreifende ID.
- Über den Collect-Endpunkt lassen sich Pageviews **anlegen** oder die Statistik mit beliebigen
  Daten fluten.
- Die bisherigen Basiszahlen (Pageviews, Besucher, Absprungrate) ändern sich, je nachdem, ob
  Consent erteilt wurde.

## Ansätze (betrachtet)

**JS-Aufbau**
1. **Eine Datei: Core + eingebaute Module `engagement` und `events`, eigene Module über die
   Queue (gewählt).** Nur ein Request. Ein einziges Script-Tag lässt sich blockieren, und weil
   eigene Module ohne den Core nichts tun, sind sie dann mit blockiert.
2. Core lädt die Module per `import()` nach. Das bringt mehr Requests, und ein Consent-Manager
   blockiert nachgeladene Module nicht automatisch. Bei dieser Größe lohnt es sich nicht.
3. Trackingpixel: verworfen. Ein Pixel liefert nur das Signal „geladen“, und das kennt der
   Server ohnehin. Verweildauer und Scrolltiefe lassen sich damit nicht messen.

**Zuordnung zum Pageview**
- **A (gewählt): Der Server ordnet zu.** Er berechnet den `visitor_hash` aus IP und User-Agent
  neu und sucht den Event über `site + page_id + visitor_hash + request_time ≈ now −
  elapsed_ms`. Nötig für „Absprung, aber gelesen“.
- B: nur Aggregate pro Seite und Tag in einer eigenen Tabelle. Damit ist kein engaged bounce
  möglich, deshalb verworfen.
- Eine Pageview-ID im HTML geht wegen des Page-Caches nicht. Ein Cookie widerspricht dem
  Grundprinzip der Extension.

**Validierung eigener Events**
- **Format + Limit (gewählt):** Slugs `[a-z0-9-]{1,40}` für Kategorie und Name, Limit an
  verschiedenen Kombinationen pro Site und Tag (Standard 50). Für Redakteure ohne
  Konfigurationsaufwand.
- Whitelist in den Site Settings: sicherer, aber jeder neue Button braucht einen
  Settings-Eintrag. Deshalb verworfen.

## Design

### Frontend-Script

- Wird nur ausgeliefert, wenn es für die Site aktiviert ist und die Seite nicht über
  `excludePageIds` bzw. `excludeDoktypes` ausgeschlossen ist. Eingebunden mit `defer` am Ende
  des Body, Start in `requestIdleCallback` (Fallback `setTimeout`).
- Die Konfiguration steht in `data-*`-Attributen am Script-Tag: Endpoint-URL, `pageId`,
  `languageId`, aktive Module. Diese Werte sind statisch pro Seite und Sprache und vertragen
  sich deshalb mit dem Page-Cache.
- **API über eine Queue**, damit Aufrufe vor dem Laden nicht verloren gehen:
  ```js
  window.dmAnalytics = window.dmAnalytics || [];
  dmAnalytics.push(['track', 'download', 'projektbroschuere-pdf']);
  dmAnalytics.push(['use', function (core) { /* eigenes Modul */ }]);
  dmAnalytics.push(['consent', true]);   // nur im Modus "manual"
  ```
  Nach dem Laden ersetzt der Core das Array durch ein Objekt mit `push()`, damit spätere
  `push`-Aufrufe direkt ausgeführt werden.
- **Plugin-Vertrag:** Ein Modul bekommt `core` mit `core.track(category, name)`,
  `core.onFlush(fn)` (Werte zum Beacon beitragen) und `core.config`. Die eingebauten Module
  nutzen denselben Vertrag.
- **Modul `engagement`:**
  - Aktive Zeit zählt nur bei `document.visibilityState === 'visible'`.
  - Scrolltiefe über `IntersectionObserver` auf Marker bei 25/50/75/100 %. Kein
    Scroll-Listener.
  - Bei kurzen Seiten, die ohne Scrollen vollständig sichtbar sind, gilt 100 %.
- **Modul `events`:**
  - Ein delegierter, passiver Click-Listener auf `document`.
  - Er reagiert auf `[data-analytics-event]` mit optionalem `data-analytics-category`
    (Standard `default`).
  - Ungültige Slugs werden schon im Client verworfen.
- **Versand:**
  - Alles wird gesammelt und bei `visibilitychange → hidden` bzw. `pagehide` mit
    `navigator.sendBeacon` als `text/plain`-JSON gesendet. Damit entfällt die CORS-Vorabanfrage
    (Preflight).
  - Mehrfaches Senden ist erlaubt (Tab-Wechsel, Rückkehr). Events werden pro Flush nur einmal
    mitgeschickt.
  - Fallback ohne `sendBeacon` ist `fetch(..., {keepalive: true})`.
- **Payload (maximal ca. 2 KB):**
  ```json
  { "p": 123, "l": 0, "t": 84210, "s": 75,
    "e": [["download","projektbroschuere-pdf"]] }
  ```
  - `p` = pageId, `l` = Sprache, `t` = aktive Zeit in ms
  - `s` = maximale Scrolltiefe in %
  - `e` = Events seit dem letzten Flush
  - Für die Zuordnung braucht der Server zusätzlich die Zeit seit dem Laden, gemessen über
    `performance.now()`. Sie ist nicht dasselbe wie die aktive Zeit und wird als eigenes Feld
    `d` mitgeschickt.
  - Ohne Modul `engagement` misst das Script weder Zeit noch Scrolltiefe und lässt `t` und `s`
    weg. Es sendet dann einen ersten Beacon (markiert den Pageview als gemessen) und danach nur
    noch Beacons mit Events.
- Keine Speicherung im Browser, kein Cookie.

### Blockierbarkeit / Consent

Site Setting `analytics.engagement.consentMode`:

| Modus | Script-Tag |
|---|---|
| `none` | normales `<script defer>`. Nur für Betreiber, die das ausdrücklich so entscheiden. |
| `cookiebot` | `type="text/plain" data-cookieconsent="statistics"` |
| `usercentrics` | `type="text/plain" data-usercentrics="<Service-Name aus Setting>"` |
| `custom` | frei definierbare Attribute aus dem Setting `consentAttributes` (für CCM19 und andere) |
| `manual` | Script lädt normal, ist aber bis `dmAnalytics.push(['consent', true])` vollständig inaktiv. Mit `['consent', false]` wird es wieder gestoppt, nicht gesendete Werte werden verworfen. |

Standard ist `manual`: Ohne Konfiguration wird nichts gesendet.

**Gemessen wird erst ab dem Consent (Entscheidung User: „so DSGVO-konform wie möglich“).**
Vor dem Consent registriert das Script keine Observer und Listener, misst keine Zeit und puffert
keine Klicks. Einzige Ausnahme ist die Queue `window.dmAnalytics`: Dort abgelegte `track`-Aufrufe
werden vor dem Consent verworfen, nicht gepuffert. Nach dem Consent beginnen aktive Zeit und
Scrolltiefe bei null bzw. beim aktuellen Sichtbereich. Die Zeit vor dem Banner-Klick fehlt also
bewusst. Damit verhalten sich alle Modi gleich, denn bei `cookiebot`, `usercentrics` und `custom`
startet das Script ohnehin erst nach dem Consent. Für die Zuordnung zum Pageview sendet das Script
`d` = `performance.now()`. Das ist ein Wert, den der Browser ohnehin bereitstellt; das Script
speichert dafür nichts. Wie CCM19 Scripts genau
blockiert, ist vor der Implementierung zu prüfen und dann als Preset oder als Doku-Beispiel für
`custom` aufzunehmen.

### Collect-Endpunkt

- Eigene PSR-15-Middleware im Frontend-Stack, **nach** dem Site-Resolver und **vor** dem Page
  Resolver. Sie fängt `POST /_analytics/collect` ab (Pfad relativ zur Site-Base) und antwortet
  immer `204`. Fehler werden geloggt und nie nach außen gegeben.
- Schutzmaßnahmen:
  - nur `POST`, Body maximal 4 KB, valides JSON
  - `Origin`- bzw. `Referer`-Host muss zur Site passen
  - Site muss Engagement aktiviert haben
  - Bots (`BotDetectionService`) und eingeloggte Backend-User werden verworfen, wie in der
    `TrackingMiddleware`
  - `p` muss eine Seite dieser Site sein, die nicht ausgeschlossen ist
  - `t`, `d` und `s` werden auf plausible Bereiche begrenzt: `d` ≤ 4 h, `s` 0–100,
    `t` ≤ min(4 h, `d` + 2 s) (aktive Zeit kann nie größer sein als die Zeit seit dem Laden)
- **Zuordnung:**
  - `visitor_hash` neu berechnen (`VisitorHashService`, gleicher Tag).
  - Neuesten Event mit gleicher Site, `page_id`, `language_uid` und `visitor_hash` suchen, dessen `request_time` in `[loadTime − 10 s, loadTime + 10 s]` liegt (`loadTime = now − d`; das Hash-Datum nutzt die Serverzeitzone von `loadTime`).
  - **Kein Treffer → Beacon verwerfen.** Der Endpunkt legt nie Pageviews an.
- Speichern:
  - Nach jedem Treffer `beacon_matched = 1`.
  - Nur wenn `engagement` in den Modulen der Site ist (dann immer, auch `t` = 0 / `s` = 0 als
    echte Messung): `UPDATE tx_analytics_event SET engaged_ms = GREATEST(COALESCE(engaged_ms, 0), :t),
    max_scroll = GREATEST(COALESCE(max_scroll, 0), :s), beacon_matched = 1 WHERE uid = :uid`.
    Sonst nur `beacon_matched = 1`.
  - Nur wenn `events` in den Modulen der Site ist: eigene Events als Zeilen in einer neuen Rohtabelle mit Referenz auf `event_uid`
    (Site, Seite, Tag und Hash kommen von dort).
- **Rate-Limit pro Besucher-Hash:** maximal 30 Beacons pro Minute (TYPO3 RateLimiter,
  Schlüssel = Site + `visitor_hash`). Darüber wird für den Rest des Fensters still verworfen.
  Die Prüfung läuft vor jedem DB-Zugriff.
- Zusätzlich zur Origin-Prüfung: Ist `Sec-Fetch-Site` gesetzt, muss der Wert `same-origin`
  sein, sonst wird verworfen.
- **Limit:** pro Site und Tag maximal N verschiedene (Kategorie, Name)-Kombinationen
  (Setting, Standard 50). Neue Kombinationen über dem Limit werden verworfen, bekannte weiter
  gezählt. Zusätzlich maximal 20 Events pro Pageview.

### Bedrohungsmodell

Dass ein Request „von uns“ kommt, lässt sich nicht beweisen. Jeder Client kann den Beacon
nachbauen, und ein Geheimnis im öffentlichen JS wäre keins. Ziel ist deshalb: **Ein gefälschter
Request darf nichts bewirken, was ein normaler Besucher nicht auch bewirken könnte.**

| Angriff | Abwehr |
|---|---|
| Pageviews per Endpunkt anlegen | Unmöglich: Der Endpunkt ergänzt nur bestehende Events und verwirft alles ohne Treffer. |
| Fremde Pageviews manipulieren | Die Zuordnung nutzt den serverseitig berechneten Hash aus IP und User-Agent des Absenders, nie eine Angabe aus dem Payload. Treffen kann man nur eigene, kurz vorher erzeugte Pageviews. |
| Fremde Website lässt Browser unserer Besucher Beacons senden (CSRF-artig) | Browser setzen `Origin` und `Sec-Fetch-Site` unfälschbar, solche Requests werden verworfen. |
| Statistik mit Fantasie-Events fluten | Slug-Format, maximal 20 Events pro Pageview, maximal N verschiedene Events pro Site und Tag. |
| Last bzw. DB-Flut | Body ≤ 4 KB, Rate-Limit pro Hash vor jedem DB-Zugriff, gekappte Werte. |
| XSS über Event-Namen im Backend | Es werden nur Slugs `[a-z0-9-]` gespeichert, die Ausgabe wird zusätzlich escaped. |
| Informationen über das System abfragen | Antwort ist immer `204`, Fehler nur im Log. |

**Bewusst nicht abgedeckt:** Wer massenhaft echte Pageviews erzeugt (viele IPs bzw. User-Agents),
kann Statistiken verfälschen. Das ist mit der serverseitigen Zählung schon heute möglich und
kommt durch den Endpunkt nicht neu hinzu. Ein signiertes Token pro Seite im HTML brächte
wegen des Page-Caches keinen Schutz (jeder, der die Seite abruft, erhält es) und wurde
deshalb verworfen.

### Datenmodell

- `tx_analytics_event`: neue Spalten `engaged_ms` (int, NULL = nicht gemessen) und `max_scroll`
  (tinyint, NULL). NULL ist wichtig, damit „kein Consent“ von „0 s“ unterscheidbar bleibt.
  Dazu `beacon_matched` (tinyint, 0/1): 1, sobald ein Beacon dem Pageview zugeordnet wurde –
  unabhängig davon, welche Module aktiv sind. „Gemessen“ heißt „ein Beacon wurde zugeordnet“.
- Neue Rohtabelle `tx_analytics_custom_event` (`event_uid`, `category`, `name`, `created`).
  Sie wird mit den Raw-Events gelöscht (`retentionDays`).
- Aggregation (bestehender `AggregationTask`, gleiches Prinzip: Tag löschen und neu aufbauen):
  - `tx_analytics_summary_page`: zusätzlich `engaged_views` (Views mit Beacon),
    `engaged_ms_sum` (bigint, die Tagessumme einer Seite überschreitet schnell 2³² ms),
    `engaged_ms_median`, Scroll-Buckets `scroll_25/50/75/100` (Anzahl Views,
    die die Stufe erreicht haben).
  - `tx_analytics_summary_bounce`: zusätzlich `sessions_measured` (Einstiege, deren
    Einstiegs-Pageview einen Beacon hat), `bounces_measured` (Absprünge mit Beacon) und
    `bounces_engaged` (Absprung mit ≥ 30 s aktiv **oder** ≥ 75 % Scroll). Die Schwellen sind
    Konstanten und können später konfigurierbar werden.
  - Pro Site und Tag (`tx_analytics_summary_site`) und pro Seite und Tag
    (`tx_analytics_summary_page`) zusätzlich `measured_visitors` (eindeutige Besucher mit
    mindestens einem zugeordneten Beacon, `beacon_matched = 1`). Das ist die Basis für
    Anteilswerte bei Events. Da eigene Events nur mit zugeordneten Beacons gespeichert werden,
    ist `event_visitors` ⊂ `measured_visitors` und der Anteil nie über 100 %.
  - Neue Tabelle `tx_analytics_summary_custom_event` (`day`, `site_identifier`, `page_id`,
    `category`, `name`, `hits`, `unique_visitors`).
  - Der Task fängt Fehler pro Tag und pro Site ab, loggt sie und macht mit dem nächsten Tag
    bzw. der nächsten Site weiter. Das Löschen alter Rohdaten (`retentionDays`) läuft für jede
    Site, auch wenn ihre Aggregation fehlgeschlagen ist. Gab es einen Fehler, meldet der Task
    erst nach allen Sites `false` an den Scheduler.

### Kennzahlen-Definitionen

Alle Engagement- und Event-Kennzahlen beziehen sich **nur auf gemessene Pageviews bzw.
Besucher** (also mit Consent). Dadurch hängen sie nicht von der Consent-Rate ab.

| Kennzahl | Formel |
|---|---|
| Gemessene Besucher (`measured_visitors`) | eindeutige Besucher mit `beacon_matched = 1` |
| Ø aktive Zeit / Median | über `engaged_ms` der Views mit `engaged_ms IS NOT NULL` |
| Absprungrate (gemessen) | `bounces_measured / sessions_measured` |
| davon gelesen | `bounces_engaged / bounces_measured` |
| Scrolltiefe-Trichter | `scroll_X / engaged_views` |
| Anteil Besucher mit Event (Site) | Besucher mit ≥ 1 Event / `measured_visitors` (Site) |
| Anteil Besucher der Seite (Ranking) | `unique_visitors` des Events auf der Seite / `measured_visitors` der Seite |
| Messbasis-Hinweis | `engaged_views / pageviews` |

Engaged Views, Summen, Median, Scrolltiefe und die gemessene Absprungrate bleiben auf
`engaged_ms IS NOT NULL` definiert (nur Views mit Modul `engagement`). Die Basis der
Event-Anteile ist dagegen `beacon_matched = 1`, damit auch Sites mit nur dem Modul `events`
korrekte Anteile ≤ 100 % erhalten.

Event-**Anzahlen** sind absolute gemessene Werte. Hochgerechnet wird nicht, eine eigene
„Messabdeckung“-Statistik gibt es nicht; beides hat der User verworfen. Bleiben soll nur der
Hinweis auf die Messbasis.

### Backend

Grundlage sind die abgenommenen Mockups: `2026-12-04-engagement-and-events-mockup.html` im selben
Ordner. Die Zahlen dort sind erfunden. Die Beschriftung „Absprung (echt)“ wird zu „Absprungrate
(gemessen)“ (siehe Kennzahlen-Definitionen).

- **Neue Ansicht „Events“** neben Übersicht und Jahresbericht, Zeitraum 7/30/90/365 Tage.
  Sie zeigt **immer genau eine Site**. Ist eine Seite gewählt, ist es deren Site. Ohne
  ausgewählte Seite erscheint eine Auswahl der Sites, auf die der Benutzer Zugriff hat
  (`AccessibleSiteResolver`). Event-Namen verschiedener Sites werden nie zusammengefasst.
  - KPIs: Events gesamt, Anteil Besucher mit Event, Top-Kategorien, jeweils mit Trend zur
    Vorperiode
  - gestapelter Chart pro Tag nach Kategorie
  - aufklappbare Tabelle Kategorie → Event mit Anzahl, Besuchern und Trend
  - Klick auf ein Event zeigt die Seitenrangliste (Anzahl, Anteil der Besucher der Seite);
    Klick auf eine Seite springt in deren Seitenansicht
- **Seitenansicht, neuer Abschnitt „Engagement“:**
  - Ø aktive Zeit, Median, echte Absprungrate, „davon gelesen“
  - Hinweis auf die Messbasis („nur Besucher mit Consent · Basis: X % der Aufrufe“)
  - Scrolltiefe als Trichter
  - Tabelle „Events auf dieser Seite“
  - Ohne Engagement-Daten im Zeitraum: Ist Engagement für die Site der Seite aktiviert, zeigt
    der Abschnitt den Hinweis „Noch keine Engagement-Daten“; sonst wird er ausgeblendet.
- Der Menüpunkt „Events“ erscheint nur, wenn mindestens eine zugängliche Site Engagement
  aktiviert hat oder bereits aggregierte eigene Events existieren.
- **Light und Dark Mode** sind Pflicht. Genutzt werden die bestehenden Mechanismen:
  `--typo3-*`-Variablen und `light-dark()` in `Analytics.css` sowie die Light/Dark-Palette in
  `analytics-charts.js`. Live-Umschalten muss funktionieren wie bei den vorhandenen Charts.
- Backend-Texte auf Deutsch, wie bisher.

### Konfiguration

Neue Optionen als **TYPO3 Site Set** (`Configuration/Sets/Analytics/settings.definitions.yaml`).
Sie lassen sich damit im Backend-Modul „Site Settings“ pro Site bearbeiten. Pro Site muss das Set
einmal als Abhängigkeit (`dependencies`) eingetragen werden; das ist ein akzeptierter
Integrationsschritt und wird in der Installations-Doku beschrieben. Sites ohne das Set verhalten
sich, als wäre `analytics.engagement.enabled = false`. Einen PHP-Fallback für die anderen Werte
gibt es nicht.

| Setting | Standard | Bedeutung |
|---|---|---|
| `analytics.engagement.enabled` | `false` | Script ausliefern und Endpunkt aktiv |
| `analytics.engagement.modules` | `engagement,events` | aktive eingebaute Module |
| `analytics.engagement.consentMode` | `manual` | siehe Tabelle oben |
| `analytics.engagement.consentService` | `''` | Service-Name für Usercentrics (nur dort verwendet) |
| `analytics.engagement.consentAttributes` | `''` | Attribute für `custom` |
| `analytics.engagement.maxEventTypesPerDay` | `50` | Limit verschiedener Events |

Voraussetzung ist zusätzlich `analytics.enabled: true` in der `config.yaml`, denn ohne
serverseitigen Pageview gibt es nichts zuzuordnen.

Eingebunden wird das Script von der Extension selbst über den AssetCollector (Event-Listener
beim Frontend-Rendering), ohne TypoScript im Sitepackage.

### Doku

`Documentation/Privacy.md` (Was wird mit dem Script zusätzlich erfasst? Consent-Empfehlung,
Hinweis auf § 25 TDDDG), `Configuration.md`, `Backend.md`, `Extending.md` (eigene Module,
Event-Attribute, JS-API). Im README wird die Known Limitation „No time on page or scroll
depth“ angepasst.

## Dem Builder überlassen

- Name und Pfad der Script-Datei, interne Struktur des JS, Minifizierung (manuell oder als
  ausgelieferte `.min.js`).
- Exakte Toleranz bei der Zuordnung und die Plausibilitätsgrenzen.
- Welches PSR-14-Event zum Einbinden des Assets genutzt wird.
- Indexe für die neuen Spalten und Tabellen.
- Ob die Median-Berechnung in SQL oder PHP stattfindet.
- Erweiterung von `GenerateFakeDataCommand` um Engagement- und Event-Testdaten (gewünscht, Form
  frei).
- Tests: Zuordnungslogik, Endpunkt-Validierung, Limit und Aggregation als Functional Tests. Für
  das JS reicht ein schlanker Test ohne neue Abhängigkeiten, falls sinnvoll machbar.
