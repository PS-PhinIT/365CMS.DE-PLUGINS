# Ergänzung zum Audit mit 365CMS 4.3.8

**Stand:** 28.12.2026 · **Core:** 365CMS 4.3.8 · **Grundlage:** [Zweites Audit](PLUGINS-V4.3.8-AUDIT-2026-12-28.md)

Zwei Audits liefen parallel vom selben Ausgangsstand und vergaben dieselben Versionsnummern. Diese Fassung führt beide zusammen: Grundlage ist der bereits veröffentlichte Stand des zweiten Audits, die übrigen Korrekturen kommen mit neuen Versionsnummern hinzu. Das Datenbankschema ändert sich dadurch nicht weiter (Beratung bleibt bei Schema 7).

| Plugin | Version alt | Version neu |
|---|---|---|
| `cms-booking` | 4.2.4 | 4.2.5 |
| `cms-beratung` | 3.2.3 | 3.2.4 |
| `cms-promos` | 4.2.3 | 4.2.4 |
| `cms-projects` | 4.1.3 | 4.1.4 |
| `cms-365neteventsandspeaker` | 4.2.3 | 4.2.4 |
| `cms-365netexpertsandcompanie` | 2.2.3 | 2.2.4 |

## Zusätzlich behoben

| Schwere | Plugin | Befund | Korrektur |
|---|---|---|---|
| mittel | Beratung | Die Seitensuche verglich mit dem rohen `sections_json`: Interne Bezeichnungen und Texte ausgeschalteter Bereiche ließen sich erraten, Wörter wie „enabled“ trafen jede Seite. | Nur sichtbare Texte aktiver Bereiche |
| mittel | Buchungen | Der Kunde wartete beim Absenden auf den Mailserver. | `MailQueueService`, wenn die Warteschlange eingeschaltet ist, sonst direkter Versand |
| mittel | Buchungen | Wochenplan löschen und neu anlegen lief ohne Transaktion. | Transaktion |
| mittel | Events & Speaker, Experts & Companies | Die gespeicherte Sitemap blieb nach Änderungen und DSGVO-Löschungen stehen. | `SEOService::invalidateSavedSitemaps()` einmal je Aufruf |
| niedrig | Buchungen, Beratung | Das Buchungsformular umging den Core-Antispam; dessen Mindestzeit wirkte auch im Anfrageformular nicht. | `AntispamService::evaluate()` mit Zeitpunkt des Formularaufrufs |
| niedrig | Promos | Platzierung löschen bestand aus zwei Anweisungen ohne Transaktion. | Transaktion |
| niedrig | Events & Speaker | Feste Constraint-Namen verhinderten eine zweite Installation in derselben Datenbank. | Namen vergibt die Datenbank |
| niedrig | Experts & Companies | Zu lange Website-Adressen und Datenbankfehler endeten mit HTTP 500. | Länge geprüft, Fehlermeldung im Formular |
| niedrig | Projekte | Im Unterordner lud die öffentliche Seite ihr Stylesheet nicht. | Pfad der Installation berücksichtigt |

Doppelt gefundene Punkte (Erinnerungen, Klickzählung, Bild-Metadaten, Fehler in fremden Hook-Funktionen, Zahlenbereiche, Suchparameter als Array) folgen der Lösung des zweiten Audits.

## Geändert auf Entscheidung des Betreibers

**Events & Speaker 4.2.5:** Auch die 149 mitgelieferten Events sind bei Neuinstallationen Entwürfe, wie zuvor schon die Speaker-Profile. Bestehende Installationen behalten den Status ihrer Einträge.

## Prüfungen

- `php -l`, `node --check` und JSON-Prüfung über alle Dateien.
- Laufende Installationen mit MariaDB und dem zusammengeführten Stand: Buchung mit Mail-Warteschlange, Core-Antispam, Mindestzeit, Webadresse im Namen, fünf Buchungen je Adresse, Zeitzonenhinweis, Zugangscode; Suche nach sichtbaren und verborgenen Texten; Upload eines JPEG mit EXIF; 35 Klicks in Folge (zehn gezählt, immer weitergeleitet).
- Adminbereich, Löschen und Neuinstallation mit den fertigen Paketen, Sitemap, Erinnerungen und Wochenplan.

**Einschränkungen:** Getestet mit PHP 8.3.6; die Mindestversion des Cores (8.4.1) war dafür im Testserver angepasst. Der Korrektur für den Unterordner (Projekte) fehlt ein Test in einer solchen Installation.
