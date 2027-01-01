# Changelog – CMS Booking

## 4.2.8 - 2027-01-01

Geprüft mit 365CMS 4.5.1 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.5.1-PRUEFUNG-2027-01-01.md` im Plugin-Repository.

- Neu: Die Link-Prüfung von 365CMS 4.5.1 erkennt fehlende Ziele dieses Plugins (Anbieter und Leistungen) und nennt den Grund.
- Neu: Buchungsseiten melden Suchmaschinen ihre deutsche und englische Fassung (`hreflang`, ab 365CMS 4.4.0).
- Fix: Liegt 365CMS in einem Unterverzeichnis, steht dieses in der Canonical-Adresse nicht mehr doppelt.
- Fix: Listen im Adminbereich verbreitern auf dem Smartphone nicht mehr die ganze Seite.

## 4.2.7 - 2026-12-28

- Autor ist jetzt PHINIT.DE, Autoren- und Projektadressen verweisen auf phinit.de und 365cms.de. Keine Änderung an Funktionen.

## 4.2.6 - 2026-12-28

- Autorenangabe vereinheitlicht: PHINIT.DE / Andreas Hepp. Keine Änderung an Funktionen.

## 4.2.5 - 2026-12-28

Ergänzung zum Audit mit 365CMS 4.3.8, Protokoll: `DOC/audit/PLUGINS-V4.3.8-ERGAENZUNG-2026-12-28.md` im Plugin-Repository.

- Speed: Benachrichtigungen gehen über die Mail-Warteschlange des Cores, wenn sie eingeschaltet ist. Kunden warten beim Absenden nicht mehr auf den Mailserver, und der Core wiederholt fehlgeschlagene Zustellungen.
- Spamschutz: Das Buchungsformular nutzt den Core-Antispam (Sperrliste, Linkanzahl, Mindestzeit), sofern er eingeschaltet ist.
- Fix: Der Wochenplan wird in einem Schritt ersetzt. Ein Fehler beim Speichern löscht den bisherigen Plan nicht mehr.

## 4.2.4 - 2026-12-28

Zweites Audit, geprüft mit 365CMS 4.3.8 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.3.8-AUDIT-2026-12-28.md` im Plugin-Repository.

- Neu: Liegt der Anbieter in einer anderen Zeitzone als die Website, steht sie bei der Terminwahl, in der Zusammenfassung, auf der Bestätigungsseite und in den Mails. Bisher war nicht erkennbar, dass die Uhrzeiten dort Ortszeit des Anbieters sind.
- Fix: Terminerinnerungen gehen nicht mehr verloren, wenn der Mailserver vorübergehend nicht erreichbar ist. Sie werden beim nächsten Lauf erneut versucht.
- Fix: Ein Fehler in einer anderen Erweiterung, die auf neue oder geänderte Buchungen reagiert, lässt die bereits gespeicherte Buchung nicht mehr als gescheitert erscheinen.
- Sicherheit: Höchstens fünf Buchungen je E-Mail-Adresse und Stunde (wirksam ab 365CMS 4.3.6) und keine Webadressen im Namensfeld, damit über das Formular keine Mails an Fremde gehäuft oder Links verschickt werden. Der Name ist auf 120 Zeichen begrenzt.
- Sicherheit: Bestätigungsseite und Kalenderdatei antworten bei unbekannten Buchungsnummern wie bei falschem Zugangscode. Links aus Bestätigungsmails bis Version 3.0.8 (vorhersagbarer Ersatzschlüssel) gelten nicht mehr.
- Datenschutz: Die Kalenderdatei wird auch von vorgeschalteten Caches nicht mehr gespeichert. Die DSGVO-Löschung entfernt vorhandene Auskunftsdateien der Person sofort statt nach 30 Tagen.
- Verbessert: Der Kalender ist mit Tastatur und Vorlesesoftware bedienbar (Fokus bleibt erhalten, Tage und Monatsschalter sind benannt); gewählte Tage und Zeiten sind besser lesbar.

