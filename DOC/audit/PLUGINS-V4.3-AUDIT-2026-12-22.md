# Audit: Plugins gegen 365CMS 4.3.1

**Stand:** 22.12.2026 · **Core:** 365CMS 4.3.1 · **Ausgangsstand Plugins:** `main` 636c1ee · **Umfang:** Sicherheit, Datenschutz, Geschwindigkeit, Fehler, Best Practice, Funktionen, Verweise, Variablen

## Ergebnis

Alle sechs Plugins laufen mit 365CMS 4.3.1 und PHP 8.4.28. Alle genutzten Core-Klassen, -Methoden und -Funktionen sind vorhanden. Der Schwerpunkt lag auf Fehlern in den Plugins selbst; der schwerste war, dass in **cms-booking öffentlich keine Buchung möglich war**.

| Plugin | Slug | Version alt | Version neu | Schema |
|---|---|---|---|---|
| Buchungen | `cms-booking` | 4.1.2 | 4.2.0 | unverändert |
| Beratung | `cms-beratung` | 3.1.2 | 3.2.0 | 4 → 5 (nur Startwerte) |
| Promos | `cms-promos` | 4.1.2 | 4.2.0 | unverändert |
| Projekte | `cms-projects` | 4.0.3 | 4.1.0 | unverändert |
| Events & Speaker | `cms-365neteventsandspeaker` | 4.1.2 | 4.2.0 | 4.1.0 → 4.2.0 (keine neuen Spalten) |
| Experts & Companies | `cms-365netexpertsandcompanie` | 2.1.2 | 2.2.0 | 2.1.0 → 2.2.0 (keine neuen Spalten) |

Die vollständige Liste der Korrekturen steht im `CHANGELOG.md` des jeweiligen Plugins. Hier folgen die wichtigsten Befunde.

## Wichtigste Befunde (behoben)

### Datenschutz und Sicherheit

| Plugin | Befund |
|---|---|
| Events & Speaker | E-Mail und Telefon von Speakern waren öffentlich, obwohl das Formular sie als „nicht öffentlich“ beschriftet. DSGVO-Auskunft und -Löschung fehlten. |
| Events & Speaker | Speaker im Entwurf verrieten auf Event-Seiten Firma, Expert und Anzahl. |
| Buchungen | Buchungsformular mit CSRF-Token wurde mit `Cache-Control: public` ausgeliefert; der Meeting-Link war vor der Bestätigung sichtbar. |
| Buchungen | E-Mail und Telefon des Anbieters standen auf der öffentlichen Seite; die interne Notiz blieb nach Anonymisierung erhalten. |
| Projekte | Öffentliche Seiten nannten die Anzahl interner Boards, Widgets und Tickets. |
| Beratung, Experts & Companies | HTML- bzw. SVG-Filter waren umgehbar (nur mit Admin-Rechten oder über Importe ausnutzbar). Experts & Companies nimmt SVG wie der Core nicht mehr an. |

### Datenverlust und Funktionsfehler

| Plugin | Befund |
|---|---|
| Buchungen | `ReferenceError` in `booking-public.js`: Nach der Datumswahl luden keine Zeitfenster. |
| Buchungen | Kopf- und Fußbereich des Themes dreifach; Kalender, API und Absenden prüften verschiedene Regeln; Währung immer EUR; Zeitzone in iCal, Google und Erinnerungen falsch. |
| Beratung | Kontaktformular meldete Erfolg ohne Speicherung und Versand; zu lange Telefonnummer verlor die Anfrage (HTTP 500). |
| Beratung | FAQ-Vorlagen wurden nie angelegt; eine lange Frage mit Umlaut konnte alle FAQs löschen; Hero- und Navigations-Baukasten überschrieben sich. |
| Promos | Anzeigelimit wirkte bei Werten über 20 nicht; abgelaufene Promos blieben im Browser-Cache; Reaktivieren überschrieb Einstellungen. |
| Projekte | Entfernte oder umbenannte Spalten ließen Tickets aus dem Board verschwinden. |
| Events & Speaker | Geleerte Felder füllten sich wieder; Themen je Speaker gingen beim Speichern verloren; Verknüpfungen verschwanden, wenn Experts & Companies inaktiv war. |
| Experts & Companies | Ein CSV-Re-Import zerstörte formatierte Texte; ab 1000 Einträgen entstanden Dubletten; gelöschte Seeds kamen zurück. |

### Geschwindigkeit

Datenbankabfragen je Seitenaufruf als Gast, inklusive Core (vorher → nachher):

