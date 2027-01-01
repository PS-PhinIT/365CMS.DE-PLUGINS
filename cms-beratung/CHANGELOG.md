# Changelog – CMS Beratung

Ältere Versionen (bis 2.9.794) sind in `update.json` dokumentiert.

## 3.2.7 - 2027-01-01

Geprüft mit 365CMS 4.5.1 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.5.1-PRUEFUNG-2027-01-01.md` im Plugin-Repository.

- Neu: Die Link-Prüfung von 365CMS 4.5.1 erkennt fehlende Ziele dieses Plugins (Landingpages) und nennt den Grund.
- Alle Felder der globalen Einstellungen sind deutsch beschriftet. Bisher standen dort technische Namen wie „Primary Color“.
- Fix: Farbfelder der Einstellungen sind wieder als Farbfläche sichtbar, nicht nur als schmaler Strich.
- Fix: Die Häkchen im Landingpage-Editor und in den Einstellungen nutzen die volle Breite, ihre Texte werden nicht mehr gequetscht.
- Fix: „Alte Anfragen löschen“ ist wieder lesbar (bisher rote Schrift auf blauem Grund).
- Fix: Vorlagenkarten brechen rechtzeitig um, lange Wörter ragen nicht mehr hinaus.
- Barrierefreiheit: Jede Adminseite hat genau eine Hauptüberschrift.
- Fix: Listen im Adminbereich verbreitern auf dem Smartphone nicht mehr die ganze Seite.

## 3.2.6 - 2026-12-28

- Autor ist jetzt PHINIT.DE, Autoren- und Projektadressen verweisen auf phinit.de und 365cms.de. Keine Änderung an Funktionen.

## 3.2.5 - 2026-12-28

- Autorenangabe vereinheitlicht: PHINIT.DE / Andreas Hepp. Keine Änderung an Funktionen.

## 3.2.4 - 2026-12-28

Ergänzung zum Audit mit 365CMS 4.3.8, Protokoll: `DOC/audit/PLUGINS-V4.3.8-ERGAENZUNG-2026-12-28.md` im Plugin-Repository.

- Fix: Die Seitensuche durchsucht nur noch sichtbare Texte aktiver Bereiche. Bisher fand sie auch interne Bezeichnungen, Texte ausgeschalteter Bereiche und technische Feldnamen; die Groß- und Kleinschreibung zählte mit.
- Spamschutz: Die Mindestzeit des Core-Antispam wirkt jetzt auch im Anfrageformular.

## 3.2.3 - 2026-12-28

Zweites Audit, geprüft mit 365CMS 4.3.8 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.3.8-AUDIT-2026-12-28.md` im Plugin-Repository.

- Fix: Umfangreiche FAQs (über 64 KB) werden gespeichert. Bisher meldete die Seite Erfolg, obwohl nichts gespeichert wurde (Schema 7). Fehler beim Speichern werden jetzt angezeigt.
- Fix: Belegkarten ohne Badge erscheinen wieder auf der Landingpage; ein leerer Belegbereich hat kein Sprungziel mehr und wird beim Bearbeiten nicht wieder mit Beispielkarten gefüllt.
- Fix: Nach dem Absenden des Anfrageformulars springt die Seite zur Rückmeldung. Bisher landete man ohne Hinweis am Seitenanfang.
- Fix: Die Liste der Anfragen zeigt alle Einträge in Seiten zu je 100; bisher endete sie nach 300.
- Fix: Duplizierte Bereiche erhalten eigene Anker; sehr lange Slugs lassen sich duplizieren; der Bearbeiter einer Seite wird gespeichert.
- Fix: Fließtext wie „online = …“ in HTML-Feldern wird nicht mehr verändert.
- Datenschutz: Aus hochgeladenen Bildern (JPEG, PNG, WebP) werden Aufnahmeort und Kameradaten entfernt (mit dem Metadaten-Dienst des Cores). Die DSGVO-Löschung entfernt vorhandene Auskunftsdateien der Person sofort.
- Entfernt: Haken „Kontaktmodul aktiv“ im Kontakt-Baustein; er hatte keine Wirkung. Maßgeblich ist „Kontaktbereich anzeigen“.

