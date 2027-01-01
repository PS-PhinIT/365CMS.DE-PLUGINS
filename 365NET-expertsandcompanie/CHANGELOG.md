# Changelog – 365CMS | Experts & Companies

## 2.3.0 - 2027-01-01

Geprüft mit 365CMS 4.5.1 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.5.1-PRUEFUNG-2027-01-01.md` im Plugin-Repository.

- Neu: Englische Oberfläche. Unter `/en/experts`, `/en/companies` und `/en/experts-companie` sind Beschriftungen, Filter, Hinweise, Seitentitel und mitgelieferte Standardtexte englisch. Selbst gepflegte Inhalte und eigene Texte bleiben unverändert.
- Links, Suchtreffer und Navigation bleiben in der Sprache der Seite.
- Verfügbarkeit und Firmengröße erscheinen als Text statt als interner Code.
- Fix: Die Suchfelder der gemeinsamen Übersicht sind wie die übrigen Filter gestaltet.
- Neu: Die Link-Prüfung von 365CMS 4.5.1 erkennt fehlende Ziele dieses Plugins (Experts und Companies) und nennt den Grund.
- Fix: Listen im Adminbereich verbreitern auf dem Smartphone nicht mehr die ganze Seite.

## 2.2.7 - 2026-12-29

- Adminbereich nutzt die Plugin-Navigation 3.2.0. Damit verschwindet die Protokollwarnung „PhinIT_Plugin_Admin_Nav 3.0.0 geladen …“, die die übrigen Plugins bei jedem Seitenaufruf schrieben.
- Fix: Liegt 365CMS in einem Unterverzeichnis, führen Links und Weiterleitungen im Adminbereich des Plugins auf die richtige Adresse.

## 2.2.6 - 2026-12-28

- Autor ist jetzt PHINIT.DE, Autoren- und Projektadressen verweisen auf phinit.de und 365cms.de. Keine Änderung an Funktionen.

## 2.2.5 - 2026-12-28

- Autorenangabe vereinheitlicht: PHINIT.DE / Andreas Hepp. Keine Änderung an Funktionen.

## 2.2.4 - 2026-12-28

Ergänzung zum Audit mit 365CMS 4.3.8, Protokoll: `DOC/audit/PLUGINS-V4.3.8-ERGAENZUNG-2026-12-28.md` im Plugin-Repository.

- Fix: Neue, geänderte und gelöschte Einträge erscheinen sofort in der Sitemap, auch nach einer DSGVO-Löschung.
- Fix: Website-Adressen über 600 Zeichen führen beim Speichern nicht mehr zu einem Serverfehler. Scheitert das Speichern, erscheint die Fehlermeldung im Formular.

## 2.2.3 - 2026-12-28

Zweites Audit, geprüft mit 365CMS 4.3.8 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.3.8-AUDIT-2026-12-28.md` im Plugin-Repository.

- Fix: Ungültige Eingaben (E-Mail, Website, Bild, Zahlen, beschädigter Editor-Inhalt) löschen keine vorhandenen Werte mehr. Der bisherige Wert bleibt, und die Seite nennt die betroffenen Felder.
- Fix: Adressen mit Umlauten (`https://müller.de/über-uns`) werden angenommen.
- Fix: Sehr lange Biografien und Beschreibungen werden nicht mehr abgeschnitten und dadurch gelöscht.
- Geändert: Der CSV-Import erfindet keine Texte mehr. Fehlt Biografie oder Beschreibung, bleibt das Feld leer. Bitte früher importierte Einträge prüfen.
- Fix: Der Import nennt Datenbankfehler und ungültige Werte je Zeile und bricht bei großen Dateien nicht mehr nach der üblichen Laufzeit ab.
- Datenschutz: Aus hochgeladenen Bildern (JPEG, PNG, WebP) werden Aufnahmeort und Kameradaten entfernt (mit dem Metadaten-Dienst des Cores). Die DSGVO-Löschung entfernt vorhandene Auskunftsdateien der Person sofort.
- Fix: Beim Löschen des Plugins werden Verknüpfungen in „Events & Speaker“ gelöst.
- Barrierefreiheit: Suchfelder der gemeinsamen Übersicht sind benannt; ungewöhnliche Suchparameter schreiben keine PHP-Warnungen mehr ins Protokoll.

## 2.2.2 - 2026-12-28

