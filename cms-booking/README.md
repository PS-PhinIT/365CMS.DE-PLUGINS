# CMS Booking – Universelles Buchungssystem

> **Version:** 4.2.6  
> **Autor:** PHINIT.DE / Andreas Hepp  
> **Abhängigkeiten:** 365CMS ≥ 4.0.0 (getestet mit 4.3.8), PHP ≥ 8.4.1  
> **Optionale Integration:** 365NET Events & Speaker, 365NET Experts & Companies

---

## Übersicht

CMS Booking ist ein universelles Buchungssystem für 365CMS. Andere Plugins können sich per Hook-System als
Buchungsanbieter (Provider) registrieren. Das Plugin verwaltet Leistungen, Verfügbarkeiten, Buchungen und
Benachrichtigungen zentral.

## Features

- **Provider-Architektur**: Jede Person / jedes Unternehmen wird als „Anbieter" geführt und kann mehrere buchbare Leistungen anbieten
- **Hook-basierte Integration**: `booking_register_providers` erlaubt externen Plugins, eigene Anbietertypen zu registrieren
- **Automatische Plugin-Erkennung**: 365NET Events & Speaker und 365NET Experts & Companies (sowie die älteren Einzel-Plugins cms-experts, cms-speakers, cms-events, cms-companies) werden als Anbietertypen registriert; angelegt werden Anbieter per `CMS_Booking_Integration::sync_provider()`
- **Verfügbarkeits-Engine**: Wochenplan, Datums-Overrides, Slot-Berechnung mit Pufferzeiten
- **Buchungsworkflow**: Ausstehend → Bestätigt → Abgeschlossen / Storniert / Nicht-Erschienen
- **E-Mail-Benachrichtigungen**: 6 E-Mail-Vorlagen (Eingang, Statusänderung, Erinnerung, Anbieter, Stornierung, Admin); Kundenmails auf Deutsch oder Englisch
- **Kalender-Integration**: iCal-Export (.ics) und Google-Kalender-Link
- **DSGVO-konform**: Export- und Löschungs-Hooks für personenbezogene Daten
- **Gruppentermine**: „Parallele Buchungen“ legt fest, wie viele Kunden sich ein Zeitfenster teilen

## Verzeichnisstruktur

```
cms-booking/
├── cms-booking.php                    ← Hauptdatei (Hooks, Assets, Member-Bereich, Lebenszyklus)
├── plugin.json · update.json          ← Manifest und Versions-Info
├── includes/
│   ├── class-installer.php            ← Tabellen (6), Migration, Einstellungen
│   ├── class-providers.php            ← Anbieter
│   ├── class-services.php             ← Leistungen
│   ├── class-availability.php         ← Wochenplan, Abwesenheiten, Zeitfenster
│   ├── class-bookings.php             ← Buchungen, Statuswechsel, Export, DSGVO
│   ├── class-notifications.php        ← E-Mails und Erinnerungen
│   ├── class-privacy.php              ← Auskunftsdateien
│   ├── class-media-usage.php          ← Medien-Verwendungsnachweis
│   ├── class-media-usage-extractor.php
│   ├── class-calendar-export.php      ← iCal und Google Kalender
│   ├── class-integration.php          ← Anbietertypen, Button und Widget für andere Plugins
│   └── class-frontend.php             ← öffentliche Routen
├── admin/
│   ├── class-admin-menu.php
│   ├── class-admin-pages.php
│   └── views/                         ← availability, booking-detail, bookings, providers, services, settings
├── templates/                         ← page-provider, page-booking, page-confirmation
├── assets/                            ← css/ und js/, je public und admin
└── DOC/                               ← README, DATABASE, HOOKS, API
```

## Schnellstart

1. Plugin-Ordner `cms-booking/` nach `CMS/plugins/` kopieren
2. Im Admin unter **Plugins** das Plugin **CMS Booking** aktivieren
3. Unter **365CMS | Buchungen → Einstellungen** die Grundkonfiguration vornehmen
4. Unter **Anbieter** einen Anbieter anlegen (oder aus verknüpften Plugins synchronisieren)
5. Unter **Verfügbarkeit** Wochenplan und Abwesenheiten festlegen
6. Unter **Leistungen** Angebote mit Dauer, Puffer, Preis und Buchungsart anlegen

## Integration eigener Plugins

```php
// In Ihrem Plugin:
CMS\Hooks::addAction('booking_register_providers', function () {
    CMS_Booking_Integration::register_provider_type('mein-plugin', [
        'label'          => 'Mein Typ',
        'icon'           => '🔧',
        'source_table'   => 'meine_tabelle',
        'name_column'    => 'name',
        'email_column'   => 'email',
        'user_id_column' => 'user_id',
        'single_route'   => '/mein-bereich/{slug}',
        'contact_template' => 'booking-simple',
    ]);
});
```

## Routen

| Route | Methode | Beschreibung |
|---|---|---|
| `/booking/{provider-slug}` | GET | Provider-Übersicht mit Service-Liste |
| `/booking/{provider-slug}/{service-slug}` | GET/POST | Buchungsformular |
| `/booking/confirm/{booking-id}` | GET | Bestätigungsseite |
| `/booking/ical/{booking-id}` | GET | iCal-Download |
| `/api/booking/slots/{provider-id}/{date}` | GET | Verfügbare Zeitfenster (JSON) |

## Weitere Dokumentation

[DOC/README.md](DOC/README.md) · [DOC/DATABASE.md](DOC/DATABASE.md) · [DOC/HOOKS.md](DOC/HOOKS.md) · [DOC/API.md](DOC/API.md) · [CHANGELOG.md](CHANGELOG.md)

## Lizenz

Copyright © 2025 365 Network. Alle Rechte vorbehalten.
