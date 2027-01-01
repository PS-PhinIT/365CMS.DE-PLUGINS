# Changelog – CMS Projects

## 4.1.7 - 2027-01-01

Geprüft mit 365CMS 4.5.1 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.5.1-PRUEFUNG-2027-01-01.md` im Plugin-Repository.

- Neu: Die Link-Prüfung von 365CMS 4.5.1 erkennt fehlende Ziele dieses Plugins (öffentliche Projekte) und nennt den Grund.
- Neu: Projektseiten melden Suchmaschinen ihre deutsche und englische Fassung (`hreflang`, ab 365CMS 4.4.0).
- Fix: Englische Projektseiten zeigen die mitgelieferte Überschrift auf Englisch. Eigene Überschriften bleiben unverändert.
- Barrierefreiheit: Die Projektseite im Mitgliederbereich hat nur noch eine Hauptüberschrift.
- Fix: Listen im Adminbereich verbreitern auf dem Smartphone nicht mehr die ganze Seite.

## 4.1.6 - 2026-12-28

- Autor ist jetzt PHINIT.DE, Autoren- und Projektadressen verweisen auf phinit.de und 365cms.de. Keine Änderung an Funktionen.

## 4.1.5 - 2026-12-28

- Autorenangabe vereinheitlicht: PHINIT.DE / Andreas Hepp. Keine Änderung an Funktionen.

## 4.1.4 - 2026-12-28

Ergänzung zum Audit mit 365CMS 4.3.8, Protokoll: `DOC/audit/PLUGINS-V4.3.8-ERGAENZUNG-2026-12-28.md` im Plugin-Repository.

- Fix: Liegt 365CMS in einem Unterordner, laden die öffentlichen Projektseiten ihr Stylesheet.

## 4.1.3 - 2026-12-28

Zweites Audit, geprüft mit 365CMS 4.3.8 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.3.8-AUDIT-2026-12-28.md` im Plugin-Repository.

- Fix: Große Boards und Widgets gehen nicht mehr verloren. Beim Speichern konnte der Inhalt über die Obergrenze wachsen und wurde danach als leer gelesen. Die Grenze liegt jetzt bei 512 KB und wird vor dem Speichern geprüft; betroffene Inhalte sind nach dem Update wieder lesbar.
- Fix: Das Speichern eines inzwischen gelöschten Projekts meldet einen Fehler statt Erfolg.
- Datenschutz: Die Selbstauskunft im Mitgliederbereich enthält die eigenen Einträge im Änderungsprotokoll.
- Performance: Eine Projektseite lädt nicht mehr alle öffentlichen Projekte, um deren Anzahl anzuzeigen.

## 4.1.2 - 2026-12-28

Audit gegen 365CMS 4.3.6 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.3.6-AUDIT-2026-12-28.md` im Plugin-Repository.

- Der Systemhinweis zu überfälligen Tickets verlangt die Berechtigung `manage_options`, wie die verlinkte Seite (wirksam ab 365CMS 4.3.5).
- Entfernt: Suche nach Sprachhelfern im gemeinsamen Ordner `plugins/shared`. Die Helfer liefert der Core seit 4.0.0.

## 4.1.1 - 2026-12-27

Getestet mit 365CMS 4.3.2 (weiterhin lauffähig ab 4.0.0). Keine Änderung am Code.

## 4.1.0 - 2026-12-22

Audit gegen 365CMS 4.3.1 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.3-AUDIT-2026-12-22.md` im Plugin-Repository.

- Datenschutz: Öffentliche Seiten und Mitgliederseiten zählen nur noch Boards, Widgets und Tickets, die dort sichtbar sind.
- Fix: Spalten mit Tickets lassen sich nicht mehr versehentlich entfernen; Tickets verschwinden dadurch nicht mehr aus dem Board.
- Fix: Gleichnamige Spalten erhalten eindeutige Schlüssel, Tickets erscheinen nicht mehr doppelt.
- Fix: Tickets in Abschluss-Spalten (Schlüssel done, erledigt, fertig, abgeschlossen, completed, released) sowie in archivierten oder Entwurfsprojekten gelten nicht mehr als überfällig.
- Fix: Nach einer Fehlermeldung bleiben die Eingaben in Projekt-, Board-, Widget- und Ticketformular erhalten.
- Fix: Projekte mit sehr langem Slug sind wieder erreichbar.
- Fix: Der Link zur öffentlichen Seite erscheint im Mitgliederbereich nur bei öffentlichen, aktiven Projekten; die Übersicht zählt nur aktive Projekte als öffentlich.
- Verbessert: Ticket-Verschiebungen werden in einer Transaktion gespeichert, Nachbartickets behalten ihr Änderungsdatum.
- Verbessert: Öffentliche Projektseiten haben eigenen Seitentitel und Beschreibung, die 404-Seite erscheint im Theme-Layout.
- Verbessert: Englische Projektseiten stehen in Sitemap und englischer Suche; Umlaute korrigiert, Status, Priorität und Widget-Typen übersetzt.
- Entfernt: Anbindung an den Hook `cms_content`, den der Core nicht auslöst; Shortcodes laufen über `content_render`.
- Fix: Die öffentliche Projektübersicht folgt der Inhaltsbreite des Themes (bisher randlos über die volle Breite).
- Fix: Öffentliche Seiten enthalten nur noch eine Hauptregion (`<main>` kommt vom Theme).