## 3.2.2 - 2026-12-28

Audit gegen 365CMS 4.3.6 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.3.6-AUDIT-2026-12-28.md` im Plugin-Repository.

- Der Systemhinweis zu neuen Anfragen verlangt die Berechtigung `manage_options`, wie die verlinkte Seite (wirksam ab 365CMS 4.3.5).

## 3.2.1 - 2026-12-27

Getestet mit 365CMS 4.3.2 (weiterhin lauffähig ab 4.0.0). Restpunkte aus `DOC/audit/PLUGINS-V4.3-AUDIT-2026-12-22.md` im Plugin-Repository.

- Fix: Haken in den globalen Einstellungen lassen sich wieder ausschalten. Bisher schaltete jedes Speichern alle Haken ein, auch „IP speichern“, „User Agent speichern“, Kopie an Absender und die automatische Löschung von Anfragen. Bitte die Einstellungen nach dem Update einmal prüfen.
- Geändert: Vorlagen für neue Seiten enthalten keine Angaben zu einer bestimmten Person mehr (Badges, Belegkarten, „20+ Jahre“). Ein Belegbereich ohne eigene Karten bleibt öffentlich leer. Bestehende Seiten behalten ihre bisherigen Texte (Schema 6).
- Geändert: Der Hinweis auf Microsoft MVPs unter „Zusammenarbeit“ ist bei neuen Bereichen ausgeschaltet.
- Entfernt: Einstellungen ohne Wirkung (Tracking, vorbereitetes Captcha, Standardschrift, eigene CSS-Klasse erlauben, Anfragen im Backend anzeigen) und Editorfelder ohne Wirkung (Captcha, Leistungskategorien, Vergleichsvariante, mobile Darstellung, Card-Größe, Risiko-Level). Gespeicherte Werte bleiben in der Datenbank.

## 3.2.0 - 2026-12-22

Audit gegen 365CMS 4.3.1 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.3-AUDIT-2026-12-22.md` im Plugin-Repository.

- Sicherheit: HTML-Bereiche und SVG-Uploads werden zusätzlich mit einem Parser auf Event-Handler, Skript-Adressen und verschleierte Elemente geprüft.
- Fix: Das Kontaktformular meldet nur noch Erfolg, wenn die Anfrage gespeichert oder versendet wurde. Ohne Speicherung und ohne Empfänger erscheint eine Fehlermeldung.
- Fix: Zu lange Angaben im Kontaktformular führen nicht mehr zu Fehler 500 und verlorenen Anfragen; Text nach einem „<“ (z. B. „Budget <5000 EUR“) wird nicht mehr abgeschnitten.
- Fix: Benachrichtigungen kommen als Textmail mit Zeilenumbrüchen an.
- Fix: Titel, Beschreibung, Robots, Canonical und Social-Daten stehen nur noch einmal im Seitenkopf und laufen über den SEO-Dienst des Cores; der Meta-Titel wirkt.
- Fix: Änderungen am Hero gehen beim Bearbeiten der Ankernavigation nicht mehr verloren; nach einem Fehler beim Speichern bleiben alle Eingaben stehen.
- Fix: E-Mail-Ziele von Buttons sowie importierte Open-Graph-, Schema- und Tracking-Werte bleiben beim erneuten Speichern erhalten.
- Fix: Lange FAQ-Fragen mit Umlauten löschen nicht mehr die gesamte FAQ-Liste. Die FAQ-Vorlagen werden jetzt angelegt, bei bestehenden Installationen ausgeschaltet (DB-Version 5).
- Fix: Bereiche lassen sich im Editor löschen. Beleg- und Terminbereich werden Seiten nicht mehr ungefragt hinzugefügt, Platzhalter wie „[X] Postfächer“ erscheinen nicht mehr öffentlich.
- Fix: Seiten mit Standalone-Variante lassen sich duplizieren; neue Slugs kollidieren nicht mehr mit Standalone-Slugs.
- Fix: Kontaktlinks folgen der eingestellten Anker-ID, der globale Datenschutztext wird verwendet, die Auswahl eines Design-Presets schaltet das eigene Design ein, Karten lassen sich per Drag & Drop sortieren.
- Fix: Kontaktbilder werden in der Medienverwendung erfasst; der Import ohne Bilder entfernt alle Bildfelder.
- Änderung: Die eingebettete Terminbuchung erscheint als Karte mit Link, da die Sicherheitsrichtlinie des Cores fremde Kalender im iframe sperrt.
- Speed: Einstellungen und FAQ mit einer Abfrage je Seitenaufruf statt zehn Einzelabfragen; Schema-Prüfung nur noch bei Versionswechsel, Listen ohne große JSON-Spalten.
- Fix: Öffentliche Seiten enthalten nur noch eine Hauptregion (`<main>` kommt vom Theme).

