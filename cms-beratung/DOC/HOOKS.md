# 365CMS | Beratung – Hooks

## Vom Plugin genutzte Core-Hooks

| Hook | Typ | Zweck |
|---|---|---|
| `cms_init` | Action | Schema-Migration (nur bei neuer Version), Frontend-Hooks, Aufbewahrungsregel, Systemhinweis |
| `cms_admin_menu` | Action | Menü `365CMS \| Beratung` mit Unterseiten |
| `register_routes` (9) | Action | `POST /api/cms-beratung/media-upload` |
| `register_routes` (10) | Action | `/beratung/:slug` (+ `/de`, `/en`), `/beratung-vorschau/:id` |
| `head` (18/19) | Action | Frontend-CSS bzw. strukturierte Daten (JSON-LD) auf Landingpages; Titel, Meta, Canonical, Robots und Open Graph gehen vorher über `SEOService::setRequestMeta()` an den Core |
| `body_end` | Action | `frontend.js` auf Landingpages |
| `body_class` | Filter | Klasse `cms-beratung-page` (wirkt nur, wenn das Theme diesen Filter ausführt; der Core löst ihn nicht aus) |
| `cms_sitemap_entries` | Filter | veröffentlichte, indexierbare Landingpages; Speichern, Statuswechsel und Löschen verwerfen das gespeicherte Sitemap-Bundle (`SEOService::invalidateSavedSitemaps()`) |
| `search_results` | Filter | Treffer vom Typ `beratung` |
| `dsgvo_export_data`, `dsgvo_delete_data` (20) | Action | Auskunftsdatei schreiben bzw. Anfragen löschen (Abgleich über die E-Mail-Adresse) |
| `cms_member_export_data` (20) | Filter | Anfragen in der Selbstauskunft (`beratung_anfragen`) |
| `cms_cron_daily` (50) | Action | Auskunftsdateien älter als 30 Tage entfernen |

Registrierungen: `DataRetentionService::registerRule('cms_beratung_submissions')`, `AdminNoticeService::registerCheck('cms_beratung_new_submissions')`.

## Standalone-Dokument

Die Standalone-Variante gibt ein eigenes HTML-Dokument aus und löst darin die Theme-Hooks `head`, `body_start`, `before_footer` und `body_end` aus, damit Core-Assets, CSP-Laufzeit und Consent-Banner wie auf normalen Seiten geladen werden.

## Lebenszyklus-Funktionen

`cms_beratung_activate()`, `cms_beratung_deactivate()`, `cms_beratung_uninstall()` – vom `PluginManager` aufgerufen.

Das Plugin stellt selbst keine eigenen Actions oder Filter bereit.
