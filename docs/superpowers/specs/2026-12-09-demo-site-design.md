# Demo-Site auf Basis der datamints-Vorlage – Design (kurz)

Stand: 2026-12-09 · betrifft nur die Demo-Instanz `~/Entwicklung/dm-analytics-demo` (kein Teil des Extension-Pakets).
Liegt im Extension-Repo, weil dort alle Specs liegen.

## Ziel / Warum
Reine interne Testumgebung: im Frontend herumklicken und realistische Screenshots für README/Doku erstellen.
Außerdem Voraussetzung für die kommenden Features: Downloads/ausgehende Links (Dateien, externe Links),
Scrolltiefe (lange Seiten), Core Web Vitals (Bilder, realistisches Frontend), Suchbegriffe (Suchergebnisseite),
später 404-Tracking (404-Fehlerseite). Die Demo entspricht damit dem typischen datamints-Kundenprojekt.

Nicht-Ziele: kein eigenes Design, keine Kundendemo; **in das Vorlagen-Repo wird nichts gepusht** – es dient nur als Grundlage.
Anti-Ziel: Inhalte nur von Hand gepflegt und nach einem DB-Reset weg.

## Approaches
1. **datamints `typo3_vorlage` als Grundlage, bestehende Demo ersetzen** (gewählt vom User) – Sitepackage mit Design
   und Menüs, News (Liste mit Paginierung + Detail), 404-Seite (`errorHandling` Page), Suchergebnisseite,
   datamints Consent-Manager, Deutsch + Englisch. Alte Demo-Daten sind egal und werden neu erzeugt.
2. Vorlage als zweites DDEV-Projekt daneben – verworfen, unnötig.
3. Bootstrap Package + eigenes Seed-Skript – verworfen zugunsten der eigenen Vorlage.
4. `typo3_spielwiese` – veraltet (2024, Legacy-Format), verworfen.

## Design
1. **Neuaufbau in `~/Entwicklung/dm-analytics-demo`**
   - Vorher sichern: `CLAUDE.md`, `.ddev/docker-compose.analytics-src.yaml`, `config/sites/main/config.yaml`
     (analytics-Block), `config/system/settings.php` (EXTENSIONS.datamints_analytics); DB-Export als Backup.
   - `ddev delete` des alten Projekts, Verzeichnisinhalt durch Vorlage ersetzen, `bin/setup-new-project` mit
     Projektname `dm-analytics-demo` (URL bleibt `https://dm-analytics-demo.ddev.site`). Setup entfernt die
     Vorlagen-Git-Historie und legt ein neues lokales Git-Repo an (ohne Remote).
   - `ddev start`, `ddev auth ssh`, `ddev init`.
2. **Analytics-Extension einbinden** wie bisher: Mount `docker-compose.analytics-src.yaml`, path-Repository
   `/var/www/analytics-src` mit Symlink (`datamints/analytics: 2.2.x-dev`), `analytics:`-Block in der Site-Config
   (enabled, Engagement-Script an, searchConsole property), Extension-Konfiguration, Scheduler-Task für die Aggregation.
3. **Platzhalter der Vorlage ersetzen**: Site-/Firmenname (`[FIRMENNAME/PROJEKTNAME]` etc.) durch eine fiktive
   Firma (Smart-Home-Geräte), DE + EN.
4. **Inhalte per Seed-Command** in einem lokalen Paket `packages/demo-content` (neben dem Sitepackage),
   CLI `demo:seed`, idempotent (vorher angelegte Demo-Inhalte entfernen, neu anlegen), über DataHandler:
   - Seiten unter dem Hauptmenü: Start, Produkte (3 Unterseiten), Services (2 lange Unterseiten), Über uns
     (Team, Karriere), Kontakt, News; vorhandene Vorlagen-Seiten (Impressum, Datenschutz, 404, Suchergebnisse) bleiben.
   - Inhaltselemente aus dem Sitepackage der Vorlage (Text, Text mit Bild, Galerie, Akkordeon, Tabelle, Download-Liste …);
     PDF-Downloads auf Produkt- und Karriereseiten, externe Links (Händler, Partner), lange Seiten für Scrolltiefe.
   - ~12 News mit Bildern (genug für Paginierung), DE und teilweise EN übersetzt.
   - Platzhalterbilder (GD: Farbverlauf + Beschriftung, ~1600 px JPEG) und kleine PDFs erzeugt das Command lokal
     unter `fileadmin/demo/`, keine Downloads aus dem Netz.
5. **Danach**: `analytics:generate-fake-data --site=main --days=30 --with-engagement`; Projekt-`CLAUDE.md` der Demo
   aktualisieren (jetzt Git-Repo, Vorlage als Basis, Seed-Command); Memory aktualisieren.

## Vom User entschieden
- Vorlage als Grundlage, bestehende Demo ersetzen; nichts ins Vorlagen-Repo pushen; alte Daten egal.
- Zweck: interne Testumgebung + Screenshots.

## Eigene Entscheidungen (korrigierbar)
- Projektname/URL bleiben `dm-analytics-demo`.
- Inhalte englisch und deutsch (Vorlage ist DE-primär mit EN als zweiter Sprache) – deutsch vollständig, englisch für Start, Produkte und einige News.
- Suchextension: was die Vorlage für die Suchergebnisseite mitbringt, wird übernommen; Entscheidung über unterstützte
  Suchextensions fällt erst beim Feature „Suchbegriffe“.
- Consent-Manager bleibt aktiv; Engagement-Script wird über ihn freigegeben (realistischer Test).
- Fake-Data-Generator muss mit dem neuen Seitenbaum funktionieren (nimmt bis zu 30 Standardseiten) – prüfen.

## Offen für den Builder
- Welche Content-Typen das Sitepackage konkret anbietet (Mask / Content Blocks) und deren Felder.
- Wie der Consent-Manager das Engagement-Script erkennt/blockiert (ggf. Kategorie konfigurieren).
- Konkrete Platzhaltertexte.