## 3.1.2 - 2026-12-13

Getestet mit 365CMS 4.2.24 (weiterhin lauffähig ab 4.0.0).

- Geprüft: Alle genutzten Core-Klassen (`CMS\…`) und Hooks sind in 365CMS 4.2.24 vorhanden.
- Geprüft: Änderungen aus 365CMS 4.2.21 bis 4.2.24 (Editor.js-Blöcke Zeitleiste und Vorfallsanzeige, Rechtstexte). Landingpages nutzen den eigenen Bereichs-Baukasten statt Editor.js und sind von den neuen Blöcken nicht betroffen.
- PHP-Syntax aller Dateien geprüft.
- Keine Codeänderung nötig.

## 3.1.1 – 2026-11-17

- Inhaltsbreite folgt dem Theme: 0 = Breite des aktiven Themes (--tv4-max bzw. --container-max-width). Die feste Obergrenze von 1160 px entfällt, eigene Werte 720–1920 px.
- Abschnitte nutzen standardmäßig die Seitenbreite (bisher fest 1200 px); die früheren Standardwerte 1160/1200 gelten als „Seitenbreite“.
- DB-Version 4: Landingpages und globale Einstellung mit dem alten Standard 1160 px werden einmalig auf „Theme“ umgestellt.
- Neue globale Einstellung „Fallback-Inhaltsbreite“ (Standard 1200 px): gilt nur, wenn das Theme keine Breite liefert.

## 3.1.0 – 2026-11-16

Plugin-Audit gegen 365CMS 4.1.8 (getestet auf 4.1.8, weiterhin lauffähig ab 4.0.0).

- Medien-Verwendungsnachweis (365CMS 4.1) für Landingpages.
- Sicherheit: SVG-Upload prüft die ganze Datei und erkennt <svg/onload=…>; HTML-Filter entfernt Event-Handler ohne Leerzeichen und kodierte javascript:-Links.
- Fix: mögliche Endlosrekursion bei der Erstinstallation.
- Design: flache Core-Flächen statt Verläufe im Editor.
- Speed: Editor und Presets prüfen das Schema nur noch bei Versionswechsel.

## 3.0.3 – 2026-11-15

Funktions-Audit (`DOC/audit/AUDIT-365CMS-PLUGINS-2026-11-15.md`), geprüft auf der 365CMS-Testinstallation (Core-`main`).

### Neu

- **FUN-PLG-03 – Sammelaktion für Formular-Anfragen:** markierte Anfragen auf einen Status setzen (Neu, Gelesen, In Bearbeitung, Beantwortet, Erledigt, Archiviert) oder löschen; „Alle auswählen“ über die neue Datei `assets/js/admin-list.js`, die nur auf dieser Seite geladen wird.

## 3.0.2 – 2026-11-15

Sicherheits-Audit (`DOC/audit/AUDIT-365CMS-PLUGINS-2026-11-15.md`).

### Sicherheit