Audit gegen 365CMS 4.3.6 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.3.6-AUDIT-2026-12-28.md` im Plugin-Repository.

- Datenschutz: Die Selbstauskunft im Mitgliederbereich enthält jetzt auch das Expert-Profil und Firmen-Kontaktdaten zur bestätigten E-Mail-Adresse des Mitglieds. Die Auskunft durch Administratoren enthielt sie bereits.
- Der Systemhinweis zu fehlenden oder veralteten Tabellen verlangt die Berechtigung `manage_options`, wie die verlinkte Seite (wirksam ab 365CMS 4.3.5).

## 2.2.1 - 2026-12-27

Getestet mit 365CMS 4.3.2 (weiterhin lauffähig ab 4.0.0). Restpunkte aus `DOC/audit/PLUGINS-V4.3-AUDIT-2026-12-22.md` im Plugin-Repository.

- Geändert: Mitgelieferte Personen und Firmen werden bei neuen Installationen und über „Seed neu einspielen“ inaktiv angelegt und erst nach Prüfung veröffentlicht. Bestehende Einträge behalten ihren Status.
- Doku: Hinweis zum Ordnernamen bei manueller Installation.

## 2.2.0 - 2026-12-22

Audit gegen 365CMS 4.3.1 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.3-AUDIT-2026-12-22.md` im Plugin-Repository.

- Sicherheit: SVG-Dateien können nicht mehr hochgeladen werden (wie im Core); die bisherige Prüfung war umgehbar.
- Datenschutz: Die DSGVO-Löschung entfernt auch das hochgeladene Profilbild, sofern es nirgends sonst verwendet wird.
- Fix: CSV-Import ändert nur Zellen mit neuem Inhalt. Fehlende Spalten, leere Zellen und unveränderte Zeilen lassen vorhandene Einträge samt Editor-Formatierung unberührt.
- Fix: CSV-Import mit mehr als 1000 vorhandenen Einträgen erzeugt keine Dubletten mehr; neue Einträge ohne gültigen Status werden ausgeblendet angelegt, unbekannte Statuswerte ändern vorhandene Einträge nicht.
- Fix: Beträge wie „1.200“ und „1.200,50“ werden in Import und Formular richtig übernommen.
- Fix: Biografien und Beschreibungen werden so gespeichert, wie sie eingegeben sind; es wird kein Fülltext mehr ergänzt.
- Fix: Gelöschte Seed-Einträge kommen weder beim Aktivieren noch über „Seed neu einspielen“ zurück.
- Fix: Verknüpfungen zwischen Experts, Companies und Speakern gehen beim Speichern nicht mehr verloren, auch bei sehr vielen Einträgen; Verweise auf gelöschte Speaker werden entfernt.
- Fix: Eindeutige Sortierung, Einträge erscheinen nicht mehr doppelt auf mehreren Seiten; der gemeinsame Hub zeigt die tatsächliche Trefferzahl und verlinkt auf die vollständigen Verzeichnisse.
- Fix: Englische Seiten (/en/…) laden wieder das Stylesheet; Initialen mit Umlauten werden richtig angezeigt.
- Fix: Eine bewusst eingestellte Breite von 1160px bleibt beim Update erhalten; fehlende Tabellen werden im Systemstatus gemeldet und beim Öffnen der Plugin-Seiten neu angelegt.
- Neu: Strukturierte Daten für Personen und Unternehmen (ohne E-Mail, Telefon und Honorare); Detailseiten zeigen Erfahrung, Zertifizierungen, Mitarbeitendenzahl, Gründungsjahr, PLZ und Mutterfirma.
- Speed: Keine Schema-Abfragen mehr auf öffentlichen Seiten, Schema-Version 2.2.0 über eine Autoload-Option.
- Fix: Öffentliche Seiten enthalten nur noch eine Hauptregion (`<main>` kommt vom Theme).

## 2.1.2 - 2026-12-13

Getestet mit 365CMS 4.2.24 (weiterhin lauffähig ab 4.0.0).

- Geprüft: Alle genutzten Core-Klassen (`CMS\…`) und Hooks sind in 365CMS 4.2.24 vorhanden.
- Geprüft: Änderungen aus 365CMS 4.2.21 bis 4.2.24 (Editor.js-Blöcke Zeitleiste und Vorfallsanzeige, Rechtstexte). Experten-Biografien und Firmenbeschreibungen nutzen Editor und Renderer des Cores ohne eigene Blockliste. Zeitleiste und Vorfallsanzeige stehen damit ohne Anpassung zur Verfügung; Stylesheet und Skript der Blöcke lädt der Core.
- PHP-Syntax aller Dateien geprüft.
- Keine Codeänderung nötig.

