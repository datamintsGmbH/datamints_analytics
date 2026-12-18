# Export-Schnittstelle und Herkunft „KI-Assistent“ – Design

Stand: 2026-12-18 · freigegeben · Branch `feature/export-api` (TYPO3 14, `main`). Kein Rückport nach 1.x geplant.

## Ziel / Warum
Externe Werkzeuge sollen die fertigen Tageszahlen einer Site abholen können. Der erste Abnehmer ist das
interne SEO/GEO-Werkzeug von datamints: Es verbindet Search Console, Crawl und Besucherzahlen und macht
daraus Maßnahmenvorschläge. Für Kundenprojekte mit TYPO3 14 und dieser Extension fehlt dort heute
jede Besucherzahl. Die Schnittstelle ist trotzdem **allgemein**: Die Extension ist öffentlich, die
Schnittstelle wird auf Englisch in `Documentation/` beschrieben und taugt für jedes Werkzeug.

Dazu kommt eine neue Herkunft **„KI-Assistent“** (`ai`). Besuche aus ChatGPT, Perplexity & Co. landen
heute unter `external`. Für GEO ist genau diese Zahl gefragt. Sie wird fester Teil der Extension und
erscheint auch im Modul und in den Widgets.

**Nicht-Ziele:** keine Rohdaten, keine Besucher-Hashes, keine Formular- oder Conversion-Zählung in der
Extension (Anfragen zählt das abholende Werkzeug über eine Danke-Seite), kein Schreibzugriff, kein
Rückport nach TYPO3 11.
**Anti-Ziele:** Die Schnittstelle ist ohne ausdrückliches Einschalten erreichbar · ein Token taucht im
Klartext in Datenbank, Log oder URL auf · Abschalten oder Token-Wechsel braucht ein Deployment.

## Sicherheit (vom Auftraggeber verlangt)
- **Standardmäßig aus, je Site.** Solange sie aus ist, reicht die Middleware den Request unverändert
  weiter, TYPO3 antwortet also wie bei jeder unbekannten Adresse (404). Von außen ist nicht erkennbar,
  dass es die Schnittstelle gibt.
- **Einschalten nur durch Admins** im Analytics-Modul, Bereich „Export API“ (nur für Admins sichtbar).
  „Aktivieren“ erzeugt ein Token (32 Byte aus `random_bytes`, hex oder base64url) und zeigt es **genau
  einmal** an. Gespeichert wird nur `hash('sha256', token)`. Vergleich mit `hash_equals`.
- **„Neues Token“**: altes Token sofort ungültig, neues wird einmal angezeigt.
  **„Deaktivieren“**: Hash gelöscht, Schnittstelle aus.
- **Notfall ohne Backend:** CLI `analytics:api:disable <site>` (ohne Argument: alle Sites).
  Zusätzlich `analytics:api:status` (zeigt je Site an/aus, erzeugt am, letzter Zugriff; nie das Token).
- **Ablage:** `sys_registry`, Namespace `datamints_analytics`, Schlüssel `api:<site>` mit
  `{tokenHash, createdAt, createdBy, lastAccessAt, lastAccessIp, allowedIps}`. Kein Eintrag = aus.
- **Token nur im Header** `Authorization: Bearer <token>`. Ein Token in der Query wird ignoriert
  (Antwort 401). Nur HTTPS (`normalizedParams->isHttps()`), sonst 403 – Ausnahme nur im
  TYPO3-Kontext `Development`, damit DDEV-Tests ohne Zertifikat gehen.
- **Optionale IP-Liste** (`allowedIps`, einzelne IPs oder CIDR, im Modul pflegbar). Leer = alle IPs.
  Treffer außerhalb der Liste: 403, bevor das Token geprüft wird.
- **Fehlversuche begrenzen:** vorhandenen `RateLimitStorage` + Symfony RateLimiter nutzen, z. B. 10
  Fehlversuche je IP und Stunde, danach 429 bis zum Ablauf. Erfolgreiche Abrufe ebenfalls begrenzt
  (z. B. 120 je Stunde und Site), damit ein geleaktes Token keine Last erzeugen kann.
