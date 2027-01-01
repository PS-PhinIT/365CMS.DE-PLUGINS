<?php
/**
 * Sprache der öffentlichen Seiten: feste Texte der Oberfläche in Deutsch und Englisch.
 *
 * Inhalte (Beschreibungen, Namen) bleiben, wie sie gepflegt sind. Texte aus den Einstellungen werden nur übersetzt,
 * solange sie dem mitgelieferten deutschen Standardtext entsprechen; eigene Texte erscheinen unverändert.
 *
 * @package CMS_365NETEvents
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_365NET_Events_I18n
{
    /** @var array<string, string> */
    private const EN = [
        'Zurück' => 'Back',
        'Weiter' => 'Next',
        'Suchen' => 'Search',
        'Zurücksetzen' => 'Reset',
        'Mehr Infos …' => 'More info …',
        'Header-Aktionen' => 'Header actions',
        'Kontakt' => 'Contact',
        'Zur Website' => 'Visit website',
        'Hinweis' => 'Note',
        'Keine Details hinterlegt' => 'No details available',
        'Ort' => 'Location',
        'Land' => 'Country',
        'Position' => 'Position',
        'Firma' => 'Company',
        'Verfügbarkeit' => 'Availability',
        'Auszeichnung' => 'Award',
        '365CMS-Verknüpfung' => 'Related profiles',
        'Deutsch' => 'German',
        'Englisch' => 'English',
        'Deutschland' => 'Germany',
        'Österreich' => 'Austria',
        'Schweiz' => 'Switzerland',
        'Kuratiertes Event- und Speaker-Verzeichnis für IT, Cloud, Security, AI und digitale Transformation.' => 'Curated directory of events and speakers for IT, cloud, security, AI and digital transformation.',
        'Events & Messen 2026' => 'Events & Trade Fairs 2026',
        'Events & Messen' => 'Events & Trade Fairs',
        'Event, Ort, Thema oder Veranstalter suchen …' => 'Search event, location, topic or organizer …',
        'Vergangene Events anzeigen' => 'Show past events',
        'Zurück zu zukünftigen Events' => 'Back to upcoming events',
        'Es wurden keine zukünftigen Events gefunden.' => 'No upcoming events found.',
        'Keine vergangenen Events gefunden.' => 'No past events found.',
        'Event-Speaker' => 'Event Speakers',
        'Personen, Expertengruppen und Organisationen aus dem Event-Datensatz.' => 'People, expert groups and organizations from the event directory.',
        'Echte Personen mit Bühne, Erfahrung und starken Themen aus dem Event-Datensatz.' => 'People with stage experience and strong topics from the event directory.',
        'Speaker, Thema oder Tag suchen …' => 'Search speaker, topic or tag …',
        'Speaker & Themen' => 'Speakers & Topics',
        'Für dieses Event sind noch keine Speaker verknüpft.' => 'No speakers have been added to this event yet.',
        'Registrieren' => 'Register',
        'Website öffnen' => 'Open website',
        'Noch keine öffentlichen Events verknüpft.' => 'No public events linked yet.',
        'Events suchen' => 'Search events',
        'Speaker durchsuchen' => 'Search speakers',
        'Event öffnen: ' => 'Open event: ',
        'Termin offen' => 'Date to be announced',
        'Event-Seiten' => 'Event pages',
        'Speaker-Seiten' => 'Speaker pages',
        'Es wurden keine Speaker gefunden.' => 'No speakers found.',
        'Speakerprofil' => 'Speaker profile',
        'Themenbild' => 'Topic image',
        'Kein Bild hinterlegt' => 'No image available',
        'Auszeichnungen' => 'Awards',
        'Eventdatum' => 'Event date',
        'Adresse' => 'Address',
        'Venue' => 'Venue',
        'Straße' => 'Street',
        'PLZ' => 'Postal code',
        'Datum' => 'Date',
        'Uhrzeit' => 'Time',
        'Format' => 'Format',
        'Durchführung' => 'Attendance',
        'Veranstalter' => 'Organizer',
        'Level' => 'Level',
        'Sprache' => 'Language',
        'Kosten' => 'Cost',
        'Frühbucher bis' => 'Early bird until',
        'Kapazität' => 'Capacity',
        'Personen' => 'people',
        'Sponsoren / Partner' => 'Sponsors / partners',
        'Barrierefreiheit' => 'Accessibility',
        'ab ' => 'from ',
        'bis ' => 'up to ',
        'Organisation' => 'Organization',
        'Thema' => 'Topic',
        'Typ' => 'Type',
        'Spezialisierung' => 'Specialization',
        'Sprachen' => 'Languages',
        'Formate' => 'Formats',
        'Preisklasse' => 'Price range',
        'Kostenfrei' => 'Free',
        'Kostenpflichtig' => 'Paid',
        'Auf Einladung' => 'By invitation',
        'Auf Anfrage' => 'On request',
        'Sponsorenfinanziert' => 'Sponsored',
        'Vor Ort' => 'On site',
        'Online' => 'Online',
        'Hybrid' => 'Hybrid',
        'Event nicht gefunden.' => 'Event not found.',
        'Speaker nicht gefunden.' => 'Speaker not found.',
        'Eventseite nicht gefunden.' => 'Event page not found.',
        'Speakerseite nicht gefunden.' => 'Speaker page not found.',
        'DATUM' => 'DATE',
        'MÄR' => 'MAR',
        'MAI' => 'MAY',
        'OKT' => 'OCT',
        'DEZ' => 'DEC',
        'Einsteiger' => 'Beginner',
        'Fortgeschritten' => 'Intermediate',
        'Experte' => 'Expert',
        'Unabhängig' => 'Independent',
        'Firmenevent' => 'Corporate event',
        'Branchenspezifisch' => 'Industry-specific',
        'Forschung' => 'Research',
        'Einladung' => 'By invitation',
        'Konferenz' => 'Conference',
        'Messe' => 'Trade fair',
        'Kongress' => 'Congress',
        'Konferenz & Messe' => 'Conference & trade fair',
        'Kongress & Messe' => 'Congress & trade fair',
        'Konferenz & Workshops' => 'Conference & workshops',
        'Kongress & Workshops' => 'Congress & workshops',
    ];

    public static function language(): string
    {
        return function_exists('cms_plugin_public_language') && cms_plugin_public_language() === 'en' ? 'en' : 'de';
    }

    /** Text der Oberfläche in der Sprache der Seite; unbekannte Texte bleiben unverändert. */
    public static function text(string $german): string
    {
        return self::language() === 'en' ? (self::EN[$german] ?? $german) : $german;
    }

    /** Sprachteil eines Pfads ohne führenden Schrägstrich: '' oder z. B. `en/` (auch `fr/`). */
    public static function pathPrefix(): string
    {
        $locale = function_exists('cms_plugin_public_content_locale') ? cms_plugin_public_content_locale() : self::language();

        return $locale !== 'de' ? $locale . '/' : '';
    }

    /** Basisadresse für Links der öffentlichen Seiten: bleibt in der aktuellen Sprache. */
    public static function baseUrl(): string
    {
        return rtrim(rtrim((string) SITE_URL, '/') . '/' . self::pathPrefix(), '/');
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function settings(array $settings): array
    {
        return array_map(static fn (mixed $value): mixed => is_string($value) ? self::text($value) : $value, $settings);
    }
}
