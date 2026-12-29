# 365CMS | Experts & Companies

Version: 2.2.7 (getestet mit 365CMS 4.3.11)

Manuelle Installation: Ordner als `cms-365netexpertsandcompanie` nach `CMS/plugins/` kopieren, nicht unter dem Repository-Namen `365NET-expertsandcompanie`. Der Core leitet Aktivierung und Deinstallation aus dem Ordnernamen ab.

Kombi-Plugin für Experts und Companies mit gemeinsamer Public-Übersicht, eigenen Verzeichnissen und Detailseiten.

## Anforderungen

- 365CMS 4.0.0 oder neuer (getestet mit 4.3.11)
- PHP 8.4.1 oder neuer
- Optional: Plugin „Events & Speaker“ (Verknüpfung von Experts/Companies mit Speakern)

## Öffentliche Seiten

- Gemeinsamer Hub: `/experts-companie` (Aliase `/experts-and-companie`, `/experts-companies`)
- Verzeichnisse: `/experts`, `/companies`; Detailseiten `/experts/<id>`, `/companies/<id>`
- Sitemap (`plugins.xml`), Seitensuche und SEO-Meta sind angebunden.

## Admin

`/admin/plugins/experts-companie` – Menütitel **365CMS | Experts & Companies** im Layout-Vertrag von 365CMS 4.0.0:

- Übersicht: Schnellaktionen, Status-/System-Check, zuletzt bearbeitet, Seed-Daten
- Public Hub: Routen, Hauptmenü-Link, Sitemap/Suche
- Experts / Companies: Suche, Status-Filter, Sortierung, Seiten, Sammelaktionen, Bearbeiten, Löschen
- Import & Export: CSV-Export/-Import (Format von `defaults/*.csv`), Vorlage, DSGVO-Auskunftsdateien
- Einstellungen: Navigation, Texte, Layout, Rundungen, Farben

## Technische Struktur

- `cms-365netexpertsandcompanie.php` – Bootstrap, Frontend-Styles, Design-Variablen, Lifecycle-Funktionen
- `includes/class-database.php` – Schema (Version in der Core-Option `cms_365netexpertsandcompanie_db_version`), Seed, CRUD, Batch-Abfragen
- `includes/class-admin.php` – Admin-Menü, Seiten-Controller; Views in `admin/views/`
- `includes/class-post-type.php` – öffentliche Routen, Bild-Upload, Weiterleitungen alter Admin-Adressen
- `includes/class-transfer.php` – CSV-Import/-Export
- `includes/class-integrations.php` – Sitemap, Suche, DSGVO (Auskunft, Löschung, Selbstauskunft), Systemhinweise
- `includes/class-template-loader.php` – Templates inkl. Theme-Override (`<theme>/cms-expertsandcompanie/`)
- `includes/phinit-admin-nav.php`, `includes/plugin-workspace.php`, `assets/css/phinit-admin-nav.css` – synchronisierte Kopien (nicht direkt bearbeiten)

## Hinweise

- Eigene Tabellen: `365net_excomp_experts`, `365net_excomp_companies`, `365net_excomp_settings` (werden auch vom Plugin „Events & Speaker“ gelesen).
- Seed-Daten: `defaults/experts.csv`, `defaults/companies.csv`. Sie werden bei der ersten Installation einmal **inaktiv** angelegt und erscheinen erst nach Prüfung und Aktivierung (einzeln oder per Sammelaktion) öffentlich; „Seed neu einspielen“ ergänzt nur Einträge, die es hier noch nie gab. Gelöschte Seeds kommen nicht zurück.
- CSV-Import: Bei vorhandenen Einträgen ändern sich nur Zellen mit neuem Inhalt; fehlende Spalten und leere Zellen bleiben unverändert. Ohne gültigen Status angelegte Einträge sind ausgeblendet.
- Bild-Upload: JPG, PNG, GIF, WebP, AVIF (kein SVG).
- DSGVO-Löschung entfernt auch das ins Plugin hochgeladene Profilbild, sofern es nirgends sonst verwendet wird.