- **SEC-PLG-01 – Bild-Upload:** Bisher reichten Magic Bytes (`exif_imagetype()`) bzw. ein `image/*`-MIME-Typ – eine Datei aus JPEG-Header und PHP-Code wurde als `.jpg` gespeichert. Jetzt muss die Datei mit Abmessungen als Bild lesbar sein (`getimagesize()`), ihr Typ muss zur Endung passen und `finfo` muss denselben MIME-Typ melden. Erlaubt sind JPG, PNG, GIF, WebP und SVG (aktive SVG-Inhalte werden weiterhin abgewiesen); BMP und ICO entfallen.
- **SEC-PLG-04 – Import:** Landingpage-Import (Datei oder eingefügter Text) höchstens 2 MB, JSON-Verschachtelung höchstens 64 Ebenen.
- **SEC-PLG-05:** JSON-Antworten des Medien-Uploads mit `JSON_HEX_TAG`/`JSON_HEX_AMP`.

## 3.0.1 – 2026-11-15

Übernommen aus PR #12; geprüft gegen die 365CMS-4.0.0-Testinstallation.

### Sicherheit & Datenschutz

- **Kontaktformular:** Ratenbegrenzung (höchstens 5 Anfragen je 10 Minuten pro Sitzung und IP, Core-`Security::checkRateLimit()`/`checkDbRateLimit()`) und Core-Antispam (`AntispamService`, sofern im Core aktiviert).
- **DSGVO-Auskunft:** Beim Abschließen einer Auskunft unter *Auskunft & Löschen* werden die Anfragen der Person (Abgleich über die E-Mail-Adresse) als JSON-Datei in die private Ablage geschrieben. Herunterladen und Löschen erfolgt unter *Formular-Anfragen*; nach 30 Tagen entfernt der tägliche Cron die Dateien.
- **DSGVO-Löschung:** Die Anfragen der Person werden beim Ausführen eines Löschantrags entfernt.
- **Selbstauskunft:** Die Anfragen erscheinen im Datenexport des Mitgliederbereichs.
- Die gespeicherte IP-Adresse kommt jetzt aus `Security::getClientIp()` (berücksichtigt vertrauenswürdige Proxys) statt aus `REMOTE_ADDR`.

## 3.0.0 – 2026-11-15

### Behoben (Integrationstest)

- **Plugin startete nicht:** Der Guard `if (class_exists('CMS_Beratung', false)) return;` stand vor einer unbedingten Klassendeklaration; PHP registriert solche Klassen schon beim Kompilieren, der Guard war daher immer wahr und das Plugin lud weder Routen noch Admin-Seiten. Die Klasse steht jetzt in einem `if (!class_exists(...))`-Block.
- **Slug:** Ein leeres Slug-Feld ergab immer `beratung` (mit Zählersuffix), weil der Sanitizer den Fallback vor der Titel-Ableitung setzte. Der Slug wird jetzt aus öffentlichem bzw. internem Titel abgeleitet; Umlaute werden transliteriert (`ä` → `ae` …).
- **`plugins.xml`:** Speichern, Statuswechsel und Löschen einer Landingpage verwerfen das gespeicherte Sitemap-Bundle (`SEOService::invalidateSavedSitemaps()`), damit veröffentlichte Seiten sofort in der Sitemap stehen.
- Import ohne Slug meldete fälschlich „Slug-Konflikt erkannt“.
- **Inhaltsverzeichnis (öffentlich):** Zwischen 1100 px und ca. 1800 px Breite war die rechte Inhaltsleiste fast vollständig abgeschnitten (bei 1280 px 36 von 280 px sichtbar): Eine ältere Regel mit `.is-toc-expanded` überstimmte die spätere 280-px-Spalte. Die Spalte bekommt jetzt Leistenbreite + Abstand + 16 px Randabstand; der Inhalt schrumpft entsprechend.
- Editor „Allgemeine Einstellungen“: Eingabefelder neben Feldern mit Hinweistext wurden vertikal gestreckt (`align-content:start`).

### Kompatibilität