| Seite | Gesamt | davon Schema-Abfragen |
|---|---|---|
| `/` | 29 → 26 | 0 → 0 |
| `/events` | 32 → 26 | 3 → 0 |
| Event-Detail | 45 → 28 | 8 → 0 |
| `/experts` | 32 → 28 | 3 → 0 |
| `/companies` | 34 → 29 | 4 → 0 |
| `/experts-companie` | 35 → 31 | 4 → 0 |

### Best Practice und Verweise

- Fünf Plugins gaben ein eigenes `<main>` im `<main>` des Themes aus (Vorgabe in `DOC/theme/THEME-DEVELOPMENT.md` des Cores). Jede Seite hat jetzt genau eine Hauptregion; nur die Standalone-Variante der Beratung ohne Theme-Rahmen liefert eine eigene.
- `cms-projects`: Anbindung an `cms_content` entfernt (kein Auslöser im Core); die Übersicht folgt der Inhaltsbreite des Themes.
- `cms-booking`: Die Anbietertypen verwiesen auf Tabellen nicht mehr vorhandener Plugins; 365NET-Typen ergänzt.
- `cms-beratung/update.json`: Download-Verweis auf eine nicht vorhandene Datei entfernt. Der Updater nutzt den Marketplace-Katalog.
- Dokumentation (`README`, `DOC/`) mit dem Code abgeglichen.

## Sichtbare Änderungen nach dem Update

- **Beratung:** Seiten, auf denen Beleg- oder Terminbereich nie gespeichert wurde, zeigen diese Bereiche nicht mehr (bisher Platzhalter wie „[X] Postfächer“ und „Kalender noch nicht verbunden“). Die 18 FAQ-Vorlagen werden angelegt, aber ausgeschaltet. Eingebettete Terminbuchung erscheint als Karte mit Link, da die CSP des Cores fremde iframes sperrt.
- **Beratung:** Ist die Speicherung aus und kein Empfänger gesetzt, zeigt das Formular einen Fehler. Einstellungen bitte prüfen.
- **Events & Speaker:** Speaker-Kontaktdaten sind nicht mehr öffentlich. Automatische Verknüpfung nur noch bei exaktem Namen oder gleicher E-Mail.
- **Promos:** Die Statistik zählt keine Bots mehr, die Zahlen fallen daher niedriger aus.

## Bewusst nicht geändert

**Produktentscheidungen**

1. **Experts & Companies** veröffentlicht bei Neuinstallation 163 namentlich genannte Personen und 104 Firmen als aktiv, teils mit „(Profil zur Prüfung)“ im Text. **Erledigt am 27.12.:** Seeds werden inaktiv angelegt.
2. **Buchungen:** Die Aufbewahrungsregel anonymisiert nur abgeschlossene, stornierte und nicht erschienene Termine. Vergangene offene oder bestätigte Buchungen bleiben mit Kundendaten gespeichert. Eine Ausweitung löscht unwiderruflich. **Erledigt am 27.12.**, siehe Nachtrag.
3. **Buchungen:** Kunden können nicht selbst stornieren (die Stornofrist wird nur angezeigt). `contact_template` hat keine Wirkung, das Tageslimit je Anbieter keine Oberfläche.
4. **Beratung:** Einstellungen ohne Wirkung und persönliche Aussagen in den Vorlagen. **Erledigt am 27.12.**, siehe Nachtrag.
5. **Events & Speaker:** Felder ohne öffentliche Ausgabe: **erledigt am 27.12.**, siehe Nachtrag. Offen: Events ohne Datum laufen nie ab.
6. **Projekte:** „Erledigt“ wird am Spaltenschlüssel erkannt (`done`, `erledigt`, `fertig`, `abgeschlossen`, `completed`, `released`).

**Bekannte Einschränkungen**

- Früher in Experts & Companies hochgeladene SVG-Dateien bleiben unter `/uploads/experts-companie/` und sollten geprüft werden. Bilder im Biografietext entfernt die DSGVO-Löschung nicht; bei Events & Speaker bleibt die Bilddatei des Profils mit Hinweis im Audit-Log.
- Wird ein Speaker mit einer Firma verknüpft, übernimmt Experts & Companies deren Haupt-Expert in ein leeres Expert-Feld, auch wenn es eine andere Person ist.
- Laufzeitwechsel von Promos wirken mit dem nächsten stündlichen Cron. Eine sichtbare Promo mit Anzeigelimit nimmt die Seite aus dem gemeinsamen Cache.
- Ob das Cookie `cms_promos_freq` eine Einwilligung braucht, wurde nicht rechtlich geprüft.

