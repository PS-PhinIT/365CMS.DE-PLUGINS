<?php
/**
 * Sprache der öffentlichen Seiten: feste Texte der Oberfläche in Deutsch und Englisch.
 *
 * Inhalte (Beschreibungen, Namen) bleiben, wie sie gepflegt sind. Texte aus den Einstellungen werden nur übersetzt,
 * solange sie dem mitgelieferten deutschen Standardtext entsprechen; eigene Texte erscheinen unverändert.
 *
 * @package CMS_365NET_ExpertsAndCompanie
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_365NET_Experts_And_Companie_I18n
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
        'Echte Profile mit Skills, Verfügbarkeit und direkten Verknüpfungen zu Company & Speaker.' => 'Real profiles with skills, availability and direct links to companies and speakers.',
        'Name, Firma, Position, Skills …' => 'Name, company, position, skills …',
        'Partner, Organisationen und Unternehmen mit direkten Verknüpfungen zu Experts und Speakern.' => 'Partners, organizations and companies with direct links to experts and speakers.',
        'Experts & Companie' => 'Experts & Companies',
        'Gemeinsame Übersicht im Event-&-Speaker-Stil: Experten in Orange, Firmen in Grün. Datenquelle ist vollständig die integrierte Plugin-Datenbank.' => 'One overview of experts and companies: experts in orange, companies in green.',
        'Name, Branche, Beschreibung …' => 'Name, industry, description …',
        'Companies Suche' => 'Company search',
        'Companies suchen' => 'Search companies',
        'Experts Suche' => 'Expert search',
        'Experts suchen' => 'Search experts',
        'Experts and Companies Suche' => 'Expert and company search',
        'Stadt …' => 'City …',
        'Stadt' => 'City',
        'Keine Companies für den aktuellen Filter gefunden.' => 'No companies match the current filter.',
        'Keine Experts für den aktuellen Filter gefunden.' => 'No experts match the current filter.',
        'Keine Firmen für den aktuellen Filter gefunden.' => 'No companies match the current filter.',
        'Verknüpfungen' => 'links',
        'Companies-Seiten' => 'Company pages',
        'Experts-Seiten' => 'Expert pages',
        'Name, Firma, Branche, Position …' => 'Name, company, industry, position …',
        'Suche nach Name, Firma, Branche oder Position' => 'Search by name, company, industry or position',
        'Typ wählen' => 'Choose type',
        'Alle' => 'All',
        'Nur Experts' => 'Experts only',
        'Nur Companies' => 'Companies only',
        'Treffer' => 'results',
        'Alle Experts anzeigen' => 'Show all experts',
        'Alle Firmen anzeigen' => 'Show all companies',
        'Profil öffnen' => 'Open profile',
        'Company öffnen' => 'Open company',
        'Kein Profil verfügbar' => 'No profile available',
        'Firmen' => 'Companies',
        'Firma nicht hinterlegt' => 'Company not specified',
        'Unternehmen' => 'Company',
        'Top-Partner' => 'Top partner',
        'Branche' => 'Industry',
        'Größe' => 'Size',
        'Mitarbeitende' => 'Employees',
        'Gegründet' => 'Founded',
        'Mutterfirma' => 'Parent company',
        'Companyprofil' => 'Company profile',
        'E-Mail' => 'Email',
        'Telefon' => 'Phone',
        'Direkt verknüpft' => 'Directly linked',
        'Expert:innen' => 'Experts',
        'Expertprofil' => 'Expert profile',
        'Skills' => 'Skills',
        'Tech' => 'Tech',
        'Soft Skills' => 'Soft skills',
        'Erfahrung' => 'Experience',
        'Jahr' => 'year',
        'Jahre' => 'years',
        'Zertifizierungen' => 'Certifications',
        'Expert nicht gefunden.' => 'Expert not found.',
        'Company nicht gefunden.' => 'Company not found.',
        'Nicht gefunden' => 'Not found',
        'Die Daten sind derzeit nicht verfügbar.' => 'The data is currently unavailable.',
        'Derzeit nicht verfügbar' => 'Currently unavailable',
        'Verfügbar' => 'Available',
        'Großunternehmen' => 'Enterprise',
        'Mittelstand' => 'Mid-market',
        'Kleinunternehmen' => 'Small business',
    ];

    /** Gespeicherte Kennwörter des Datenbestands, die Besucher als Text sehen. */
    private const CODES = [
        'available' => 'Verfügbar',
        'enterprise' => 'Großunternehmen',
        'mid-market' => 'Mittelstand',
        'small' => 'Kleinunternehmen',
    ];

    /** Gepflegter Wert als Text; eigene Angaben bleiben unverändert. */
    public static function value(string $value): string
    {
        return self::text(self::CODES[$value] ?? $value);
    }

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
