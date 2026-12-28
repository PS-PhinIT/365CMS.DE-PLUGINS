# Audit: Plugins gegen 365CMS 4.3.6

**Stand:** 28.12.2026 · **Core:** 365CMS 4.3.6 (`cb74fbcb`) samt Core-Audit `DOC_PLAN/v4.3.6/AUDIT-4.3.6.md` · **Ausgangsstand Plugins:** `main` 9153eea

## Ergebnis

Alle sechs Plugins laufen mit 365CMS 4.3.6 und PHP 8.4.29. Alle genutzten Core-Klassen, -Methoden und -Funktionen sind vorhanden und werden mit passenden Argumenten aufgerufen. Eine Sicherheitslücke wurde nicht gefunden. Von den Änderungen aus dem Core-Audit wirkten sich zwei auf die Plugins aus (PRIV-06 und REFS-24); sie sind angepasst.

| Plugin | Slug | Version alt | Version neu | Schema |
|---|---|---|---|---|
| Buchungen | `cms-booking` | 4.2.2 | 4.2.3 | unverändert |
| Beratung | `cms-beratung` | 3.2.1 | 3.2.2 | unverändert |
| Promos | `cms-promos` | 4.2.1 | 4.2.2 | unverändert |
| Projekte | `cms-projects` | 4.1.1 | 4.1.2 | unverändert |
| Events & Speaker | `cms-365neteventsandspeaker` | 4.2.1 | 4.2.2 | unverändert |
| Experts & Companies | `cms-365netexpertsandcompanie` | 2.2.1 | 2.2.2 | unverändert |

## Befunde (behoben)

| Nr. | Schwere | Plugin | Befund | Korrektur |
|---|---|---|---|---|
| 1 | mittel | Events & Speaker | Ohne sicheren Schlüssel wirft `CryptoService::encrypt()` seit 4.3.6 eine Ausnahme (PRIV-06). Beim Speichern mit Google API-Key erschien „Speichern fehlgeschlagen“, obwohl die übrigen Einstellungen gespeichert waren. Mit einem alten Klartext-Key kam der Fehler bei jedem Speichern. Nachgestellt. | Verschlüsselt wird nur mit sicherem Schlüssel (`hasWeakKey()`), sonst erscheint ein Hinweis mit Abhilfe. Gespeicherte Keys bleiben lesbar. |
| 2 | niedrig | Promos | Gleiche Ursache: Eine neue Webhook-URL wurde nur mit „konnten nicht gespeichert werden“ abgelehnt. Nachgestellt. | Die Meldung nennt Grund und Abhilfe. |
| 3 | niedrig | Experts & Companies | Die Selbstauskunft im Mitgliederbereich (`cms_member_export_data`) enthielt weder Expert-Profil noch Firmen-Kontaktdaten. Die Auskunft durch Administratoren enthielt beides. | Filter ergänzt, Zuordnung nur über die bestätigte E-Mail-Adresse. |
| 4 | niedrig | Buchungen | Die früheren Admin-Adressen (`booking-dashboard`, `booking-bookings` …) funktionierten nur über eine Zuordnung im Core, die dort als vorläufig gekennzeichnet ist (REFS-24). | Das Plugin meldet sie über `cms_plugin_admin_page_fallback`. |
| 5 | niedrig | Buchungen | DSGVO-Auskunft, Selbstauskunft und Löschung erfassten nur Buchungen, nicht die Daten von Personen, die selbst Anbieter sind. | Auskünfte ergänzt; die Löschung entfernt E-Mail, Telefon und Kontoverknüpfung. |
| 6 | Hinweis | alle | Systemhinweise waren ohne Berechtigung registriert. Derzeit ohne Folgen, weil der Core die Hinweise nur Administratoren ausliefert. | `registerCheck()` erhält `manage_options` (seit 4.3.5). |
| 7 | Hinweis | Projekte | Suche nach Sprachhelfern in `plugins/shared`; die Helfer liefert der Core seit 4.0.0. | Entfernt. |

## Abgleich mit dem Core-Audit 4.3.6

