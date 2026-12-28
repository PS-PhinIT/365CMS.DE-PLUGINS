# Zweites Audit der Plugins mit 365CMS 4.3.8

**Stand:** 28.12.2026 · **Core:** 365CMS 4.3.8 · **Ausgangsstand Plugins:** `main` a3faebd · **Umfang:** Sicherheit, ausnutzbare Wege, Fehler, Nutzung des Cores, Datenschutz, Performance, Barrierefreiheit

## Ergebnis

Keine Lücke mit hoher Schwere: kein Zugriff auf fremde Daten, keine SQL-Injection, kein XSS, keine Rechteausweitung, keine offene Weiterleitung. Gefunden und behoben wurden zwei missbrauchbare Formulare bzw. Zähler, mehrere Fehler mit möglichem Datenverlust und Lücken beim Datenschutz. Die genutzten Funktionen des Cores sind vorhanden und werden richtig aufgerufen; an zwei Stellen fehlte die Nutzung eines Core-Dienstes (Metadaten aus Bildern, private Cache-Header).

| Plugin | Slug | Version alt | Version neu | Schema |
|---|---|---|---|---|
| Buchungen | `cms-booking` | 4.2.3 | 4.2.4 | unverändert |
| Beratung | `cms-beratung` | 3.2.2 | 3.2.3 | 6 → 7 (`setting_value` wird `MEDIUMTEXT`) |
| Promos | `cms-promos` | 4.2.2 | 4.2.3 | unverändert |
| Projekte | `cms-projects` | 4.1.2 | 4.1.3 | unverändert |
| Events & Speaker | `cms-365neteventsandspeaker` | 4.2.2 | 4.2.3 | unverändert |
| Experts & Companies | `cms-365netexpertsandcompanie` | 2.2.2 | 2.2.3 | unverändert |

## Befunde (behoben)

### Sicherheit und Missbrauch

| Nr. | Schwere | Plugin | Befund | Korrektur |
|---|---|---|---|---|
| S1 | mittel | Promos | Klicks wurden unbegrenzt gezählt und an den Webhook gemeldet (nachgestellt: 25 Aufrufe, 25 Klicks). | Höchstens zehn je IP, Promo und Stunde; die Weiterleitung bleibt (nachgestellt: 10). |
| S2 | mittel | Buchungen | Über das Formular ließen sich Bestätigungsmails mit Links im Namen an fremde Adressen schicken, begrenzt nur je IP. | Fünf Buchungen je Adresse und Stunde (Core ab 4.3.6), keine Webadressen im Namen, 120 Zeichen. |
| S3 | niedrig | Buchungen | Antwort 404 gegenüber 403 verriet, welche Buchungsnummern es gibt. | Einheitliche Antwort. |
| S4 | niedrig | Buchungen | Zugangscodes bis 3.0.8 mit einem Schlüssel aus Pfad und Adresse der Website galten weiter. | Entfernt; Links aus so alten Mails sind ungültig. |
| S5 | niedrig | Beratung | Bildadressen wurden nur im Pfad geprüft, stehen aber auch in Style-Angaben. | Ganze Adresse wird geprüft. |

### Datenschutz

| Nr. | Schwere | Plugin | Befund | Korrektur |
|---|---|---|---|---|
| D1 | mittel | Beratung, Experts & Companies | Eigene Bild-Uploads behielten Aufnahmeort und Kameradaten, anders als die Mediathek. | `ImageMetadataStripper` des Cores (nachgestellt mit GPS-Testbild). GIF und AVIF unterstützt der Core dort nicht. |
| D2 | mittel | Buchungen, Beratung, Events & Speaker, Experts & Companies | Nach einer DSGVO-Löschung blieben Auskunftsdateien der Person bis zu 30 Tage liegen. | Werden sofort gelöscht. |
| D3 | niedrig | Buchungen | Kalenderdatei trug Cache-Header, die einem vorgeschalteten Cache das Speichern erlaubten. | Private Header über `CacheManager`. |
| D4 | niedrig | Projekte | Änderungsprotokoll fehlte in der Selbstauskunft. | Filter `cms_member_export_data`. Beim Löschen eines Kontos bleiben die Einträge wie die Protokolle des Cores bis zur Löschfrist. |
| D5 | mittel | Events & Speaker | Beim Aktivieren wurden rund 170 mitgelieferte Profile realer Personen sofort veröffentlicht. | Neue Installationen legen sie als Entwurf an; das Dashboard weist darauf hin. Bestehende Installationen behalten den Status ihrer Profile. |

### Fehler mit Datenverlust

| Nr. | Schwere | Plugin | Befund | Korrektur |
|---|---|---|---|---|
| F1 | mittel | Projekte | Board- und Widget-Inhalte wuchsen beim Speichern über 65.535 Zeichen und wurden danach als leer gelesen. | Kompakt gespeichert, Länge vorher geprüft, Grenze 512 KB; betroffene Inhalte sind wieder lesbar. |
| F2 | mittel | Beratung | FAQs über 64 KB wurden nicht gespeichert, die Seite meldete Erfolg. | Größere Spalte, Fehler werden angezeigt. |
| F3 | mittel | Experts & Companies | Ungültige Eingaben löschten vorhandene Werte; Editor-Inhalte über 200.000 Zeichen wurden abgeschnitten und damit unlesbar. | Alter Wert bleibt, betroffene Felder werden genannt. |
| F4 | mittel | Buchungen | Erinnerungen galten bei vorübergehenden Mailfehlern als verschickt. | Neuer Versuch beim nächsten Lauf. |
| F5 | mittel | Events & Speaker | Ungültige E-Mail-Adressen wurden still gelöscht, geleerte Felder wieder befüllt. | Meldung; leere Felder bleiben leer. |
| F6 | niedrig | Experts & Companies | Beim Löschen des Plugins blieben Verknüpfungen in „Events & Speaker“ auf nicht mehr vorhandene Einträge. | Werden gelöst. |