## 2.1.1 – 2026-11-17

- Content-Breite folgt dem Theme: leer = Breite des aktiven Themes. Die zusätzliche feste Grenze von 1160 px entfällt; der alte Standard 1160px wird beim Update einmalig geleert.
- Neue Einstellung „Fallback-Breite“ (Standard 1160px): gilt nur, wenn das Theme keine Breite liefert.

## 2.1.0 – 2026-11-16

Plugin-Audit gegen 365CMS 4.1.8 (getestet auf 4.1.8, weiterhin lauffähig ab 4.0.0).

- Medien-Verwendungsnachweis (365CMS 4.1) für Experts und Companies.
- Fix: Öffentliche Karten und Detailseiten zeigen keine Speaker im Entwurf und keine inaktiven Einträge.
- Fix: Suche maskiert LIKE-Platzhalter.

## 2.0.2 – 2026-11-15

Kompatibilitäts-Audit (`DOC/audit/AUDIT-365CMS-PLUGINS-2026-11-15.md`), geprüft gegen den aktuellen Core-`main`.

### Behoben

- **DB-PLG-02 – Deinstallation lief nie:** Die Hauptdatei hieß `cms-365NETexpertsandcompanie.php`, der Slug ist `cms-365netexpertsandcompanie`. Beim Löschen sucht der Core exakt `<slug>.php`; auf Linux (Groß-/Kleinschreibung) fand er die Datei nicht, rief `cms_365netexpertsandcompanie_uninstall()` nicht auf und die drei Tabellen blieben bestehen (Test: Löschen über die Plugin-Verwaltung). Die Datei heißt jetzt `cms-365netexpertsandcompanie.php`; das Löschen entfernt Tabellen und Option.
- **DB-PLG-01:** Vor der ersten Installation wurde die noch fehlende Tabelle `365net_excomp_settings` abgefragt; der Core protokollierte einen SQL-Fehler. Die Schema-Version steht jetzt in der Autoload-Option `cms_365netexpertsandcompanie_db_version` (`OptionStore`); ohne Option und ohne Tabelle liefert `getSettings()` die Standardwerte ohne Abfrage.

## 2.0.1 – 2026-11-15

Sicherheits-Audit (`DOC/audit/AUDIT-365CMS-PLUGINS-2026-11-15.md`): Plugin erstmals auf einer echten 365CMS-4.0.0-Installation aktiviert und geprüft (Admin-Seiten, öffentliche Seiten, XSS-, CSRF-, Rechte- und Upload-Tests).

### Sicherheit

- **SEC-PLG-05:** JSON-Antwort des Medien-Uploads mit `JSON_HEX_TAG`/`JSON_HEX_AMP`.

## 2.0.0 – 2026-11-14

### Layout
- Admin läuft über den AdminRouter unter `/admin/plugins/experts-companie` im Layout-Vertrag 4.0.0 (Kopfzeile mit vier Live-KPI, Plugin-Menü links, Inhalt rechts); Menü- und Kopftitel „365CMS | Experts & Companies“, Icon `ti ti-heart-handshake`.
- Jede Unterseite folgt „Header → Toolbar/Filter → Inhalt“: Public Hub, Experts, Companies, Import & Export (neu), Einstellungen sowie die versteckten Seiten „Expert anlegen“/„Company anlegen“ (Menüpunkt Experts bzw. Companies bleibt aktiv).
- Übersicht: Schnellaktionen, Status-/System-Check (Schema-Version, sichtbare Einträge, Hauptmenü-Link, Upload-Ordner, Sitemap/Suche, Events & Speaker) und zuletzt bearbeitete Einträge; Statusbadge „Aktualisierung ausstehend“ bei veraltetem Schema.
- Views nach `admin/views/` ausgelagert; Tabellen in `users-table-container`, keine doppelten Plugin-Header, keine Emojis.
- `assets/css/admin.css` neu: nur Tokens (`--cms-*`/`--tblr-*`), Kantenrundung ≤ 2px, Dark-Mode über Tokens, alles unter `.cms-plugin-admin-content` bzw. `.cms-excomp-`; alte Klassen (Header-, Karten-, Note-Varianten) entfernt.
- Admin-CSS/-JS werden nur noch in den eigenen Callbacks ausgegeben (vorher per Hook `head` bzw. als Inline-`<style>`).

