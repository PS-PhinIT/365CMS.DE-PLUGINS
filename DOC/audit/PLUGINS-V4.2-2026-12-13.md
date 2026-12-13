# Prüfprotokoll: Plugins gegen 365CMS 4.2.24

**Stand:** 13.12.2026 · **Core:** 365CMS 4.2.24 (`CMS/core/Version.php`, Release 2026-12-13) · **Ausgangsstand Plugins:** `main` 10ef95a

## Ausgangslage

Die Prüfung gegen Core 4.2.0 samt Patch-Ständen bis 4.2.20 ergab für alle sechs Plugins keine fehlende Klasse, Methode, Funktion oder Hook und im Laufzeittest (Aktivieren, Crawl, Formulare, Deinstallation) keinen Fehler. Dieser Lauf prüft nur, was danach im Core dazukam:

| Core | Änderung |
|---|---|
| 4.2.21 | Editor.js-Block „Zeitleiste“ (`timeline`), Assets nur auf Seiten mit Zeitleiste |
| 4.2.22 | Rechtstexte: Speichern übernimmt den Text in die zugeordnete Seite, Rechtstexte erlauben dieselben Blöcke wie Seiten |
| 4.2.23 | Editor.js-Block „Vorfallsanzeige“ (`incidents`), Blockliste des Sanitizers als `EditorJsSanitizer::ALLOWED_TYPES` |
| 4.2.24 | nur Dokumentation |

## Was geprüft wurde

1. **Editor.js:** Suche nach eigenem Rendern von Editor.js-Inhalten, eigenen Blocklisten und Blockfiltern. Abgleich mit `EditorJsAssetService` (lädt alle Blöcke der `EditorJsBlockRegistry` für Admins), `EditorJsRenderer` (rendert Registry-Blöcke über deren Renderer, der die Daten selbst bereinigt) und `TimelineHooks`/`IncidentHooks` (Stylesheet im Kopf oder spätestens in `body_end`, sobald ein Block gerendert wurde).
2. **Seiteninhalte und Rechtstexte:** Zugriffe auf Seiten, Rechtstexte und Filter wie `content_render`.
3. **Core-Klassen:** Alle 24 vom Plugin genutzten `CMS\…`-Klassen per Skript gegen die Klassendeklarationen in `CMS/core` von 4.2.24 abgeglichen: alle vorhanden. Zwischen dem Release 4.2.21 und 4.2.24 hat der Core keine dieser Klassen geändert; im Editor-Umfeld erhielt nur `EditorJsSanitizer` eine Konstante und eine Methode, entfernt wurde keine Schnittstelle. Die Plugins rufen den Sanitizer nicht direkt auf.
4. **PHP-Syntax:** `php -l` auf alle 118 PHP-Dateien: keine Fehler.

## Ergebnis je Plugin

| Plugin | Slug | Version alt | Version neu | Editor.js / Inhalte | Ergebnis |
|---|---|---|---|---|---|
| Buchungen | `cms-booking` | 4.1.1 | 4.1.2 | kein Editor.js, kein Zugriff auf Seiten oder Rechtstexte | kompatibel, keine Codeänderung |
| Beratung | `cms-beratung` | 3.1.1 | 3.1.2 | eigener Bereichs-Baukasten, nutzt nur das Token `editorjs_media` für den Bild-Upload | kompatibel, keine Codeänderung |
| Promos | `cms-promos` | 4.1.1 | 4.1.2 | kein Editor.js, Ausgabe über Theme-Hooks | kompatibel, keine Codeänderung |
| Projekte | `cms-projects` | 4.0.2 | 4.0.3 | Filter `content_render` und `cms_content` ersetzen nur `[cms_projects…]`; andere Inhalte bleiben unverändert | kompatibel, keine Codeänderung |
| Events & Speaker | `cms-365neteventsandspeaker` | 4.1.1 | 4.1.2 | Beschreibungen und Bios mit Editor und Renderer des Cores, keine eigene Blockliste; gespeichert wird das JSON ohne Blockfilter | kompatibel, keine Codeänderung |
| Experts & Companies | `cms-365netexpertsandcompanie` | 2.1.1 | 2.1.2 | Biografien und Beschreibungen mit Editor und Renderer des Cores, keine eigene Blockliste; gespeichert wird das JSON ohne Blockfilter | kompatibel, keine Codeänderung |

Hinweis ohne Handlungsbedarf: Die beiden 365NET-Plugins erzeugen aus dem Editor-JSON einen Klartext für die Spalten `description` und `bio` bzw. `biography` (`editorJsonToFallbackText()` in `includes/class-database.php`). Aus einer Vorfallsanzeige landen darin Titel und Verlaufsmeldungen, nicht aber Auswirkung, Ursache und Workaround. Die Detailseiten rendern das JSON und sind davon nicht betroffen.

## Änderungen in diesem Lauf

- Patch-Version je Plugin in Plugin-Header, Versionskonstante, `plugin.json`, `update.json` und README angehoben; `tested` auf 4.2.24, `last_updated` auf 2026-12-13. `requires_cms` bleibt 4.0.0.
- `CHANGELOG.md` und Changelog in `update.json` je Plugin ergänzt.
- ZIP-Pakete `cms-booking-4.1.2.zip`, `cms-beratung-3.1.2.zip`, `cms-promos-4.1.2.zip` und `cms-projects-4.0.3.zip` neu gebaut (Aufbau wie bisher: ein Wurzelordner je Plugin, vollständiger Plugin-Ordner samt `DOC/`), die Vorgänger entfernt. Für die 365NET-Plugins gibt es weiterhin kein ZIP; der Marketplace baut seine Pakete aus den Ordnern.
- `index.json`: `updated` 2026-12-13, `cms-forum` als in den Core übernommen geführt (`integrated_in_core` 4.2.0, Core-Route `/admin/community`).
- Root-`README.md`: Geltungsbereich 365CMS 4.0.0 bis 4.2.x, getestet mit 4.2.24, neue Versionen, Katalogstand, `cms-forum` in der Tabelle der übernommenen Plugins.

## Einschränkungen

- In diesem Lauf gab es keine Laufzeitinstanz. Die Delta-Prüfung beruht auf Code-Abgleich mit dem Core 4.2.24; Aktivieren, Crawl, Formulare und Deinstallation wurden nicht erneut ausgeführt.
- `php -l` lief mit PHP 8.3.6, nicht mit PHP 8.4.1.
- Das Anlegen und Ausgeben einer Zeitleiste oder Vorfallsanzeige in den Editoren der 365NET-Plugins ist nur im Code nachvollzogen, nicht im Browser getestet.
- Die technischen Dokumente unter `<plugin>/DOC/README.md` nennen weiterhin ältere Plugin-Versionen im Kopf; sie wurden in diesem Lauf nicht inhaltlich überarbeitet.
