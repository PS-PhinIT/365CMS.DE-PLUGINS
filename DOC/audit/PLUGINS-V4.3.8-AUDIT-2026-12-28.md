# Audit: Plugins gegen 365CMS 4.3.8

**Stand:** 28.12.2026 · **Core:** 365CMS 4.3.8 · **Vorgänger:** [Audit gegen 4.3.6](PLUGINS-V4.3.6-AUDIT-2026-12-28.md)

## Ergebnis

Alle sechs Plugins laufen mit 365CMS 4.3.8. Eine ausnutzbare Sicherheitslücke (XSS, SQL-Injection, CSRF, fremde Datensätze, SSRF, offene Weiterleitung, Rechte) wurde nicht gefunden. An mehreren Stellen nutzten die Plugins vorhandene Core-Funktionen nicht oder nicht vollständig; das ist behoben. Das Datenbankschema bleibt gleich.

| Plugin | Slug | Version alt | Version neu |
|---|---|---|---|
| Buchungen | `cms-booking` | 4.2.3 | 4.2.4 |
| Beratung | `cms-beratung` | 3.2.2 | 3.2.3 |
| Promos | `cms-promos` | 4.2.2 | 4.2.3 |
| Projekte | `cms-projects` | 4.1.2 | 4.1.3 |
| Events & Speaker | `cms-365neteventsandspeaker` | 4.2.2 | 4.2.3 |
| Experts & Companies | `cms-365netexpertsandcompanie` | 2.2.2 | 2.2.3 |

## Befunde (behoben)

| Nr. | Schwere | Plugin | Befund | Korrektur |
|---|---|---|---|---|
| 1 | mittel | Beratung | Bild-Upload ließ Aufnahmeort und Kameradaten in öffentlichen Bildern, anders als die Mediathek. | `ImageMetadataStripper`, abhängig von der Medien-Einstellung `strip_exif` |
| 2 | mittel | Beratung | Die Seitensuche verglich mit dem rohen `sections_json`. So ließen sich interne Bezeichnungen und Texte ausgeschalteter Bereiche erraten; Wörter wie „enabled“ trafen jede Seite. | Nur sichtbare Texte aktiver Bereiche |
| 3 | mittel | Buchungen | Mails gingen direkt über den `MailService`; der Kunde wartete auf den Mailserver. Erinnerungen galten auch nach vorübergehenden Fehlern als versendet. | `MailQueueService`, sonst direkter Versand; bei vorübergehendem Fehler neuer Versuch im nächsten Lauf |
| 4 | mittel | Events & Speaker, Experts & Companies | Die gespeicherte Sitemap blieb nach Änderungen und DSGVO-Löschungen stehen, gelöschte Personen also mit Adresse gelistet. | `SEOService::invalidateSavedSitemaps()` einmal je Aufruf |
| 5 | mittel | Buchungen | Wochenplan löschen und neu anlegen lief ohne Transaktion. | Transaktion |
| 6 | niedrig | Buchungen | Das Formular umging den Core-Antispam. | `AntispamService::evaluate()` vor der Terminsperre |
| 7 | niedrig | Beratung | Die Mindestzeit des Core-Antispam wirkte nicht, weil der Zeitpunkt des Formularaufrufs fehlte. | Zeitpunkt aus der Sitzung |
| 8 | niedrig | Buchungen | Eine Ausnahme in einem Listener von `booking_created` zeigte „Fehler beim Speichern“, obwohl die Buchung angelegt war. | Abgefangen und protokolliert |
| 9 | niedrig | Promos | Klicks ließen sich unbegrenzt hochzählen, jeder löste den Webhook-Export aus. | 30 je IP und 10 Minuten (`Security::consumeDbRateLimit()`) |
| 10 | niedrig | Promos | Platzierung löschen bestand aus zwei Anweisungen ohne Transaktion. | Transaktion |
| 11 | niedrig | Events & Speaker | Feste Constraint-Namen verhinderten eine zweite Installation in derselben Datenbank. | Namen vergibt die Datenbank |
| 12 | niedrig | Experts & Companies | Adressen über 600 Zeichen und sehr große Zahlen brachen das Speichern mit HTTP 500 ab. | Grenzen der Spalten geprüft, Ausnahme abgefangen |
| 13 | niedrig | Events & Speaker, Experts & Companies | PHP-Warnung bei `?q[]=`. | Arrays gelten als nicht gesetzt |
| 14 | niedrig | Projekte | Im Unterordner lud die öffentliche Seite ihr Stylesheet nicht. | Pfad der Installation berücksichtigt |

## Offen

1. **Events & Speaker** veröffentlicht bei einer Neuinstallation 149 Events und 174 Speaker mit echten Namen. Experts & Companies legt Beispieleinträge inzwischen inaktiv an. Ob das hier auch gelten soll, entscheidet der Betreiber.
2. Die offenen Punkte aus dem [Audit gegen 4.3.6](PLUGINS-V4.3.6-AUDIT-2026-12-28.md) gelten weiter.

## Prüfungen

- `php -l` und JSON-Prüfung über alle Dateien.
- Vier laufende Installationen mit MariaDB und allen sechs Plugins: Buchung mit Mail-Warteschlange, Spamschutz und Mindestzeit; Erinnerung bei vorübergehendem Fehler; Rücknahme eines fehlerhaften Wochenplans; Suche nach sichtbaren und verborgenen Texten; Upload eines JPEG mit EXIF; 35 Klicks in Folge; Sitemap nach Speichern und DSGVO-Löschung.
- 140 Adressen im Adminbereich ohne Fehler.
- Lebenszyklus mit den fertigen Paketen: deaktivieren, löschen (keine Tabelle bleibt), neu installieren.
- Die Pakete bestehen `UpdateService::assertInstallSourceSafe()`.

**Einschränkungen:** Getestet mit PHP 8.3.6; die Mindestversion des Cores (8.4.1) war dafür im Testserver angepasst. Der Korrektur für den Unterordner (Nr. 14) fehlt ein Test in einer solchen Installation. Ältere Cores (4.0 bis 4.2) und der Versand über einen echten Mailserver wurden nicht geprüft.