- Voraussetzung 365CMS 4.0.0 und PHP 8.4.1 (`Requires CMS`, `Requires PHP`, `update.json`).
- Lebenszyklus-Callbacks `cms_beratung_activate()`, `cms_beratung_deactivate()`, `cms_beratung_uninstall()` (Deinstallation entfernt alle vier Tabellen und die Versionsoption).
- Entfernt: Abhängigkeit auf `shared/admin/plugin-admin-contract.php`, `cms_plugin_admin_layout_start()`/`renderAdminLayoutStart()` im Callback, `plugin_activated`-Listener, `head`-Hook für Admin-Assets.
- Integrationen: `cms_sitemap_entries` (veröffentlichte, indexierbare Landingpages), `search_results` (Typ `beratung`), `DataRetentionService::registerRule('cms_beratung_submissions')`, `AdminNoticeService::registerCheck('cms_beratung_new_submissions')`.

### Admin

- Einheitliches Plugin-Layout: Kopfzeile `365CMS | Beratung` mit KPIs (Landingpages, veröffentlicht, neue und offene Anfragen); linkes Menü **Übersicht · Landingpages · Formular-Anfragen · M365 FAQs · Design-Presets · Globale Einstellungen · Import & Export · Hilfe** mit Zähler-Badges.
- **Neu: Übersicht** mit Schnellaktionen, System-Check (Schema, veröffentlichte Seiten, Empfänger, Löschfrist, FAQs, Honeypot) und neuesten Anfragen/Landingpages.
- Landingpages: Filter nach Status und Suche; Löschen mit Bestätigung; Aktionen mit Flash-Meldungen.
- **Formular-Anfragen ausgebaut** (bisher nur eine Tabelle): Filter (Status, Landingpage, Suche), Detailansicht mit Status und interner Notiz, Löschen, CSV-Export, alte Anfragen löschen; neue Anfragen werden beim Öffnen als „Gelesen“ markiert.
- **Design-Presets ausgebaut** („Eigene Presets sind im Datenmodell vorbereitet“): eigene Presets anlegen, bearbeiten, löschen und in die globalen Design-Einstellungen übernehmen; Farbfelder ohne `style`-Attribute.
- Globale Einstellungen: neue Gruppe **Datenschutz** (IP/User-Agent speichern, automatische Löschung, Frist) und „Benachrichtigung“ – die Werte existierten, waren aber nicht bearbeitbar; Speichern nach dem PRG-Muster.
- Import & Export: Download als JSON-Datei je Landingpage.
- Vorschau läuft über die öffentliche Route `/beratung-vorschau/{id}` (nur Administratoren, `noindex`, `no-store`) statt eines vollständigen HTML-Dokuments innerhalb der Admin-Shell.

### Sicherheit

- XSS im Builder behoben: Bereichstitel wurden ungeescaped per `innerHTML` eingesetzt (z. B. aus importiertem JSON).
- Alle HTML-Zuweisungen des Builders laufen über eine einzige Senke `setHtml()` mit DOMPurify/Trusted Types; Leeren per `replaceChildren()`; CTA-Vorschau ohne Inline-Style.
- Eingebettetes JSON (Media-/Experten-Konfiguration, JSON-LD) mit `JSON_HEX_TAG`.
- CSV-Export mit persistentem Token und Formel-Schutz; Redirects über `Security::safeLocalPath()`.
- Mailversand ausschließlich über `cms_mail()` (Core-MailService), kein `@mail()`-Fallback.

### Performance

- Öffentliche Routen parametrisiert (`/beratung/:slug`); bisher wurden bei **jedem** Request alle Landingpages inkl. JSON-Spalten geladen, um Routen zu registrieren. Standalone-Slugs werden per `JSON_EXTRACT` aufgelöst.
- `beratung_db_version` über `OptionStore`; keine `SELECT *`; Kennzahlen per Aggregatabfrage; Builder-JS nur im Editor.
- Admin-CSS (`admin.css`, `admin-media.css`, `admin-faq.css`) auf Core-Tokens umgestellt (Light/Dark, 2px Radius).