| Core-Befund | Auswirkung auf die Plugins |
|---|---|
| CORE-05 (Cache-Header) | Keine. 404-Seiten der Plugins werden mit `private, no-store` ausgeliefert (gemessen). |
| CORE-14 (Hooks) | Keine. Alle Plugins laden und rendern unverändert. |
| PRIV-02 (Kontolöschung löst `dsgvo_delete_data` aus) | Verarbeiten Buchungen, Beratung, Events & Speaker und Experts & Companies richtig: Bei bestätigter Adresse werden die Daten gelöscht oder anonymisiert, bei unbestätigter bleiben Daten ohne Kontobezug erhalten. |
| PRIV-06 (schwacher Schlüssel) | Befunde 1 und 2. |
| RACE-02, AUTH-04 (Ratenbegrenzung) | Keine. Buchungen und Beratung nutzen `checkDbRateLimit()` und `recordDbRateLimitAttempt()` wie vorgesehen. |
| REFS-24 (Router-Filter) | Befund 4. |

## Offen (nicht geändert)

1. **Buchungen, Anbieterprofil:** Nach einer DSGVO-Löschung bleiben Name, Bild und Biografie des Anbieters stehen, damit bestehende Buchungen weiterlaufen. Bei Bedarf von Hand entfernen; das Audit-Log weist darauf hin.
2. **404-Protokoll:** Eigene 404-Seiten von Buchungen, Events & Speaker, Experts & Companies, Promos und Projekte erscheinen nicht im 404-Protokoll des Cores. Beratung nutzt `Router::render404()`.
3. **Core:** Die feste Zuordnung für `cms-booking` in `AdminRouter::resolvePluginAdminFallback()` kann entfallen, sobald 4.2.3 verbreitet ist.
4. **Core:** Nach einer Neuinstallation fehlte in der Testumgebung die Tabelle `cms_privacy_requests`. Das endgültige Löschen eines Kontos gelang, schrieb aber einen Datenbankfehler ins Protokoll.
5. Die offenen Punkte aus dem [Audit vom 22.12.2026](PLUGINS-V4.3-AUDIT-2026-12-22.md) gelten weiter.

## Prüfungen

| Prüfung | Ergebnis |
|---|---|
| Syntax aller PHP-Dateien (PHP 8.4.29) und JS-Dateien | fehlerfrei |
| PHPStan Level 5 gegen den Core 4.3.6 | keine fehlende Klasse, Methode oder Funktion, keine falschen Argumente; die übrigen Meldungen betreffen vor allem eingebundene Ansichten und Stil |
| Vergleich aller registrierten Hooks mit dem Core | alle vorhanden, plugin-eigen oder als vom Theme abhängig dokumentiert (`body_class`, `home_content`) |
| Crawl als Administrator: 176 Seiten | 171 × HTTP 200, 5 Weiterleitungen, keine PHP-Meldung |
| Crawl öffentlich: 67 Seiten | alle HTTP 200, keine PHP-Meldung |
| 173 Admin-Adressen als Gast, als Mitglied und mit einer delegierten Rolle | alle umgeleitet |
| Browser: elf öffentliche Seiten samt Datumswahl der Buchung, 45 Admin-Seiten | keine Konsolen- oder JavaScript-Fehler, Zeitfenster laden |
| Buchung deutsch und englisch, Anfrage über das Beratungsformular | gespeichert |
| DSGVO: Auskunft, Selbstauskunft, Kontolöschung mit bestätigter und unbestätigter Adresse | wie erwartet |
| Cron und Aufbewahrungsregeln | laufen; alte Buchung anonymisiert. Die Löschung von Beratungsanfragen ist ab Werk aus und wurde nicht eingeschaltet geprüft |
| Einstellungen mit sicherem und mit fehlendem Schlüssel | vor und nach der Korrektur geprüft |
| Update auf die neuen Versionen, Deaktivieren, Löschen, Neuinstallation (vier Plugins aus den Paketen) | ohne Fehler, keine Tabellen oder Optionen übrig |

**365CMS 4.3.7** erschien während des Audits (Änderungen nur an Medien und WebP-Umwandlung). Wiederholt mit 4.3.7: 163 Admin- und 67 öffentliche Seiten sowie 45 Admin-Seiten im Browser, ohne Fehler. `tested` bleibt bei 4.3.6, weil die übrigen Prüfungen mit 4.3.6 liefen.

**Nicht geprüft:** Laufzeit mit älteren Core-Versionen (die neuen Aufrufe sind für ältere Versionen abgesichert, aber nur am Code geprüft), tatsächlicher Mailversand, Webhooks gegen echte Empfänger, PHP-FPM/LiteSpeed, andere Themes als `cms-default`, Installation im Unterverzeichnis.
