<?php
/**
 * Datenbank- und Seed-Manager für 365NET Experts & Companie.
 *
 * @package CMS_365NET_ExpertsAndCompanie
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

if (class_exists('CMS_365NET_Experts_And_Companie_Database', false)) {
    return;
}

final class CMS_365NET_Experts_And_Companie_Database
{
    private static ?self $instance = null;

    public const SCHEMA_VERSION = '2.2.0';

    /** Core-Option mit der installierten Schema-Version (Autoload, keine Abfrage je Anfrage). */
    public const SCHEMA_OPTION = 'cms_365netexpertsandcompanie_db_version';

    /** Autoload-Option: Hauptmenü-Link an ('1') oder aus ('0'); erspart die Einstellungsabfrage auf jeder Seite. */
    private const NAV_OPTION = 'cms_365netexpertsandcompanie_nav_link';

    /** Option des Plugins „Events & Speaker“ mit dessen Schema-Version ('' = Tabellen nicht angelegt). */
    private const EVENTS_SCHEMA_OPTION = 'cms_365neteventsandspeaker_db_version';

    private const TABLE_EXPERTS = '365net_excomp_experts';
    private const TABLE_COMPANIES = '365net_excomp_companies';
    private const TABLE_SETTINGS = '365net_excomp_settings';
    private const TABLE_SPEAKERS = '365net_event_speakers';

    /** Zeile der Einstellungstabelle: alle je eingespielten Seed-Schlüssel (JSON); gelöschte Seeds bleiben so gelöscht. */
    private const SEED_KEYS_SETTING = 'known_seed_keys';

    /** @var array<string, array<int, string>> */
    private array $tableColumnsCache = [];

    /** @var array<string, bool> */
    private array $tableExistsCache = [];

    /** true während der Migration: Spalten aus der Datenbank lesen statt aus den Konstanten. */
    private bool $migrating = false;

    /** @var list<string> Felder, deren neuer Wert beim letzten Teil-Update ungültig war (alter Wert blieb) */
    private array $ignoredFields = [];

    /** @var array<string, string>|null Einstellungen je Anfrage (eine Abfrage) */
    private ?array $settingsCache = null;

    /** Spalten der Experts-Tabelle (Formular, Detailseite, Export) – explizite Spaltenliste. */
    private const EXPERT_COLUMNS = [
        'id', 'seed_key', 'first_name', 'last_name', 'email', 'company', 'position', 'biography', 'biography_json',
        'photo_url', 'website', 'city', 'location_city', 'country', 'availability', 'experience_years',
        'hourly_rate', 'daily_rate', 'skills_general', 'skills_tech', 'skills_soft', 'awards', 'certifications',
        'linked_company_id', 'linked_speaker_id', 'status', 'created_at', 'updated_at',
    ];

    /** Spalten der Companies-Tabelle (Formular, Detailseite, Export) – explizite Spaltenliste. */
    private const COMPANY_COLUMNS = [
        'id', 'seed_key', 'name', 'email', 'phone', 'industry', 'company_size', 'description', 'description_json',
        'logo_url', 'website', 'city', 'location_city', 'zip', 'country', 'founded_year', 'employee_count',
        'parent_company_id', 'linked_expert_id', 'linked_speaker_id', 'is_partner', 'is_top_partner', 'is_sponsor',
        'status', 'created_at', 'updated_at',
    ];

    /** Von diesem Plugin gelesene/geschriebene Spalten der Speaker-Tabelle (Plugin „Events & Speaker“). */
    private const SPEAKER_COLUMNS = ['id', 'display_name', 'slug', 'topic', 'status', 'linked_expert_id', 'linked_company_id'];

    /** Felder mit Formatprüfung → Feld, das bei ungültiger Eingabe mit stehen bleibt. */
    private const VALIDATED_FIELDS = [
        'email' => null, 'website' => null, 'photo_url' => null, 'logo_url' => null, 'experience_years' => null, 'hourly_rate' => null,
        'daily_rate' => null, 'founded_year' => null, 'employee_count' => null, 'biography_json' => 'biography', 'description_json' => 'description',
    ];

    /** Einstellungen, die nur intern gepflegt werden (nicht über das Einstellungsformular). */
    private const INTERNAL_SETTINGS = ['schema_version'];

    /** Einstellungen mit CSS-Längenwert (Design-Variablen der Publicseiten). */
    public const CSS_LENGTH_SETTINGS = [
        'layout_content_max_width', 'layout_content_max_width_fallback', 'layout_page_padding_top', 'layout_page_padding_bottom', 'layout_grid_gap',
        'layout_grid_gap_x', 'layout_grid_gap_y', 'layout_section_gap', 'style_radius_card', 'style_radius_button',
        'style_radius_surface', 'style_radius_hero',
    ];

    /** Einstellungen mit CSS-Farbwert (Design-Variablen der Publicseiten). */
    public const CSS_COLOR_SETTINGS = [
        'color_bg', 'color_text', 'color_primary', 'color_hero_start', 'color_hero_end', 'color_expert_accent',
        'color_company_accent', 'color_card_bg', 'color_border',
    ];

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {}

    /**
     * Tabellen anlegen/anheben, Seeds einspielen, Speaker-Verknüpfungen abgleichen.
     * Wird nur bei der Aktivierung, bei einem Wechsel der Schema-Version oder über „Seed neu einspielen“ ausgeführt.
     */
    public function ensureSchema(bool $forceSeed = false): void
    {
        $this->migrating = true;
        try {
            $this->tableExistsCache = [];
            $this->tableColumnsCache = [];
            $this->createFallbackTables();
            $this->tableExistsCache = [];
            $this->tableColumnsCache = [];
            $this->ensureIndexes();
            $previousVersion = $this->storedSchemaVersion() ?: self::storedOption(self::SCHEMA_OPTION);
            $this->seedDefaults($forceSeed, $previousVersion !== '');
            $this->syncExistingSpeakerLinks();
            // 2.1.0: Die Content-Breite folgt standardmäßig dem Theme. Der bisherige Standard 1160px wird beim Update von
            // einer älteren Version einmalig geleert; später bewusst gesetzte Werte (auch 1160px) bleiben erhalten.
            if (version_compare($previousVersion, '2.1.0', '<') && ($this->getSettings()['layout_content_max_width'] ?? '') === '1160px') {
                $this->saveSetting('layout_content_max_width', '');
            }
            $this->saveSetting('schema_version', self::SCHEMA_VERSION);
            self::storeOption(self::NAV_OPTION, ($this->getSettings()['show_nav_link'] ?? '0') === '1' ? '1' : '0');
            self::storeOption(self::SCHEMA_OPTION, self::SCHEMA_VERSION);
        } finally {
            $this->migrating = false;
            $this->tableColumnsCache = [];
        }
    }

    /** true, wenn Tabellen fehlen oder die gespeicherte Schema-Version nicht passt (eine gebündelte Abfrage je Anfrage). */
    public function needsSchemaUpgrade(): bool
    {
        if (self::storedOption(self::SCHEMA_OPTION) === self::SCHEMA_VERSION) {
            return false;
        }
        $current = ($this->getSettings()['schema_version'] ?? '') === self::SCHEMA_VERSION;
        if ($current) {
            // Bestehende Installationen (vor 2.0.1): Version einmalig in die Autoload-Option übernehmen.
            self::storeOption(self::SCHEMA_OPTION, self::SCHEMA_VERSION);
        }

        return !$current;
    }

    /** Wert aus den Autoload-Optionen des Cores (OptionStore, keine eigene Abfrage). */
    private static function storedOption(string $name): string
    {
        try {
            if (class_exists('CMS\\Services\\OptionStore')) {
                return (string) CMS\Services\OptionStore::getInstance()->get($name, '');
            }
        } catch (Throwable) {
        }

        return '';
    }

    private static function storeOption(string $name, string $value): void
    {
        try {
            if (function_exists('update_option')) {
                update_option($name, $value);
            }
        } catch (Throwable) {
        }
    }

    private static function deleteOptions(): void
    {
        try {
            $db = CMS\Database::instance();
            $db->prepare('DELETE FROM ' . $db->prefix() . 'settings WHERE option_name IN (?, ?)')->execute([self::SCHEMA_OPTION, self::NAV_OPTION]);
        } catch (Throwable) {
        }
    }

    /** Hauptmenü-Link eingeschaltet? Aus der Autoload-Option; ohne Option (vor der Migration) aus den Einstellungen. */
    public function isNavLinkEnabled(): bool
    {
        $stored = self::storedOption(self::NAV_OPTION);

        return $stored !== '' ? $stored === '1' : ($this->getSettings()['show_nav_link'] ?? '0') === '1';
    }

    /** Sind alle eigenen Tabellen vorhanden? Fragt information_schema, daher nur im Admin und bei Fehlern verwenden. */
    public function tablesPresent(): bool
    {
        foreach ([self::TABLE_EXPERTS, self::TABLE_COMPANIES, self::TABLE_SETTINGS] as $table) {
            if (!$this->tableExists($table)) {
                return false;
            }
        }

        return true;
    }

    /** Für das Admin-Dashboard: Tabellen und Seeds auf dem Stand dieses Plugins? */
    public function isSchemaCurrent(): bool
    {
        try {
            return !$this->needsSchemaUpgrade() && $this->tablesPresent();
        } catch (Throwable) {
            return false;
        }
    }

    /** Gespeicherte Schema-Version ('' = Tabellen fehlen bzw. noch nie angelegt). */
    public function storedSchemaVersion(): string
    {
        return (string) ($this->getSettings()['schema_version'] ?? '');
    }

    /** Uninstall: ausschließlich die eigenen Tabellen entfernen. */
    public function dropTables(): void
    {
        $db = CMS\Database::instance();
        $pdo = $db->getPdo();
        foreach ([self::TABLE_EXPERTS, self::TABLE_COMPANIES, self::TABLE_SETTINGS] as $table) {
            $pdo->exec('DROP TABLE IF EXISTS `' . $db->prefix() . $table . '`');
        }
        $this->releaseSpeakerLinks();
        self::deleteOptions();
        $this->settingsCache = null;
        $this->tableExistsCache = [];
        $this->tableColumnsCache = [];
    }

    /** Uninstall: Verweise in „Events & Speaker“ lösen, sonst zeigen sie nach einer Neuinstallation auf fremde Einträge. */
    private function releaseSpeakerLinks(): void
    {
        $db = CMS\Database::instance();
        foreach (['365net_event_speakers', '365net_events'] as $table) {
            try {
                if (!$this->tableExists($table)) {
                    continue;
                }
                foreach (array_intersect(['linked_expert_id', 'linked_company_id'], $this->getExistingColumns($table)) as $column) {
                    $db->prepare('UPDATE ' . $db->prefix() . $table . ' SET ' . $column . ' = NULL WHERE ' . $column . ' IS NOT NULL')->execute([]);
                }
            } catch (Throwable $e) {
                error_log('CMS 365NET Experts & Companies [uninstall links]: ' . $e->getMessage());
            }
        }
    }

    /** @return array{experts:string,companies:string} */
    public function getSourceTables(): array
    {
        return [
            'experts' => self::TABLE_EXPERTS,
            'companies' => self::TABLE_COMPANIES,
        ];
    }

    /** @return array{experts_seed_count:int,companies_seed_count:int} */
    public function getOverviewStats(): array
    {
        return [
            'experts_seed_count' => $this->countTableRows(self::TABLE_EXPERTS),
            'companies_seed_count' => $this->countTableRows(self::TABLE_COMPANIES),
        ];
    }

    /** @return array<string, string> */
    public function getSettings(): array
    {
        if ($this->settingsCache !== null) {
            return $this->settingsCache;
        }

        $defaults = self::defaultSettings();

        $db = CMS\Database::instance();
        // Vor der ersten Installation fehlt die Tabelle: Standardwerte ohne Abfrage (sonst protokolliert der Core einen SQL-Fehler).
        if (self::storedOption(self::SCHEMA_OPTION) === '' && !$this->tableExists(self::TABLE_SETTINGS)) {
            return $defaults;
        }
        try {
            $stmt = $db->prepare('SELECT setting_key, setting_value FROM ' . $db->prefix() . self::TABLE_SETTINGS . ' WHERE setting_key <> ?');
            $stmt->execute([self::SEED_KEYS_SETTING]);
            foreach ($stmt->fetchAll() ?: [] as $row) {
                if (!is_object($row) || !isset($row->setting_key)) {
                    continue;
                }

                $key = (string) ($row->setting_key ?? '');
                if ($key === '') {
                    continue;
                }

                $defaults[$key] = (string) ($row->setting_value ?? '');
            }
        } catch (Throwable) {
            // Tabelle fehlt (noch nicht angelegt): Standardwerte ohne schema_version → Migration läuft.
            return $defaults;
        }

        return $this->settingsCache = $defaults;
    }

    /** @return array<string, string> Standardwerte aller Einstellungen des Formulars */
    public static function defaultSettings(): array
    {
        return [
            'show_nav_link' => '0',
            'nav_label' => 'Experts & Companies',
            'experts_header_text_enabled' => '1',
            'experts_header_kicker_enabled' => '1',
            'experts_header_title_enabled' => '1',
            'experts_header_description_enabled' => '1',
            'experts_search_placeholder_enabled' => '1',
            'experts_archive_kicker' => '365 Network · Expert Directory',
            'experts_archive_title' => 'Experts',
            'experts_archive_description' => 'Echte Profile mit Skills, Verfügbarkeit und direkten Verknüpfungen zu Company & Speaker.',
            'experts_header_btn_1_text' => '',
            'experts_header_btn_1_url' => '',
            'experts_header_btn_2_text' => '',
            'experts_header_btn_2_url' => '',
            'experts_header_btn_3_text' => '',
            'experts_header_btn_3_url' => '',
            'experts_search_placeholder' => 'Name, Firma, Position, Skills …',
            'companies_header_text_enabled' => '1',
            'companies_header_kicker_enabled' => '1',
            'companies_header_title_enabled' => '1',
            'companies_header_description_enabled' => '1',
            'companies_search_placeholder_enabled' => '1',
            'companies_archive_kicker' => '365 Network · Company Directory',
            'companies_archive_title' => 'Companies',
            'companies_archive_description' => 'Partner, Organisationen und Unternehmen mit direkten Verknüpfungen zu Experts und Speakern.',
            'companies_header_btn_1_text' => '',
            'companies_header_btn_1_url' => '',
            'companies_header_btn_2_text' => '',
            'companies_header_btn_2_url' => '',
            'companies_header_btn_3_text' => '',
            'companies_header_btn_3_url' => '',
            'hub_header_text_enabled' => '1',
            'hub_archive_kicker' => '365 Network Hub',
            'hub_archive_title' => 'Experts & Companie',
            'hub_archive_description' => 'Gemeinsame Übersicht im Event-&-Speaker-Stil: Experten in Orange, Firmen in Grün. Datenquelle ist vollständig die integrierte Plugin-Datenbank.',
            'hub_header_btn_1_text' => '',
            'hub_header_btn_1_url' => '',
            'hub_header_btn_2_text' => '',
            'hub_header_btn_2_url' => '',
            'hub_header_btn_3_text' => '',
            'hub_header_btn_3_url' => '',
            'companies_search_placeholder' => 'Name, Branche, Beschreibung …',
            'search_button_label' => 'Suchen',
            'reset_button_label' => 'Zurücksetzen',
            'website_button_label' => 'Website',
            'layout_content_max_width' => '', // leer = Inhaltsbreite des Themes
            'layout_content_max_width_fallback' => '1160px', // nur wenn das Theme keine Inhaltsbreite liefert
            'layout_page_padding_top' => '24px',
            'layout_page_padding_bottom' => '40px',
            'layout_grid_gap' => '18px',
            'layout_grid_gap_x' => '18px',
            'layout_grid_gap_y' => '18px',
            'layout_section_gap' => '20px',
            'style_radius_card' => '2px',
            'style_radius_button' => '2px',
            'style_radius_surface' => '4px',
            'style_radius_hero' => '4px',
            'color_bg' => '#f8fafc',
            'color_text' => '#0f172a',
            'color_primary' => '#1d4ed8',
            'color_hero_start' => '#172554',
            'color_hero_end' => '#1e40af',
            'color_expert_accent' => '#f97316',
            'color_company_accent' => '#16a34a',
            'color_card_bg' => '#ffffff',
            'color_border' => '#e2e8f0',
        ];
    }

    /**
     * Einstellungsformular speichern. Nur bekannte Schlüssel; interne Werte (schema_version) bleiben unberührt,
     * Felder, die das Formular nicht sendet, behalten ihren Wert. CSS-Werte werden geprüft.
     *
     * @param array<string, mixed> $data
     * @return list<string> Beschriftungen ungültiger Design-Werte (wurden nicht übernommen)
     */
    public function saveSettings(array $data): array
    {
        $current = $this->getSettings();
        $booleanKeys = self::booleanSettingKeys();
        $rejected = [];

        foreach (array_keys(self::defaultSettings()) as $key) {
            if (in_array($key, self::INTERNAL_SETTINGS, true)) {
                continue;
            }

            if (in_array($key, $booleanKeys, true)) {
                $this->saveSetting($key, !empty($data[$key]) ? '1' : '0');
                continue;
            }

            if (!array_key_exists($key, $data) || !is_scalar($data[$key])) {
                continue;
            }

            $value = $this->cleanTextarea((string) $data[$key], 255);
            if (in_array($key, self::CSS_LENGTH_SETTINGS, true) || in_array($key, self::CSS_COLOR_SETTINGS, true)) {
                if ($value !== '' && self::sanitizeCssValue($key, $value) === '') {
                    $rejected[] = $key;
                    continue;
                }
            } elseif (str_ends_with($key, '_url') && $value !== '' && !self::isAllowedLinkUrl($value)) {
                $rejected[] = $key;
                continue;
            }

            if (($current[$key] ?? null) !== $value) {
                $this->saveSetting($key, $value);
            }
        }
        self::storeOption(self::NAV_OPTION, !empty($data['show_nav_link']) ? '1' : '0');

        return $rejected;
    }

    /** @return list<string> */
    public static function booleanSettingKeys(): array
    {
        return [
            'show_nav_link',
            'experts_header_text_enabled',
            'experts_header_kicker_enabled',
            'experts_header_title_enabled',
            'experts_header_description_enabled',
            'experts_search_placeholder_enabled',
            'companies_header_text_enabled',
            'companies_header_kicker_enabled',
            'companies_header_title_enabled',
            'companies_header_description_enabled',
            'companies_search_placeholder_enabled',
            'hub_header_text_enabled',
        ];
    }

    /**
     * CSS-Wert einer Design-Einstellung prüfen: Längen (px, rem, em, %, vw, vh, ch; 0) bzw. Farben (#hex, rgb/rgba,
     * hsl/hsla). Ungültig → ''. Verhindert CSS-Injektion über die Design-Variablen.
     */
    public static function sanitizeCssValue(string $key, string $value): string
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > 64) {
            return '';
        }

        if (in_array($key, self::CSS_LENGTH_SETTINGS, true)) {
            return preg_match('/^(?:0|\d{1,4}(?:\.\d{1,3})?(?:px|rem|em|%|vw|vh|ch))$/i', $value) === 1 ? strtolower($value) : '';
        }

        if (in_array($key, self::CSS_COLOR_SETTINGS, true)) {
            if (preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value) === 1) {
                return strtolower($value);
            }
            if (preg_match('/^(?:rgba?|hsla?)\(\s*[0-9.,%\s\/]+\)$/i', $value) === 1) {
                return strtolower($value);
            }
        }

        return '';
    }

    /** Header-Button-Ziele: relativer Pfad oder http(s)-URL. */
    public static function isAllowedLinkUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x20\x7F<>"]/', $url) === 1) {
            return false;
        }
        if (str_starts_with($url, '/')) {
            return !str_starts_with($url, '//');
        }

        return preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /** @return array<int, object> */
    public function getExpertsPublic(string $search = '', string $city = '', int $limit = 24, int $offset = 0): array
    {
        return $this->getExperts($search, $city, $limit, $offset, true);
    }

    /** @return array<int, object> */
    public function getExpertsAdmin(string $search = '', int $limit = 250, string $sort = 'az'): array
    {
        return $this->getExperts($search, '', $limit, 0, false, $sort);
    }

    public function countExpertsPublic(string $search = '', string $city = ''): int
    {
        return $this->countRows('experts', $search, $city, true);
    }

    /**
     * Admin-Liste mit Filter (search, status: ''|active|inactive, sort) und Seitenweise.
     *
     * @param array{search?:string,status?:string,sort?:string} $filter
     * @return array<int, object>
     */
    public function getExpertsAdminList(array $filter, int $limit, int $offset): array
    {
        return $this->getExperts((string) ($filter['search'] ?? ''), '', $limit, $offset, false, (string) ($filter['sort'] ?? 'az'), (string) ($filter['status'] ?? ''));
    }

    /** @param array{search?:string,status?:string} $filter */
    public function countExpertsAdmin(array $filter): int
    {
        return $this->countRows('experts', (string) ($filter['search'] ?? ''), '', false, (string) ($filter['status'] ?? ''));
    }

    /** @param array{search?:string,status?:string,sort?:string} $filter @return array<int, object> */
    public function getCompaniesAdminList(array $filter, int $limit, int $offset): array
    {
        return $this->getCompanies((string) ($filter['search'] ?? ''), '', $limit, $offset, false, (string) ($filter['sort'] ?? 'az'), (string) ($filter['status'] ?? ''));
    }

    /** @param array{search?:string,status?:string} $filter */
    public function countCompaniesAdmin(array $filter): int
    {
        return $this->countRows('companies', (string) ($filter['search'] ?? ''), '', false, (string) ($filter['status'] ?? ''));
    }

    /**
     * Anzahl je Status in einer Abfrage.
     *
     * @return array{total:int,active:int,inactive:int}
     */
    public function countByStatus(string $entity): array
    {
        $table = $this->resolveTable($entity);
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return ['total' => 0, 'active' => 0, 'inactive' => 0];
        }

        $db = CMS\Database::instance();
        if (!in_array('status', $columns, true)) {
            $total = $this->countTableRows($table);
            return ['total' => $total, 'active' => $total, 'inactive' => 0];
        }

        $stmt = $db->prepare('SELECT COUNT(*) AS total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS active FROM ' . $db->prefix() . $table);
        $stmt->execute(['active']);
        $row = $stmt->fetch();
        $total = max(0, (int) ($row->total ?? 0));
        $active = max(0, (int) ($row->active ?? 0));

        return ['total' => $total, 'active' => $active, 'inactive' => max(0, $total - $active)];
    }

    /** @return array<int, object> */
    public function getCompaniesPublic(string $search = '', string $city = '', int $limit = 24, int $offset = 0): array
    {
        return $this->getCompanies($search, $city, $limit, $offset, true);
    }

    /** @return array<int, object> */
    public function getCompaniesAdmin(string $search = '', int $limit = 250, string $sort = 'az'): array
    {
        return $this->getCompanies($search, '', $limit, 0, false, $sort);
    }

    public function countCompaniesPublic(string $search = '', string $city = ''): int
    {
        return $this->countRows('companies', $search, $city, true);
    }

    public function getExpertById(int $id): ?object
    {
        if ($id <= 0) {
            return null;
        }

        $table = $this->resolveTable('experts');
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return null;
        }
        $db = CMS\Database::instance();
        $stmt = $db->prepare('SELECT ' . $this->buildSelect($columns, self::EXPERT_COLUMNS) . ' FROM ' . $db->prefix() . $table . ' WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function getCompanyById(int $id): ?object
    {
        if ($id <= 0) {
            return null;
        }

        $table = $this->resolveTable('companies');
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return null;
        }
        $db = CMS\Database::instance();
        $stmt = $db->prepare('SELECT ' . $this->buildSelect($columns, self::COMPANY_COLUMNS) . ' FROM ' . $db->prefix() . $table . ' WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function getExpertPublicById(int $id): ?object
    {
        $expert = $this->getExpertById($id);
        if ($expert === null) {
            return null;
        }

        if (isset($expert->status) && (string) $expert->status !== 'active') {
            return null;
        }

        return $expert;
    }

    public function getCompanyPublicById(int $id): ?object
    {
        $company = $this->getCompanyById($id);
        if ($company === null) {
            return null;
        }

        if (isset($company->status) && (string) $company->status !== 'active') {
            return null;
        }

        return $company;
    }

    /** @return array<int, object> */
    public function getAvailableSpeakers(int $limit = 300): array
    {
        if (!$this->tableExists('365net_event_speakers')) {
            return [];
        }

        $columns = $this->getExistingColumns('365net_event_speakers');
        if ($columns === []) {
            return [];
        }

        $select = $this->buildSelect($columns, [
            'id',
            'display_name',
            'slug',
            'topic',
            'status',
            'linked_expert_id',
            'linked_company_id',
        ]);

        $db = CMS\Database::instance();
        $limit = max(1, min(500, $limit));
        $orderBy = in_array('status', $columns, true)
            ? "CASE WHEN status = 'published' THEN 0 WHEN status = 'active' THEN 1 ELSE 2 END, display_name ASC"
            : 'display_name ASC';
        $stmt = $db->prepare('SELECT ' . $select . ' FROM ' . $db->prefix() . '365net_event_speakers ORDER BY ' . $orderBy . ' LIMIT ' . $limit);
        $stmt->execute([]);

        return $stmt->fetchAll() ?: [];
    }

    public function getLinkedSpeaker(?int $speakerId): ?object
    {
        if (!$speakerId || !$this->tableExists('365net_event_speakers')) {
            return null;
        }

        $db = CMS\Database::instance();
        $stmt = $db->prepare('SELECT id, display_name, slug, topic, linked_expert_id, linked_company_id, status FROM ' . $db->prefix() . '365net_event_speakers WHERE id = ? LIMIT 1');
        $stmt->execute([$speakerId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Wie getLinkedSpeaker(), aber nur veröffentlichte Speaker (öffentliche Seiten). */
    public function getPublishedLinkedSpeaker(?int $speakerId): ?object
    {
        $row = self::eventsPluginActive() ? $this->getLinkedSpeaker($speakerId) : null;

        return $row !== null && $this->isPublicRow($row) ? $row : null;
    }

    /** Nur mit aktivem Plugin „Events & Speaker“ gibt es die Seiten /speakers/…, auf die öffentliche Links zeigen. */
    private static function eventsPluginActive(): bool
    {
        return defined('CMS_365NET_EVENTS_VERSION');
    }

    /** Öffentlich sichtbar: Speaker „published“, Experts/Companies „active“; Zeilen ohne Status gelten als sichtbar. */
    private function isPublicRow(object $row): bool
    {
        return !isset($row->status) || in_array((string) $row->status, ['published', 'active'], true);
    }

    /**
     * @param array<int|string, object> $rows
     * @return array<int|string, object>
     */
    private function publicRowsOnly(array $rows): array
    {
        return array_filter($rows, fn (mixed $row): bool => is_object($row) && $this->isPublicRow($row));
    }

    public function getSpeakerByLinkedExpert(int $expertId): ?object
    {
        if ($expertId <= 0 || !self::eventsPluginActive() || !$this->tableExists('365net_event_speakers')) {
            return null;
        }

        $columns = $this->getExistingColumns('365net_event_speakers');
        if (!in_array('linked_expert_id', $columns, true)) {
            return null;
        }

        $db = CMS\Database::instance();
        $stmt = $db->prepare('SELECT id, display_name, slug, topic, linked_expert_id, linked_company_id, status FROM ' . $db->prefix() . '365net_event_speakers WHERE linked_expert_id = ? AND status = \'published\' ORDER BY id ASC LIMIT 1');
        $stmt->execute([$expertId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return array<int, object> */
    public function getExpertsByLinkedCompany(int $companyId, int $limit = 4): array
    {
        if ($companyId <= 0) {
            return [];
        }

        $table = $this->resolveTable('experts');
        $columns = $this->getExistingColumns($table);
        if (!in_array('linked_company_id', $columns, true)) {
            return [];
        }

        $select = $this->buildSelect($columns, ['id', 'first_name', 'last_name', 'position', 'company', 'status']);
        $whereStatus = in_array('status', $columns, true) ? ' AND status = ?' : '';
        $params = [$companyId];
        if ($whereStatus !== '') {
            $params[] = 'active';
        }

        $db = CMS\Database::instance();
        $limit = max(1, min(20, $limit));
        $stmt = $db->prepare('SELECT ' . $select . ' FROM ' . $db->prefix() . $table . ' WHERE linked_company_id = ?' . $whereStatus . ' ORDER BY updated_at DESC, id DESC LIMIT ' . $limit);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, object> */
    public function getSpeakersByLinkedCompany(int $companyId, int $limit = 4): array
    {
        if ($companyId <= 0 || !self::eventsPluginActive() || !$this->tableExists('365net_event_speakers')) {
            return [];
        }

        $columns = $this->getExistingColumns('365net_event_speakers');
        if (!in_array('linked_company_id', $columns, true)) {
            return [];
        }

        $whereStatus = in_array('status', $columns, true) ? ' AND status = ?' : '';
        $params = [$companyId];
        if ($whereStatus !== '') {
            $params[] = 'published';
        }

        $db = CMS\Database::instance();
        $limit = max(1, min(20, $limit));
        $stmt = $db->prepare('SELECT id, display_name, slug, topic, linked_expert_id, linked_company_id, status FROM ' . $db->prefix() . '365net_event_speakers WHERE linked_company_id = ?' . $whereStatus . ' ORDER BY display_name ASC LIMIT ' . $limit);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Expert speichern. Fehlt eine Verknüpfung in $data (z. B. gesperrtes Auswahlfeld), bleibt sie unverändert.
     *
     * @param array<string, mixed> $data
     * @param list<string>|null $onlyFields nur diese Felder eines vorhandenen Eintrags ändern (CSV-Import); null = alle
     */
    public function saveExpert(array $data, ?array $onlyFields = null): int|false
    {
        $table = $this->resolveTable('experts');
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return false;
        }

        $id = max(0, (int) ($data['id'] ?? 0));
        $existing = $id > 0 ? $this->getExpertById($id) : null;
        if ($id > 0 && $existing === null) {
            return false; // inzwischen gelöscht: nicht als gespeichert melden
        }
        $previousCompanyId = $this->cleanPositiveInt($existing->linked_company_id ?? null);
        $previousSpeakerId = $this->cleanPositiveInt($existing->linked_speaker_id ?? null);
        $firstName = $this->cleanText((string) ($data['first_name'] ?? ''), 120);
        $lastName = $this->cleanText((string) ($data['last_name'] ?? ''), 120);
        if ($firstName === '' || $lastName === '') {
            return false;
        }

        $linkedCompanyId = array_key_exists('linked_company_id', $data) ? $this->cleanPositiveInt($data['linked_company_id']) : $previousCompanyId;
        if ($linkedCompanyId !== null && $this->getCompanyById($linkedCompanyId) === null) {
            $linkedCompanyId = null;
        }

        $linkedSpeakerId = $this->resolveSpeakerId($data, $previousSpeakerId);

        $biographyJson = $this->cleanEditorJson((string) ($data['biography_json'] ?? ''));
        // Text bleibt wie eingegeben, auch kurz oder leer; der Klartext folgt immer dem Editor-Inhalt.
        $biography = $biographyJson !== null
            ? $this->editorJsonToFallbackText($biographyJson, 10000)
            : $this->cleanLongText((string) ($data['biography'] ?? ''), 10000);

        $payload = [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $this->cleanEmail((string) ($data['email'] ?? '')),
            'company' => $this->cleanText((string) ($data['company'] ?? ''), 255),
            'position' => $this->cleanText((string) ($data['position'] ?? ''), 255),
            'biography' => $biography,
            'biography_json' => $biographyJson,
            'photo_url' => $this->cleanMediaUrl((string) ($data['photo_url'] ?? '')),
            'website' => $this->cleanUrl((string) ($data['website'] ?? '')),
            'city' => $this->cleanText((string) ($data['city'] ?? ''), 120),
            'location_city' => $this->cleanText((string) ($data['city'] ?? ''), 120),
            'country' => $this->cleanText((string) ($data['country'] ?? ''), 120),
            'availability' => $this->cleanText((string) ($data['availability'] ?? ''), 80),
            'experience_years' => $this->cleanInt($data['experience_years'] ?? null),
            'hourly_rate' => $this->cleanDecimal($data['hourly_rate'] ?? null),
            'daily_rate' => $this->cleanDecimal($data['daily_rate'] ?? null),
            'skills_general' => $this->cleanTextarea((string) ($data['skills_general'] ?? ''), 2000),
            'skills_tech' => $this->cleanTextarea((string) ($data['skills_tech'] ?? ''), 2000),
            'skills_soft' => $this->cleanTextarea((string) ($data['skills_soft'] ?? ''), 2000),
            'awards' => $this->cleanTextarea((string) ($data['awards'] ?? ''), 2000),
            'certifications' => $this->cleanTextarea((string) ($data['certifications'] ?? ''), 2000),
            'linked_company_id' => $linkedCompanyId,
            'linked_speaker_id' => $linkedSpeakerId,
            'status' => (string) ($data['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
        ];

        if ($linkedCompanyId !== null && trim((string) $payload['company']) === '') {
            $linkedCompany = $this->getCompanyById($linkedCompanyId);
            if ($linkedCompany !== null && trim((string) ($linkedCompany->name ?? '')) !== '') {
                $payload['company'] = $this->cleanText((string) $linkedCompany->name, 255);
            }
        }

        $payload = $this->filterPayloadByColumns($this->limitToFields($payload, $data, $id > 0 ? $onlyFields : null), $columns);
        if ($payload === []) {
            return $id > 0 ? $id : false;
        }
        if (!array_key_exists('linked_company_id', $payload)) {
            $linkedCompanyId = $previousCompanyId;
        }
        if (!array_key_exists('linked_speaker_id', $payload)) {
            $linkedSpeakerId = $previousSpeakerId;
        }

        $savedId = $this->saveRecord($table, $payload, $id);
        if ($savedId === false) {
            return false;
        }

        $this->releaseExpertFromOtherCompanies((int) $savedId, $linkedCompanyId, $previousCompanyId);
        $this->syncSpeakerLinkForExpert((int) $savedId, $linkedSpeakerId, $linkedCompanyId, $previousSpeakerId, $previousCompanyId);

        return $savedId;
    }

    /**
     * Company speichern; Parameter wie saveExpert().
     *
     * @param array<string, mixed> $data
     * @param list<string>|null $onlyFields
     */
    public function saveCompany(array $data, ?array $onlyFields = null): int|false
    {
        $table = $this->resolveTable('companies');
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return false;
        }

        $id = max(0, (int) ($data['id'] ?? 0));
        $existing = $id > 0 ? $this->getCompanyById($id) : null;
        if ($id > 0 && $existing === null) {
            return false; // inzwischen gelöscht: nicht als gespeichert melden
        }
        $previousExpertId = $this->cleanPositiveInt($existing->linked_expert_id ?? null);
        $previousSpeakerId = $this->cleanPositiveInt($existing->linked_speaker_id ?? null);
        $name = $this->cleanText((string) ($data['name'] ?? ''), 255);
        if ($name === '') {
            return false;
        }

        $linkedExpertId = array_key_exists('linked_expert_id', $data) ? $this->cleanPositiveInt($data['linked_expert_id']) : $previousExpertId;
        if ($linkedExpertId !== null && $this->getExpertById($linkedExpertId) === null) {
            $linkedExpertId = null;
        }

        $linkedSpeakerId = $this->resolveSpeakerId($data, $previousSpeakerId);

        $descriptionJson = $this->cleanEditorJson((string) ($data['description_json'] ?? ''));
        // Text bleibt wie eingegeben, auch kurz oder leer; der Klartext folgt immer dem Editor-Inhalt.
        $description = $descriptionJson !== null
            ? $this->editorJsonToFallbackText($descriptionJson, 12000)
            : $this->cleanLongText((string) ($data['description'] ?? ''), 12000);

        $payload = [
            'name' => $name,
            'email' => $this->cleanEmail((string) ($data['email'] ?? '')),
            'phone' => $this->cleanText((string) ($data['phone'] ?? ''), 80),
            'industry' => $this->cleanText((string) ($data['industry'] ?? ''), 255),
            'company_size' => $this->cleanText((string) ($data['company_size'] ?? ''), 120),
            'description' => $description,
            'description_json' => $descriptionJson,
            'logo_url' => $this->cleanMediaUrl((string) ($data['logo_url'] ?? '')),
            'website' => $this->cleanUrl((string) ($data['website'] ?? '')),
            'city' => $this->cleanText((string) ($data['city'] ?? ''), 120),
            'location_city' => $this->cleanText((string) ($data['city'] ?? ''), 120),
            'zip' => $this->cleanText((string) ($data['zip'] ?? ''), 20),
            'country' => $this->cleanText((string) ($data['country'] ?? ''), 120),
            'founded_year' => $this->cleanInt($data['founded_year'] ?? null),
            'employee_count' => $this->cleanInt($data['employee_count'] ?? null),
            'parent_company_id' => null,
            'linked_expert_id' => $linkedExpertId,
            'linked_speaker_id' => $linkedSpeakerId,
            'is_partner' => !empty($data['is_partner']) ? 1 : 0,
            'is_top_partner' => !empty($data['is_top_partner']) ? 1 : 0,
            'is_sponsor' => !empty($data['is_sponsor']) ? 1 : 0,
            'status' => (string) ($data['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
        ];

        $parentCompanyId = $this->cleanPositiveInt(array_key_exists('parent_company_id', $data) ? $data['parent_company_id'] : ($existing->parent_company_id ?? null));
        if ($parentCompanyId !== null) {
            if ($id > 0 && $parentCompanyId === $id) {
                $parentCompanyId = null;
            } elseif ($this->getCompanyById($parentCompanyId) === null) {
                $parentCompanyId = null;
            }
        }
        $payload['parent_company_id'] = $parentCompanyId;

        $payload = $this->filterPayloadByColumns($this->limitToFields($payload, $data, $id > 0 ? $onlyFields : null), $columns);
        if ($payload === []) {
            return $id > 0 ? $id : false;
        }
        if (!array_key_exists('linked_expert_id', $payload)) {
            $linkedExpertId = $previousExpertId;
        }
        if (!array_key_exists('linked_speaker_id', $payload)) {
            $linkedSpeakerId = $previousSpeakerId;
        }

        $savedId = $this->saveRecord($table, $payload, $id);
        if ($savedId === false) {
            return false;
        }

        $this->syncExpertLinkForCompany((int) $savedId, $linkedExpertId, $previousExpertId);
        $this->syncSpeakerLinkForCompany((int) $savedId, $linkedSpeakerId, $linkedExpertId, $previousSpeakerId, $previousExpertId);

        return $savedId;
    }

    /**
     * Speaker-ID aus den Formular-/Importdaten. Ohne Angabe oder ohne Speaker-Tabelle (Events & Speaker entfernt)
     * bleibt die bisherige Verknüpfung stehen.
     *
     * @param array<string, mixed> $data
     */
    private function resolveSpeakerId(array $data, ?int $previousSpeakerId): ?int
    {
        if (!array_key_exists('linked_speaker_id', $data)) {
            return $previousSpeakerId;
        }
        $speakerId = $this->cleanPositiveInt($data['linked_speaker_id']);
        if ($speakerId === null || ($speakerId === $previousSpeakerId && !$this->tableExists(self::TABLE_SPEAKERS))) {
            return $speakerId;
        }

        return $this->getLinkedSpeaker($speakerId) !== null ? $speakerId : null;
    }

    /**
     * Payload auf die angegebenen Felder beschränken. Ist ein angegebener Wert ungültig (unbekannte ID, fehlerhafte
     * Adresse), bleibt der bisherige stehen; das Feld steht danach in ignoredFields().
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $data
     * @param list<string>|null $onlyFields
     * @return array<string, mixed>
     */
    private function limitToFields(array $payload, array $data, ?array $onlyFields): array
    {
        $this->ignoredFields = [];
        if ($onlyFields === null) {
            // Formular und neue Einträge: ungültige Eingaben melden; bei vorhandenen bleibt der bisherige Wert stehen.
            foreach (self::VALIDATED_FIELDS as $field => $companion) {
                if (!array_key_exists($field, $payload) || !in_array($payload[$field], [null, ''], true) || trim((string) ($data[$field] ?? '')) === '') {
                    continue;
                }
                $this->ignoredFields[] = $field;
                if ((int) ($data['id'] ?? 0) > 0) {
                    unset($payload[$field]);
                    if ($companion !== null) {
                        unset($payload[$companion]);
                    }
                }
            }

            return $payload;
        }

        $limited = [];
        $companions = ['city' => 'location_city', 'biography' => 'biography_json', 'description' => 'description_json'];
        foreach ($onlyFields as $field) {
            if (!array_key_exists($field, $payload)) {
                continue;
            }
            if (in_array($payload[$field], [null, ''], true) && trim((string) ($data[$field] ?? '')) !== '') {
                $this->ignoredFields[] = $field;
                continue;
            }
            $limited[$field] = $payload[$field];
            if (isset($companions[$field])) {
                $limited[$companions[$field]] = $payload[$companions[$field]];
            }
        }

        return $limited;
    }

    /** @return list<string> Felder, deren Wert beim letzten Speichern ungültig war und nicht übernommen wurde */
    public function ignoredFields(): array
    {
        return $this->ignoredFields;
    }

    /* ---------------------------------------------------------------------
     * Batch-Abfragen für die Archive (statt N+1-Abfragen je Karte)
     * ------------------------------------------------------------------- */

    /**
     * @param array<int, int> $ids
     * @return array<int, object> id → Company (Kurzfassung für Karten)
     */
    public function getCompaniesByIds(array $ids): array
    {
        return $this->publicRowsOnly($this->fetchByIds(self::TABLE_COMPANIES, $ids, ['id', 'name', 'logo_url', 'website', 'industry', 'location_city', 'city', 'is_partner', 'is_top_partner', 'is_sponsor', 'linked_speaker_id', 'status']));
    }

    /**
     * @param array<int, int> $ids
     * @return array<int, object> id → Expert (Kurzfassung für Karten)
     */
    public function getExpertsByIds(array $ids): array
    {
        return $this->publicRowsOnly($this->fetchByIds(self::TABLE_EXPERTS, $ids, ['id', 'first_name', 'last_name', 'position', 'company', 'photo_url', 'linked_company_id', 'linked_speaker_id', 'status']));
    }

    /**
     * @param array<int, int> $ids
     * @return array<int, object> id → Speaker
     */
    public function getSpeakersByIds(array $ids): array
    {
        if (!self::eventsPluginActive() || !$this->tableExists('365net_event_speakers')) {
            return [];
        }

        return $this->publicRowsOnly($this->fetchByIds('365net_event_speakers', $ids, ['id', 'display_name', 'slug', 'topic', 'linked_expert_id', 'linked_company_id', 'status']));
    }

    /**
     * Erster Speaker je verknüpftem Expert (wie getSpeakerByLinkedExpert()).
     *
     * @param array<int, int> $expertIds
     * @return array<int, object> expertId → Speaker
     */
    public function getSpeakersByLinkedExpertIds(array $expertIds): array
    {
        $expertIds = $this->positiveIds($expertIds);
        if ($expertIds === [] || !self::eventsPluginActive() || !$this->tableExists('365net_event_speakers')) {
            return [];
        }
        $columns = $this->getExistingColumns('365net_event_speakers');
        if (!in_array('linked_expert_id', $columns, true)) {
            return [];
        }

        $db = CMS\Database::instance();
        $select = $this->buildSelect($columns, ['id', 'display_name', 'slug', 'topic', 'linked_expert_id', 'linked_company_id', 'status']);
        $stmt = $db->prepare('SELECT ' . $select . ' FROM ' . $db->prefix() . '365net_event_speakers WHERE linked_expert_id IN (' . $this->placeholders($expertIds) . ') ORDER BY id ASC');
        $stmt->execute($expertIds);
        $map = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $key = (int) ($row->linked_expert_id ?? 0);
            if ($key > 0 && !isset($map[$key]) && $this->isPublicRow($row)) {
                $map[$key] = $row;
            }
        }

        return $map;
    }

    /**
     * Aktive Experts je Company (wie getExpertsByLinkedCompany(), neueste zuerst).
     *
     * @param array<int, int> $companyIds
     * @return array<int, array<int, object>> companyId → Experts
     */
    public function getExpertsByLinkedCompanyIds(array $companyIds, int $perCompany = 3): array
    {
        $companyIds = $this->positiveIds($companyIds);
        $columns = $this->getExistingColumns(self::TABLE_EXPERTS);
        if ($companyIds === [] || !in_array('linked_company_id', $columns, true)) {
            return [];
        }

        $params = $companyIds;
        $whereStatus = '';
        if (in_array('status', $columns, true)) {
            $whereStatus = ' AND status = ?';
            $params[] = 'active';
        }
        $order = in_array('updated_at', $columns, true) ? 'updated_at DESC, id DESC' : 'id DESC';
        $db = CMS\Database::instance();
        $select = $this->buildSelect($columns, ['id', 'first_name', 'last_name', 'position', 'company', 'linked_company_id', 'status']);
        $stmt = $db->prepare('SELECT ' . $select . ' FROM ' . $db->prefix() . self::TABLE_EXPERTS . ' WHERE linked_company_id IN (' . $this->placeholders($companyIds) . ')' . $whereStatus . ' ORDER BY ' . $order);
        $stmt->execute($params);

        return $this->groupLimited($stmt->fetchAll() ?: [], 'linked_company_id', max(1, min(20, $perCompany)));
    }

    /**
     * Veröffentlichte Speaker je Company (wie getSpeakersByLinkedCompany(), alphabetisch).
     *
     * @param array<int, int> $companyIds
     * @return array<int, array<int, object>> companyId → Speaker
     */
    public function getSpeakersByLinkedCompanyIds(array $companyIds, int $perCompany = 3): array
    {
        $companyIds = $this->positiveIds($companyIds);
        if ($companyIds === [] || !self::eventsPluginActive() || !$this->tableExists('365net_event_speakers')) {
            return [];
        }
        $columns = $this->getExistingColumns('365net_event_speakers');
        if (!in_array('linked_company_id', $columns, true)) {
            return [];
        }

        $params = $companyIds;
        $whereStatus = '';
        if (in_array('status', $columns, true)) {
            $whereStatus = ' AND status = ?';
            $params[] = 'published';
        }
        $db = CMS\Database::instance();
        $select = $this->buildSelect($columns, ['id', 'display_name', 'slug', 'topic', 'linked_expert_id', 'linked_company_id', 'status']);
        $stmt = $db->prepare('SELECT ' . $select . ' FROM ' . $db->prefix() . '365net_event_speakers WHERE linked_company_id IN (' . $this->placeholders($companyIds) . ')' . $whereStatus . ' ORDER BY display_name ASC');
        $stmt->execute($params);

        return $this->groupLimited($stmt->fetchAll() ?: [], 'linked_company_id', max(1, min(20, $perCompany)));
    }

    /**
     * @param array<int, mixed> $ids
     * @param list<string> $wanted
     * @return array<int, object>
     */
    private function fetchByIds(string $table, array $ids, array $wanted): array
    {
        $ids = $this->positiveIds($ids);
        if ($ids === []) {
            return [];
        }
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return [];
        }

        $db = CMS\Database::instance();
        $stmt = $db->prepare('SELECT ' . $this->buildSelect($columns, $wanted) . ' FROM ' . $db->prefix() . $table . ' WHERE id IN (' . $this->placeholders($ids) . ')');
        $stmt->execute($ids);
        $map = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            if (!isset($row->location_city) && isset($row->city)) {
                $row->location_city = (string) $row->city;
            }
            $map[(int) ($row->id ?? 0)] = $row;
        }

        return $map;
    }

    /**
     * @param array<int, object> $rows
     * @return array<int, array<int, object>>
     */
    private function groupLimited(array $rows, string $key, int $limit): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $group = (int) ($row->{$key} ?? 0);
            if ($group <= 0 || count($grouped[$group] ?? []) >= $limit) {
                continue;
            }
            $grouped[$group][] = $row;
        }

        return $grouped;
    }

    /**
     * @param array<int, mixed> $ids
     * @return list<int>
     */
    private function positiveIds(array $ids): array
    {
        $clean = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $clean[$id] = $id;
            }
        }

        return array_values(array_slice($clean, 0, 1000));
    }

    /** @param array<int, mixed> $values */
    private function placeholders(array $values): string
    {
        return implode(', ', array_fill(0, max(1, count($values)), '?'));
    }

    /* ---------------------------------------------------------------------
     * Löschen und Sammelaktionen (Admin)
     * ------------------------------------------------------------------- */

    /**
     * Experts löschen und Verweise (Companies, Speaker) lösen.
     *
     * @param array<int, mixed> $ids
     */
    public function deleteExperts(array $ids): int
    {
        $ids = $this->positiveIds($ids);
        if ($ids === []) {
            return 0;
        }

        $db = CMS\Database::instance();
        $in = $this->placeholders($ids);
        try {
            if (in_array('linked_expert_id', $this->getExistingColumns(self::TABLE_COMPANIES), true)) {
                $db->prepare('UPDATE ' . $db->prefix() . self::TABLE_COMPANIES . ' SET linked_expert_id = NULL WHERE linked_expert_id IN (' . $in . ')')->execute($ids);
            }
            if ($this->tableExists('365net_event_speakers') && in_array('linked_expert_id', $this->getExistingColumns('365net_event_speakers'), true)) {
                $db->prepare('UPDATE ' . $db->prefix() . '365net_event_speakers SET linked_expert_id = NULL WHERE linked_expert_id IN (' . $in . ')')->execute($ids);
            }
        } catch (Throwable $e) {
            error_log('CMS 365NET Experts & Companies [deleteExperts links]: ' . $e->getMessage());
        }

        $stmt = $db->prepare('DELETE FROM ' . $db->prefix() . self::TABLE_EXPERTS . ' WHERE id IN (' . $in . ')');
        $stmt->execute($ids);
        foreach ($ids as $deletedId) {
            $this->touchMediaUsage(self::TABLE_EXPERTS, (int) $deletedId, true);
        }

        return max(0, (int) $stmt->rowCount());
    }

    /**
     * Companies löschen und Verweise (Experts, Mutterfirma, Speaker) lösen.
     *
     * @param array<int, mixed> $ids
     */
    public function deleteCompanies(array $ids): int
    {
        $ids = $this->positiveIds($ids);
        if ($ids === []) {
            return 0;
        }

        $db = CMS\Database::instance();
        $in = $this->placeholders($ids);
        try {
            if (in_array('linked_company_id', $this->getExistingColumns(self::TABLE_EXPERTS), true)) {
                $db->prepare('UPDATE ' . $db->prefix() . self::TABLE_EXPERTS . ' SET linked_company_id = NULL WHERE linked_company_id IN (' . $in . ')')->execute($ids);
            }
            if (in_array('parent_company_id', $this->getExistingColumns(self::TABLE_COMPANIES), true)) {
                $db->prepare('UPDATE ' . $db->prefix() . self::TABLE_COMPANIES . ' SET parent_company_id = NULL WHERE parent_company_id IN (' . $in . ')')->execute($ids);
            }
            if ($this->tableExists('365net_event_speakers') && in_array('linked_company_id', $this->getExistingColumns('365net_event_speakers'), true)) {
                $db->prepare('UPDATE ' . $db->prefix() . '365net_event_speakers SET linked_company_id = NULL WHERE linked_company_id IN (' . $in . ')')->execute($ids);
            }
        } catch (Throwable $e) {
            error_log('CMS 365NET Experts & Companies [deleteCompanies links]: ' . $e->getMessage());
        }

        $stmt = $db->prepare('DELETE FROM ' . $db->prefix() . self::TABLE_COMPANIES . ' WHERE id IN (' . $in . ')');
        $stmt->execute($ids);
        foreach ($ids as $deletedId) {
            $this->touchMediaUsage(self::TABLE_COMPANIES, (int) $deletedId, true);
        }

        return max(0, (int) $stmt->rowCount());
    }

    /** Speaker wurde im Plugin „Events & Speaker“ gelöscht: Verweise darauf lösen. */
    public function clearSpeakerLinks(int $speakerId): void
    {
        if ($speakerId <= 0) {
            return;
        }
        $db = CMS\Database::instance();
        foreach ([self::TABLE_EXPERTS, self::TABLE_COMPANIES] as $table) {
            $db->prepare('UPDATE ' . $db->prefix() . $table . ' SET linked_speaker_id = NULL WHERE linked_speaker_id = ?')->execute([$speakerId]);
        }
    }

    /**
     * Status mehrerer Einträge setzen (active/inactive).
     *
     * @param array<int, mixed> $ids
     */
    public function setStatus(string $entity, array $ids, string $status): int
    {
        $ids = $this->positiveIds($ids);
        $table = $this->resolveTable($entity);
        if ($ids === [] || !in_array($status, ['active', 'inactive'], true) || !in_array('status', $this->getExistingColumns($table), true)) {
            return 0;
        }

        $db = CMS\Database::instance();
        $stmt = $db->prepare('UPDATE ' . $db->prefix() . $table . ' SET status = ? WHERE id IN (' . $this->placeholders($ids) . ')');
        $stmt->execute([$status, ...$ids]);

        return max(0, (int) $stmt->rowCount());
    }

    /* ---------------------------------------------------------------------
     * CSV-Export/-Import
     * ------------------------------------------------------------------- */

    /**
     * Zeilen für den CSV-Export (alle Spalten außer Editor-JSON), in Blöcken.
     *
     * @param array{search?:string,status?:string} $filter
     * @return array<int, object>
     */
    public function getExportRows(string $entity, array $filter, int $limit, int $offset): array
    {
        $table = $this->resolveTable($entity);
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return [];
        }

        $wanted = array_values(array_diff($entity === 'experts' ? self::EXPERT_COLUMNS : self::COMPANY_COLUMNS, ['seed_key', 'biography_json', 'description_json']));
        $where = ['1=1'];
        $params = [];
        $status = (string) ($filter['status'] ?? '');
        if (in_array($status, ['active', 'inactive'], true) && in_array('status', $columns, true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        $search = trim((string) ($filter['search'] ?? ''));
        if ($search !== '') {
            $fields = $entity === 'experts' ? ['first_name', 'last_name', 'company', 'position', 'skills_general', 'skills_tech'] : ['name', 'industry', 'description'];
            $parts = [];
            foreach ($fields as $field) {
                if (in_array($field, $columns, true)) {
                    $parts[] = $field . ' LIKE ?';
                    $params[] = '%' . $this->escapeLike($search) . '%';
                }
            }
            if ($parts !== []) {
                $where[] = '(' . implode(' OR ', $parts) . ')';
            }
        }

        $db = CMS\Database::instance();
        $limit = max(1, min(1000, $limit));
        $offset = max(0, $offset);
        $stmt = $db->prepare('SELECT ' . $this->buildSelect($columns, $wanted) . ' FROM ' . $db->prefix() . $table . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY id ASC LIMIT ' . $limit . ' OFFSET ' . $offset);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** IDs, die es bereits gibt (Import: aktualisieren statt anlegen). @param array<int, mixed> $ids @return array<int, true> */
    public function existingIds(string $entity, array $ids): array
    {
        $map = [];
        // Blockweise: fetchByIds() berücksichtigt höchstens 1000 IDs; ab der 1001. Zeile entstünden sonst Dubletten.
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ($this->fetchByIds($this->resolveTable($entity), $chunk, ['id']) as $id => $_row) {
                $map[(int) $id] = true;
            }
        }

        return $map;
    }

    /* ---------------------------------------------------------------------
     * Suche, Sitemap, DSGVO
     * ------------------------------------------------------------------- */

    /**
     * Öffentliche Treffer (status = active), die ALLE Wörter enthalten.
     *
     * @param list<string> $words
     * @return array<int, object>
     */
    public function searchPublic(string $entity, array $words, int $limit): array
    {
        $table = $this->resolveTable($entity);
        $columns = $this->getExistingColumns($table);
        if ($columns === [] || $words === []) {
            return [];
        }

        $fields = $entity === 'experts'
            ? ['first_name', 'last_name', 'company', 'position', 'skills_general', 'skills_tech', 'biography']
            : ['name', 'industry', 'description', 'location_city'];
        $fields = array_values(array_intersect($fields, $columns));
        if ($fields === []) {
            return [];
        }

        $where = [];
        $params = [];
        if (in_array('status', $columns, true)) {
            $where[] = 'status = ?';
            $params[] = 'active';
        }
        foreach ($words as $word) {
            $parts = [];
            foreach ($fields as $field) {
                $parts[] = $field . ' LIKE ?';
                $params[] = '%' . $this->escapeLike($word) . '%';
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }

        $select = $entity === 'experts'
            ? ['id', 'first_name', 'last_name', 'company', 'position', 'biography', 'updated_at']
            : ['id', 'name', 'industry', 'description', 'location_city', 'updated_at'];
        $db = CMS\Database::instance();
        $limit = max(1, min(50, $limit));
        $order = in_array('updated_at', $columns, true) ? 'updated_at DESC, id DESC' : 'id DESC';
        $stmt = $db->prepare('SELECT ' . $this->buildSelect($columns, $select) . ' FROM ' . $db->prefix() . $table . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $order . ' LIMIT ' . $limit);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Öffentliche Detailseiten für die Sitemap.
     *
     * @return array<int, object> id, updated_at
     */
    public function getSitemapRows(string $entity, int $limit = 5000): array
    {
        $table = $this->resolveTable($entity);
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return [];
        }

        $db = CMS\Database::instance();
        $where = in_array('status', $columns, true) ? ' WHERE status = ?' : '';
        $limit = max(1, min(10000, $limit));
        $stmt = $db->prepare('SELECT ' . $this->buildSelect($columns, ['id', 'updated_at']) . ' FROM ' . $db->prefix() . $table . $where . ' ORDER BY id ASC LIMIT ' . $limit);
        $stmt->execute($where !== '' ? ['active'] : []);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * DSGVO-Auskunft: Einträge mit dieser E-Mail-Adresse (Experts: eigenes Profil, Companies: Kontaktadresse).
     *
     * @return array{experts:list<array<string,mixed>>,companies:list<array<string,mixed>>}
     */
    public function collectPersonalData(string $email): array
    {
        $email = strtolower(trim($email));
        $result = ['experts' => [], 'companies' => []];
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $result;
        }

        $db = CMS\Database::instance();
        foreach (['experts' => self::EXPERT_COLUMNS, 'companies' => self::COMPANY_COLUMNS] as $entity => $wanted) {
            $table = $this->resolveTable($entity);
            $columns = $this->getExistingColumns($table);
            if (!in_array('email', $columns, true)) {
                continue;
            }
            $select = $this->buildSelect($columns, array_values(array_diff($wanted, ['biography_json', 'description_json', 'seed_key'])));
            $stmt = $db->prepare('SELECT ' . $select . ' FROM ' . $db->prefix() . $table . ' WHERE LOWER(email) = ? LIMIT 100');
            $stmt->execute([$email]);
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $result[$entity][] = (array) $row;
            }
        }

        return $result;
    }

    /**
     * DSGVO-Löschung: Expert-Profile mit dieser Adresse löschen; bei Companies nur die Kontaktdaten (E-Mail, Telefon)
     * entfernen – das Unternehmen selbst ist kein personenbezogenes Datum. Ins Plugin hochgeladene Profilbilder werden
     * mit gelöscht, außer ein anderer Eintrag oder Inhalt nutzt dieselbe Datei (`photos_kept`).
     *
     * @return array{experts:int,companies:int,photos:int,photos_kept:int}
     */
    public function deletePersonalData(string $email): array
    {
        $email = strtolower(trim($email));
        $result = ['experts' => 0, 'companies' => 0, 'photos' => 0, 'photos_kept' => 0];
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $result;
        }

        $db = CMS\Database::instance();
        if (in_array('email', $this->getExistingColumns(self::TABLE_EXPERTS), true)) {
            $stmt = $db->prepare('SELECT id, photo_url FROM ' . $db->prefix() . self::TABLE_EXPERTS . ' WHERE LOWER(email) = ? LIMIT 100');
            $stmt->execute([$email]);
            $photos = [];
            $ids = [];
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $ids[] = (int) $row->id;
                $photos[] = (string) ($row->photo_url ?? '');
            }
            $result['experts'] = $this->deleteExperts($ids);
            foreach (array_unique($photos) as $photo) {
                $deleted = $this->deleteUnusedPhoto($photo);
                if ($deleted !== null) {
                    $result[$deleted ? 'photos' : 'photos_kept']++;
                }
            }
        }

        $companyColumns = $this->getExistingColumns(self::TABLE_COMPANIES);
        if (in_array('email', $companyColumns, true)) {
            $set = in_array('phone', $companyColumns, true) ? 'email = NULL, phone = NULL' : 'email = NULL';
            $stmt = $db->prepare('UPDATE ' . $db->prefix() . self::TABLE_COMPANIES . ' SET ' . $set . ' WHERE LOWER(email) = ?');
            $stmt->execute([$email]);
            $result['companies'] = max(0, (int) $stmt->rowCount());
        }

        return $result;
    }

    /** Profilbild aus /uploads/experts-companie löschen. null = keine Datei dieses Plugins, false = noch verwendet/nicht löschbar. */
    private function deleteUnusedPhoto(string $url): ?bool
    {
        $path = (string) parse_url($this->cleanMediaUrl($url), PHP_URL_PATH);
        if (preg_match('#^/uploads/(experts-companie/[a-z0-9][a-z0-9_.-]*)$#i', $path, $match) !== 1
            || !defined('UPLOAD_PATH') || !is_file(rtrim((string) UPLOAD_PATH, '/\\') . '/' . $match[1])) {
            return null;
        }

        try {
            $db = CMS\Database::instance();
            // Nur der Dateiname: In Editor-JSON kann der Schrägstrich maskiert sein (experts-companie\/…).
            $like = '%' . $this->escapeLike(basename($match[1])) . '%';
            $stmt = $db->prepare('SELECT 1 FROM ' . $db->prefix() . self::TABLE_EXPERTS . ' WHERE photo_url LIKE ? OR biography_json LIKE ? LIMIT 1');
            $stmt->execute([$like, $like]);
            $used = (bool) $stmt->fetch();
            $stmt = $db->prepare('SELECT 1 FROM ' . $db->prefix() . self::TABLE_COMPANIES . ' WHERE logo_url LIKE ? OR description_json LIKE ? LIMIT 1');
            $stmt->execute([$like, $like]);
            if ($used || $stmt->fetch() || !class_exists('CMS\\Services\\MediaService')) {
                return false;
            }
            if (class_exists('CMS\\Services\\Media\\MediaUsageIndex')
                && array_filter(CMS\Services\Media\MediaUsageIndex::getInstance()->usageMap([$match[1]])) !== []) {
                return false;
            }

            return CMS\Services\MediaService::getInstance()->deleteItem($match[1]) === true;
        } catch (Throwable $e) {
            error_log('CMS 365NET Experts & Companies [deleteUnusedPhoto]: ' . $e->getMessage());
            return false;
        }
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    /** Indizes für Filter/Sortierung/Verknüpfungen idempotent ergänzen (nur bei Schema-Wechsel). */
    private function ensureIndexes(): void
    {
        $this->ensureIndex(self::TABLE_EXPERTS, 'idx_updated', 'updated_at');
        $this->ensureIndex(self::TABLE_EXPERTS, 'idx_email', 'email');
        $this->ensureIndex(self::TABLE_EXPERTS, 'idx_status_updated', 'status, updated_at');
        $this->ensureIndex(self::TABLE_COMPANIES, 'idx_updated', 'updated_at');
        $this->ensureIndex(self::TABLE_COMPANIES, 'idx_email', 'email');
        $this->ensureIndex(self::TABLE_COMPANIES, 'idx_status_updated', 'status, updated_at');
    }

    private function ensureIndex(string $table, string $index, string $columnsSql): void
    {
        $columns = $this->getExistingColumns($table);
        foreach (array_map('trim', explode(',', $columnsSql)) as $column) {
            if (!in_array($column, $columns, true)) {
                return;
            }
        }

        try {
            $db = CMS\Database::instance();
            // information_schema statt SHOW INDEX … WHERE ? (native Platzhalter in SHOW scheitern unter MariaDB).
            $stmt = $db->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1');
            $stmt->execute([$db->prefix() . $table, $index]);
            if ($stmt->fetch()) {
                return;
            }
            $db->getPdo()->exec('ALTER TABLE `' . $db->prefix() . $table . '` ADD INDEX ' . $index . ' (' . $columnsSql . ')');
        } catch (Throwable $e) {
            error_log('CMS 365NET Experts & Companies [ensureIndex ' . $index . ']: ' . $e->getMessage());
        }
    }

    private function createFallbackTables(): void
    {
        $db = CMS\Database::instance();
        $p = $db->prefix();
        $pdo = $db->getPdo();

        $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}" . self::TABLE_EXPERTS . " (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            seed_key VARCHAR(80) DEFAULT NULL,
            first_name VARCHAR(120) NOT NULL,
            last_name VARCHAR(120) NOT NULL,
            email VARCHAR(180) DEFAULT NULL,
            company VARCHAR(255) DEFAULT NULL,
            position VARCHAR(255) DEFAULT NULL,
            biography TEXT DEFAULT NULL,
            biography_json LONGTEXT DEFAULT NULL,
            photo_url VARCHAR(600) DEFAULT NULL,
            website VARCHAR(600) DEFAULT NULL,
            city VARCHAR(120) DEFAULT NULL,
            location_city VARCHAR(120) DEFAULT NULL,
            country VARCHAR(120) DEFAULT NULL,
            availability VARCHAR(80) DEFAULT NULL,
            experience_years INT DEFAULT NULL,
            hourly_rate DECIMAL(10,2) DEFAULT NULL,
            daily_rate DECIMAL(10,2) DEFAULT NULL,
            skills_general TEXT DEFAULT NULL,
            skills_tech TEXT DEFAULT NULL,
            skills_soft TEXT DEFAULT NULL,
            awards TEXT DEFAULT NULL,
            certifications TEXT DEFAULT NULL,
            linked_company_id INT UNSIGNED DEFAULT NULL,
            linked_speaker_id INT UNSIGNED DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_seed_key (seed_key),
            INDEX idx_status (status),
            INDEX idx_last_first (last_name, first_name),
            INDEX idx_linked_company (linked_company_id),
            INDEX idx_linked_speaker (linked_speaker_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}" . self::TABLE_COMPANIES . " (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            seed_key VARCHAR(80) DEFAULT NULL,
            name VARCHAR(255) NOT NULL,
            email VARCHAR(180) DEFAULT NULL,
            phone VARCHAR(80) DEFAULT NULL,
            industry VARCHAR(255) DEFAULT NULL,
            company_size VARCHAR(120) DEFAULT NULL,
            description LONGTEXT DEFAULT NULL,
            description_json LONGTEXT DEFAULT NULL,
            logo_url VARCHAR(600) DEFAULT NULL,
            website VARCHAR(600) DEFAULT NULL,
            city VARCHAR(120) DEFAULT NULL,
            location_city VARCHAR(120) DEFAULT NULL,
            zip VARCHAR(20) DEFAULT NULL,
            country VARCHAR(120) DEFAULT NULL,
            founded_year INT DEFAULT NULL,
            employee_count INT DEFAULT NULL,
            parent_company_id INT UNSIGNED DEFAULT NULL,
            linked_expert_id INT UNSIGNED DEFAULT NULL,
            linked_speaker_id INT UNSIGNED DEFAULT NULL,
            is_partner TINYINT(1) NOT NULL DEFAULT 0,
            is_top_partner TINYINT(1) NOT NULL DEFAULT 0,
            is_sponsor TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_seed_key (seed_key),
            INDEX idx_status (status),
            INDEX idx_name (name),
            INDEX idx_parent_company (parent_company_id),
            INDEX idx_linked_expert (linked_expert_id),
            INDEX idx_linked_speaker (linked_speaker_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}" . self::TABLE_SETTINGS . " (
            setting_key VARCHAR(120) NOT NULL PRIMARY KEY,
            setting_value LONGTEXT DEFAULT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->ensureColumn(self::TABLE_EXPERTS, 'linked_company_id', 'linked_company_id INT UNSIGNED DEFAULT NULL');
        $this->ensureColumn(self::TABLE_EXPERTS, 'linked_speaker_id', 'linked_speaker_id INT UNSIGNED DEFAULT NULL');
        $this->ensureColumn(self::TABLE_EXPERTS, 'biography_json', 'biography_json LONGTEXT DEFAULT NULL');
        $this->ensureColumn(self::TABLE_EXPERTS, 'photo_url', 'photo_url VARCHAR(600) DEFAULT NULL');
        $this->ensureColumn(self::TABLE_EXPERTS, 'email', 'email VARCHAR(180) DEFAULT NULL AFTER last_name');
        $this->ensureColumn(self::TABLE_COMPANIES, 'linked_expert_id', 'linked_expert_id INT UNSIGNED DEFAULT NULL');
        $this->ensureColumn(self::TABLE_COMPANIES, 'linked_speaker_id', 'linked_speaker_id INT UNSIGNED DEFAULT NULL');
        $this->ensureColumn(self::TABLE_COMPANIES, 'parent_company_id', 'parent_company_id INT UNSIGNED DEFAULT NULL');
        $this->ensureColumn(self::TABLE_COMPANIES, 'description_json', 'description_json LONGTEXT DEFAULT NULL');
        $this->ensureColumn(self::TABLE_COMPANIES, 'logo_url', 'logo_url VARCHAR(600) DEFAULT NULL');
    }

    /**
     * Seeds einspielen: bei der ersten Installation alle, danach nur über „Seed neu einspielen“ und nur Einträge, die es
     * in dieser Installation noch nie gab. Gelöschte Seeds (auch nach DSGVO-Löschung) kommen nie zurück.
     */
    private function seedDefaults(bool $force, bool $installedBefore): void
    {
        $known = $this->knownSeedKeys();
        if ($known !== null && $known !== [] && !$force) {
            return;
        }

        $seedFile = CMS_365NET_EXCOMP_PLUGIN_DIR . 'defaults/seed-data.php';
        if (!is_file($seedFile)) {
            return;
        }

        /** @var array{experts?:array<int,array<string,string>>,companies?:array<int,array<string,string>>} $seed */
        $seed = require $seedFile;
        $experts = is_array($seed['experts'] ?? null) ? $seed['experts'] : [];
        $companies = is_array($seed['companies'] ?? null) ? $seed['companies'] : [];
        $allKeys = [...array_map([$this, 'expertSeedKey'], $experts), ...array_map([$this, 'companySeedKey'], $companies)];
        if ($allKeys === []) {
            return;
        }

        if ($known === null) {
            // Bestehende Installation (vor 2.2.0): gilt als vollständig eingespielt; was fehlt, wurde gelöscht.
            $known = $installedBefore || $this->countTableRows(self::TABLE_EXPERTS) > 0 || $this->countTableRows(self::TABLE_COMPANIES) > 0
                ? $allKeys
                : [];
            $this->saveSetting(self::SEED_KEYS_SETTING, (string) json_encode($known));
        }

        $lookup = array_fill_keys($known, true);
        $this->seedExperts(array_values(array_filter($experts, fn (array $row): bool => !isset($lookup[$this->expertSeedKey($row)]))));
        $this->seedCompanies(array_values(array_filter($companies, fn (array $row): bool => !isset($lookup[$this->companySeedKey($row)]))));
        $this->saveSetting(self::SEED_KEYS_SETTING, (string) json_encode(array_values(array_unique([...$known, ...$allKeys]))));
    }

    /** @return list<string>|null null = noch nie vermerkt */
    private function knownSeedKeys(): ?array
    {
        $db = CMS\Database::instance();
        $stmt = $db->prepare('SELECT setting_value FROM ' . $db->prefix() . self::TABLE_SETTINGS . ' WHERE setting_key = ? LIMIT 1');
        $stmt->execute([self::SEED_KEYS_SETTING]);
        $value = $stmt->fetchColumn();
        $keys = is_string($value) ? json_decode($value, true) : null;

        return is_array($keys) ? array_values(array_filter($keys, 'is_string')) : null;
    }

    /** @param array<string, string> $row */
    private function expertSeedKey(array $row): string
    {
        $firstName = $this->cleanText((string) ($row['first_name'] ?? ''), 120);
        $lastName = $this->cleanText((string) ($row['last_name'] ?? ''), 120);

        return 'expert-' . substr(hash('sha256', $firstName . '|' . $lastName . '|' . (string) ($row['company'] ?? '')), 0, 40);
    }

    /** @param array<string, string> $row */
    private function companySeedKey(array $row): string
    {
        $name = $this->cleanText((string) ($row['name'] ?? ''), 255);

        return 'company-' . substr(hash('sha256', $name . '|' . (string) ($row['website'] ?? '')), 0, 40);
    }

    /** @param array<int, array<string, string>> $rows */
    private function seedExperts(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $table = $this->resolveTable('experts');
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return;
        }

        $seedKeySupported = in_array('seed_key', $columns, true);

        foreach ($rows as $row) {
            $firstName = $this->cleanText((string) ($row['first_name'] ?? ''), 120);
            $lastName = $this->cleanText((string) ($row['last_name'] ?? ''), 120);
            if ($firstName === '' || $lastName === '') {
                continue;
            }

            $payload = [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $this->cleanEmail((string) ($row['email'] ?? '')),
                'company' => $this->cleanText((string) ($row['company'] ?? ''), 255),
                'position' => $this->cleanText((string) ($row['position'] ?? ''), 255),
                'biography' => $this->cleanLongText((string) ($row['biography'] ?? ''), 10000) ?: $this->buildLongExpertBiography($row),
                'website' => $this->cleanUrl((string) ($row['website'] ?? '')),
                'city' => $this->cleanText((string) ($row['city'] ?? ''), 120),
                'location_city' => $this->cleanText((string) ($row['city'] ?? ''), 120),
                'country' => $this->cleanText((string) ($row['country'] ?? ''), 120),
                'availability' => $this->cleanText((string) ($row['availability'] ?? 'available'), 80),
                'experience_years' => $this->cleanInt($row['experience_years'] ?? null),
                'hourly_rate' => $this->cleanDecimal($row['hourly_rate'] ?? null),
                'daily_rate' => $this->cleanDecimal($row['daily_rate'] ?? null),
                'skills_general' => $this->cleanTextarea((string) ($row['skills_general'] ?? ''), 2000),
                'skills_tech' => $this->cleanTextarea((string) ($row['skills_tech'] ?? ''), 2000),
                'skills_soft' => $this->cleanTextarea((string) ($row['skills_soft'] ?? ''), 2000),
                'awards' => $this->cleanTextarea((string) ($row['awards'] ?? ''), 2000),
                'certifications' => $this->cleanTextarea((string) ($row['certifications'] ?? ''), 2000),
                // Mitgelieferte Einträge nennen echte Personen und Firmen: erst nach Prüfung veröffentlichen.
                'status' => 'inactive',
            ];

            if ($seedKeySupported) {
                $payload['seed_key'] = $this->expertSeedKey($row);
            }

            $payload = $this->filterPayloadByColumns($payload, $columns);
            if ($payload === []) {
                continue;
            }

            $this->insertRow($table, $payload);
        }
    }

    /** @param array<int, array<string, string>> $rows */
    private function seedCompanies(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $table = $this->resolveTable('companies');
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return;
        }

        $seedKeySupported = in_array('seed_key', $columns, true);

        foreach ($rows as $row) {
            $name = $this->cleanText((string) ($row['name'] ?? ''), 255);
            if ($name === '') {
                continue;
            }

            $payload = [
                'name' => $name,
                'email' => $this->cleanEmail((string) ($row['email'] ?? '')),
                'phone' => $this->cleanText((string) ($row['phone'] ?? ''), 80),
                'industry' => $this->cleanText((string) ($row['industry'] ?? ''), 255),
                'company_size' => $this->cleanText((string) ($row['company_size'] ?? ''), 120),
                'description' => $this->cleanLongText((string) ($row['description'] ?? ''), 12000) ?: $this->buildLongCompanyDescription($row),
                'website' => $this->cleanUrl((string) ($row['website'] ?? '')),
                'city' => $this->cleanText((string) ($row['city'] ?? ''), 120),
                'location_city' => $this->cleanText((string) ($row['city'] ?? ''), 120),
                'zip' => $this->cleanText((string) ($row['zip'] ?? ''), 20),
                'country' => $this->cleanText((string) ($row['country'] ?? 'Deutschland'), 120),
                'founded_year' => $this->cleanInt($row['founded_year'] ?? null),
                'employee_count' => $this->cleanInt($row['employee_count'] ?? null),
                'is_partner' => !empty($row['is_partner']) ? 1 : 0,
                'is_top_partner' => !empty($row['is_top_partner']) ? 1 : 0,
                'is_sponsor' => !empty($row['is_sponsor']) ? 1 : 0,
                // Mitgelieferte Einträge nennen echte Personen und Firmen: erst nach Prüfung veröffentlichen.
                'status' => 'inactive',
            ];

            if ($seedKeySupported) {
                $payload['seed_key'] = $this->companySeedKey($row);
            }

            $payload = $this->filterPayloadByColumns($payload, $columns);
            if ($payload === []) {
                continue;
            }

            $this->insertRow($table, $payload);
        }
    }

    /** @return array<int, object> */
    private function getExperts(string $search, string $city, int $limit, int $offset, bool $onlyActive, string $sort = 'az', string $status = ''): array
    {
        $table = $this->resolveTable('experts');
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return [];
        }

        $select = $this->buildSelect($columns, [
            'id',
            'first_name',
            'last_name',
            'company',
            'position',
            'biography',
            'website',
            'city',
            'location_city',
            'country',
            'availability',
            'skills_general',
            'skills_tech',
            'skills_soft',
            'awards',
            'certifications',
            'linked_company_id',
            'linked_speaker_id',
            'status',
            'updated_at',
            'photo_url',
        ]);

        $where = ['1=1'];
        $params = [];

        if ($onlyActive && in_array('status', $columns, true)) {
            $where[] = 'status = ?';
            $params[] = 'active';
        } elseif (in_array($status, ['active', 'inactive'], true) && in_array('status', $columns, true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }

        if ($search !== '') {
            $searchable = array_values(array_filter([
                in_array('first_name', $columns, true) ? 'first_name' : null,
                in_array('last_name', $columns, true) ? 'last_name' : null,
                in_array('company', $columns, true) ? 'company' : null,
                in_array('position', $columns, true) ? 'position' : null,
                in_array('skills_general', $columns, true) ? 'skills_general' : null,
                in_array('skills_tech', $columns, true) ? 'skills_tech' : null,
            ]));

            if ($searchable !== []) {
                $searchSql = [];
                foreach ($searchable as $field) {
                    $searchSql[] = $field . ' LIKE ?';
                    $params[] = '%' . $this->escapeLike($search) . '%';
                }
                $where[] = '(' . implode(' OR ', $searchSql) . ')';
            }
        }

        if ($city !== '') {
            $cityColumn = in_array('location_city', $columns, true) ? 'location_city' : (in_array('city', $columns, true) ? 'city' : '');
            if ($cityColumn !== '') {
                $where[] = $cityColumn . ' LIKE ?';
                $params[] = '%' . $this->escapeLike($city) . '%';
            }
        }

        $orderBy = in_array('updated_at', $columns, true) ? 'updated_at DESC' : 'id DESC';
        if (!$onlyActive) {
            $sort = in_array($sort, ['az', 'za', 'date_old_new', 'date_new_old'], true) ? $sort : 'az';
            if ($sort === 'za') {
                if (in_array('last_name', $columns, true) && in_array('first_name', $columns, true)) {
                    $orderBy = 'last_name DESC, first_name DESC';
                } elseif (in_array('last_name', $columns, true)) {
                    $orderBy = 'last_name DESC';
                } elseif (in_array('first_name', $columns, true)) {
                    $orderBy = 'first_name DESC';
                } else {
                    $orderBy = in_array('id', $columns, true) ? 'id DESC' : $orderBy;
                }
            } elseif ($sort === 'date_old_new') {
                if (in_array('updated_at', $columns, true)) {
                    $orderBy = 'updated_at ASC';
                } elseif (in_array('created_at', $columns, true)) {
                    $orderBy = 'created_at ASC';
                } else {
                    $orderBy = in_array('id', $columns, true) ? 'id ASC' : $orderBy;
                }
            } elseif ($sort === 'date_new_old') {
                if (in_array('updated_at', $columns, true)) {
                    $orderBy = 'updated_at DESC';
                } elseif (in_array('created_at', $columns, true)) {
                    $orderBy = 'created_at DESC';
                } else {
                    $orderBy = in_array('id', $columns, true) ? 'id DESC' : $orderBy;
                }
            } else {
                if (in_array('last_name', $columns, true) && in_array('first_name', $columns, true)) {
                    $orderBy = 'last_name ASC, first_name ASC';
                } elseif (in_array('last_name', $columns, true)) {
                    $orderBy = 'last_name ASC';
                } elseif (in_array('first_name', $columns, true)) {
                    $orderBy = 'first_name ASC';
                }
            }
        }
        // Eindeutige Reihenfolge: Bei gleichem Datum/Namen würden Einträge sonst auf zwei Seiten oder gar nicht erscheinen.
        if (preg_match('/\bid (?:ASC|DESC)$/', $orderBy) !== 1) {
            $orderBy .= ', id DESC';
        }
        $limit = max(1, min(500, $limit));
        $offset = max(0, $offset);

        $db = CMS\Database::instance();
        $sql = 'SELECT ' . $select . ' FROM ' . $db->prefix() . $table . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $orderBy . ' LIMIT ' . $limit . ' OFFSET ' . $offset;
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll() ?: [];

        foreach ($rows as $row) {
            if (!isset($row->location_city) && isset($row->city)) {
                $row->location_city = (string) $row->city;
            }
            if (!isset($row->city) && isset($row->location_city)) {
                $row->city = (string) $row->location_city;
            }
        }

        return $rows;
    }

    /** @return array<int, object> */
    private function getCompanies(string $search, string $city, int $limit, int $offset, bool $onlyActive, string $sort = 'az', string $status = ''): array
    {
        $table = $this->resolveTable('companies');
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return [];
        }

        $select = $this->buildSelect($columns, [
            'id',
            'name',
            'email',
            'phone',
            'industry',
            'company_size',
            'description',
            'website',
            'city',
            'location_city',
            'zip',
            'country',
            'founded_year',
            'employee_count',
            'parent_company_id',
            'linked_expert_id',
            'linked_speaker_id',
            'is_partner',
            'is_top_partner',
            'is_sponsor',
            'status',
            'updated_at',
            'logo_url',
        ]);

        $where = ['1=1'];
        $params = [];

        if ($onlyActive && in_array('status', $columns, true)) {
            $where[] = 'status = ?';
            $params[] = 'active';
        } elseif (in_array($status, ['active', 'inactive'], true) && in_array('status', $columns, true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }

        if ($search !== '') {
            $searchable = array_values(array_filter([
                in_array('name', $columns, true) ? 'name' : null,
                in_array('industry', $columns, true) ? 'industry' : null,
                in_array('description', $columns, true) ? 'description' : null,
            ]));

            if ($searchable !== []) {
                $searchSql = [];
                foreach ($searchable as $field) {
                    $searchSql[] = $field . ' LIKE ?';
                    $params[] = '%' . $this->escapeLike($search) . '%';
                }
                $where[] = '(' . implode(' OR ', $searchSql) . ')';
            }
        }

        if ($city !== '') {
            $cityColumn = in_array('location_city', $columns, true) ? 'location_city' : (in_array('city', $columns, true) ? 'city' : '');
            if ($cityColumn !== '') {
                $where[] = $cityColumn . ' LIKE ?';
                $params[] = '%' . $this->escapeLike($city) . '%';
            }
        }

        $orderBy = 'id DESC';
        if (!$onlyActive) {
            $sort = in_array($sort, ['az', 'za', 'date_old_new', 'date_new_old'], true) ? $sort : 'az';
            if ($sort === 'za') {
                if (in_array('name', $columns, true)) {
                    $orderBy = 'name DESC';
                } else {
                    $orderBy = in_array('id', $columns, true) ? 'id DESC' : $orderBy;
                }
            } elseif ($sort === 'date_old_new') {
                if (in_array('updated_at', $columns, true)) {
                    $orderBy = 'updated_at ASC';
                } elseif (in_array('created_at', $columns, true)) {
                    $orderBy = 'created_at ASC';
                } else {
                    $orderBy = in_array('id', $columns, true) ? 'id ASC' : $orderBy;
                }
            } elseif ($sort === 'date_new_old') {
                if (in_array('updated_at', $columns, true)) {
                    $orderBy = 'updated_at DESC';
                } elseif (in_array('created_at', $columns, true)) {
                    $orderBy = 'created_at DESC';
                } else {
                    $orderBy = in_array('id', $columns, true) ? 'id DESC' : $orderBy;
                }
            } else {
                if (in_array('name', $columns, true)) {
                    $orderBy = 'name ASC';
                }
            }
        } elseif (in_array('is_sponsor', $columns, true) || in_array('is_top_partner', $columns, true) || in_array('is_partner', $columns, true)) {
            $parts = [];
            if (in_array('is_sponsor', $columns, true)) {
                $parts[] = 'is_sponsor DESC';
            }
            if (in_array('is_top_partner', $columns, true)) {
                $parts[] = 'is_top_partner DESC';
            }
            if (in_array('is_partner', $columns, true)) {
                $parts[] = 'is_partner DESC';
            }
            if (in_array('updated_at', $columns, true)) {
                $parts[] = 'updated_at DESC';
            }
            $parts[] = in_array('name', $columns, true) ? 'name ASC' : 'id DESC';
            $orderBy = implode(', ', $parts);
        } elseif (in_array('updated_at', $columns, true)) {
            $orderBy = 'updated_at DESC';
        }

        // Eindeutige Reihenfolge: Bei gleichem Datum/Namen würden Einträge sonst auf zwei Seiten oder gar nicht erscheinen.
        if (preg_match('/\bid (?:ASC|DESC)$/', $orderBy) !== 1) {
            $orderBy .= ', id DESC';
        }
        $limit = max(1, min(500, $limit));
        $offset = max(0, $offset);

        $db = CMS\Database::instance();
        $sql = 'SELECT ' . $select . ' FROM ' . $db->prefix() . $table . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $orderBy . ' LIMIT ' . $limit . ' OFFSET ' . $offset;
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll() ?: [];

        foreach ($rows as $row) {
            if (!isset($row->location_city) && isset($row->city)) {
                $row->location_city = (string) $row->city;
            }
            if (!isset($row->city) && isset($row->location_city)) {
                $row->city = (string) $row->location_city;
            }
        }

        return $rows;
    }

    private function countRows(string $entity, string $search, string $city, bool $onlyActive, string $status = ''): int
    {
        $table = $this->resolveTable($entity);
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return 0;
        }

        $where = ['1=1'];
        $params = [];

        if ($onlyActive && in_array('status', $columns, true)) {
            $where[] = 'status = ?';
            $params[] = 'active';
        } elseif (in_array($status, ['active', 'inactive'], true) && in_array('status', $columns, true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }

        if ($search !== '') {
            $searchable = $entity === 'experts'
                ? ['first_name', 'last_name', 'company', 'position', 'skills_general', 'skills_tech']
                : ['name', 'industry', 'description'];

            $searchSql = [];
            foreach ($searchable as $field) {
                if (!in_array($field, $columns, true)) {
                    continue;
                }
                $searchSql[] = $field . ' LIKE ?';
                $params[] = '%' . $this->escapeLike($search) . '%';
            }

            if ($searchSql !== []) {
                $where[] = '(' . implode(' OR ', $searchSql) . ')';
            }
        }

        if ($city !== '') {
            $cityColumn = in_array('location_city', $columns, true) ? 'location_city' : (in_array('city', $columns, true) ? 'city' : '');
            if ($cityColumn !== '') {
                $where[] = $cityColumn . ' LIKE ?';
                $params[] = '%' . $this->escapeLike($city) . '%';
            }
        }

        $db = CMS\Database::instance();
        $stmt = $db->prepare('SELECT COUNT(*) AS total FROM ' . $db->prefix() . $table . ' WHERE ' . implode(' AND ', $where));
        $stmt->execute($params);
        $row = $stmt->fetch();

        return max(0, (int) ($row->total ?? 0));
    }

    private function resolveTable(string $entity): string
    {
        return $entity === 'experts' ? self::TABLE_EXPERTS : self::TABLE_COMPANIES;
    }

    /** @return array<int, string> */
    private function getExistingColumns(string $table): array
    {
        if (isset($this->tableColumnsCache[$table])) {
            return $this->tableColumnsCache[$table];
        }

        // Aktuelles Schema: feste Spaltenlisten statt SHOW COLUMNS je Anfrage (gelesen wird nur bei der Migration).
        if (!$this->migrating) {
            $known = match ($table) {
                self::TABLE_EXPERTS => self::storedOption(self::SCHEMA_OPTION) === self::SCHEMA_VERSION ? self::EXPERT_COLUMNS : null,
                self::TABLE_COMPANIES => self::storedOption(self::SCHEMA_OPTION) === self::SCHEMA_VERSION ? self::COMPANY_COLUMNS : null,
                self::TABLE_SPEAKERS => $this->speakersTableInstalled() ? self::SPEAKER_COLUMNS : null,
                default => null,
            };
            if ($known !== null) {
                return $this->tableColumnsCache[$table] = $known;
            }
        }

        try {
            $db = CMS\Database::instance();
            $stmt = $db->prepare('SHOW COLUMNS FROM ' . $db->prefix() . $table);
            $stmt->execute([]);
            $rows = $stmt->fetchAll() ?: [];
            $columns = [];
            foreach ($rows as $row) {
                $field = is_object($row) ? ($row->Field ?? null) : ($row['Field'] ?? null);
                if (is_string($field) && $field !== '') {
                    $columns[] = $field;
                }
            }
            $this->tableColumnsCache[$table] = $columns;
            return $columns;
        } catch (Throwable) {
            $this->tableColumnsCache[$table] = [];
            return [];
        }
    }

    private function ensureColumn(string $table, string $column, string $definition): void
    {
        $columns = $this->getExistingColumns($table);
        if (in_array($column, $columns, true)) {
            return;
        }

        $db = CMS\Database::instance();
        $db->getPdo()->exec('ALTER TABLE `' . $db->prefix() . $table . '` ADD COLUMN ' . $definition);
        unset($this->tableColumnsCache[$table]);
    }

    /** Events & Speaker aktiv und dessen Tabellen laut Schema-Option angelegt (ohne Abfrage). */
    private function speakersTableInstalled(): bool
    {
        return self::eventsPluginActive() && self::storedOption(self::EVENTS_SCHEMA_OPTION) !== '';
    }

    private function tableExists(string $table): bool
    {
        if (isset($this->tableExistsCache[$table])) {
            return $this->tableExistsCache[$table];
        }
        if ($table === self::TABLE_SPEAKERS && !$this->migrating && $this->speakersTableInstalled()) {
            return $this->tableExistsCache[$table] = true;
        }

        try {
            $db = CMS\Database::instance();
            $this->tableExistsCache[$table] = $db->tableExists($db->prefix() . $table);
        } catch (Throwable) {
            $this->tableExistsCache[$table] = false;
        }

        return $this->tableExistsCache[$table];
    }

    /** @param array<int, string> $available */
    private function buildSelect(array $available, array $wanted): string
    {
        $fields = [];
        foreach ($wanted as $field) {
            if (in_array($field, $available, true)) {
                $fields[] = $field;
            }
        }

        if (!in_array('id', $fields, true) && in_array('id', $available, true)) {
            $fields[] = 'id';
        }

        return $fields !== [] ? implode(', ', $fields) : 'id';
    }

    /** @param array<string, mixed> $payload @param array<int, string> $columns @return array<string, mixed> */
    private function filterPayloadByColumns(array $payload, array $columns): array
    {
        return array_intersect_key($payload, array_flip($columns));
    }

    /** @param array<string, mixed> $payload */
    private function saveRecord(string $table, array $payload, int $id): int|false
    {
        $db = CMS\Database::instance();

        if ($id > 0) {
            $sets = implode(', ', array_map(static fn(string $key): string => $key . ' = ?', array_keys($payload)));
            $stmt = $db->prepare('UPDATE ' . $db->prefix() . $table . ' SET ' . $sets . ' WHERE id = ?');
            $ok = $stmt->execute([...array_values($payload), $id]);
            if ($ok) {
                $this->touchMediaUsage($table, $id);
            }
            return $ok ? $id : false;
        }

        $keys = implode(', ', array_keys($payload));
        $placeholders = implode(', ', array_fill(0, count($payload), '?'));
        $stmt = $db->prepare('INSERT INTO ' . $db->prefix() . $table . ' (' . $keys . ') VALUES (' . $placeholders . ')');
        $ok = $stmt->execute(array_values($payload));
        if (!$ok) {
            return false;
        }

        $newId = (int) $db->getPdo()->lastInsertId();
        $this->touchMediaUsage($table, $newId);

        return $newId;
    }

    /** Verwendungsnachweis der Mediathek (365CMS ab 4.1.0) aktualisieren. */
    private function touchMediaUsage(string $table, int $id, bool $deleted = false): void
    {
        $type = match ($table) {
            self::TABLE_EXPERTS => 'net365_expert',
            self::TABLE_COMPANIES => 'net365_company',
            default => '',
        };
        if ($type === '' || !class_exists('CMS_365NET_ExCo_Media_Usage')) {
            return;
        }
        $deleted ? CMS_365NET_ExCo_Media_Usage::forget($type, $id) : CMS_365NET_ExCo_Media_Usage::touch($type, $id);
    }

    /** @param array<string, mixed> $payload */
    private function insertRow(string $table, array $payload): void
    {
        $db = CMS\Database::instance();

        if (isset($payload['seed_key']) && $payload['seed_key'] !== '') {
            $stmtCheck = $db->prepare('SELECT id FROM ' . $db->prefix() . $table . ' WHERE seed_key = ? LIMIT 1');
            $stmtCheck->execute([(string) $payload['seed_key']]);
            if ((int) ($stmtCheck->fetchColumn() ?: 0) > 0) {
                return;
            }
        }

        $keys = implode(', ', array_keys($payload));
        $placeholders = implode(', ', array_fill(0, count($payload), '?'));
        $stmt = $db->prepare('INSERT INTO ' . $db->prefix() . $table . ' (' . $keys . ') VALUES (' . $placeholders . ')');
        $stmt->execute(array_values($payload));
    }

    private function countTableRows(string $table): int
    {
        $db = CMS\Database::instance();
        $stmt = $db->prepare('SELECT COUNT(*) FROM ' . $db->prefix() . $table);
        $stmt->execute([]);
        return max(0, (int) $stmt->fetchColumn());
    }

    private function saveSetting(string $key, string $value): void
    {
        $this->settingsCache = null;
        $db = CMS\Database::instance();
        $stmt = $db->prepare('INSERT INTO ' . $db->prefix() . self::TABLE_SETTINGS . ' (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        $stmt->execute([$this->cleanText($key, 120), $value]);
    }

    /** @param array<string, string> $row */
    private function buildLongExpertBiography(array $row): string
    {
        $firstName = $this->cleanText((string) ($row['first_name'] ?? ''), 120);
        $lastName = $this->cleanText((string) ($row['last_name'] ?? ''), 120);
        $fullName = trim($firstName . ' ' . $lastName);
        $company = $this->cleanText((string) ($row['company'] ?? ''), 255);
        $position = $this->cleanText((string) ($row['position'] ?? ''), 255);
        $website = $this->cleanUrl((string) ($row['website'] ?? ''));
        $baseBio = $this->cleanTextarea((string) ($row['biography'] ?? ''), 1200);
        $skillsGeneral = $this->cleanTextarea((string) ($row['skills_general'] ?? ''), 800);
        $skillsTech = $this->cleanTextarea((string) ($row['skills_tech'] ?? ''), 800);
        $skillsSoft = $this->cleanTextarea((string) ($row['skills_soft'] ?? ''), 800);
        $awards = $this->cleanTextarea((string) ($row['awards'] ?? ''), 800);
        $certifications = $this->cleanTextarea((string) ($row['certifications'] ?? ''), 800);
        $city = $this->cleanText((string) ($row['city'] ?? ''), 120);
        $country = $this->cleanText((string) ($row['country'] ?? ''), 120);
        $profileSnippet = $this->domainKnowledge($website);

        $nameSegment = $fullName !== '' ? $fullName : 'Dieses Profil';
        $companySegment = $company !== '' ? $company : 'dem jeweiligen Netzwerkumfeld';
        $positionSegment = $position !== '' ? $position : 'strategischer IT- und Digitalexpertise';

        $paragraphs = [];
        if ($baseBio !== '') {
            $paragraphs[] = $baseBio;
        }

        $paragraphs[] = $nameSegment . ' steht im 365NET-Umfeld für belastbare Praxis in ' . $positionSegment . '. Im Zusammenspiel mit ' . $companySegment . ' zeigt das Profil, wie aus technologischen Anforderungen konkrete Ergebnisse in Projekten, Programmen und operativen Teams entstehen. Die Ausrichtung ist dabei klar: fachlich saubere Entscheidungen, nachvollziehbare Kommunikation gegenüber Stakeholdern und ein konsequenter Fokus auf Umsetzbarkeit im Alltag.';

        if ($profileSnippet !== '') {
            $paragraphs[] = 'Aus dem öffentlichen Unternehmenskontext ergibt sich ein zusätzlicher Schwerpunkt: ' . $profileSnippet . ' Diese Einordnung hilft, das Profil nicht nur als Einzelperson, sondern als aktiven Teil eines größeren Ökosystems zu verstehen, in dem Sicherheit, Skalierung, Governance und nachhaltige Wirkung gemeinsam gedacht werden.';
        }

        if ($skillsGeneral !== '' || $skillsTech !== '' || $skillsSoft !== '') {
            $paragraphs[] = 'Thematisch deckt das Profil sowohl strategische als auch operative Ebenen ab. Allgemeine Schwerpunkte: ' . ($skillsGeneral !== '' ? $skillsGeneral : 'digitale Transformation und moderne Zusammenarbeit') . '. Technische Kompetenzfelder: ' . ($skillsTech !== '' ? $skillsTech : 'Cloud-Plattformen, Security-Baselines und Integrationsmuster') . '. Ergänzend bringen die Soft Skills — ' . ($skillsSoft !== '' ? $skillsSoft : 'klare Moderation, strukturierte Priorisierung und Team-orientierte Kommunikation') . ' — genau die Qualitäten mit, die in komplexen Vorhaben über den Erfolg entscheiden.';
        }

        if ($awards !== '' || $certifications !== '') {
            $paragraphs[] = 'Nachweise aus der Community und aus Weiterbildungsprogrammen unterstreichen die Professionalität des Profils. Auszeichnungen: ' . ($awards !== '' ? $awards : 'relevante Anerkennungen aus Fachnetzwerken') . '. Zertifizierungen: ' . ($certifications !== '' ? $certifications : 'kontinuierlich aktualisierte Kompetenznachweise') . '. Dadurch wird deutlich, dass die Expertise nicht statisch ist, sondern aktiv weiterentwickelt und an neue Rahmenbedingungen angepasst wird.';
        }

        $locationParts = array_values(array_filter([$city, $country], static fn(string $v): bool => $v !== ''));
        if ($locationParts !== []) {
            $paragraphs[] = 'Regional verankert in ' . implode(', ', $locationParts) . ', gleichzeitig aber mit Blick auf überregionale Anforderungen, verbindet das Profil lokale Nähe mit skalierbaren Lösungsansätzen. So können Teams vor Ort pragmatisch starten und dennoch eine Architektur aufbauen, die langfristig tragfähig bleibt — von der ersten Analyse bis zur stabilen Betriebsphase.';
        }

        $paragraphs[] = 'Im Ergebnis repräsentiert dieses Expert-Profil einen verlässlichen Beitrag für Unternehmen, öffentliche Institutionen und Projektteams, die messbare Fortschritte erzielen wollen: klar priorisierte Roadmaps, sichere technische Umsetzung, und ein Kommunikationsstil, der Fachlichkeit und Management-Perspektive zusammenführt. Genau diese Verbindung macht das Profil für die kombinierte Experts-&-Companie-Übersicht besonders wertvoll.';

        return $this->ensureMinWords(implode("\n\n", $paragraphs), 260, [
            'Zusätzlich wichtig ist die Fähigkeit, Anforderungen aus Fachabteilungen, IT-Betrieb und Führungsebene früh zusammenzuführen. Dadurch entstehen belastbare Entscheidungen mit hoher Akzeptanz, geringeren Reibungsverlusten und klaren Verantwortlichkeiten über den gesamten Lebenszyklus eines Vorhabens hinweg.',
            'Besonders in dynamischen Umfeldern zeigt sich der Mehrwert dieses Profils darin, Risiken transparent zu machen, Abhängigkeiten realistisch zu bewerten und gleichzeitig schnelle, nutzbare Zwischenergebnisse zu liefern. Das stärkt Vertrauen bei Auftraggebern und schafft verlässliche Orientierung für alle beteiligten Teams.',
        ]);
    }

    /** @param array<string, string> $row */
    private function buildLongCompanyDescription(array $row): string
    {
        $name = $this->cleanText((string) ($row['name'] ?? ''), 255);
        $industry = $this->cleanText((string) ($row['industry'] ?? ''), 255);
        $companySize = $this->cleanText((string) ($row['company_size'] ?? ''), 120);
        $description = $this->cleanTextarea((string) ($row['description'] ?? ''), 1600);
        $website = $this->cleanUrl((string) ($row['website'] ?? ''));
        $city = $this->cleanText((string) ($row['city'] ?? ''), 120);
        $country = $this->cleanText((string) ($row['country'] ?? ''), 120);
        $foundedYear = $this->cleanText((string) ($row['founded_year'] ?? ''), 10);
        $employeeCount = $this->cleanText((string) ($row['employee_count'] ?? ''), 20);
        $profileSnippet = $this->domainKnowledge($website);

        $nameSegment = $name !== '' ? $name : 'Dieses Unternehmen';
        $industrySegment = $industry !== '' ? $industry : 'digitale Plattform- und IT-Dienstleistungen';

        $paragraphs = [];
        if ($description !== '') {
            $paragraphs[] = $description;
        }

        $paragraphs[] = $nameSegment . ' ist in der kombinierten 365NET-Landschaft als relevantes Unternehmen im Bereich ' . $industrySegment . ' positioniert. Das Profil steht für die Verbindung aus technologischer Substanz, klaren Leistungsversprechen und der Fähigkeit, anspruchsvolle Transformationsprojekte in unterschiedlichen Organisationsgrößen verlässlich umzusetzen. Entscheidend ist dabei nicht nur die reine Technologieauswahl, sondern die konsequente Ausrichtung an messbaren geschäftlichen und organisatorischen Ergebnissen.';

        if ($companySize !== '' || $employeeCount !== '' || $foundedYear !== '') {
            $paragraphs[] = 'Organisatorisch zeigt das Unternehmen ein belastbares Setup: Größenklasse ' . ($companySize !== '' ? $companySize : 'professionelles Mittelstands-/Enterprise-Niveau') . ($employeeCount !== '' ? ', mit dokumentierter Teamgröße von etwa ' . $employeeCount . ' Mitarbeitenden' : '') . ($foundedYear !== '' ? ', und historischer Verankerung seit ' . $foundedYear : '') . '. Diese Eckdaten sind ein wichtiger Indikator für Lieferfähigkeit, Kontinuität und die Fähigkeit, langfristige Partnerschaften strategisch zu entwickeln.';
        }

        if ($profileSnippet !== '') {
            $paragraphs[] = 'Aus öffentlich zugänglichen Unternehmensinformationen ergibt sich zudem ein klares Leistungsprofil: ' . $profileSnippet . ' Dadurch wird sichtbar, dass das Unternehmen nicht nur einzelne Tools anbietet, sondern End-to-End-Verantwortung von Beratung und Design über Implementierung bis zum stabilen Betrieb übernehmen kann.';
        }

        $locationParts = array_values(array_filter([$city, $country], static fn(string $v): bool => $v !== ''));
        if ($locationParts !== []) {
            $paragraphs[] = 'Der Standortbezug auf ' . implode(', ', $locationParts) . ' ergänzt das Profil um regionale Nähe und direkte Erreichbarkeit. Gleichzeitig bleibt das Unternehmen anschlussfähig für überregionale oder internationale Initiativen, weil Prozesse, Kommunikationsstandards und Sicherheitsanforderungen strukturiert und skalierbar aufgesetzt sind.';
        }

        $paragraphs[] = 'Im Ergebnis entsteht ein Unternehmensprofil, das in der Experts-&-Companie-Übersicht bewusst mehr ist als ein Eintrag im Verzeichnis: Es ist ein belastbarer Anknüpfungspunkt für Kooperationen, Projektanfragen und strategische Partnerschaften. Genau darin liegt der Mehrwert dieser Darstellung — Qualität sichtbar machen, Vergleichbarkeit erhöhen und die passenden Kontakte zwischen Unternehmen und Expert:innen effizient herstellen.';

        return $this->ensureMinWords(implode("\n\n", $paragraphs), 260, [
            'Für potenzielle Partner bedeutet das vor allem Planungssicherheit: Anforderungen werden strukturiert aufgenommen, Optionen transparent bewertet und Entscheidungen nachvollziehbar dokumentiert. So können Programme schneller starten, Risiken früher adressiert und Umsetzungen dauerhaft stabil betrieben werden.',
            'Gerade in Zeiten hoher Dynamik ist diese Kombination aus fachlicher Tiefe, operativer Zuverlässigkeit und klarer Governance ein wesentlicher Erfolgsfaktor. Sie reduziert Komplexität, stärkt die Zusammenarbeit zwischen Business und IT und sorgt dafür, dass Investitionen in Technologie langfristig wirksam bleiben.',
        ]);
    }

    private function ensureMinWords(string $text, int $minWords, array $fallbackParagraphs): string
    {
        $text = trim($text);
        if ($text === '') {
            $text = 'Profilbeschreibung wird ergänzt.';
        }

        $idx = 0;
        while ($this->wordCount($text) < $minWords) {
            $append = $fallbackParagraphs[$idx % max(1, count($fallbackParagraphs))] ?? 'Dieses Profil wird kontinuierlich inhaltlich erweitert.';
            $text .= "\n\n" . $append;
            $idx++;
            if ($idx > 10) {
                break;
            }
        }

        return trim($text);
    }

    private function wordCount(string $value): int
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        if ($value === '') {
            return 0;
        }

        $parts = preg_split('/\s+/u', $value) ?: [];
        return count(array_filter($parts, static fn(string $v): bool => trim($v) !== ''));
    }

    private function domainKnowledge(string $url): string
    {
        $domain = $this->extractDomain($url);
        if ($domain === '') {
            return '';
        }

        $knowledge = [
            'also.com' => 'ALSO positioniert sich als führender Technologieanbieter für die ITK-Branche mit Zugang zu Waren und Services von über 800 Herstellern sowie Cloud-, IoT-, KI- und Cybersecurity-Angeboten.',
            't-systems.com' => 'T-Systems beschreibt ein End-to-End-Portfolio aus Consulting, Cloud, AI, Security und Connectivity mit mehr als 25.000 Mitarbeitenden in 26 Ländern.',
            'governikus.de' => 'Governikus fokussiert digitale Verwaltung mit sicheren Identitäten, sicherer Kommunikation und sicheren Daten — inklusive rechtsverbindlicher Prozesse für den Public Sector.',
            'siemens.com' => 'Siemens adressiert Digitalisierung industrieller Wertschöpfung mit Engineering-, Simulations- und KI-Lösungen und einem starken Fokus auf skalierbare Plattformen.',
            'bosch-sensortec.com' => 'Bosch Sensortec positioniert AI-basierte Sensorlösungen für Wearables, Robotics und IoT mit breitem Portfolio von Motion- und Umweltsensorik.',
            'adesso.de' => 'adesso verbindet Business, Menschen und Technologie und betont digitale Souveränität, branchenspezifische Beratung sowie langfristige Transformationsprojekte.',
            'sap.com' => 'SAP stellt globale Unternehmenslösungen bereit und hebt die effiziente Nutzung von Geschäftsdaten, Partnerökosysteme und skalierbare Plattformprozesse hervor.',
            'softwareone.com' => 'SoftwareOne fokussiert Optimierung von Software- und Cloud-Investitionen, Daten- und AI-Kompetenz sowie messbare Effizienzsteigerung entlang der gesamten IT-Wertschöpfung.',
            'fortinet.com' => 'Fortinet beschreibt eine AI-getriebene Security-Plattform mit breitem Produktportfolio, hoher Kundenbasis und Schwerpunkt auf konvergente Netzwerk- und Sicherheitsarchitektur.',
            'netatwork.de' => 'Net at Work ist im Kontext von Messaging, Collaboration und Security als spezialisierter Integrations- und Betriebsdienstleister positioniert.',
            'ceyoniq.com' => 'Ceyoniq adressiert digitale Geschäftsprozesse und Dokumentenmanagement mit Fokus auf strukturierte, rechtskonforme Informationsflüsse.',
            'bmwgroup.com' => 'BMW Group steht für globale Produktions- und Innovationsnetzwerke rund um Mobilität, Nachhaltigkeit und datengetriebene industrielle Transformation.',
        ];

        foreach ($knowledge as $needle => $snippet) {
            if (str_contains($domain, $needle)) {
                return $snippet;
            }
        }

        return '';
    }

    private function extractDomain(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        $host = parse_url(str_starts_with($url, 'http') ? $url : 'https://' . $url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return '';
        }

        return preg_replace('/^www\./i', '', strtolower($host)) ?: '';
    }

    private function cleanText(string $value, int $maxLen = 255): string
    {
        $value = trim(strip_tags($value));
        return function_exists('mb_substr') ? (string) mb_substr($value, 0, $maxLen, 'UTF-8') : substr($value, 0, $maxLen);
    }

    private function cleanTextarea(string $value, int $maxLen = 10000): string
    {
        $value = trim(strip_tags($value));
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        return function_exists('mb_substr') ? (string) mb_substr($value, 0, $maxLen, 'UTF-8') : substr($value, 0, $maxLen);
    }

    /** Mehrabsatz-Text: Tags entfernen, Leerraum glätten, Zeilenumbrüche und Absätze erhalten. */
    private function cleanLongText(string $value, int $maxLen): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", strip_tags($value));
        $value = preg_replace(['/[^\S\n]+/u', '/ ?\n ?/u', '/\n{3,}/'], [' ', "\n", "\n\n"], $value) ?? $value;
        $value = trim($value);

        return function_exists('mb_substr') ? (string) mb_substr($value, 0, $maxLen, 'UTF-8') : substr($value, 0, $maxLen);
    }

    private function cleanEditorJson(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $decoded = json_decode($value, true);
        if (!is_array($decoded)) {
            return null;
        }

        if (!isset($decoded['blocks']) || !is_array($decoded['blocks'])) {
            $decoded = ['time' => time() * 1000, 'blocks' => []];
        }

        return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: null;
    }

    private function editorJsonToFallbackText(string $json, int $maxLength): string
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded) || !isset($decoded['blocks']) || !is_array($decoded['blocks'])) {
            return '';
        }

        $allowedTextKeys = ['text', 'content', 'items', 'caption', 'title', 'message', 'quote', 'code', 'html', 'description'];
        $ignoredExactValues = ['left', 'right', 'center', 'justify', 'normal', 'small', 'medium', 'large', 'ordered', 'unordered', 'checklist', 'info', 'success', 'warning', 'danger'];
        $chunks = [];

        $appendChunk = static function (string $value) use (&$chunks, $ignoredExactValues): void {
            $value = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($value === '') {
                return;
            }

            $normalized = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
            if (in_array($normalized, $ignoredExactValues, true)) {
                return;
            }

            if (preg_match('/^(left|right|center|justify)(\s+(normal|small|medium|large))*$/iu', $normalized) === 1) {
                return;
            }

            $chunks[] = $value;
        };

        $collect = null;
        $collect = static function (mixed $value, ?string $currentKey = null) use (&$collect, $appendChunk, $allowedTextKeys): void {
            if (is_string($value)) {
                if ($currentKey !== null && in_array($currentKey, $allowedTextKeys, true)) {
                    $appendChunk($value);
                }
                return;
            }

            if (!is_array($value)) {
                return;
            }

            foreach ($value as $key => $item) {
                // Listen ohne Schlüssel (Tabellenzeilen, einfache Aufzählungen) gehören zum umgebenden Feld.
                $nextKey = is_string($key) ? strtolower(trim($key)) : $currentKey;
                if (is_string($item) || is_array($item)) {
                    $collect($item, $nextKey);
                }
            }
        };

        foreach ($decoded['blocks'] as $block) {
            if (!is_array($block)) {
                continue;
            }

            $data = $block['data'] ?? null;
            if (!is_array($data)) {
                continue;
            }

            $collect($data, null);
        }

        if ($chunks === []) {
            return '';
        }

        $deduplicated = [];
        foreach ($chunks as $chunk) {
            if ($deduplicated === [] || end($deduplicated) !== $chunk) {
                $deduplicated[] = $chunk;
            }
        }

        return $this->cleanLongText(implode("\n\n", $deduplicated), $maxLength);
    }

    private function cleanUrl(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (!str_starts_with($value, 'http://') && !str_starts_with($value, 'https://')) {
            $value = 'https://' . ltrim($value, '/');
        }
        // Umlaute: Domain in Punycode, Pfad prozentkodiert; sonst gälte „https://müller.de/über-uns“ als ungültig.
        if (preg_match('#^(https?://)([^/?\#]+)(.*)$#su', $value, $parts) === 1) {
            $value = $parts[1] . $this->asciiHost($parts[2])
                . preg_replace_callback('/[^\x21-\x7E]+/', static fn (array $m): string => rawurlencode($m[0]), $parts[3]);
        }

        // Spaltenlänge 600: eine abgeschnittene Adresse wäre falsch, eine zu lange bricht das Speichern ab.
        return mb_strlen($value, 'UTF-8') <= 600 && filter_var($value, FILTER_VALIDATE_URL) ? $value : '';
    }

    private function asciiHost(string $host): string
    {
        if (preg_match('/[^\x00-\x7F]/', $host) !== 1 || !function_exists('idn_to_ascii')) {
            return $host;
        }
        $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

        return is_string($ascii) && $ascii !== '' ? $ascii : $host;
    }

    private function cleanMediaUrl(string $value): string
    {
        if (class_exists('CMS_365NET_Experts_And_Companie')) {
            return CMS_365NET_Experts_And_Companie::normalizeMediaUrl($value);
        }

        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (preg_match('#^(?:/)?(?:uploads|media)(/|$)#i', $value) === 1 || preg_match('#^(?:/)?media-file(\?|$)#i', $value) === 1) {
            return '/' . ltrim($value, '/');
        }

        return filter_var($value, FILTER_VALIDATE_URL) ? $value : '';
    }

    private function cleanEmail(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $at = strrpos($value, '@');
        if ($at !== false) {
            $value = substr($value, 0, $at + 1) . $this->asciiHost(substr($value, $at + 1));
        }

        return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : '';
    }

    private function cleanInt(mixed $value): ?int
    {
        $string = trim((string) $value);
        if ($string === '' || preg_match('/^-?\d+$/', $string) !== 1) {
            return null;
        }
        $int = (int) $string;

        return abs($int) <= 2147483647 ? $int : null; // Spaltentyp INT
    }

    private function cleanPositiveInt(mixed $value): ?int
    {
        $int = $this->cleanInt($value);
        return $int !== null && $int > 0 ? $int : null;
    }

    /** Expert hat die Company gewechselt: Andere Companies führen ihn nicht mehr als verknüpften Expert. */
    private function releaseExpertFromOtherCompanies(int $expertId, ?int $companyId, ?int $previousCompanyId): void
    {
        if ($expertId <= 0 || $companyId === $previousCompanyId) {
            return;
        }

        try {
            $db = CMS\Database::instance();
            $db->prepare('UPDATE ' . $db->prefix() . self::TABLE_COMPANIES . ' SET linked_expert_id = NULL WHERE linked_expert_id = ? AND id <> ?')
                ->execute([$expertId, $companyId ?? 0]);
        } catch (Throwable $e) {
            $this->logLinkError('releaseExpertFromOtherCompanies', $e);
        }
    }

    /**
     * Verknüpfung Expert → Speaker auf der Speaker-Seite nachziehen. Die Company des Speakers wird nur ergänzt oder,
     * wenn sie vom bisherigen Unternehmen des Experts stammt, mit umgezogen; eine eigene Company bleibt erhalten.
     */
    private function syncSpeakerLinkForExpert(int $expertId, ?int $speakerId, ?int $companyId, ?int $previousSpeakerId, ?int $previousCompanyId): void
    {
        if ($expertId <= 0 || !$this->speakerLinkColumnsReady()) {
            return;
        }

        $db = CMS\Database::instance();
        $speakers = $db->prefix() . self::TABLE_SPEAKERS;

        try {
            if ($previousSpeakerId !== null && $previousSpeakerId !== $speakerId) {
                $db->prepare('UPDATE ' . $speakers . ' SET linked_expert_id = NULL WHERE id = ? AND linked_expert_id = ?')->execute([$previousSpeakerId, $expertId]);
            }

            $speaker = $speakerId !== null ? $this->getLinkedSpeaker($speakerId) : null;
            if ($speaker === null) {
                return;
            }

            $otherExpertId = $this->cleanPositiveInt($speaker->linked_expert_id ?? null);
            if ($otherExpertId !== null && $otherExpertId !== $expertId) {
                if ($previousSpeakerId === $speakerId) {
                    return; // Speaker wurde inzwischen anderweitig verknüpft: nicht zurückholen
                }
                $db->prepare('UPDATE ' . $db->prefix() . self::TABLE_EXPERTS . ' SET linked_speaker_id = NULL WHERE id = ? AND linked_speaker_id = ?')->execute([$otherExpertId, $speakerId]);
            }

            $speakerCompanyId = $this->followedLink(
                $this->cleanPositiveInt($speaker->linked_company_id ?? null),
                $companyId,
                $previousCompanyId,
                fn (int $id): bool => (int) ($this->getCompanyById($id)->linked_speaker_id ?? 0) === $speakerId
            );
            $db->prepare('UPDATE ' . $speakers . ' SET linked_expert_id = ?, linked_company_id = ? WHERE id = ?')->execute([$expertId, $speakerCompanyId, $speakerId]);
        } catch (Throwable $e) {
            $this->logLinkError('syncSpeakerLinkForExpert', $e);
        }
    }

    private function syncExpertLinkForCompany(int $companyId, ?int $expertId, ?int $previousExpertId): void
    {
        if ($companyId <= 0) {
            return;
        }

        $db = CMS\Database::instance();
        $expertsTable = $db->prefix() . self::TABLE_EXPERTS;

        try {
            if ($previousExpertId !== null && $previousExpertId !== $expertId) {
                $db->prepare('UPDATE ' . $expertsTable . ' SET linked_company_id = NULL WHERE id = ? AND linked_company_id = ?')->execute([$previousExpertId, $companyId]);
            }

            $expert = $expertId !== null ? $this->getExpertById($expertId) : null;
            if ($expert === null) {
                return;
            }

            $otherCompanyId = $this->cleanPositiveInt($expert->linked_company_id ?? null);
            if ($otherCompanyId !== null && $otherCompanyId !== $companyId) {
                if ($previousExpertId === $expertId) {
                    return; // Expert ist inzwischen gewechselt: Speichern dieser Company holt ihn nicht zurück
                }
                $db->prepare('UPDATE ' . $db->prefix() . self::TABLE_COMPANIES . ' SET linked_expert_id = NULL WHERE id = ? AND linked_expert_id = ?')->execute([$otherCompanyId, $expertId]);
            }

            $db->prepare('UPDATE ' . $expertsTable . ' SET linked_company_id = ? WHERE id = ?')->execute([$companyId, $expertId]);
        } catch (Throwable $e) {
            $this->logLinkError('syncExpertLinkForCompany', $e);
        }
    }

    /** Gegenstück zu syncSpeakerLinkForExpert() für das Company-Formular. */
    private function syncSpeakerLinkForCompany(int $companyId, ?int $speakerId, ?int $expertId, ?int $previousSpeakerId, ?int $previousExpertId): void
    {
        if ($companyId <= 0 || !$this->speakerLinkColumnsReady()) {
            return;
        }

        $db = CMS\Database::instance();
        $speakers = $db->prefix() . self::TABLE_SPEAKERS;

        try {
            if ($previousSpeakerId !== null && $previousSpeakerId !== $speakerId) {
                $db->prepare('UPDATE ' . $speakers . ' SET linked_company_id = NULL WHERE id = ? AND linked_company_id = ?')->execute([$previousSpeakerId, $companyId]);
            }

            $speaker = $speakerId !== null ? $this->getLinkedSpeaker($speakerId) : null;
            if ($speaker === null) {
                return;
            }

            $otherCompanyId = $this->cleanPositiveInt($speaker->linked_company_id ?? null);
            if ($otherCompanyId !== null && $otherCompanyId !== $companyId) {
                if ($previousSpeakerId === $speakerId) {
                    return; // Speaker wurde inzwischen anderweitig verknüpft: nicht zurückholen
                }
                $db->prepare('UPDATE ' . $db->prefix() . self::TABLE_COMPANIES . ' SET linked_speaker_id = NULL WHERE id = ? AND linked_speaker_id = ?')->execute([$otherCompanyId, $speakerId]);
            }

            $speakerExpertId = $this->followedLink(
                $this->cleanPositiveInt($speaker->linked_expert_id ?? null),
                $expertId,
                $previousExpertId,
                fn (int $id): bool => (int) ($this->getExpertById($id)->linked_speaker_id ?? 0) === $speakerId
            );
            $db->prepare('UPDATE ' . $speakers . ' SET linked_company_id = ?, linked_expert_id = ? WHERE id = ?')->execute([$companyId, $speakerExpertId, $speakerId]);
        } catch (Throwable $e) {
            $this->logLinkError('syncSpeakerLinkForCompany', $e);
        }
    }

    /**
     * Zweite Verknüpfung eines Speakers: leer → neuer Wert; stammt sie vom bisherigen Wert des gespeicherten Eintrags und
     * ist dort nicht selbst gesetzt → neuer Wert; sonst unverändert.
     *
     * @param callable(int):bool $isOwnLink
     */
    private function followedLink(?int $current, ?int $new, ?int $previous, callable $isOwnLink): ?int
    {
        if ($current === null) {
            return $new;
        }

        return $current === $previous && $previous !== $new && !$isOwnLink($current) ? $new : $current;
    }

    private function speakerLinkColumnsReady(): bool
    {
        return $this->tableExists(self::TABLE_SPEAKERS)
            && array_diff(['linked_expert_id', 'linked_company_id'], $this->getExistingColumns(self::TABLE_SPEAKERS)) === [];
    }

    private function logLinkError(string $area, Throwable $e): void
    {
        error_log('CMS 365NET Experts & Companies [' . $area . ']: ' . $e->getMessage());
    }

    private function syncExistingSpeakerLinks(): void
    {
        if (!$this->tableExists('365net_event_speakers')) {
            return;
        }

        $speakerColumns = $this->getExistingColumns('365net_event_speakers');
        if ($speakerColumns === [] || !in_array('id', $speakerColumns, true)) {
            return;
        }

        $db = CMS\Database::instance();
        $speakersTable = $db->prefix() . '365net_event_speakers';

        try {
            $expertColumns = $this->getExistingColumns(self::TABLE_EXPERTS);
            if (in_array('linked_speaker_id', $expertColumns, true)) {
                $expertSelect = 'SELECT id, linked_speaker_id' . (in_array('linked_company_id', $expertColumns, true) ? ', linked_company_id' : '')
                    . ' FROM ' . $db->prefix() . self::TABLE_EXPERTS
                    . ' WHERE linked_speaker_id IS NOT NULL AND linked_speaker_id > 0 LIMIT 2000';

                $experts = $db->prepare($expertSelect);
                $experts->execute([]);

                foreach ($experts->fetchAll() ?: [] as $expert) {
                    if (!is_object($expert)) {
                        continue;
                    }

                    $speakerId = max(0, (int) ($expert->linked_speaker_id ?? 0));
                    $expertId = max(0, (int) ($expert->id ?? 0));
                    if ($speakerId <= 0 || $expertId <= 0) {
                        continue;
                    }

                    $expertCompanyId = max(0, (int) ($expert->linked_company_id ?? 0));
                    if (in_array('linked_expert_id', $speakerColumns, true) && in_array('linked_company_id', $speakerColumns, true)) {
                        $stmt = $db->prepare('UPDATE ' . $speakersTable . ' SET linked_expert_id = COALESCE(linked_expert_id, ?), linked_company_id = COALESCE(linked_company_id, ?) WHERE id = ?');
                        $stmt->execute([$expertId, $expertCompanyId > 0 ? $expertCompanyId : null, $speakerId]);
                    } elseif (in_array('linked_expert_id', $speakerColumns, true)) {
                        $stmt = $db->prepare('UPDATE ' . $speakersTable . ' SET linked_expert_id = COALESCE(linked_expert_id, ?) WHERE id = ?');
                        $stmt->execute([$expertId, $speakerId]);
                    }
                }
            }

            $companyColumns = $this->getExistingColumns(self::TABLE_COMPANIES);
            if (in_array('linked_speaker_id', $companyColumns, true)) {
                $companySelect = 'SELECT id, linked_speaker_id' . (in_array('linked_expert_id', $companyColumns, true) ? ', linked_expert_id' : '')
                    . ' FROM ' . $db->prefix() . self::TABLE_COMPANIES
                    . ' WHERE linked_speaker_id IS NOT NULL AND linked_speaker_id > 0 LIMIT 2000';

                $companies = $db->prepare($companySelect);
                $companies->execute([]);

                foreach ($companies->fetchAll() ?: [] as $company) {
                    if (!is_object($company)) {
                        continue;
                    }

                    $speakerId = max(0, (int) ($company->linked_speaker_id ?? 0));
                    $companyId = max(0, (int) ($company->id ?? 0));
                    if ($speakerId <= 0 || $companyId <= 0 || !in_array('linked_company_id', $speakerColumns, true)) {
                        continue;
                    }

                    $companyExpertId = max(0, (int) ($company->linked_expert_id ?? 0));
                    if (in_array('linked_expert_id', $speakerColumns, true)) {
                        $stmt = $db->prepare('UPDATE ' . $speakersTable . ' SET linked_company_id = COALESCE(linked_company_id, ?), linked_expert_id = COALESCE(linked_expert_id, ?) WHERE id = ?');
                        $stmt->execute([$companyId, $companyExpertId > 0 ? $companyExpertId : null, $speakerId]);
                    } else {
                        $stmt = $db->prepare('UPDATE ' . $speakersTable . ' SET linked_company_id = COALESCE(linked_company_id, ?) WHERE id = ?');
                        $stmt->execute([$companyId, $speakerId]);
                    }
                }
            }
        } catch (Throwable) {
        }
    }

    private function cleanDecimal(mixed $value): ?float
    {
        $string = trim((string) $value);
        if ($string === '') {
            return null;
        }

        // Deutsche Schreibweise: Punkt als Tausendertrenner („1.200“, „1.200,50“), Komma als Dezimalzeichen.
        $normalized = preg_replace('/[\s€]+/u', '', $string) ?? $string;
        if (preg_match('/^-?\d{1,3}(?:\.\d{3})+(?:,\d+)?$/', $normalized) === 1) {
            $normalized = str_replace('.', '', $normalized);
        } elseif (preg_match('/^-?\d{1,3}(?:,\d{3})+\.\d+$/', $normalized) === 1) { // englisch: „1,200.50“
            $normalized = str_replace(',', '', $normalized);
        }
        $normalized = str_replace(',', '.', $normalized);
        if (!is_numeric($normalized)) {
            return null;
        }

        return abs((float) $normalized) < 99999999.995 ? (float) $normalized : null; // Spaltentyp DECIMAL(10,2)
    }
}