- **Protokoll:** jeder erfolgreiche Abruf setzt `lastAccessAt`/`lastAccessIp` (im Modul sichtbar);
  Fehlversuche gehen als Warnung in das TYPO3-Log (IP, Grund, nie das gesendete Token).
- **Antwort-Header:** `Cache-Control: no-store`, `Content-Type: application/json`,
  `X-Robots-Tag: noindex`. Die Middleware läuft vor dem Page-Resolver; Frontend-Caches greifen nicht.
- Backend-Aktionen (aktivieren, neu, deaktivieren, IP-Liste) nur per POST mit CSRF-Schutz des Moduls.

## Schnittstelle
`GET <site base>/_analytics/api/v1/days?from=YYYY-MM-DD&to=YYYY-MM-DD`
(Pfad analog zu `CollectMiddleware::endpointPath()`, eigene Middleware `ExportApiMiddleware` neben
`collect`.)

- Höchstens 31 Tage je Abruf; `from > to`, falsches Format oder mehr als 31 Tage → 400 mit
  `{"error": "..."}`. Tage in der Zukunft, nach `aggregated_until` oder vor `data_since` werden nicht
  geliefert.
- Antwort (Werte immer Ganzzahlen; Tage zwischen `data_since` und `aggregated_until` ohne Daten erscheinen
  mit Nullen):

```json
{
  "api_version": 1,
  "site": "main",
  "base": "https://www.example.com/",
  "data_since": "2025-06-02",
  "aggregated_until": "2026-12-17",
  "retention_days": 30,
  "days": [
    {
      "day": "2026-12-01",
      "site": {"pageviews": 120, "unique_visitors": 80, "entries": 85, "bounces": 50},
      "pages": [
        {"url": "https://www.example.com/kontakt", "page_id": 12, "language": 0,
         "content": null, "title": "Kontakt", "pageviews": 10, "unique_visitors": 9}
      ],
      "entry_pages": [
        {"page_id": 12, "url": "https://www.example.com/kontakt", "entries": 4, "bounces": 2}
      ],
      "channels": {"direct": 40, "search": 30, "social": 2, "external": 5, "ai": 1}
    }
  ]
}
```

- `data_since`: erster Tag mit einer Zeile in `tx_analytics_summary_site` für die Site. Tage davor gibt es
  nicht (statt Nullen), damit ein Rückblick über 16 Monate keine erfundenen Null-Tage vor der Installation
  erzeugt. Keine Daten überhaupt → `data_since: null`, `days: []`.
- `aggregated_until`: letzter **vollständig** aggregierter Tag. Die Registry
  `aggregatedUntil:v<N>:<site>` speichert den Tagesbeginn des Folgetags, also Wert minus 1 Tag. Bleibt ein
  Tag hängen, endet die Lieferung davor (bewusst: lieber Lücke als halbe Zahlen); das abholende Werkzeug
  warnt dann.
- `entry_pages` aus `tx_analytics_summary_bounce` (sessions/bounces je Einstiegsseite). Diese Tabelle kennt
  nur `page_id`, keine Sprache und keinen Datensatz; deshalb eigene Liste je `page_id` statt Werte an
  `pages[]`. `url` = Router-Adresse der Seite in der Standardsprache (Einschränkung in der Doku nennen:
  Einstiege auf Übersetzungen und Detailseiten zählen zur Seite). Site-Summe `entries`/`bounces` = Summe
  dieser Liste. Gemessene/„read“-Werte des Engagement-Scripts bleiben draußen (nur mit
  Consent, also nicht vollständig).
- `channels`: Treffer je `referrer_type` aus `tx_analytics_summary_referrer` ohne `internal`. Bots
  bleiben überall draußen, wie im Modul.
- `content`: bei Detailseiten `{"namespace": "...", "identifier": "..."}` und `title` = Datensatztitel
  über die vorhandenen ContentContext-Resolver.