## 4.0.3 - 2026-12-13

Getestet mit 365CMS 4.2.24 (weiterhin lauffähig ab 4.0.0).

- Geprüft: Alle genutzten Core-Klassen (`CMS\…`) und Hooks sind in 365CMS 4.2.24 vorhanden.
- Geprüft: Änderungen aus 365CMS 4.2.21 bis 4.2.24 (Editor.js-Blöcke Zeitleiste und Vorfallsanzeige, Rechtstexte). Der Filter `content_render` ersetzt nur die Shortcodes `[cms_projects]` und `[cms_projects_widget]`; Seiten mit Zeitleiste oder Vorfallsanzeige bleiben unverändert.
- PHP-Syntax aller Dateien geprüft.
- Keine Codeänderung nötig.

## 4.0.2 – 2026-11-16

Plugin-Audit gegen 365CMS 4.1.8 (getestet auf 4.1.8, weiterhin lauffähig ab 4.0.0).

- Fix: Mitgliederbereich zeigt das Icon 📋 statt des Textes „TI-LAYOUT-KANBAN“.
- Design: Projektformulare nutzen die Core-Felder (Pflichtfeld-Sternchen in der Zeile, Feldgrößen, Abstände).

## 4.0.1 – 2026-11-15

Fixes aus dem Integrationstest gegen eine echte 365CMS-4.0.0-Installation (MariaDB, Router, CSP).

### Behoben

- Umlaute im Projekt-Slug werden transliteriert (`ä` → `ae`, `ß` → `ss` …); bisher fielen sie ersatzlos weg.
- `plugins.xml`: Nach Speichern/Löschen eines Projekts wird das gespeicherte Sitemap-Bundle über `SEOService::invalidateSavedSitemaps()` verworfen – bisher blieben neue/geänderte öffentliche Projekte bis zum nächsten Tages-Cron unsichtbar.

## 4.0.0 – 2026-11-14

### Kompatibilität

- Voraussetzung 365CMS 4.0.0 und PHP 8.4.1 (`Requires CMS`, `Requires PHP`, `update.json`).
- Lebenszyklus-Callbacks `cms_projects_activate()`, `cms_projects_deactivate()`, `cms_projects_uninstall()` (Deinstallation entfernt alle fünf Tabellen und Optionen).
- Admin-Callbacks rendern nur noch Inhalt (Router-Shell); entfernte Abhängigkeiten auf `shared/admin/plugin-admin-contract.php`, `cms_plugin_admin_layout_start()` und `admin_head`.
- Menü-Capability `manage_options` statt des Fantasiewerts `admin`; Menü-Icon `ti-layout-kanban` statt „PRJ“.
- Member-Bereich: Capability `member` (4.0.0 verweigert unbekannte Werte), Label „Projekte“, Tabler-Icon; nur aktive/pausierte Projekte mit Sichtbarkeit Member/Öffentlich.
- Integrationen: `cms_sitemap_entries` (Archiv + öffentliche Projekte), `search_results` (Typ `projects`), `DataRetentionService::registerRule('cms_projects_audit_logs')`, `AdminNoticeService::registerCheck('cms_projects_overdue')`.

### Admin

- Einheitliches Plugin-Layout: Kopfzeile mit Version, Status und KPIs (Projekte, aktiv, Tickets, überfällig); linkes Menü Übersicht · Projekte · Audit-Log · Einstellungen, bei geöffnetem Projekt zusätzlich die Reiter Stammdaten · Boards · Widgets · Tickets.
- Übersicht mit Schnellaktionen, System-Check (Schema, öffentliche Projekte, überfällige Tickets, Audit-Frist) und zuletzt geänderten Tickets.
- Neu: Projekte löschen (inkl. Boards/Widgets/Tickets, transaktional), Boards und Widgets bearbeiten und löschen, Projekt-Export als JSON, Projektliste mit Filter (Suche, Status, Sichtbarkeit).
- Neu: Audit-Log-Seite mit Filtern und CSV-Export; Einstellungen mit Löschfrist, manuellem Bereinigen und Tabellenreparatur.
- Formulare nach dem PRG-Muster (Redirect + Flash-Meldung), keine Doppel-Absendungen beim Neuladen.