### Kompatibilität 4.0.0
- Eigene Admin-Shell (`renderAdminLayoutStart()`, `admin/partials/admin-menu.php`, `header.php`/`sidebar.php`) und die Routen `/admin/experts-companie/*` entfernt; die alten Adressen leiten weiter (GET 301, POST 307).
- Lifecycle-Funktionen `cms_365NETexpertsandcompanie_activate()/_deactivate()/_uninstall()` ersetzen den Hook `plugin_activated`; Uninstall entfernt nur die eigenen Tabellen und DSGVO-Auskunftsdateien.
- Plugin-Header mit `Requires CMS`, `Requires at least` (4.0.0) und `Requires PHP` (8.4.1); `plugin.json` neu.
- Toter Filter `admin_menu_items` entfernt.

### Fertiggestellt
- Experts/Companies: Löschen (einzeln und als Sammelaktion), Aktivieren/Deaktivieren als Sammelaktion, Status-Filter, Sortierung, Seiten (25 je Seite); Löschen löst Verweise in Companies, Experts und Speakern.
- CSV-Export (UTF-8 mit BOM, `;`, Formel-Injektionsschutz) aus Liste oder „Import & Export“, leere Vorlage, CSV-Import im Format der Seed-Dateien (`defaults/*.csv`) mit Aktualisieren per ID, Ergebniszusammenfassung je Zeile.
- Expert-Feld „E-Mail“ (Kontakt-Button auf der Detailseite, DSGVO-Zuordnung, Speaker-Abgleich im Events-Plugin).
- Status als Auswahlfeld statt Freitext; Pflichtfelder und Fehlermeldungen beim Speichern.
- Sitemap (`cms_sitemap_entries`): drei Verzeichnisse und alle aktiven Detailseiten; Seitensuche (`search_results`): Experts und Companies, alle Suchwörter müssen vorkommen.
- SEO-Meta (Titel, Beschreibung, Canonical, Robots) für Verzeichnisse und Detailseiten; Filteransichten `noindex`; unbekannte Detailseiten mit HTTP 404.
- DSGVO: `dsgvo_export_data` schreibt eine Auskunftsdatei (privater Speicher, Download/Löschen unter „Import & Export“, automatische Entfernung nach 30 Tagen), `dsgvo_delete_data` löscht Expert-Profile und entfernt Company-Kontaktdaten der Adresse.
- Systemhinweis (`AdminNoticeService::registerCheck`) bei fehlenden Tabellen oder ausstehender Migration.
- Fehler behoben: Speichern der Einstellungen hat `schema_version` und nicht gesendete Felder geleert.

### Sicherheit
- Jede Schreibaktion prüft Capability (`manage_options`) und CSRF serverseitig; Downloads mit wiederverwendbarem Token, Redirects nur lokal (`Security::safeLocalPath`, 303).
- Design-Variablen werden geprüft (Längen/Farben) und als Stylesheet `/experts-companie/design-vars` geliefert – keine Inline-`<style>`-Blöcke mehr in Templates; Header-Button-Ziele nur `/pfad` oder http(s).
- Mediathek-Dialog und Bildfelder ohne `innerHTML` (DOM-APIs), Konfiguration über `data-config` statt Script-Block.
- Bild-Upload: Endungs-Whitelist (JPG, PNG, GIF, WebP, AVIF, SVG), finfo-MIME passend zur Endung, Bildprüfung, Dateiname mit Zufallsanteil, SVG ohne Scripts, Event-Handler, Entities oder externe Verweise; `finfo_close()` entfällt.
- CSV-Import: Endung, MIME, 2 MB, 5.000 Zeilen, Kodierungserkennung; Werte laufen durch die Speichervalidierung.

### Performance
- Schema-Prüfung, Seeds und Speaker-Abgleich nur noch bei Versionswechsel (vorher bei jedem Request).
- Archive laden verknüpfte Companies, Experts und Speaker gebündelt (`IN (…)`) statt bis zu fünf Abfragen je Karte.
- Einstellungen einmal je Anfrage; KPI über zwei gebündelte COUNT-Abfragen; `SELECT *` durch Spaltenlisten ersetzt; Indizes `idx_updated`, `idx_email`, `idx_status_updated` per Migration.

## 1.2.0 – 2026-11-14
- Einheitliches Plugin-Layout (PhinIT-Admin-Navigation 3.0) mit KPI-Kopfzeile, Plugin-Menü und Übersicht (Schnellaktionen, Status-Check, zuletzt bearbeitet); Name „PHINIT | Experts & Companies“.

Ältere Versionen: siehe `update.json`.