- **Adresse (`url`)** – die Tageszahlen kennen heute nur `page_id`/Sprache/Inhalt:
  1. Neue Spalte `url_path` in `tx_analytics_summary_page`. Die Aggregation schreibt ab jetzt den
     häufigsten `url_path` der Rohdaten je Zeile. **Kein** Sprung von `AGGREGATION_VERSION`: eine
     Neuberechnung würde `tx_analytics_visitor_seen` mitten in der Historie neu aufbauen und neue/
     wiederkehrende Besucher verfälschen. Stattdessen füllt ein Upgrade-Wizard `url_path` gezielt für die
     Tage, deren Rohdaten noch da sind (UPDATE je Zeile, sonst nichts).
  2. Ältere Zeilen ohne `url_path`: bei normalen Seiten Adresse über den Site-Router
     (`$site->getRouter()->generateUri($pageId, ['_language' => $lang])`), bei Detailseiten `null`.
  `url` ist immer absolut (Basis + Pfad). Gelöschte/nicht erzeugbare Seiten: `url: null`.

## Herkunft „KI-Assistent“ (`ai`)
- `ReferrerClassifier`: neue Liste `AI_ASSISTANTS` (z. B. `chatgpt.com`, `chat.openai.com`,
  `perplexity.ai`, `copilot.microsoft.com`, `gemini.google.com`, `claude.ai`, `you.com`,
  `chat.mistral.ai`, `deepseek.com`), Prüfung **vor** Suchmaschinen (sonst fängt `google.` Gemini ab).
  Vergleich auf Host-Ende, nicht `str_contains`.
- Viele Assistenten senden keinen Referer, hängen aber `utm_source=chatgpt.com` o. ä. an. Der
  Classifier bekommt deshalb zusätzlich den Query-Parameter `utm_source`; passt er auf die Liste, gilt
  der Aufruf als `ai` (Host = der utm_source-Wert).
- Bestehende Daten (auch hier ohne Neuaggregation): Upgrade-Wizard setzt in `tx_analytics_summary_referrer` und `tx_analytics_event`
  `referrer_type = 'ai'`, wo `referrer_host` auf die Liste passt. Ältere Tage ohne Host bleiben, wie
  sie sind.
- Anzeige: Label „KI-Assistent“ / „AI assistant“ in `DimensionLabels`, eigene Farbe in `ChartColors`
  (Light und Dark Mode), erscheint in Modul, Widgets und Seitenheader wie die anderen Herkünfte.

## Proxy und Client-IP
HTTPS-Erkennung, IP-Liste und Rate-Limit-Schlüssel nutzen `normalizedParams` und damit die TYPO3-Einstellungen
`reverseProxyIP`/`reverseProxySSL`. Die Doku weist darauf hin: Hinter Proxy/CDN ohne diese Einstellungen gilt
jeder Abruf als HTTP (403) und alle Aufrufer teilen sich eine IP. Das Fehlversuchs-Limit zählt je
IP **und** Site; ein gültiges Token wird auch während einer Sperre anderer IPs angenommen.

## Tests
- Unit: Classifier (Host-Ende, Reihenfolge vor Suchmaschinen, utm_source), Token-Prüfung
  (`hash_equals`, falsches/fehlendes/Query-Token), IP-Liste inkl. CIDR, Datumsprüfung.
- Functional: Middleware aus → Request geht weiter; an → 200 mit Format oben; 401/403/429-Fälle;
  `aggregated_until`/`data_since` begrenzen; Upgrade-Wizards (url_path, ai), ohne dass sich
  Besuchertypen ändern; Aggregation füllt `url_path`; CLI disable/status.
- Manuell in `dm-analytics-demo` mit `curl` (HTTPS der DDEV-Instanz).

## Dem Umsetzer überlassen
Klassenaufteilung, genaue Rate-Limit-Werte, Layout des Admin-Bereichs (Light/Dark Mode), Formulierung
der englischen Doku, Token-Kodierung.