### Weitere Fehler

| Plugin | Behoben |
|---|---|
| Buchungen | Zeitzone des Anbieters wird angezeigt, wenn sie von der Website abweicht; Fehler in fremden Hook-Funktionen lassen gespeicherte Buchungen nicht mehr scheitern (`Hooks::doActionIsolated()`); Kalender mit Tastatur bedienbar |
| Beratung | Belegkarten ohne Badge fehlten; Beispielkarten kehrten zurück; Sprungziel auf leeren Bereich; doppelte Anker; Rückmeldung des Formulars nicht sichtbar; Anfragenliste endete nach 300 Einträgen; Bearbeiter wurde nie gespeichert; wirkungsloser Haken |
| Promos | UTM-Ergänzung beschädigte Ziel-Parameter; ungültige Daten wurden still verworfen; leeres Archiv in der Sitemap |
| Projekte | Erfolgsmeldung für gelöschtes Projekt; Projektseite lud alle Projekte für eine Zahl |
| Events & Speaker | Freier Datumstext fehlte auf der Event-Seite; Speaker-Auswahl endete nach 300; fremde Bildadressen wurden umgeschrieben; zu lange Slugs |
| Experts & Companies | Import erfand Biografien und Beschreibungen; Umlaut-Adressen abgelehnt; ungenaue Fehlermeldungen beim Import; Laufzeitgrenze bei großen Dateien |

## Offen: Entscheidung des Betreibers

1. **Events & Speaker, bestehende Installationen:** Bereits veröffentlichte mitgelieferte Profile bleiben öffentlich. Bei Bedarf in der Speaker-Liste per Sammelaktion auf Entwurf setzen.
2. **Promos, Anzeigelimit:** Das Cookie für die Anzeigehäufigkeit wird ohne Einwilligung gesetzt. Rechtlich klären.
3. **Buchungen, kostenpflichtige Leistungen:** Ob die Beschriftung „Verbindlich buchen“ genügt (§ 312j BGB), rechtlich prüfen lassen.
4. **Experts & Companies, `/en/`:** Die englischen Adressen zeigen deutsche Texte.
5. **Experts & Companies, frühere Importe:** Einträge, die ohne Text importiert wurden, enthalten weiterhin erzeugte Biografien.

## Offen: technische Hinweise

- **Buchungen:** Mails werden während der Buchung verschickt; ein langsamer Mailserver verzögert die Antwort. Die Mail an den Anbieter enthält die Anmerkungen nicht, die Kundenmail keinen Link zur Bestätigungsseite. Links in der Akzentfarbe des Themes sind auf hellem Grund schwer lesbar.
- **Promos:** Jede Einblendung schreibt in die Datenbank. Die Verwaltungsliste hat keine Seiten (934 KB bei 300 Promos). Der Filter für den Zusatztext verändert Fließtext wie `style="…"` außerhalb von Tags.
- **Beratung:** Der Einwilligungstext kann keinen Link enthalten. Beim Löschen des Plugins bleiben Bilder unter `uploads/beratung`.
- **Experts & Companies:** Bei abgelaufener Sitzung gehen Eingaben im Formular verloren. Die Suche nach E-Mail-Adressen (nur DSGVO) nutzt keinen Index.
- **Projekte:** Für die Auskunft durch Administratoren (`dsgvo_export_data`) schreibt das Plugin keine Datei; das Protokoll erscheint nur in der Selbstauskunft.
- Die offenen Punkte aus dem [Audit gegen 4.3.6](PLUGINS-V4.3.6-AUDIT-2026-12-28.md) gelten weiter.

## Prüfungen

| Prüfung | Ergebnis |
|---|---|
| Syntax der geänderten PHP- und JavaScript-Dateien (PHP 8.4) | fehlerfrei |
| PHPStan Level 5 gegen den Core 4.3.8 | vier neue Meldungen: drei zu Prüfungen für ältere Core-Versionen, eine zu einer Variable der eingebundenen Vorlage |
| Crawl nach dem Update | 178 Admin-Seiten (173 × 200, 5 Weiterleitungen), 67 öffentliche Seiten (alle 200), keine PHP-Meldung |
| Große Datenmenge (vor allem 20.000 Buchungen, 20.000 Anfragen, 3.129 Events, 3.654 Speaker) | 376 Admin- und 107 öffentliche Seiten ohne Fehler, höchstens 0,12 s |
| 1.067 manipulierte öffentliche Anfragen | kein Serverfehler, keine PHP-Warnung (vorher „Array to string“) |
| Vier gleichzeitige Buchungen derselben Zeit | genau eine angenommen |
| 373 Admin-Adressen als Gast, Mitglied und delegierte Rolle | alle umgeleitet |
| Browser: elf öffentliche Seiten, Buchung mit Tastatur, Beratungsformular, Bereichs-Editor, 45 Admin-Seiten | keine JavaScript-Fehler |
| Update von den Vorversionen samt Schemawechsel, Löschen aller Plugins | ohne Fehler, keine Tabellen übrig |
| DSGVO: Auskunft, Selbstauskunft, Löschung mit bestätigter und unbestätigter Adresse | wie erwartet |

**Nicht geprüft:** Laufzeit mit älteren Core-Versionen (neuere Aufrufe sind abgesichert, aber nur am Code geprüft), tatsächlicher Mailversand, Webhooks an echte Empfänger, PHP-FPM und LiteSpeed, andere Themes als `cms-default`.
