# 365CMS | Projekte

`cms-projects` ist ein 365CMS-Plugin für JIRA-ähnliche Projektsteuerung mit Projekt-Dashboards, Boards, Tickets und Widgets.

- **Version:** 4.1.0
- **Voraussetzungen:** 365CMS 4.0.0 (getestet mit 4.3.1), PHP 8.4.1
- **Admin:** `/admin/plugins/cms-projects` (Übersicht, Projekte mit Reitern Stammdaten/Boards/Widgets/Tickets, Audit-Log, Einstellungen)
- **Technische Dokumentation:** [DOC/README.md](DOC/README.md)

## Enthalten

- Projektverwaltung im Adminbereich
- Projekt-Dashboard je Projekt
- Board-Typen:
  - `Kanban`
  - `DIY`
  - `MIRO`
  - `FLOW`
  - `Roadmap`
- Widgets für `Public`, `Member` oder `beide` Bereiche
- Public-Routen:
  - `/projects`
  - `/projects/<slug>`
  - jeweils auch unter `/en/…`
- Member-Bereich:
  - `/member/plugin/projects`

## Widgets

Widgets können aktuell als folgende Typen gespeichert werden:

- `text`
- `checklist`
- `links`
- `stats`
- `timeline`

## Content-Tags

Das Plugin verarbeitet im Seiteninhalt folgende Tags:

```text
[cms_projects project="mein-projekt" scope="public"]
[cms_projects project="mein-projekt" scope="member"]
[cms_projects_widget project="mein-projekt" scope="public"]
[cms_projects_widget project="mein-projekt" scope="member" type="stats"]
```

## Funktionsumfang

- Datenbanktabellen für Projekte, Boards, Widgets, Tickets und Audit-Protokoll
- Admin-Masken zum Anlegen, Bearbeiten und Löschen von Projekten, Boards, Widgets und Tickets
- Tickets je Board mit Priorität, Zuständigkeit, Fälligkeit und Drag & Drop zwischen Spalten
- JSON-Export je Projekt, CSV-Export des Audit-Protokolls
- Member-Dashboard-Integration
- öffentliche Projektseiten (Deutsch und Englisch) mit Sitemap- und Suchanbindung

Nicht enthalten: Kommentare, Dateianhänge und Rechte je Projekt.