**Beobachtung im Core 4.3.1:** Die Tabelle `spam_blacklist` entsteht erst beim Öffnen der Antispam-Seite. Bis dahin protokolliert der Core bei Formularen mit Antispam-Prüfung (z. B. Beratung) einen Datenbankfehler; die Anfrage wird trotzdem gespeichert.

## Prüfungen

Testinstanz: frische Installation von 365CMS 4.3.1, PHP 8.4.28, MariaDB 11.4.14, Theme `cms-default`.

| Prüfung | Ergebnis |
|---|---|
| `php -l` (119 Dateien), `node --check` | ohne Fehler |
| PHPStan Level 5 | keine fehlende Klasse, Methode oder Funktion |
| Update von den alten auf die neuen Versionen mit Daten | keine Zeile verloren, Schema-Stände aktualisiert |
| Installieren, Deaktivieren, Reaktivieren, Löschen | ohne Fehler |
| Crawl: 426 Admin- und 275 öffentliche Seiten (Obergrenze erreicht, nicht vollständig) | alle HTTP 200, keine PHP-Meldung, langsamste 0,52 s |
| 72 Admin-Adressen als Gast und als Mitglied | alle umgeleitet |
| Browser: Buchung, Fehlerfall, zehn öffentliche Seiten bei 1280 und 390 px | keine JavaScript-Fehler, kein waagerechtes Scrollen |
| Fünf gleichzeitige Buchungen desselben Zeitfensters | genau eine angenommen |

**Nicht geprüft:** tatsächlicher Mailversand (nur Inhalt und Übergabe), Webhooks gegen echte Empfänger, Verhalten unter PHP-FPM/LiteSpeed, andere Themes als `cms-default`, Installation im Unterverzeichnis, Verweise auf `365network.de` (in der Testumgebung nicht erreichbar).

## Nachtrag 27.12.2026: Restpunkte und 365CMS 4.3.2

| Plugin | Version | Änderung |
|---|---|---|
| Beratung | 3.2.1 (Schema 6) | **Neuer Befund:** Jedes Speichern der globalen Einstellungen schaltete alle Haken ein, auch „IP speichern“, „User Agent speichern“ und die automatische Löschung von Anfragen (Fehler seit 2.9.709, im Audit vom 22.12. übersehen). Behoben. Vorlagen ohne Angaben zu einer bestimmten Person; bestehende Seiten behalten ihre Texte. Felder ohne Wirkung entfernt. |
| Events & Speaker | 4.2.1 | Felder ohne Wirkung ausgeblendet, gespeicherte Werte bleiben erhalten; interne und öffentliche Kontaktfelder gekennzeichnet. |
| Experts & Companies | 2.2.1 | Mitgelieferte Personen und Firmen werden inaktiv angelegt; bestehende Einträge behalten ihren Status. |
| Buchungen | 4.2.1 | Die Aufbewahrungsfrist gilt für alle vergangenen Buchungen, auch offene und bestätigte (Punkt 2). |
| Promos, Projekte | 4.2.1, 4.1.1 | Nur mit 4.3.2 getestet, keine Änderung am Code. |

**Bestehende Beratungs-Installationen:** Globale Einstellungen nach dem Update einmal prüfen. Der Fehler lässt sich nicht automatisch zurücknehmen, weil gewollte und ungewollte Haken nicht unterscheidbar sind.

**Weiterhin offen:** Stornierung durch Kunden (Punkt 3), Events ohne Datum, frühere SVG-Dateien. Events & Speaker veröffentlicht bei Neuinstallation weiterhin 174 mitgelieferte Speaker und 149 Events. Das Partnerband der Beratung („copilotberater.de Netzwerk“) ist vorbelegt, aber ausgeschaltet.

**Geprüft mit 365CMS 4.3.2** (PHP 8.4.28, MariaDB 11.4.14): Update von 1cc3cec und von 636c1ee (Marketplace-Stand) ohne verlorene Zeilen, Beratungsseiten gegenüber 3.2.0 textgleich; Löschen ohne Reste, Neuinstallation aus den Paketen; Syntax aller PHP- und JS-Dateien; PHPStan ohne fehlende Klassen oder Methoden; 206 Admin- und 155 öffentliche Seiten (Stichprobe) mit HTTP 200 ohne PHP-Meldung; 72 Admin-Adressen als Gast und Mitglied umgeleitet; Speichern der geänderten Formulare; Browsertests. Die unter „Nicht geprüft“ genannten Punkte gelten weiter.
