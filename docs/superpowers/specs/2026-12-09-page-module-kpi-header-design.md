# Kompakte KPI-Übersicht im Seitenmodul – Design (kurz)

Stand: 2026-12-09 · Teil 1 von 4 (danach: 404-Tracking, Suchbegriffe, Downloads/ausgehende Links + Core Web Vitals)

## Ziel / Warum
Redakteure sollen im Seitenmodul auf einen Blick sehen, wie eine Seite läuft und ob Änderungen
etwas bewirkt haben – ohne ins Analytics-Modul zu wechseln. Die Ansicht muss **kompakt** bleiben
(eine Kartenhöhe, Graph ca. 60 px).

Nicht-Ziele: keine neuen Messwerte, keine neuen Tabellen; das Analytics-Modul bleibt die Detailansicht.
Anti-Ziel: das Seitenmodul wird spürbar langsamer oder der Header wächst zu einem zweiten Dashboard.

## Heute
`PageModuleAnalyticsHeaderListener` rendert `PageModule/HeaderChart.html`: Linie Pageviews 7 Tage + Summe.

## Design
```
Analytics · 7 Tage  [7T|30T]                                       Details →
Pageviews 1.234 ▲12 %  ·  Besucher 812 ▲4 %  ·  Absprung 41 % ▼3  ·  Ø 0:52  ·  Google 38 Klicks, Pos. 7,4
╭───────────────────────────────────────────────────────────────╮
│  Pageviews ━━  Besucher ┄┄            ┊ ← Seite geändert 04.12. │
╰───────────────────────────────────────────────────────────────╯
```
- KPI-Zeile: Pageviews, Besucher, Absprungrate, Ø Verweildauer (Median), Google-Klicks + Ø Position –
  jeweils mit Trend gegenüber dem vorherigen gleich langen Zeitraum.
- Graph mit zwei Linien (Pageviews, Besucher): neuer Diagrammtyp `multi-line` in `analytics-charts.js`
  (die vorhandene Multi-Serien-Variante kann nur gestapelte Balken).
- Markierungen „Seite geändert“: aus `sys_history` der Seite und ihrer Inhaltselemente (tt_content mit dieser pid)
  im Zeitraum; mehrere Änderungen am selben Tag = eine Markierung; der Tooltip des Tages nennt die Anzahl.
- Umschalter 7 T / 30 T ohne Reload: beide Zeiträume werden beim Rendern mitgeliefert, JS schaltet um.

## Vom User entschieden
- Umsetzung wie skizziert, kompakt; Reihenfolge der vier Teile.

## Eigene Entscheidungen (korrigierbar)
- KPIs ohne Daten entfallen (kein Engagement-Script → keine Verweildauer; kein GSC-Import → keine Google-Zahlen).
- Daten nur aus den Summary-Tabellen bzw. vorhandenen Repository-Methoden (`getPreviousPeriodKpisForPage`,
  `getEngagementForPage`, `getBounceStatsForPage`, `getSearchConsoleSummaryForPage`, Daily-Series) – keine Rohdaten-Scans.
- Light- und Dark-Mode, deutsch wie die übrigen Backend-Texte; Trendfarben wie im Analytics-Modul.

## Approaches
1. **Alles serverseitig vorrendern, JS schaltet nur um** (gewählt) – ein Request, kein neuer Endpoint, einfach.
2. AJAX-Endpoint für 30 Tage – spart Queries beim ersten Laden, aber zusätzliche Route/Rechte-Prüfung.
3. Umschalter per Reload mit Query-Parameter – am einfachsten, aber springt im Seitenmodul.

## Offen für den Builder
- Genaues Markup/CSS der KPI-Zeile (Umbruch auf schmalen Bildschirmen), Darstellung der Markierungen
  (Chart.js-Plugin ohne neue Abhängigkeit oder eigener kleiner Draw-Hook).
- Backport v11: nicht vorgesehen (nur 2.x).