### Sicherheit & Performance

- Tabellen werden nur bei geänderter Schema-Version geprüft (bisher 5× `CREATE TABLE` pro Request).
- Keine `SELECT *` mehr; neue Abfragen mit Prepared Statements und Whitelists.
- Akzentfarben über nonce-geschützte `<style>`-Regeln statt `style`-Attributen (CSP `style-src` ohne `unsafe-inline`).
- Shortcode `scope="member"` nur für angemeldete Besucher; Widget-Shortcode prüft den Projektstatus.
- Exporte mit persistentem CSRF-Token, CSV gegen Formel-Injektion geschützt.
- Öffentliches CSS nur auf `/projects` bzw. einmalig mit einer Shortcode-Ausgabe; Admin-CSS nur auf Projektseiten, ausschließlich Core-Tokens.

## 3.0.4 – 2026-09-30

### Geändert

- Admin-Seitenleiste: Der Menüeintrag heißt jetzt „365CMS | Projekte“ (bisher „Projekte“), damit die öffentlichen 365CMS-Plugins im Abschnitt „Plugin-Erweiterungen“ zusammen stehen.

## 3.0.3 – 2026-09-27

### Behoben

- Fatal im Member-Bereich behoben (member_plugin_section_head übergibt ein Array) – betraf alle Member-Plugin-Seiten.
- Admin-CSS lädt wieder; Admin-Markup nutzt die einheitlichen Bausteine (Seitenkopf, Kennzahlen, Karten).
- Board-Drag-and-Drop in `assets/js/admin-board.js` ausgelagert, Ticket-Löschbestätigung per `data-cms-confirm` (CSP-konform).
- Shortcodes werden über den Core-Filter `content_render` verarbeitet; `[cms_projects]` greift nicht mehr fälschlich `[cms_projects_widget]` ab.
- `admin/page.php` hat einen `ABSPATH`-Guard.

### Geändert

- Admin-Oberfläche an das einheitliche, schlichte 365CMS-Plugin-Admin-Design angeglichen: keine Emoji-/Kürzel-Icons mehr, Icon-Buttons mit Tabler-Icons, Menüname ohne `365CMS | `/`365NET | `-Präfix (der Core sortiert Plugins im Abschnitt „Plugin-Erweiterungen“).
- Kompatibilität mit 365CMS 3.4.00 geprüft (Produktiv-CSP mit Nonces und Trusted Types, PHP 8.4); `requires_cms` auf `3.4.00` angehoben.

## 3.0.2 – 2026-05-31

- Admin-Menüeintrag wird in der Core-Sidebar mit `365CMS | ` vorangestellt, damit 365CMS-Plugins gemeinsam sortiert werden.

## 3.0.1 – 2026-05-18

- PHP-Anforderung auf 8.4 angehoben und Plugin-Version auf `3.0.1` aktualisiert.
- Admin-Renderer prüft jetzt serverseitig `CMS\Auth::instance()->isAdmin()` und redirectet unberechtigte Zugriffe mit HTTP 303.
- Public-/Member-Slugs werden vor Lookups normalisiert und längenbegrenzt.
- Board-/Widget-JSON-Payloads sind auf 64 KB begrenzt, um teure Admin-Requests zu vermeiden.
- Widget-Link-URLs blockieren jetzt Kontrollzeichen, Credentials, lokale Hosts sowie private/reservierte IPs.
- Public-/Member-Templates nutzen semantischere Container und Statusrollen für Empty States.
- CSS optisch beruhigt: weniger Glassmorphism/Gradient, klarere Token-Anbindung und Reduced-Motion-Regel.

## 3.0.0 – 2026-05-17

- Kompatibilität auf 365CMS 3.0.0 angehoben.
- Public- und Member-Templates um direkte `ABSPATH`-Guards ergänzt.
- Projekt-Akzentfarben vor Ausgabe strikt als Hex-Farben validiert.
- Dynamische Akzentfarbe auf CSS-Custom-Property `--cp-project-accent` umgestellt, damit die visuelle Darstellung zentral über `style.css` läuft.
- `update.json` für den 365CMS-3.x-Updatefluss ergänzt.

## 1.0.0

- Erste Version mit Projekt-Dashboards, Boards, Widgets, Member- und Public-Ausgabe.