## 4.2.3 - 2026-12-28

Audit gegen 365CMS 4.3.6 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.3.6-AUDIT-2026-12-28.md` im Plugin-Repository.

- Datenschutz: DSGVO-Auskunft und Selbstauskunft enthalten jetzt auch die Daten von Personen, die selbst Anbieter sind. Die DSGVO-Löschung entfernt E-Mail, Telefon und Kontoverknüpfung des Anbieters. Name, Bild, Biografie, Leistungen und Termine bleiben, damit bestehende Buchungen weiterlaufen; der Anbieter erhält danach keine Benachrichtigungen mehr. Ein Eintrag im Audit-Log weist darauf hin.
- Neu: Meldet die früheren Admin-Adressen (`/admin/plugins/booking/booking-dashboard`, `booking-bookings`, `booking-providers` …) selbst über den Filter `cms_plugin_admin_page_fallback` (365CMS 4.3.6). Bisher funktionierten sie nur über eine feste, vorläufige Zuordnung im Core; `booking-availability` funktioniert jetzt ebenfalls.
- Der Systemhinweis zu unbearbeiteten Anfragen verlangt die Berechtigung `manage_options`, wie die verlinkte Seite (wirksam ab 365CMS 4.3.5).

## 4.2.2 - 2026-12-27

- Datenschutz: Die Aufbewahrungsfrist gilt jetzt für alle vergangenen Buchungen. Bisher behielten offene und bestätigte Buchungen Name, E-Mail, Telefon und Notizen unbegrenzt. Betroffene Buchungen werden nach dem Update beim nächsten täglichen Lauf anonymisiert (Frist unter Einstellungen, Standard 730 Tage, 0 = nie); das ist nicht umkehrbar.

## 4.2.1 - 2026-12-27

Getestet mit 365CMS 4.3.2 (weiterhin lauffähig ab 4.0.0). Keine Änderung am Code.

## 4.2.0 - 2026-12-22

Audit gegen 365CMS 4.3.1 (weiterhin lauffähig ab 4.0.0), Protokoll: `DOC/audit/PLUGINS-V4.3-AUDIT-2026-12-22.md` im Plugin-Repository.

- Fix: Öffentliche Buchung wieder möglich. Ein JavaScript-Fehler verhinderte seit 3.0 das Laden der Zeitfenster nach der Datumswahl.
- Fix: Buchungsseiten zeigen Kopf- und Fußbereich des Themes nur noch einmal (vorher dreifach, vier Dokumentköpfe).
- Sicherheit: Buchungsformular, Bestätigungsseite, iCal-Datei und Slot-API werden nicht mehr in gemeinsamen Caches abgelegt (Formular-Token und Kundendaten).
- Datenschutz: E-Mail und Telefon des Anbieters (nur für Benachrichtigungen) stehen nicht mehr auf der öffentlichen Anbieterseite; Anonymisierung und DSGVO-Löschung entfernen auch die interne Notiz.
- Fix: Der Meeting-Link erscheint erst nach der Bestätigung und steht dann auch in der Bestätigungsmail.
- Fix: Kalender, Slot-API und Absenden prüfen dieselben Vorlaufregeln; bisher wurden nicht buchbare Tage und Zeiten angeboten.
- Fix: iCal, Google Kalender und Erinnerungen beachten die Zeitzone des Anbieters; iCal meldet offene und stornierte Termine mit passendem Status.
- Fix: Preise auf den Buchungsseiten in der Währung des Anbieters statt immer in EUR.
- Fix: „Parallele Buchungen“ wirkt jetzt (Gruppentermine); der eigene Puffer wird auch gegen den nächsten Termin geprüft.
- Fix: Umbenennen von Anbietern und Leistungen ändert die öffentliche Buchungsadresse nicht mehr; „confirm“ und „ical“ sind als Anbieter-Adresse gesperrt.
- Fix: Sofort bestätigte Termine lösen nur noch eine Kundenmail aus; die Buchungsart „Anfrage“ verlangt immer eine Freigabe.
- Fix: Nach einem Eingabefehler bleiben Datum und Uhrzeit gewählt; ein Datumswechsel verwirft die alte Uhrzeit.
- Fix: Ungültige Datumsangaben in der Slot-API ergeben HTTP 400 statt 500; zu lange Namen und Telefonnummern führen nicht mehr zu einem Speicherfehler.
- Fix: CSV-Export enthält alle Buchungen (vorher Abbruch nach 5000 Zeilen).
- Neu: Kundenmails auf Englisch für Buchungen über /en/booking; Absendername und Stornofrist aus den Einstellungen erscheinen in den Nachrichten; Anbieterbild auf der Anbieterseite.
- Neu: 365NET Events & Speaker und Experts & Companies sind als Anbietertypen registriert (die bisherigen Tabellennamen gab es nicht mehr).
- Speed: Sperre je Anbieter endet vor dem Mailversand; Tageslimits werden mit einer Abfrage je Kalender geprüft statt mit bis zu drei je Tag.

## 4.1.2 - 2026-12-13

Getestet mit 365CMS 4.2.24 (weiterhin lauffähig ab 4.0.0).

- Geprüft: Alle genutzten Core-Klassen (`CMS\…`) und Hooks sind in 365CMS 4.2.24 vorhanden.
- Geprüft: Änderungen aus 365CMS 4.2.21 bis 4.2.24 (Editor.js-Blöcke Zeitleiste und Vorfallsanzeige, Rechtstexte). Das Plugin rendert keine Editor.js-Inhalte und greift nicht auf Seiten oder Rechtstexte zu.
- PHP-Syntax aller Dateien geprüft.
- Keine Codeänderung nötig.

## 4.1.1 – 2026-11-17

- Öffentliche Buchungsseiten nutzen die Inhaltsbreite des Themes statt fest 1100 px.
- Neue Einstellung „Fallback-Inhaltsbreite (px)“ unter Darstellung (Standard 1100): gilt nur, wenn das Theme keine Breite liefert.

## 4.1.0 – 2026-11-16

Plugin-Audit gegen 365CMS 4.1.8 (getestet auf 4.1.8, weiterhin lauffähig ab 4.0.0).

- Medien-Verwendungsnachweis (365CMS 4.1): Anbieterbilder und -texte erscheinen in der Mediathek unter „verwendet in …“.
- Sicherheit: Doppelbuchungen bei gleichzeitigen Anfragen verhindert (Sperre je Anbieter).
- Fix: Puffer nach bestehenden Buchungen wird reserviert; ungültige Kalenderdaten und vergangene Zeitfenster werden abgewiesen; Formular nach Validierungsfehler wieder benutzbar; Array-Eingaben führen nicht mehr zu HTTP 500.
- Fix: „Anbieter synchronisieren“ setzt Status, Einstellungen und Slug nicht mehr zurück.
- Fix: Mitgliederbereich zeigt das Icon 📅 statt des Textes „TI-CALENDAR-EVENT“.
- Speed: Öffentliche Buchungsseite 217 → 37 SQL-Abfragen.

## 4.0.2 – 2026-11-15

Funktions-Audit (`DOC/audit/AUDIT-365CMS-PLUGINS-2026-11-15.md`), geprüft auf der 365CMS-Testinstallation (Core-`main`).

### Behoben

- **FUN-PLG-04 – Statuswechsel ohne Prüfung:** `confirm()`, `cancel()`, `complete()` und `no_show()` setzten jeden Status unabhängig vom aktuellen und lösten jedes Mal die Kundenmail aus – ein zweites Bestätigen schickte die Bestätigung erneut, abgeschlossene Termine ließen sich stornieren. Jetzt nur noch `pending → confirmed/cancelled` und `confirmed → completed/no_show/cancelled`; das Update ist an den gelesenen Status gebunden, gleichzeitige Anfragen lösen den Wechsel nur einmal aus.
- **FUN-PLG-05 – DSGVO-Auskunft ohne Ergebnis:** `dsgvo_export_data` löste nur eine Action ohne Abnehmer aus; Auskunft und Löschung berücksichtigten außerdem nur Buchungen mit Konto. Jetzt entsteht eine JSON-Auskunftsdatei in der privaten Ablage (Download/Löschen unter *Buchungen*, Entfernung nach 30 Tagen), und Auskunft wie Löschung erfassen auch Gastbuchungen über die vom Core gelieferte E-Mail-Adresse.

### Neu

- **FUN-PLG-03 – Sammelaktion in der Buchungsliste:** bestätigen, stornieren, abschließen, „nicht erschienen“ oder löschen für markierte Buchungen (höchstens 200 je Aufruf); Benachrichtigungen wie bei der Einzelaktion, nicht mögliche Wechsel werden übersprungen und gemeldet. „Alle auswählen“ über die neue Datei `assets/js/booking-admin.js`.
- **Selbstauskunft:** Buchungen erscheinen im Datenexport des Mitgliederbereichs (`cms_member_export_data`).

## 4.0.1 – 2026-11-15

Sicherheits-Audit (`DOC/audit/AUDIT-365CMS-PLUGINS-2026-11-15.md`).

### Sicherheit

- **SEC-PLG-02 – Buchungsformular ohne Ratenbegrenzung:** Offene Anfragen (`pending`) blockieren das Zeitfenster; ein Bot konnte so sämtliche Termine eines Anbieters belegen. Jetzt höchstens 10 Buchungsversuche je Stunde pro Sitzung (`Security::checkRateLimit()`) und 10 angelegte Buchungen je Stunde pro IP (`checkDbRateLimit()`, IP über `Security::getClientIp()`). Meldung auf Deutsch und Englisch.
- **SEC-PLG-05:** JSON-Antworten der Slot-API mit `JSON_HEX_TAG`/`JSON_HEX_AMP`.
- `update.json`: `tested_cms` von `3.4.00` auf `4.0.0` korrigiert.

## 4.0.0 – 2026-11-15

### Behoben

- **Buchungsformular (öffentlich):** Der Core-Router verlangt für öffentliche POSTs ein `form_guard`-Einmaltoken; das Formular sendet ein eigenes Token und wurde mit 403 abgewiesen. Das Plugin meldet die Route `/booking/<anbieter>/<leistung>` über den Filter `cms_public_form_persistent_token` mit seinem Token an.
- **Buchung angemeldeter Mitglieder:** `CMS\Auth::getUser()` existiert in 4.0.0 nicht – das Speichern schlug für eingeloggte Nutzer fehl. Benutzer-ID jetzt über `Auth::isLoggedIn()`/`Auth::instance()->currentUser()`; Fehler beim Speichern werden mit Datei/Zeile protokolliert.
- **`plugins.xml`:** Nach Änderungen an Anbietern und Leistungen wird das gespeicherte Sitemap-Bundle verworfen (`SEOService::invalidateSavedSitemaps()`).
- Validierungsfehler im Admin (`InvalidArgumentException`) landen nicht mehr im PHP-Fehlerprotokoll.
- **E-Mail-Benachrichtigungen:** `CMS_Booking_Notifications` wurde nie instanziiert – Kunden-, Anbieter- und Admin-Mails wurden nicht versendet. Die Klasse wird jetzt bei `cms_init` registriert.
- **Buchungsabschluss:** Nach dem Speichern rief das Frontend die nicht existierende Methode `send_booking_created()` auf; Kunden sahen „Speichern fehlgeschlagen“, obwohl die Buchung angelegt war.
- **Member-Bereich:** Die Spalte „Service“ zeigte immer „—“ (falscher Schlüssel `service_name`); Status jetzt mit deutschen Bezeichnungen.
- **Suche:** `%`/`_` in Suchbegriffen werden maskiert; Zählung und Liste nutzen dieselben Suchfelder.
- **Primärfarbe:** Die Einstellung wird auf den Buchungsseiten angewendet (nonce-geschützter Style-Block).

### Neu

- Einheitliches 365CMS-Plugin-Layout: Kopfzeile mit Version, Status und KPIs (offene Anfragen, heute, 7 Tage, aktive Anbieter), linkes Menü **Übersicht · Buchungen · Anbieter · Verfügbarkeit · Leistungen · Einstellungen**, Übersicht mit Schnellaktionen, System-Check und anstehenden Terminen.
- Anbieter manuell anlegen und bearbeiten (bisher nur über Quell-Plugins); synchronisierte Anbieter: Kontaktdaten, Zeitzone, Währung und Status bearbeitbar.
- Seite **Verfügbarkeit**: Wochenplan mit bis zu zwei Zeitfenstern je Tag, Abwesenheiten für Zeiträume (bisher ohne Admin-Oberfläche).
- Buchungsdetail mit allen Angaben, Meta-Daten und interner Notiz; Statusaktionen kontextabhängig.
- CSV-Export der (gefilterten) Buchungen; Einstellungen zurücksetzen; Erinnerungen und Anonymisierung manuell auslösen.
- Terminerinnerungen über `cms_cron_hourly` (Einstellung „Erinnerungen versenden“ existierte bereits, wurde aber nie ausgeführt).
- Datenaufbewahrung: Regel `cms_booking_customers` anonymisiert Kundendaten alter, abgeschlossener Termine (Standard 730 Tage).
- Systemhinweis `cms_booking_pending` für Anfragen, deren Termin unbearbeitet verstrichen ist; Sitemap-Einträge `/booking/<anbieter>`.
- Lebenszyklus-Callbacks `cms_booking_activate()`, `cms_booking_deactivate()`, `cms_booking_uninstall()`.

### Geändert

- Voraussetzung 365CMS 4.0.0 und PHP 8.4.1; Schema-Version 3 (Indizes `idx_reminder`, `idx_provider_date`).
- Versand über den Core-`MailService` statt `mail()`; die Absenderadresse der Einstellungen wird als Reply-To verwendet.
- Zugangs-Token für Bestätigungsseite und iCal nutzen `SECURE_AUTH_KEY`/`AUTH_KEY`; bereits versendete Links bleiben gültig.
- Alle Admin-Formulare nach dem PRG-Muster mit Flash-Meldungen; Capability `manage_options`; Redirects über `Security::safeLocalPath()`.
- Keine `SELECT *` mehr (auch nicht beim Lesen aus Quell-Plugin-Tabellen); Einstellungen einmal je Request gelesen.
- Admin-Views ohne `style`-Attribute, Admin-CSS nur mit Core-Tokens; `booking-admin.js` und die Admin-Traits entfernt (nicht mehr benötigt); Member-Icon Tabler statt Emoji, Capability `member`.


Alle nennenswerten Änderungen an diesem Plugin werden hier dokumentiert.

## [3.0.8] – 2026-09-30

### Geändert

- Admin-Seitenleiste: Der Menüeintrag heißt jetzt „365CMS | Buchungen“ (bisher „Buchungen“), damit die öffentlichen 365CMS-Plugins im Abschnitt „Plugin-Erweiterungen“ zusammen stehen.

## [3.0.7] – 2026-09-27

### Behoben

- Inline-Skripte und onchange/onclick-Handler durch booking-admin.js mit data-Attributen ersetzt (CSP-konform).
- DSGVO-Export/-Löschung verarbeitet Anfragen ohne Benutzerkonto (user_id NULL) ohne TypeError.

### Geändert

- Admin-Oberfläche an das einheitliche, schlichte 365CMS-Plugin-Admin-Design angeglichen: keine Emoji-/Kürzel-Icons mehr, Icon-Buttons mit Tabler-Icons, Menüname ohne `365CMS | `/`365NET | `-Präfix (der Core sortiert Plugins im Abschnitt „Plugin-Erweiterungen“).
- Kompatibilität mit 365CMS 3.4.00 geprüft (Produktiv-CSP mit Nonces und Trusted Types, PHP 8.4); `requires_cms` auf `3.4.00` angehoben.

## [3.0.6] – 2026-05-31

### Geändert

- Der Booking-Admin-Menüeintrag wird in der Core-Sidebar mit `365NET | ` vorangestellt, damit 365-Network-Plugins gemeinsam sortiert werden.

## [3.0.5] – 2026-05-25

### Fehlerbehebungen

- Der Guard der Hauptdatei wurde von einem selbst-auslösenden `if (class_exists(...)) return;` auf das funktionierende `cms-feed`-Muster `if (!class_exists(...)) { class ... }` umgestellt.
- Dadurch wird `CMS_Booking::instance()` beim Plugin-Laden wieder ausgeführt und der `cms_admin_menu`-Hook für den Booking-Menüeintrag tatsächlich registriert.

## [3.0.4] – 2026-05-25

### Fehlerbehebungen

- Das Admin-Menü lädt die zentralen 365CMS Admin-Menü-Helper nun defensiv, bevor `add_menu_page()` geprüft wird. Dadurch erscheint der Booking-Menüeintrag zuverlässig in der Sidebar.
- Der Parent-Slug wurde auf `booking` vereinheitlicht; Unterseiten heißen `bookings`, `providers`, `services` und `settings`.
- Interne Admin-Tab-Links zeigen jetzt konsistent auf `/admin/plugins/booking/*` und passen zur Member-Dashboard-Admin-URL.

## [3.0.3] – 2026-05-25

### Fehlerbehebungen

- Der Installer legt Booking-Tabellen ohne Inline-Foreign-Keys an und ergänzt Relationen anschließend idempotent über `INFORMATION_SCHEMA`-Prüfungen.
- Foreign-Key-Constraints erhalten prefixsichere Namen wie `fk_bs_booking_services_provider`, damit parallele Installationen mit anderen Tabellenpräfixen keine schemaweiten Namenskollisionen auslösen.
- Einzelne FK-Additionsfehler werden separat protokolliert und blockieren nicht mehr das Erstellen der Tabellen, Seeds und DB-Version.
- `CMS_BOOKING_DB_VERSION` wurde auf `2` angehoben, damit bestehende Installationen die robustere Migration erneut durchlaufen.
- Die Plugin-Hauptdatei schützt Konstanten und Hauptklasse gegen versehentliches erneutes Laden.

## [3.0.2] – 2026-05-25

### Fehlerbehebungen

- Der Installer liest und schreibt die Core-Tabelle `settings` wieder mit den korrekten Spalten `option_name` und `option_value`; dadurch verschwinden die `Unknown column 'setting_value'`-Logs beim DB-Versionscheck.
- Foreign Keys werden beim Anlegen der Booking-Tabellen ohne manuell vergebene Constraint-Namen erstellt, damit MariaDB/MySQL keine schemaweiten Namenskollisionen (`errno: 121`) mehr erzeugt.
- Die Installer-Klasse ist gegen versehentliches erneutes Laden geschützt.

## [3.0.0] – 2026-05-17

### Sicherheitsfixes

- Public-Frontend-Routen senden jetzt `X-Content-Type-Options`, `X-Frame-Options` und `Referrer-Policy`, sofern noch keine Header verschickt wurden.
- Bestätigungs- und iCal-Zugangstoken werden per `hash_hmac('sha256', ...)` erzeugt; der iCal-Link enthält den geprüften Token wieder korrekt.
- Dynamische Provider-Tabellen- und Spaltennamen in der Integration-API werden per Allowlist validiert, bevor sie in SQL-Identifier gelangen.
- iCal-Export normalisiert UID, Dateiname und Mailfelder und sendet zusätzlich `X-Content-Type-Options: nosniff`.
- Das öffentliche Buchungsformular escaped den CSRF-Token im Attributkontext explizit mit `ENT_QUOTES` und `UTF-8`.
- Öffentliche Slot-Buttons und Zusammenfassungen werden jetzt DOM-sicher per `createElement()` und `textContent` statt per `innerHTML` aufgebaut.
- Damit ist der letzte DOM-XSS-Befund im Booking-Frontend bereinigt.
- Das Admin-Bestätigungsmodal wird ebenfalls vollständig per DOM-API erzeugt; `innerHTML` und Hilfs-Escaping-Sinks sind entfernt.
- Das Buchungsformular gibt `data-available-dates` attributsicher aus und lädt Public-CSS/-JS nicht mehr zusätzlich zur zentralen Hook-Ausgabe.
- Öffentliche Buchungs-POSTs schlagen jetzt geschlossen fehl, falls der CMS-Sicherheitsdienst fehlt; Bestätigungs- und iCal-Zugangstoken werden timing-sicher mit `hash_equals()` geprüft.
- Provider- und Bestätigungsseiten laden das Public-CSS nicht mehr doppelt; Admin-Links in neuen Tabs verwenden `rel="noopener noreferrer"`.

### Design & Performance

- Public-Templates verwenden weniger statische Inline-Styles; Formular-Schritte wechseln auf das native `hidden`-Attribut und werden per JS ohne Layout-Inline-Manipulation sichtbar gemacht.
- Provider-, Buchungs- und Bestätigungsansicht wurden von dekorativer Emoji-UI bereinigt, damit sie ruhiger in das PHINIT-Theme fallen.
- Booking-Public-CSS bindet zentrale PHINIT-Tokens ein, ergänzt sichtbare `:focus-visible`-Zustände und stellt 44px-Touch-Targets für Kalender, Slots und Buttons sicher.
- Die Admin-Buchungsübersicht nutzt wiederverwendbare CSS-Klassen für Filter, Aktionen, Meta-Texte und Pagination statt statischer Layout-Inline-Styles.

## [1.0.0] – 2025-06-28

### Hinzugefügt

- **Universelles Buchungssystem** mit Provider-Architektur
- **Hook-basierte Integration** (`booking_register_providers`) für externe Plugins
- Automatische Erkennung und Registrierung von cms-experts, cms-speakers, cms-events, cms-companies
- **6 Datenbank-Tabellen**: `booking_providers`, `booking_services`, `booking_availability`, `bookings`, `booking_meta`, `booking_settings`
- **Admin-Backend** mit 5 Bereichen: Dashboard, Buchungen, Anbieter, Leistungen, Einstellungen
- **Buchungsformular** mit Kalender-Widget, Slot-Auswahl und Step-by-Step-Steuerung
- **Verfügbarkeits-Engine**: Wochenplan, Datums-Overrides, Puffer-Zeiten, Slot-Berechnung
- **Status-Workflow**: Ausstehend → Bestätigt → Abgeschlossen / Storniert / Nicht-Erschienen
- **E-Mail-Benachrichtigungen**: Kundenbestätigung, Status-Updates, Anbieter-Benachrichtigung, Admin-Info
- **iCal-Export** (.ics-Download) und **Google-Kalender-Link**
- **Provider-Übersichtsseite** mit Service-Karten
- **Bestätigungsseite** mit Zusammenfassung und Kalender-Links
- **Booking-Button und -Widget** zum Einbetten auf Single-Pages anderer Plugins
- **4 Buchungs-Kontaktformulare** in cms-contact projiziert (booking-simple, booking-expert, booking-event, booking-service)
- **Slots-API** (`/api/booking/slots/{providerId}/{date}`) für AJAX-Kalender
- **14 konfigurierbare Einstellungen** (E-Mail, Vorlaufzeiten, Stornierungsfrist, Auto-Bestätigung, Erinnerungen, Primärfarbe)
- **DSGVO-Hooks** für Datenexport und -löschung (Anonymisierung)
- Responsive Design für alle Seiten
- CSRF-Schutz und Honeypot in allen Formularen
