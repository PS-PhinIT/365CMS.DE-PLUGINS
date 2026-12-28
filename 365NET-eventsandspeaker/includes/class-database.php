<?php
/**
 * Datenbank- und Seed-Manager für 365NET Events & Speaker.
 *
 * @package CMS_365NETEvents
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_365NET_Events_Database
{
    private static ?self $instance = null;
    private const SCHEMA_VERSION = '4.2.0';
    private const MAX_LIST_LIMIT = 300;
    private const BACKFILL_BATCH = 25;

    /** Eigene Tabellen (ohne Präfix) in Lösch-Reihenfolge (Relationen zuerst). */
    public const TABLES = ['365net_event_speaker_rel', '365net_events', '365net_event_speakers', '365net_event_settings'];

    /** Einstellungen, die nicht über das allgemeine Einstellungsformular geschrieben werden. */
    private const INTERNAL_SETTING_KEYS = ['schema_version', 'google_api_key', 'google_cse_id', 'speaker_backfill_cursor', 'seeded', 'source_schema'];

    /** Core-Option mit der installierten Schema-Version (Autoload, keine Abfrage je Anfrage). */
    public const SCHEMA_OPTION = 'cms_365neteventsandspeaker_db_version';

    /** Schema-Option des Nachbar-Plugins: Ändert sie sich, werden dessen Tabellen/Spalten neu eingelesen. */
    private const EXCOMP_SCHEMA_OPTION = 'cms_365netexpertsandcompanie_db_version';

    /** Adressfelder (VARCHAR(600)), die beim Speichern geprüft werden. */
    private const URL_FIELDS = ['website', 'online_url', 'registration_url', 'ticket_url', 'linkedin_url', 'x_url', 'youtube_url', 'github_url'];

    /** Slug des Nachbar-Plugins „365NET Experts & Companies“ (Verknüpfung nur, wenn aktiv). */
    private const EXCOMP_PLUGIN_SLUG = 'cms-365netexpertsandcompanie';

    /** Spalten, die Listen (Admin, Archiv) benötigen – ohne große JSON-/Langtextfelder. */
    private const EVENT_LIST_COLUMNS = [
        'id', 'unique_id', 'source_nr', 'title', 'slug', 'start_date', 'end_date', 'date_label', 'end_date_label',
        'location', 'organizer', 'category', 'event_type', 'website', 'description', 'excerpt', 'image_url', 'image_alt',
        'image_bg_color', 'contact_name', 'registration_url', 'ticket_url', 'linked_company_id', 'linked_expert_id',
        'featured', 'status', 'created_at', 'updated_at',
    ];

    private const SPEAKER_LIST_COLUMNS = [
        'id', 'unique_id', 'first_name', 'last_name', 'display_name', 'slug', 'company', 'topic', 'award', 'website',
        'bio', 'avatar_url', 'avatar_alt', 'location', 'speaking_formats', 'email', 'linked_expert_id', 'linked_company_id',
        'featured', 'status', 'created_at', 'updated_at',
    ];

    /** @var array<string, string>|null Einstellungen je Anfrage (wird beim Schreiben verworfen) */
    private ?array $settingsCache = null;

    /** @var array{key: string, company: string, expert: string, columns: array<string, array<int, string>>}|null Quelltabellen für Firmen/Experten */
    private ?array $sourceSchema = null;

    /** Grund, warum saveEvent()/saveSpeaker() zuletzt false geliefert hat (Schlüssel der Admin-Meldung). */
    private string $saveError = '';

    private ?bool $excompActive = null;

    /** @var array<string, bool> */
    private array $tableExistsCache = [];

    /** @var array<string, array<int, string>> */
    private array $tableColumnsCache = [];

    /** @var array<string, string>|null */
    private ?array $dotEnvCache = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {}

    /**
     * Legt/aktualisiert Tabellen idempotent; Seed-Daten nur bei der Erstinstallation.
     */
    public function ensureSchema(): void
    {
        $previous = $this->installedSchemaVersion();
        $this->createTables();
        $this->settingsCache = null;
        $this->settingRowsCache = null;

        // Öffentliche Seiten verlassen sich auf die gespeicherte Version (kein SHOW COLUMNS): nur bei vollständigen Spalten setzen.
        $missing = $this->missingColumns();
        if ($missing !== []) {
            $this->logDatabaseWarning('ensure_schema', new RuntimeException('Fehlende Spalten: ' . implode(', ', $missing)));
            return;
        }

        $this->seedDefaults($previous !== '');
        $this->purgeNonPersonSpeakers();
        $this->autoLinkExistingRecords();
        $this->migrateSettings($previous !== '' ? $previous : '0');
        $this->saveSetting('schema_version', self::SCHEMA_VERSION);
        self::storeSchemaOption(self::SCHEMA_VERSION);
    }

    /** Zuletzt eingerichtete Schema-Version ('' = noch nie eingerichtet). */
    private function installedSchemaVersion(): string
    {
        $stored = self::storedSchemaOption();
        if ($stored !== '') {
            return $stored;
        }

        $db = CMS\Database::instance();

        return $db->tableExists($db->prefix() . '365net_event_settings')
            ? (string) ($this->loadSettingRows()['schema_version'] ?? '')
            : '';
    }

    /** @return array<int, string> laut Code nötige, in der Datenbank fehlende Spalten */
    private function missingColumns(): array
    {
        $missing = [];
        foreach (['365net_events' => $this->allEventColumns(), '365net_event_speakers' => $this->allSpeakerColumns()] as $table => $wanted) {
            $existing = $this->getExistingColumns($table);
            foreach ($existing !== [] ? array_diff($wanted, $existing) : [] as $column) {
                $missing[] = $table . '.' . $column;
            }
        }

        return $missing;
    }

    /** Einmalige Anpassungen gespeicherter Einstellungen beim Versionswechsel. */
    private function migrateSettings(string $previous): void
    {
        $rows = $this->loadSettingRows();
        // 4.1.0: Die Containerbreite folgt standardmäßig dem Theme. Der bisherige Standard 1160 wird einmalig
        // auf 0 gesetzt; ein danach bewusst gesetzter Wert 1160 bleibt erhalten.
        if (version_compare($previous, '4.1.0', '<') && (string) ($rows['layout_container_width'] ?? '') === '1160') {
            $this->saveSetting('layout_container_width', '0');
        }
        // 4.2.0: Diese Event-Arten wurden bisher bei jedem Lesen ergänzt und ließen sich nicht entfernen.
        if (version_compare($previous, '4.2.0', '<') && isset($rows['taxonomy_event_types'])) {
            $this->saveSetting('taxonomy_event_types', $this->ensureOptionListContains(
                (string) $rows['taxonomy_event_types'],
                ['Konferenz & Messe', 'Konferenz & Workshops', 'Kongress', 'Kongress & Messe', 'Kongress & Workshops', 'Festival']
            ));
        }
    }

    /**
     * Prüft mit einer Abfrage, ob Tabellen und Seeds zum Code-Stand passen. ensureSchema() legt Tabellen an,
     * seedet und verknüpft alle Events/Speaker per UPDATE; das darf nicht bei jedem Seitenaufruf laufen.
     */
    public function isSchemaCurrent(): bool
    {
        if (self::storedSchemaOption() === self::SCHEMA_VERSION) {
            return true;
        }

        try {
            $db = CMS\Database::instance();
            // Vor der ersten Installation fehlt die Tabelle: nicht abfragen (sonst protokolliert der Core einen SQL-Fehler).
            if (!$db->tableExists($db->prefix() . '365net_event_settings')) {
                return false;
            }
            $stmt = $db->prepare("SELECT setting_value FROM {$db->prefix()}365net_event_settings WHERE setting_key = 'schema_version' LIMIT 1");
            $stmt->execute([]);
            $row = $stmt->fetch();

            $current = $row !== false && $row !== null && (string) ($row->setting_value ?? '') === self::SCHEMA_VERSION;
            if ($current) {
                // Bestehende Installationen (vor 4.0.1): Version einmalig in die Autoload-Option übernehmen.
                self::storeSchemaOption(self::SCHEMA_VERSION);
            }

            return $current;
        } catch (Throwable) {
            return false;
        }
    }

    /** Schema-Version aus den Autoload-Optionen des Cores (OptionStore, keine eigene Abfrage). */
    private static function storedSchemaOption(): string
    {
        try {
            if (class_exists('CMS\\Services\\OptionStore')) {
                return (string) CMS\Services\OptionStore::getInstance()->get(self::SCHEMA_OPTION, '');
            }
        } catch (Throwable) {
        }

        return '';
    }

    private static function storeSchemaOption(string $version): void
    {
        try {
            if (function_exists('update_option')) {
                update_option(self::SCHEMA_OPTION, $version);
            }
        } catch (Throwable) {
        }
    }

    private static function deleteSchemaOption(): void
    {
        try {
            $db = CMS\Database::instance();
            $db->prepare('DELETE FROM ' . $db->prefix() . 'settings WHERE option_name = ?')->execute([self::SCHEMA_OPTION]);
        } catch (Throwable) {
        }
    }

    private function createTables(): void
    {
        $db = CMS\Database::instance();
        $pdo = $db->getPdo();
        $p = $db->prefix();

        $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}365net_events (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            unique_id VARCHAR(80) NOT NULL,
            source_nr INT UNSIGNED DEFAULT NULL,
            title VARCHAR(255) NOT NULL,
            slug VARCHAR(255) NOT NULL,
            start_date DATE DEFAULT NULL,
            end_date DATE DEFAULT NULL,
            date_label VARCHAR(80) DEFAULT NULL,
            end_date_label VARCHAR(80) DEFAULT NULL,
            location VARCHAR(255) DEFAULT NULL,
            organizer VARCHAR(255) DEFAULT NULL,
            source_column VARCHAR(255) DEFAULT NULL,
            category VARCHAR(255) DEFAULT NULL,
            event_type VARCHAR(120) DEFAULT NULL,
            price VARCHAR(120) DEFAULT NULL,
            website VARCHAR(600) DEFAULT NULL,
            description TEXT DEFAULT NULL,
            description_json LONGTEXT DEFAULT NULL,
            excerpt TEXT DEFAULT NULL,
            image_url VARCHAR(600) DEFAULT NULL,
            image_alt VARCHAR(255) DEFAULT NULL,
            image_bg_color VARCHAR(7) DEFAULT NULL,
            gallery_json LONGTEXT DEFAULT NULL,
            categories VARCHAR(500) DEFAULT NULL,
            tags VARCHAR(700) DEFAULT NULL,
            target_audience VARCHAR(255) DEFAULT NULL,
            event_format VARCHAR(80) DEFAULT NULL,
            attendance_mode VARCHAR(80) DEFAULT NULL,
            difficulty_level VARCHAR(80) DEFAULT NULL,
            language VARCHAR(80) DEFAULT NULL,
            timezone VARCHAR(80) DEFAULT NULL,
            start_time VARCHAR(20) DEFAULT NULL,
            end_time VARCHAR(20) DEFAULT NULL,
            venue_name VARCHAR(255) DEFAULT NULL,
            street VARCHAR(255) DEFAULT NULL,
            postal_code VARCHAR(30) DEFAULT NULL,
            city VARCHAR(120) DEFAULT NULL,
            country VARCHAR(120) DEFAULT NULL,
            online_url VARCHAR(600) DEFAULT NULL,
            registration_url VARCHAR(600) DEFAULT NULL,
            ticket_url VARCHAR(600) DEFAULT NULL,
            price_class VARCHAR(80) DEFAULT NULL,
            price_min DECIMAL(10,2) DEFAULT NULL,
            price_max DECIMAL(10,2) DEFAULT NULL,
            currency VARCHAR(10) DEFAULT NULL,
            early_bird_until DATE DEFAULT NULL,
            capacity INT UNSIGNED DEFAULT NULL,
            contact_name VARCHAR(180) DEFAULT NULL,
            contact_email VARCHAR(180) DEFAULT NULL,
            contact_phone VARCHAR(80) DEFAULT NULL,
            linked_company_id INT UNSIGNED DEFAULT NULL,
            linked_expert_id INT UNSIGNED DEFAULT NULL,
            sponsors TEXT DEFAULT NULL,
            accessibility TEXT DEFAULT NULL,
            seo_title VARCHAR(255) DEFAULT NULL,
            seo_description VARCHAR(320) DEFAULT NULL,
            og_image_url VARCHAR(600) DEFAULT NULL,
            featured TINYINT(1) NOT NULL DEFAULT 0,
            status ENUM('draft','published') NOT NULL DEFAULT 'published',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_id (unique_id),
            UNIQUE KEY slug (slug),
            INDEX idx_status_start (status, start_date),
            INDEX idx_source_nr (source_nr),
            INDEX idx_linked_company (linked_company_id),
            INDEX idx_linked_expert (linked_expert_id),
            INDEX idx_location (location)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}365net_event_speakers (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            unique_id VARCHAR(100) NOT NULL,
            first_name VARCHAR(120) DEFAULT NULL,
            last_name VARCHAR(120) DEFAULT NULL,
            display_name VARCHAR(255) NOT NULL,
            slug VARCHAR(255) NOT NULL,
            company VARCHAR(255) DEFAULT NULL,
            topic VARCHAR(500) DEFAULT NULL,
            award VARCHAR(255) DEFAULT NULL,
            website VARCHAR(600) DEFAULT NULL,
            bio TEXT DEFAULT NULL,
            bio_json LONGTEXT DEFAULT NULL,
            avatar_url VARCHAR(600) DEFAULT NULL,
            avatar_alt VARCHAR(255) DEFAULT NULL,
            theme_image_url VARCHAR(600) DEFAULT NULL,
            theme_image_alt VARCHAR(255) DEFAULT NULL,
            categories VARCHAR(500) DEFAULT NULL,
            tags VARCHAR(700) DEFAULT NULL,
            specializations VARCHAR(700) DEFAULT NULL,
            languages VARCHAR(255) DEFAULT NULL,
            speaker_type VARCHAR(80) DEFAULT NULL,
            price_class VARCHAR(80) DEFAULT NULL,
            fee_min DECIMAL(10,2) DEFAULT NULL,
            fee_max DECIMAL(10,2) DEFAULT NULL,
            currency VARCHAR(10) DEFAULT NULL,
            speaking_formats VARCHAR(255) DEFAULT NULL,
            availability VARCHAR(255) DEFAULT NULL,
            email VARCHAR(180) DEFAULT NULL,
            phone VARCHAR(80) DEFAULT NULL,
            location VARCHAR(180) DEFAULT NULL,
            linked_expert_id INT UNSIGNED DEFAULT NULL,
            linked_company_id INT UNSIGNED DEFAULT NULL,
            linkedin_url VARCHAR(600) DEFAULT NULL,
            x_url VARCHAR(600) DEFAULT NULL,
            youtube_url VARCHAR(600) DEFAULT NULL,
            github_url VARCHAR(600) DEFAULT NULL,
            seo_title VARCHAR(255) DEFAULT NULL,
            seo_description VARCHAR(320) DEFAULT NULL,
            og_image_url VARCHAR(600) DEFAULT NULL,
            featured TINYINT(1) NOT NULL DEFAULT 0,
            status ENUM('draft','published') NOT NULL DEFAULT 'published',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_id (unique_id),
            UNIQUE KEY slug (slug),
            INDEX idx_status_name (status, last_name, first_name),
            INDEX idx_linked_expert (linked_expert_id),
            INDEX idx_linked_company (linked_company_id),
            INDEX idx_company (company)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}365net_event_speaker_rel (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            event_id INT UNSIGNED NOT NULL,
            speaker_id INT UNSIGNED NOT NULL,
            speaker_nr INT UNSIGNED DEFAULT NULL,
            topic VARCHAR(500) DEFAULT NULL,
            award VARCHAR(255) DEFAULT NULL,
            website VARCHAR(600) DEFAULT NULL,
            row_payload LONGTEXT DEFAULT NULL,
            sort_order INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_relation (event_id, speaker_id, speaker_nr),
            INDEX idx_event (event_id),
            INDEX idx_speaker (speaker_id),
            FOREIGN KEY (event_id) REFERENCES {$p}365net_events(id) ON DELETE CASCADE,
            FOREIGN KEY (speaker_id) REFERENCES {$p}365net_event_speakers(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}365net_event_settings (
            setting_key VARCHAR(120) NOT NULL PRIMARY KEY,
            setting_value LONGTEXT DEFAULT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->migrateMetaColumns();
        $this->ensureIndexes();
    }

    /**
     * Ergänzt Indizes für Sortierung/Filter der Listen, Sitemap und Suche (idempotent über SHOW INDEX).
     */
    private function ensureIndexes(): void
    {
        $indexes = [
            '365net_events' => ['idx_status_updated' => '(status, updated_at)', 'idx_start_date' => '(start_date)'],
            '365net_event_speakers' => ['idx_status_updated' => '(status, updated_at)', 'idx_email' => '(email)', 'idx_display_name' => '(display_name)'],
        ];

        $db = CMS\Database::instance();
        foreach ($indexes as $table => $definitions) {
            $fullTable = $db->prefix() . $table;
            try {
                $stmt = $db->prepare("SHOW INDEX FROM `{$fullTable}`");
                $stmt->execute([]);
                $existing = [];
                foreach ($stmt->fetchAll() as $row) {
                    $name = is_object($row) ? ($row->Key_name ?? null) : ($row['Key_name'] ?? null);
                    if (is_string($name)) {
                        $existing[$name] = true;
                    }
                }
                foreach ($definitions as $name => $columns) {
                    if (!isset($existing[$name])) {
                        $db->getPdo()->exec("ALTER TABLE `{$fullTable}` ADD INDEX `{$name}` {$columns}");
                    }
                }
            } catch (Throwable $e) {
                $this->logDatabaseWarning('ensure_indexes_' . $table, $e);
            }
        }
    }

    /**
     * Entfernt alle Tabellen des Plugins (nur beim Löschen des Plugins).
     */
    public function dropTables(): void
    {
        $db = CMS\Database::instance();
        $pdo = $db->getPdo();
        foreach (self::TABLES as $table) {
            $pdo->exec('DROP TABLE IF EXISTS `' . $db->prefix() . $table . '`');
        }
        self::deleteSchemaOption();
        $this->settingsCache = null;
        $this->settingRowsCache = null;
        $this->sourceSchema = null;
        $this->tableExistsCache = [];
        $this->tableColumnsCache = [];
    }

    /** Sind alle Tabellen des Plugins vorhanden? (für Systemhinweise und den System-Check) */
    public function tablesPresent(): bool
    {
        try {
            $db = CMS\Database::instance();
            foreach (self::TABLES as $table) {
                if (!$db->tableExists($db->prefix() . $table)) {
                    return false;
                }
            }

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Ist „365NET Experts & Companies“ aktiv? Nur dann werden dessen Tabellen gelesen bzw. verknüpft. */
    public function isExcompActive(): bool
    {
        if ($this->excompActive !== null) {
            return $this->excompActive;
        }

        $active = defined('CMS_365NET_EXCOMP_VERSION');
        if (!$active && class_exists('CMS\\PluginManager') && method_exists('CMS\\PluginManager', 'instance')) {
            try {
                $active = CMS\PluginManager::instance()->isPluginActive(self::EXCOMP_PLUGIN_SLUG);
            } catch (Throwable) {
                $active = false;
            }
        }

        return $this->excompActive = $active;
    }

    private function migrateMetaColumns(): void
    {
        $eventColumns = $this->eventMetaColumnDefinitions();

        foreach ($eventColumns as $column => $definition) {
            try {
                $this->ensureColumn('365net_events', $column, $definition);
            } catch (Throwable $e) {
                $this->logDatabaseWarning('migrate_event_column_' . $column, $e);
            }
        }

        $speakerColumns = $this->speakerMetaColumnDefinitions();

        foreach ($speakerColumns as $column => $definition) {
            try {
                $this->ensureColumn('365net_event_speakers', $column, $definition);
            } catch (Throwable $e) {
                $this->logDatabaseWarning('migrate_speaker_column_' . $column, $e);
            }
        }
    }

    /** @return array<string, string> */
    private function eventMetaColumnDefinitions(): array
    {
        return [
            'description_json' => 'description_json LONGTEXT DEFAULT NULL',
            'excerpt' => 'excerpt TEXT DEFAULT NULL',
            'image_url' => 'image_url VARCHAR(600) DEFAULT NULL',
            'image_alt' => 'image_alt VARCHAR(255) DEFAULT NULL',
            'image_bg_color' => 'image_bg_color VARCHAR(7) DEFAULT NULL',
            'gallery_json' => 'gallery_json LONGTEXT DEFAULT NULL',
            'categories' => 'categories VARCHAR(500) DEFAULT NULL',
            'tags' => 'tags VARCHAR(700) DEFAULT NULL',
            'target_audience' => 'target_audience VARCHAR(255) DEFAULT NULL',
            'event_format' => 'event_format VARCHAR(80) DEFAULT NULL',
            'attendance_mode' => 'attendance_mode VARCHAR(80) DEFAULT NULL',
            'difficulty_level' => 'difficulty_level VARCHAR(80) DEFAULT NULL',
            'language' => 'language VARCHAR(80) DEFAULT NULL',
            'timezone' => 'timezone VARCHAR(80) DEFAULT NULL',
            'start_time' => 'start_time VARCHAR(20) DEFAULT NULL',
            'end_time' => 'end_time VARCHAR(20) DEFAULT NULL',
            'venue_name' => 'venue_name VARCHAR(255) DEFAULT NULL',
            'street' => 'street VARCHAR(255) DEFAULT NULL',
            'postal_code' => 'postal_code VARCHAR(30) DEFAULT NULL',
            'city' => 'city VARCHAR(120) DEFAULT NULL',
            'country' => 'country VARCHAR(120) DEFAULT NULL',
            'online_url' => 'online_url VARCHAR(600) DEFAULT NULL',
            'registration_url' => 'registration_url VARCHAR(600) DEFAULT NULL',
            'ticket_url' => 'ticket_url VARCHAR(600) DEFAULT NULL',
            'price_class' => 'price_class VARCHAR(80) DEFAULT NULL',
            'price_min' => 'price_min DECIMAL(10,2) DEFAULT NULL',
            'price_max' => 'price_max DECIMAL(10,2) DEFAULT NULL',
            'currency' => 'currency VARCHAR(10) DEFAULT NULL',
            'early_bird_until' => 'early_bird_until DATE DEFAULT NULL',
            'capacity' => 'capacity INT UNSIGNED DEFAULT NULL',
            'contact_name' => 'contact_name VARCHAR(180) DEFAULT NULL',
            'contact_email' => 'contact_email VARCHAR(180) DEFAULT NULL',
            'contact_phone' => 'contact_phone VARCHAR(80) DEFAULT NULL',
            'linked_company_id' => 'linked_company_id INT UNSIGNED DEFAULT NULL',
            'linked_expert_id' => 'linked_expert_id INT UNSIGNED DEFAULT NULL',
            'sponsors' => 'sponsors TEXT DEFAULT NULL',
            'accessibility' => 'accessibility TEXT DEFAULT NULL',
            'seo_title' => 'seo_title VARCHAR(255) DEFAULT NULL',
            'seo_description' => 'seo_description VARCHAR(320) DEFAULT NULL',
            'og_image_url' => 'og_image_url VARCHAR(600) DEFAULT NULL',
            'featured' => 'featured TINYINT(1) NOT NULL DEFAULT 0',
        ];
    }

    /** @return array<string, string> */
    private function speakerMetaColumnDefinitions(): array
    {
        return [
            'bio_json' => 'bio_json LONGTEXT DEFAULT NULL',
            'avatar_url' => 'avatar_url VARCHAR(600) DEFAULT NULL',
            'avatar_alt' => 'avatar_alt VARCHAR(255) DEFAULT NULL',
            'theme_image_url' => 'theme_image_url VARCHAR(600) DEFAULT NULL',
            'theme_image_alt' => 'theme_image_alt VARCHAR(255) DEFAULT NULL',
            'categories' => 'categories VARCHAR(500) DEFAULT NULL',
            'tags' => 'tags VARCHAR(700) DEFAULT NULL',
            'specializations' => 'specializations VARCHAR(700) DEFAULT NULL',
            'languages' => 'languages VARCHAR(255) DEFAULT NULL',
            'speaker_type' => 'speaker_type VARCHAR(80) DEFAULT NULL',
            'price_class' => 'price_class VARCHAR(80) DEFAULT NULL',
            'fee_min' => 'fee_min DECIMAL(10,2) DEFAULT NULL',
            'fee_max' => 'fee_max DECIMAL(10,2) DEFAULT NULL',
            'currency' => 'currency VARCHAR(10) DEFAULT NULL',
            'speaking_formats' => 'speaking_formats VARCHAR(255) DEFAULT NULL',
            'availability' => 'availability VARCHAR(255) DEFAULT NULL',
            'email' => 'email VARCHAR(180) DEFAULT NULL',
            'phone' => 'phone VARCHAR(80) DEFAULT NULL',
            'location' => 'location VARCHAR(180) DEFAULT NULL',
            'linked_expert_id' => 'linked_expert_id INT UNSIGNED DEFAULT NULL',
            'linked_company_id' => 'linked_company_id INT UNSIGNED DEFAULT NULL',
            'linkedin_url' => 'linkedin_url VARCHAR(600) DEFAULT NULL',
            'x_url' => 'x_url VARCHAR(600) DEFAULT NULL',
            'youtube_url' => 'youtube_url VARCHAR(600) DEFAULT NULL',
            'github_url' => 'github_url VARCHAR(600) DEFAULT NULL',
            'seo_title' => 'seo_title VARCHAR(255) DEFAULT NULL',
            'seo_description' => 'seo_description VARCHAR(320) DEFAULT NULL',
            'og_image_url' => 'og_image_url VARCHAR(600) DEFAULT NULL',
            'featured' => 'featured TINYINT(1) NOT NULL DEFAULT 0',
        ];
    }

    private function ensureColumn(string $table, string $column, string $definition): void
    {
        $db = CMS\Database::instance();
        $fullTable = $db->prefix() . $table;
        $columns = $this->getExistingColumns($table);
        if ($columns !== [] && in_array($column, $columns, true)) {
            return;
        }

        $db->getPdo()->exec("ALTER TABLE `{$fullTable}` ADD COLUMN {$definition}");
        unset($this->tableColumnsCache[$table]);
    }

    /**
     * Spielt die mitgelieferten Events genau einmal ein. Danach steht „seeded“ in den Einstellungen: Hat der Admin
     * alle Events gelöscht, dürfen sie weder beim Update noch beim erneuten Aktivieren zurückkommen.
     */
    private function seedDefaults(bool $existingInstall): void
    {
        if (($this->loadSettingRows()['seeded'] ?? '') === '1') {
            return;
        }

        $db = CMS\Database::instance();
        $p = $db->prefix();

        $countStmt = $db->prepare("SELECT COUNT(*) FROM {$p}365net_events");
        $countStmt->execute([]);
        if ($existingInstall || (int) $countStmt->fetchColumn() > 0) {
            $this->saveSetting('seeded', '1');
            return;
        }

        $seedFile = CMS_365NET_EVENTS_PLUGIN_DIR . 'defaults/seed-data.php';
        if (!is_file($seedFile)) {
            return;
        }

        /** @var array<int, array<string, string>> $rows */
        $rows = require $seedFile;
        if ($rows === []) {
            return;
        }

        $pdo = $db->getPdo();
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $this->insertSeedRows($rows);
            $this->saveSetting('seeded', '1');
            if ($ownTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            // Kein halb eingespielter Bestand: Der nächste Versuch beginnt wieder mit leeren Tabellen.
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @param array<int, array<string, string>> $rows */
    private function insertSeedRows(array $rows): void
    {
        $db = CMS\Database::instance();
        $p = $db->prefix();

        $eventStmt = $db->prepare("INSERT IGNORE INTO {$p}365net_events
            (unique_id, source_nr, title, slug, start_date, end_date, date_label, end_date_label, location, organizer, source_column, category, event_type, price, website, description, excerpt, seo_description, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        $speakerStmt = $db->prepare("INSERT IGNORE INTO {$p}365net_event_speakers
            (unique_id, first_name, last_name, display_name, slug, company, topic, award, website, bio, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        $relStmt = $db->prepare("INSERT IGNORE INTO {$p}365net_event_speaker_rel
            (event_id, speaker_id, speaker_nr, topic, award, website, row_payload, sort_order)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

        $eventsByUnique = [];
        $speakersByUnique = [];
        $order = 0;

        foreach ($rows as $row) {
            $order++;
            $sourceNr = (int) ($row['nr'] ?? 0);
            $title = $this->cleanText((string) ($row['event_name'] ?? ''), 255);
            if ($sourceNr <= 0 || $title === '') {
                continue;
            }

            $eventUnique = 'event-' . $sourceNr;
            $eventSlug = $this->uniqueSlug($title . '-' . $sourceNr);
            $start = $this->parseGermanDate((string) ($row['wann'] ?? ''));
            $end = $this->parseGermanDate((string) ($row['bis_wann'] ?? ''));
            $dateLabel = $this->cleanText((string) ($row['wann'] ?? ''), 80);
            $endDateLabel = $this->cleanText((string) ($row['bis_wann'] ?? ''), 80);
            $location = $this->cleanText((string) ($row['ort'] ?? ''), 255);
            $organizer = $this->cleanText((string) ($row['veranstalter'] ?? ''), 255);
            $sourceColumn = $this->cleanText((string) ($row['spalte1'] ?? ''), 255);
            $category = $this->cleanText((string) ($row['thema_kategorie'] ?? ''), 255);
            $eventType = $this->cleanText((string) ($row['event_art'] ?? ''), 120);
            $price = $this->cleanText((string) ($row['preis'] ?? ''), 120);
            $website = $this->cleanUrl((string) ($row['website'] ?? ''));
            $description = $this->cleanTextarea((string) ($row['description'] ?? ''), 10000);
            if ($description === '') {
                $description = $category;
            }
            $excerpt = $this->seedExcerpt($description);
            $seoDescription = $this->seedSeoDescription($description);

            if (!isset($eventsByUnique[$eventUnique])) {
                $eventStmt->execute([
                    $eventUnique,
                    $sourceNr,
                    $title,
                    $eventSlug,
                    $start,
                    $end,
                    $dateLabel,
                    $endDateLabel,
                    $location,
                    $organizer,
                    $sourceColumn,
                    $category,
                    $eventType,
                    $price,
                    $website,
                    $description !== '' ? $description : null,
                    $excerpt,
                    $seoDescription,
                    // Termine erscheinen erst nach Prüfung durch den Betreiber, wie die Speaker-Profile.
                    'draft',
                ]);

                $eventsByUnique[$eventUnique] = $this->findIdByUnique('365net_events', $eventUnique);
            }

            $eventId = (int) ($eventsByUnique[$eventUnique] ?? 0);
            if ($eventId <= 0) {
                continue;
            }

            $firstName = $this->cleanText((string) ($row['vorname'] ?? ''), 120);
            $lastName = $this->cleanText((string) ($row['nachname'] ?? ''), 120);
            $company = $this->cleanText((string) ($row['firma'] ?? ''), 255);
            $topic = $this->cleanText((string) ($row['thema_kategorie'] ?? ''), 500);
            $award = $this->cleanText((string) ($row['mvp_auszeichnung'] ?? ''), 255);
            $speakerNr = (int) ($row['speaker_nr'] ?? 0);
            if (!$this->isRealPersonSpeaker($firstName, $lastName)) {
                continue;
            }
            $displayName = trim($firstName . ' ' . $lastName);

            $speakerUnique = $this->speakerUniqueId($firstName, $lastName, $company, $topic, $sourceNr, $speakerNr);
            if (!isset($speakersByUnique[$speakerUnique])) {
                $speakerStmt->execute([
                    $speakerUnique,
                    $firstName !== '' ? $firstName : null,
                    $lastName !== '' ? $lastName : null,
                    $displayName,
                    $this->uniqueSlug($displayName . '-' . substr(hash('sha256', $speakerUnique), 0, 8)),
                    null,
                    $topic !== '' ? $topic : null,
                    $award !== '' ? $award : null,
                    $this->cleanUrl((string) ($row['website'] ?? '')),
                    $this->seedBio($topic, $award, $company),
                    // Profile realer Personen erscheinen erst nach Prüfung durch den Betreiber.
                    'draft',
                ]);

                $speakersByUnique[$speakerUnique] = $this->findIdByUnique('365net_event_speakers', $speakerUnique);
            }

            $speakerId = (int) ($speakersByUnique[$speakerUnique] ?? 0);
            if ($speakerId <= 0) {
                continue;
            }

            $relStmt->execute([
                $eventId,
                $speakerId,
                $speakerNr > 0 ? $speakerNr : null,
                $topic !== '' ? $topic : null,
                $award !== '' ? $award : null,
                $this->cleanUrl((string) ($row['website'] ?? '')),
                json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $order,
            ]);
        }
    }

    private function speakerUniqueId(string $firstName, string $lastName, string $company, string $topic, int $sourceNr, int $speakerNr): string
    {
        $base = trim($this->lower($firstName . '|' . $lastName . '|' . $company));
        if ($base === '||' || $base === '') {
            $base = 'event|' . $sourceNr . '|' . $speakerNr . '|' . $topic;
        }

        return 'speaker-' . substr(hash('sha256', $base), 0, 24);
    }

    private function findIdByUnique(string $table, string $uniqueId): int
    {
        $db = CMS\Database::instance();
        $stmt = $db->prepare('SELECT id FROM ' . $db->prefix() . $table . ' WHERE unique_id = ? LIMIT 1');
        $stmt->execute([$uniqueId]);

        return (int) ($stmt->fetchColumn() ?: 0);
    }

    /**
     * Anzeigedatum eines Events. Freitext („Herbst 2026“) bleibt; ein leeres Label oder ein reines Datum wird aus
     * Start-/Enddatum gebildet, damit nach einer Terminänderung kein altes Label stehen bleibt.
     */
    public static function eventDateLabel(object $event): string
    {
        $label = trim((string) ($event->date_label ?? ''));
        $endLabel = trim((string) ($event->end_date_label ?? ''));
        $format = static function (mixed $value): string {
            $time = trim((string) $value) !== '' ? strtotime((string) $value) : false;

            return $time !== false ? date('d.m.Y', $time) : '';
        };
        $isPlain = static fn (string $value): bool => $value === '' || preg_match('/^\d{1,2}\.\d{1,2}\.\d{4}$/', $value) === 1;

        $start = $format($event->start_date ?? '');
        if ($start !== '' && $isPlain($label)) {
            $label = $start;
            if ($isPlain($endLabel)) {
                $endLabel = $format($event->end_date ?? '');
            }
        }
        if ($label === '') {
            return $endLabel;
        }

        return $endLabel !== '' && $endLabel !== $label ? $label . ' – ' . $endLabel : $label;
    }

    /**
     * Bedingungen für Event-Listen. Unterstützte Argumente: status, search, date_mode (future|past|undated),
     * include_undated (nur mit future: Events ohne Startdatum mitzeigen), from, before, ids.
     *
     * @param array<string, mixed> $args
     * @return array{0: array<int, string>, 1: array<int, mixed>}
     */
    private function eventWhere(array $args): array
    {
        $where = ['1=1'];
        $params = [];

        if (($args['status'] ?? '') !== '' && in_array((string) $args['status'], ['draft', 'published'], true)) {
            $where[] = 'e.status = ?';
            $params[] = (string) $args['status'];
        }

        if (($args['search'] ?? '') !== '') {
            $term = '%' . $this->escapeLike($this->cleanText((string) $args['search'], 120)) . '%';
            $where[] = '(e.title LIKE ? OR e.location LIKE ? OR e.organizer LIKE ? OR e.category LIKE ?)';
            array_push($params, $term, $term, $term, $term);
        }

        if (($args['date_mode'] ?? '') === 'future') {
            $from = (string) ($args['from'] ?? date('Y-m-d'));
            // Laufende mehrtägige Events zählen bis zum letzten Tag als kommend.
            $where[] = !empty($args['include_undated'])
                ? '(e.start_date IS NULL OR COALESCE(e.end_date, e.start_date) >= ?)'
                : 'e.start_date IS NOT NULL AND COALESCE(e.end_date, e.start_date) >= ?';
            $params[] = $from;
        } elseif (($args['date_mode'] ?? '') === 'past') {
            $before = (string) ($args['before'] ?? date('Y-m-d'));
            $where[] = 'e.start_date IS NOT NULL AND COALESCE(e.end_date, e.start_date) < ?';
            $params[] = $before;
        } elseif (($args['date_mode'] ?? '') === 'undated') {
            $where[] = 'e.start_date IS NULL';
        }

        if (isset($args['ids']) && is_array($args['ids'])) {
            $ids = $this->cleanIdList($args['ids']);
            if ($ids === []) {
                $where[] = '1=0';
            } else {
                $where[] = 'e.id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')';
                array_push($params, ...$ids);
            }
        }

        return [$where, $params];
    }

    /** @return array<int, object> */
    public function getEvents(array $args = []): array
    {
        $db = CMS\Database::instance();
        $p = $db->prefix();
        [$where, $params] = $this->eventWhere($args);

        $limit = $this->limit($args['limit'] ?? 100, 100);
        $offset = max(0, (int) ($args['offset'] ?? 0));
        $order = match ((string) ($args['order'] ?? '')) {
            'updated_desc' => 'e.updated_at DESC',
            'date_desc' => 'COALESCE(e.start_date, e.created_at) DESC, e.title ASC',
            'title_asc' => 'e.title ASC',
            'date_asc_undated_last' => 'e.start_date IS NULL, e.start_date ASC, e.title ASC',
            default => 'COALESCE(e.start_date, e.created_at) ASC, e.title ASC',
        };
        $columns = $this->selectColumns('365net_events', self::EVENT_LIST_COLUMNS, 'e');

        // Öffentliche Listen zählen nur veröffentlichte Speaker (passend zur Detailseite).
        [$count, $join] = !empty($args['public_counts'])
            ? ['COUNT(DISTINCT s.id)', " LEFT JOIN {$p}365net_event_speakers s ON s.id = r.speaker_id AND s.status = 'published'"]
            : ['COUNT(r.id)', ''];

        $stmt = $db->prepare("SELECT {$columns}, {$count} AS speaker_count
            FROM {$p}365net_events e
            LEFT JOIN {$p}365net_event_speaker_rel r ON r.event_id = e.id{$join}
            WHERE " . implode(' AND ', $where) . "
            GROUP BY e.id
            ORDER BY {$order}
            LIMIT {$limit} OFFSET {$offset}");
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    public function countEvents(array $args = []): int
    {
        $db = CMS\Database::instance();
        $p = $db->prefix();
        [$where, $params] = $this->eventWhere($args);

        $stmt = $db->prepare("SELECT COUNT(*) FROM {$p}365net_events e WHERE " . implode(' AND ', $where));
        $stmt->execute($params);

        return max(0, (int) $stmt->fetchColumn());
    }

    public function getEvent(int $id): ?object
    {
        $db = CMS\Database::instance();
        $columns = $this->selectColumns('365net_events', $this->allEventColumns());
        $stmt = $db->prepare("SELECT {$columns} FROM {$db->prefix()}365net_events WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function getEventBySlug(string $slug): ?object
    {
        $db = CMS\Database::instance();
        $columns = $this->selectColumns('365net_events', $this->allEventColumns());
        $stmt = $db->prepare("SELECT {$columns} FROM {$db->prefix()}365net_events WHERE slug = ? LIMIT 1");
        $stmt->execute([$slug]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return array<int, string> alle Event-Spalten (Detailseite, Formular) */
    private function allEventColumns(): array
    {
        return array_values(array_unique(array_merge([
            'id', 'unique_id', 'source_nr', 'title', 'slug', 'start_date', 'end_date', 'date_label', 'end_date_label',
            'location', 'organizer', 'source_column', 'category', 'event_type', 'price', 'website', 'description',
            'status', 'created_at', 'updated_at',
        ], array_keys($this->eventMetaColumnDefinitions()))));
    }

    /** @return array<int, string> alle Speaker-Spalten (Detailseite, Formular) */
    private function allSpeakerColumns(): array
    {
        return array_values(array_unique(array_merge([
            'id', 'unique_id', 'first_name', 'last_name', 'display_name', 'slug', 'company', 'topic', 'award',
            'website', 'bio', 'status', 'created_at', 'updated_at',
        ], array_keys($this->speakerMetaColumnDefinitions()))));
    }

    /**
     * Explizite Spaltenliste (statt SELECT *). Passt die gespeicherte Schema-Version, sind alle Spalten vorhanden;
     * SHOW COLUMNS läuft nur bei ausstehender Aktualisierung.
     *
     * @param array<int, string> $wanted
     */
    private function selectColumns(string $table, array $wanted, string $alias = ''): string
    {
        $existing = $this->isSchemaCurrent() ? [] : $this->getExistingColumns($table);
        $columns = $existing !== [] ? array_values(array_intersect($wanted, $existing)) : $wanted;
        if (!in_array('id', $columns, true)) {
            array_unshift($columns, 'id');
        }
        $prefix = $alias !== '' ? $alias . '.' : '';

        return implode(', ', array_map(static fn(string $column): string => $prefix . '`' . $column . '`', $columns));
    }

    /**
     * @param array<int, mixed> $ids
     * @return array<int, int>
     */
    private function cleanIdList(array $ids): array
    {
        $clean = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $clean[$id] = $id;
            }
            if (count($clean) >= 500) {
                break;
            }
        }

        return array_values($clean);
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    /**
     * Sammelaktion für Events oder Speaker: Status setzen.
     *
     * @param 'events'|'speakers' $type
     * @param array<int, mixed> $ids
     */
    public function bulkSetStatus(string $type, array $ids, string $status): int
    {
        if (!in_array($status, ['draft', 'published'], true)) {
            return 0;
        }
        $ids = $this->cleanIdList($ids);
        if ($ids === []) {
            return 0;
        }

        $table = $type === 'speakers' ? '365net_event_speakers' : '365net_events';
        $db = CMS\Database::instance();
        $stmt = $db->prepare('UPDATE ' . $db->prefix() . $table . ' SET status = ? WHERE id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')');
        $stmt->execute([$status, ...$ids]);
        $count = (int) $stmt->rowCount();
        foreach ($ids as $id) {
            CMS\Hooks::doAction($type === 'speakers' ? 'cms_365net_speaker_updated' : 'cms_365net_event_updated', $id, ['status' => $status]);
        }

        return $count;
    }

    /**
     * Sammelaktion: Events oder Speaker löschen (Relationen entfernt der Fremdschlüssel bzw. die Schleife).
     *
     * @param 'events'|'speakers' $type
     * @param array<int, mixed> $ids
     */
    public function bulkDelete(string $type, array $ids): int
    {
        $deleted = 0;
        foreach ($this->cleanIdList($ids) as $id) {
            $ok = $type === 'speakers' ? $this->deleteSpeaker($id) : $this->deleteEvent($id);
            if ($ok) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /** Grund des letzten false aus saveEvent()/saveSpeaker(): required_title, required_name, date_range, url oder email. */
    public function saveError(): string
    {
        return $this->saveError;
    }

    /**
     * Prüft die Adressfelder vor dem Speichern: Ungültige Adressen wurden bisher kommentarlos geleert, zu lange
     * ließen das Speichern mit einem Datenbankfehler scheitern.
     *
     * @param array<string, mixed> $data
     */
    private function urlFieldsValid(array $data): bool
    {
        foreach (self::URL_FIELDS as $field) {
            $value = trim((string) ($data[$field] ?? ''));
            if ($value === '') {
                continue;
            }
            $url = $this->cleanUrl($value);
            if ($url === null || strlen($url) > 600) {
                return false;
            }
        }

        return true;
    }

    /**
     * Inhalt des Block-Editors: [gültiges Editor-JSON gesendet, bereinigtes JSON, Text-Fassung]. Ein leerer Editor
     * liefert null/'' – so lässt sich ein vorhandener Text auch wieder entfernen.
     *
     * @param array<string, mixed> $data
     * @return array{0: bool, 1: ?string, 2: string}
     */
    private function editorContent(array $data, string $field): array
    {
        $raw = (string) ($data[$field] ?? '');
        $decoded = json_decode(trim($raw), true);
        if (!is_array($decoded) || !is_array($decoded['blocks'] ?? null)) {
            return [false, null, ''];
        }
        if ($decoded['blocks'] === []) {
            return [true, null, ''];
        }
        $json = $this->cleanEditorJson($raw);

        return [true, $json, $json !== null ? $this->editorJsonToFallbackText($json, 10000) : ''];
    }

    public function saveEvent(array $data): int|false
    {
        $this->saveError = '';
        $this->ensureSchemaForSave();
        $db = CMS\Database::instance();
        $p = $db->prefix();
        $id = (int) ($data['id'] ?? 0);
        $existing = $id > 0 ? $this->getEvent($id) : null;
        $title = $this->cleanText((string) ($data['title'] ?? ''), 255);
        // Bisheriger Wert nur, wenn das Feld gar nicht gesendet wurde; ein geleertes Feld ist eine Eingabe.
        if (!array_key_exists('title', $data) && $existing !== null) {
            $title = (string) ($existing->title ?? '');
        }
        if ($title === '') {
            $this->saveError = 'required_title';
            return false;
        }
        $startDate = $this->normalizeDate((string) ($data['start_date'] ?? ''));
        $endDate = $this->normalizeDate((string) ($data['end_date'] ?? ''));
        if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
            $this->saveError = 'date_range';
            return false;
        }
        if (!$this->urlFieldsValid($data)) {
            $this->saveError = 'url';
            return false;
        }
        if (!$this->emailFieldValid($data, 'contact_email')) {
            $this->saveError = 'email';
            return false;
        }

        [$hasEditorContent, $descriptionJson, $descriptionText] = $this->editorContent($data, 'description_json');
        $description = $hasEditorContent ? $descriptionText : $this->cleanTextarea((string) ($data['description'] ?? ''), 10000);

        $locationValue = $this->cleanText((string) ($data['location'] ?? ''), 255);
        $cityValue = $this->cleanText((string) ($data['city'] ?? ''), 120);
        if ($cityValue === '') {
            $cityValue = $this->cleanText($locationValue, 120);
        }

        $payload = [
            'unique_id' => (string) ($data['unique_id'] ?? ('manual-event-' . substr(hash('sha256', $title . microtime(true)), 0, 12))),
            'source_nr' => isset($data['source_nr']) && (int) $data['source_nr'] > 0 ? (int) $data['source_nr'] : null,
            'title' => $title,
            'slug' => $this->uniqueSlug(trim((string) ($data['slug'] ?? '')) !== '' ? (string) $data['slug'] : $title, '365net_events', $id),
            'start_date' => $startDate,
            'end_date' => $endDate,
            'date_label' => $this->cleanText((string) ($data['date_label'] ?? ''), 80),
            'end_date_label' => $this->cleanText((string) ($data['end_date_label'] ?? ''), 80),
            'location' => $locationValue,
            'organizer' => $this->cleanText((string) ($data['organizer'] ?? ''), 255),
            'source_column' => $this->cleanText((string) ($data['source_column'] ?? ''), 255),
            'category' => $this->cleanText((string) ($data['category'] ?? ''), 255),
            'event_type' => $this->cleanText((string) ($data['event_type'] ?? ''), 120),
            'price' => $this->cleanText((string) ($data['price'] ?? ''), 120),
            'website' => $this->cleanUrl((string) ($data['website'] ?? '')),
            'description' => $description,
            'description_json' => $descriptionJson,
            'excerpt' => $this->cleanText((string) ($data['excerpt'] ?? ''), 1200),
            'image_url' => $this->cleanMediaUrl(
                (string) ($data['image_url'] ?? ''),
                $existing !== null ? (string) ($existing->image_url ?? '') : null
            ),
            'image_alt' => $this->cleanText((string) ($data['image_alt'] ?? ''), 255),
            // Leeres Feld entfernt die Farbe; nur eine ungültige Eingabe behält den bisherigen Wert.
            'image_bg_color' => $this->cleanHexColor(
                (string) ($data['image_bg_color'] ?? ''),
                $existing !== null && trim((string) ($data['image_bg_color'] ?? '')) !== '' ? (string) ($existing->image_bg_color ?? '') : null
            ),
            'gallery_json' => $this->cleanJsonList((string) ($data['gallery_json'] ?? '')),
            'categories' => $this->cleanList($data['categories'] ?? '', 500),
            'tags' => $this->cleanList($data['tags'] ?? '', 700),
            'target_audience' => $this->cleanList($data['target_audience'] ?? '', 255),
            'event_format' => $this->cleanText((string) ($data['event_format'] ?? ''), 80),
            'attendance_mode' => $this->cleanText((string) ($data['attendance_mode'] ?? ''), 80),
            'difficulty_level' => $this->cleanText((string) ($data['difficulty_level'] ?? ''), 80),
            'language' => $this->cleanList($data['language'] ?? '', 80),
            'timezone' => $this->cleanText((string) ($data['timezone'] ?? ''), 80),
            'start_time' => $this->cleanText((string) ($data['start_time'] ?? ''), 20),
            'end_time' => $this->cleanText((string) ($data['end_time'] ?? ''), 20),
            'venue_name' => $this->cleanText((string) ($data['venue_name'] ?? ''), 255),
            'street' => $this->cleanText((string) ($data['street'] ?? ''), 255),
            'postal_code' => $this->cleanText((string) ($data['postal_code'] ?? ''), 30),
            'city' => $cityValue,
            'country' => $this->cleanText((string) ($data['country'] ?? ''), 120),
            'online_url' => $this->cleanUrl((string) ($data['online_url'] ?? '')),
            'registration_url' => $this->cleanUrl((string) ($data['registration_url'] ?? '')),
            'ticket_url' => $this->cleanUrl((string) ($data['ticket_url'] ?? '')),
            'price_class' => $this->cleanText((string) ($data['price_class'] ?? ''), 80),
            'price_min' => $this->cleanDecimal($data['price_min'] ?? null),
            'price_max' => $this->cleanDecimal($data['price_max'] ?? null),
            'currency' => $this->cleanText((string) ($data['currency'] ?? 'EUR'), 10),
            'early_bird_until' => $this->normalizeDate((string) ($data['early_bird_until'] ?? '')),
            'capacity' => $this->cleanPositiveInt($data['capacity'] ?? null),
            'contact_name' => $this->cleanText((string) ($data['contact_name'] ?? ''), 180),
            'contact_email' => $this->cleanEmail((string) ($data['contact_email'] ?? '')),
            'contact_phone' => $this->cleanText((string) ($data['contact_phone'] ?? ''), 80),
            'linked_company_id' => $this->resolveLink('company', $data, $existing),
            'linked_expert_id' => $this->resolveLink('expert', $data, $existing),
            'sponsors' => $this->cleanTextarea((string) ($data['sponsors'] ?? ''), 3000),
            'accessibility' => $this->cleanTextarea((string) ($data['accessibility'] ?? ''), 3000),
            'seo_title' => $this->cleanText((string) ($data['seo_title'] ?? ''), 255),
            'seo_description' => $this->cleanText((string) ($data['seo_description'] ?? ''), 320),
            'og_image_url' => $this->cleanMediaUrl(
                (string) ($data['og_image_url'] ?? ''),
                $existing !== null ? (string) ($existing->og_image_url ?? '') : null
            ),
            'featured' => !empty($data['featured']) ? 1 : 0,
            'status' => (string) ($data['status'] ?? '') === 'draft' ? 'draft' : 'published',
        ];

        $payload = $this->applyUpdateFallbacks(
            $payload,
            $data,
            $existing,
            $this->looksLikeSparseUpdate($data, $existing, ['title', 'start_date', 'date_label', 'location', 'organizer', 'category', 'website'])
        );

        if ($hasEditorContent) {
            $payload['description'] = $descriptionText;
            $payload['description_json'] = $descriptionJson;
        }

        $payloadKeysBeforeFilter = array_keys($payload);
        $payload = $this->filterPayloadByExistingColumns('365net_events', $payload);
        $this->logDroppedPayloadKeys('365net_events', $payloadKeysBeforeFilter, $payload, $data);

        if ($id > 0) {
            $sets = implode(', ', array_map(static fn(string $key): string => "`{$key}` = ?", array_keys($payload)));
            $stmt = $db->prepare("UPDATE {$p}365net_events SET {$sets} WHERE id = ?");
            $stmt->execute([...array_values($payload), $id]);
            CMS\Hooks::doAction('cms_365net_event_updated', $id, $payload);
            return $id;
        }

        $keys = implode(', ', array_map(static fn(string $key): string => "`{$key}`", array_keys($payload)));
        $places = implode(', ', array_fill(0, count($payload), '?'));
        $stmt = $db->prepare("INSERT INTO {$p}365net_events ({$keys}) VALUES ({$places})");
        $stmt->execute(array_values($payload));
        $newId = (int) $db->getPdo()->lastInsertId();
        CMS\Hooks::doAction('cms_365net_event_created', $newId, $payload);
        return $newId;
    }

    public function deleteEvent(int $id): bool
    {
        $db = CMS\Database::instance();
        $stmt = $db->prepare("DELETE FROM {$db->prefix()}365net_events WHERE id = ?");
        $ok = $stmt->execute([$id]);
        if ($ok) {
            CMS\Hooks::doAction('cms_365net_event_deleted', $id);
        }

        return $ok;
    }

    /**
     * @param array<string, mixed> $args status, search, ids
     * @return array{0: array<int, string>, 1: array<int, mixed>}
     */
    private function speakerWhere(array $args): array
    {
        $where = ['1=1'];
        $params = [];

        if (($args['status'] ?? '') !== '' && in_array((string) $args['status'], ['draft', 'published'], true)) {
            $where[] = 's.status = ?';
            $params[] = (string) $args['status'];
        }

        if (($args['search'] ?? '') !== '') {
            $term = '%' . $this->escapeLike($this->cleanText((string) $args['search'], 120)) . '%';
            $where[] = '(s.display_name LIKE ? OR s.company LIKE ? OR s.topic LIKE ? OR s.award LIKE ? OR s.tags LIKE ?)';
            array_push($params, $term, $term, $term, $term, $term);
        }

        if (isset($args['ids']) && is_array($args['ids'])) {
            $ids = $this->cleanIdList($args['ids']);
            if ($ids === []) {
                $where[] = '1=0';
            } else {
                $where[] = 's.id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')';
                array_push($params, ...$ids);
            }
        }

        return [$where, $params];
    }

    /** @return array<int, object> */
    public function getSpeakers(array $args = []): array
    {
        $db = CMS\Database::instance();
        $p = $db->prefix();
        [$where, $params] = $this->speakerWhere($args);

        $limit = $this->limit($args['limit'] ?? 100, 100);
        $offset = max(0, (int) ($args['offset'] ?? 0));
        $order = match ((string) ($args['order'] ?? 'az')) {
            'za' => 's.display_name DESC',
            'date_old_new' => 'COALESCE(s.updated_at, s.created_at) ASC, s.display_name ASC',
            'date_new_old' => 'COALESCE(s.updated_at, s.created_at) DESC, s.display_name ASC',
            default => 's.display_name ASC',
        };
        $columns = $this->selectColumns('365net_event_speakers', self::SPEAKER_LIST_COLUMNS, 's');

        // Öffentliche Listen zählen nur veröffentlichte Events (passend zur Detailseite).
        [$count, $join] = !empty($args['public_counts'])
            ? ['COUNT(DISTINCT e.id)', " LEFT JOIN {$p}365net_events e ON e.id = r.event_id AND e.status = 'published'"]
            : ['COUNT(r.id)', ''];

        $stmt = $db->prepare("SELECT {$columns}, {$count} AS event_count
            FROM {$p}365net_event_speakers s
            LEFT JOIN {$p}365net_event_speaker_rel r ON r.speaker_id = s.id{$join}
            WHERE " . implode(' AND ', $where) . "
            GROUP BY s.id
            ORDER BY {$order}
            LIMIT {$limit} OFFSET {$offset}");
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /** Alle Speaker für Auswahlfelder: nur id, Name und Firma, ohne Obergrenze der Listen. @return array<int, object> */
    public function getSpeakerOptions(): array
    {
        $db = CMS\Database::instance();
        $stmt = $db->prepare("SELECT id, display_name, company, topic, status FROM {$db->prefix()}365net_event_speakers ORDER BY display_name ASC");
        $stmt->execute([]);

        return $stmt->fetchAll() ?: [];
    }

    public function countSpeakers(array $args = []): int
    {
        $db = CMS\Database::instance();
        $p = $db->prefix();
        [$where, $params] = $this->speakerWhere($args);

        $stmt = $db->prepare("SELECT COUNT(*) FROM {$p}365net_event_speakers s WHERE " . implode(' AND ', $where));
        $stmt->execute($params);

        return max(0, (int) $stmt->fetchColumn());
    }

    public function getSpeaker(int $id): ?object
    {
        $db = CMS\Database::instance();
        $columns = $this->selectColumns('365net_event_speakers', $this->allSpeakerColumns());
        $stmt = $db->prepare("SELECT {$columns} FROM {$db->prefix()}365net_event_speakers WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function getSpeakerBySlug(string $slug): ?object
    {
        $db = CMS\Database::instance();
        $columns = $this->selectColumns('365net_event_speakers', $this->allSpeakerColumns());
        $stmt = $db->prepare("SELECT {$columns} FROM {$db->prefix()}365net_event_speakers WHERE slug = ? LIMIT 1");
        $stmt->execute([$slug]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function saveSpeaker(array $data): int|false
    {
        $this->saveError = '';
        $this->ensureSchemaForSave();
        $db = CMS\Database::instance();
        $p = $db->prefix();
        $id = (int) ($data['id'] ?? 0);
        $existing = $id > 0 ? $this->getSpeaker($id) : null;
        $firstName = $this->cleanText((string) ($data['first_name'] ?? ''), 120);
        $lastName = $this->cleanText((string) ($data['last_name'] ?? ''), 120);
        $displayName = $this->cleanText((string) ($data['display_name'] ?? ''), 255);
        // Bisherige Werte nur für nicht gesendete Felder; geleerte Felder sind eine Eingabe.
        if (!array_key_exists('first_name', $data) && $existing !== null) {
            $firstName = (string) ($existing->first_name ?? '');
        }
        if (!array_key_exists('last_name', $data) && $existing !== null) {
            $lastName = (string) ($existing->last_name ?? '');
        }
        if (!array_key_exists('display_name', $data) && $existing !== null) {
            $displayName = (string) ($existing->display_name ?? '');
        }

        $hasNamePair = $firstName !== '' && $lastName !== '';
        if ($displayName === '' && $hasNamePair) {
            $displayName = trim($firstName . ' ' . $lastName);
        }

        // Die Prüfung auf „echte Personen“ gilt nur für importierte Datensätze; von Hand sind alle Namen erlaubt.
        if ($displayName === '') {
            $this->saveError = 'required_name';
            return false;
        }
        if (!$this->urlFieldsValid($data)) {
            $this->saveError = 'url';
            return false;
        }
        if (!$this->emailFieldValid($data, 'email')) {
            $this->saveError = 'email';
            return false;
        }

        [$hasEditorContent, $bioJson, $bioText] = $this->editorContent($data, 'bio_json');
        $bio = $hasEditorContent ? $bioText : $this->cleanTextarea((string) ($data['bio'] ?? ''), 10000);

        $payload = [
            'unique_id' => (string) ($data['unique_id'] ?? ('manual-speaker-' . substr(hash('sha256', $displayName . microtime(true)), 0, 12))),
            'first_name' => $firstName !== '' ? $firstName : null,
            'last_name' => $lastName !== '' ? $lastName : null,
            'display_name' => $displayName,
            'slug' => $this->uniqueSlug(trim((string) ($data['slug'] ?? '')) !== '' ? (string) $data['slug'] : $displayName, '365net_event_speakers', $id),
            'company' => null,
            'topic' => $this->cleanText((string) ($data['topic'] ?? ''), 500),
            'award' => $this->cleanText((string) ($data['award'] ?? ''), 255),
            'website' => $this->cleanUrl((string) ($data['website'] ?? '')),
            'bio' => $bio,
            'bio_json' => $bioJson,
            'avatar_url' => $this->cleanMediaUrl(
                (string) ($data['avatar_url'] ?? ''),
                $existing !== null ? (string) ($existing->avatar_url ?? '') : null
            ),
            'avatar_alt' => $this->cleanText((string) ($data['avatar_alt'] ?? ''), 255),
            'theme_image_url' => $this->cleanMediaUrl(
                (string) ($data['theme_image_url'] ?? ''),
                $existing !== null ? (string) ($existing->theme_image_url ?? '') : null
            ),
            'theme_image_alt' => $this->cleanText((string) ($data['theme_image_alt'] ?? ''), 255),
            'categories' => $this->cleanList($data['categories'] ?? '', 500),
            'tags' => $this->cleanList($data['tags'] ?? '', 700),
            'specializations' => $this->cleanList($data['specializations'] ?? '', 700),
            'languages' => $this->cleanList($data['languages'] ?? '', 255),
            'speaker_type' => $this->cleanText((string) ($data['speaker_type'] ?? ''), 80),
            'price_class' => $this->cleanText((string) ($data['price_class'] ?? ''), 80),
            'fee_min' => $this->cleanDecimal($data['fee_min'] ?? null),
            'fee_max' => $this->cleanDecimal($data['fee_max'] ?? null),
            'currency' => $this->cleanText((string) ($data['currency'] ?? 'EUR'), 10),
            'speaking_formats' => $this->cleanList($data['speaking_formats'] ?? '', 255),
            'availability' => $this->cleanText((string) ($data['availability'] ?? ''), 255),
            'email' => $this->cleanEmail((string) ($data['email'] ?? '')),
            'phone' => $this->cleanText((string) ($data['phone'] ?? ''), 80),
            'location' => $this->cleanText((string) ($data['location'] ?? ''), 180),
            'linked_expert_id' => $this->resolveLink('expert', $data, $existing),
            'linked_company_id' => $this->resolveLink('company', $data, $existing),
            'linkedin_url' => $this->cleanUrl((string) ($data['linkedin_url'] ?? '')),
            'x_url' => $this->cleanUrl((string) ($data['x_url'] ?? '')),
            'youtube_url' => $this->cleanUrl((string) ($data['youtube_url'] ?? '')),
            'github_url' => $this->cleanUrl((string) ($data['github_url'] ?? '')),
            'seo_title' => $this->cleanText((string) ($data['seo_title'] ?? ''), 255),
            'seo_description' => $this->cleanText((string) ($data['seo_description'] ?? ''), 320),
            'og_image_url' => $this->cleanMediaUrl(
                (string) ($data['og_image_url'] ?? ''),
                $existing !== null ? (string) ($existing->og_image_url ?? '') : null
            ),
            'featured' => !empty($data['featured']) ? 1 : 0,
            'status' => (string) ($data['status'] ?? '') === 'draft' ? 'draft' : 'published',
        ];

        $payload = $this->applyUpdateFallbacks(
            $payload,
            $data,
            $existing,
            $this->looksLikeSparseUpdate($data, $existing, ['display_name', 'first_name', 'last_name', 'company', 'topic', 'award', 'website'])
        );

        if ($hasEditorContent) {
            $payload['bio'] = $bioText;
            $payload['bio_json'] = $bioJson;
        }
        $payloadKeysBeforeFilter = array_keys($payload);
        $payload = $this->filterPayloadByExistingColumns('365net_event_speakers', $payload);
        $this->logDroppedPayloadKeys('365net_event_speakers', $payloadKeysBeforeFilter, $payload, $data);

        if ($id > 0) {
            $sets = implode(', ', array_map(static fn(string $key): string => "`{$key}` = ?", array_keys($payload)));
            $stmt = $db->prepare("UPDATE {$p}365net_event_speakers SET {$sets} WHERE id = ?");
            $stmt->execute([...array_values($payload), $id]);
            $this->syncExcompLinksFromSpeaker(
                $id,
                $this->cleanPositiveInt($payload['linked_expert_id'] ?? null),
                $this->cleanPositiveInt($payload['linked_company_id'] ?? null)
            );
            CMS\Hooks::doAction('cms_365net_speaker_updated', $id, $payload);
            return $id;
        }

        $keys = implode(', ', array_map(static fn(string $key): string => "`{$key}`", array_keys($payload)));
        $places = implode(', ', array_fill(0, count($payload), '?'));
        $stmt = $db->prepare("INSERT INTO {$p}365net_event_speakers ({$keys}) VALUES ({$places})");
        $stmt->execute(array_values($payload));
        $newId = (int) $db->getPdo()->lastInsertId();
        $this->syncExcompLinksFromSpeaker(
            $newId,
            $this->cleanPositiveInt($payload['linked_expert_id'] ?? null),
            $this->cleanPositiveInt($payload['linked_company_id'] ?? null)
        );
        CMS\Hooks::doAction('cms_365net_speaker_created', $newId, $payload);
        return $newId;
    }

    public function deleteSpeaker(int $id): bool
    {
        $db = CMS\Database::instance();
        $stmt = $db->prepare("DELETE FROM {$db->prefix()}365net_event_speakers WHERE id = ?");
        $ok = $stmt->execute([$id]);
        if ($ok) {
            // Verweise der Experts/Companies auf diesen Speaker lösen (keine toten Links im Nachbar-Plugin).
            $this->syncExcompLinksFromSpeaker($id, null, null);
            CMS\Hooks::doAction('cms_365net_speaker_deleted', $id);
        }

        return $ok;
    }

    /** @return array<int, object> */
    public function getSpeakersForEvent(int $eventId): array
    {
        $db = CMS\Database::instance();
        $p = $db->prefix();
        $columns = $this->selectColumns('365net_event_speakers', $this->allSpeakerColumns(), 's');
        $stmt = $db->prepare("SELECT {$columns}, r.speaker_nr, r.topic AS relation_topic, r.award AS relation_award, r.website AS relation_website
            FROM {$p}365net_event_speaker_rel r
            INNER JOIN {$p}365net_event_speakers s ON s.id = r.speaker_id
            WHERE r.event_id = ?
            ORDER BY COALESCE(r.speaker_nr, r.sort_order), s.display_name");
        $stmt->execute([$eventId]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, object> */
    public function getEventsForSpeaker(int $speakerId): array
    {
        $db = CMS\Database::instance();
        $p = $db->prefix();
        $columns = $this->selectColumns('365net_events', self::EVENT_LIST_COLUMNS, 'e');
        $stmt = $db->prepare("SELECT {$columns}, r.topic AS relation_topic, r.award AS relation_award
            FROM {$p}365net_event_speaker_rel r
            INNER JOIN {$p}365net_events e ON e.id = r.event_id
            WHERE r.speaker_id = ? AND e.status = 'published'
            ORDER BY COALESCE(e.start_date, e.created_at) ASC");
        $stmt->execute([$speakerId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Gleicht die Speaker-Zuordnung eines Events mit der Auswahl ab. Bestehende Zuordnungen bleiben unverändert,
     * damit Thema, Auszeichnung, Website und Reihenfolge je Auftritt beim Speichern nicht verloren gehen.
     */
    public function saveEventSpeakers(int $eventId, array $speakerIds): void
    {
        $selected = [];
        foreach ($speakerIds as $speakerId) {
            $speakerId = (int) $speakerId;
            if ($speakerId > 0) {
                $selected[$speakerId] = $speakerId;
            }
        }

        $db = CMS\Database::instance();
        $p = $db->prefix();
        $pdo = $db->getPdo();
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $current = $db->prepare("SELECT speaker_id, speaker_nr, sort_order FROM {$p}365net_event_speaker_rel WHERE event_id = ?");
            $current->execute([$eventId]);
            $assigned = [];
            $order = 0;
            foreach ($current->fetchAll() ?: [] as $row) {
                $assigned[(int) $row->speaker_id] = (int) $row->speaker_id;
                $order = max($order, (int) ($row->speaker_nr ?? 0), (int) ($row->sort_order ?? 0));
            }

            $delete = $db->prepare("DELETE FROM {$p}365net_event_speaker_rel WHERE event_id = ? AND speaker_id = ?");
            foreach (array_diff_key($assigned, $selected) as $speakerId) {
                $delete->execute([$eventId, $speakerId]);
            }
            $insert = $db->prepare("INSERT IGNORE INTO {$p}365net_event_speaker_rel (event_id, speaker_id, speaker_nr, sort_order) VALUES (?, ?, ?, ?)");
            foreach (array_diff_key($selected, $assigned) as $speakerId) {
                $order++;
                $insert->execute([$eventId, $speakerId, $order, $order]);
            }
            if ($ownTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @return array<int, object> */
    public function getAvailableCompanies(int $limit = 300): array
    {
        $sourceTable = $this->sourceTable('company');

        if ($sourceTable === '') {
            return [];
        }

        $columns = $this->getExternalTableColumns($sourceTable);
        if ($columns === []) {
            return [];
        }

        $nameColumn = $this->firstExistingColumn($columns, ['name', 'company_name', 'title']);
        $websiteColumn = $this->firstExistingColumn($columns, ['website', 'url', 'homepage']);
        $cityColumn = $this->firstExistingColumn($columns, ['location_city', 'city', 'location']);
        $statusColumn = $this->firstExistingColumn($columns, ['status']);

        $selectParts = ['id'];
        if ($nameColumn !== null) {
            $selectParts[] = $nameColumn . ' AS name';
        } else {
            $selectParts[] = "CONCAT('Company #', id) AS name";
        }
        if ($websiteColumn !== null) {
            $selectParts[] = $websiteColumn . ' AS website';
        }
        if ($cityColumn !== null) {
            $selectParts[] = $cityColumn . ' AS location_city';
        }
        if ($statusColumn !== null) {
            $selectParts[] = $statusColumn . ' AS status';
        }

        if ($selectParts === []) {
            return [];
        }

        $db = CMS\Database::instance();
        $limit = $this->limit($limit, 300);

        $orderParts = [];
        if ($statusColumn !== null) {
            $orderParts[] = "CASE WHEN LOWER({$statusColumn}) IN ('active','published') THEN 0 WHEN LOWER({$statusColumn}) = 'draft' THEN 1 ELSE 2 END";
        }
        if ($nameColumn !== null) {
            $orderParts[] = $nameColumn . ' ASC';
        } else {
            $orderParts[] = 'id ASC';
        }

        try {
            $stmt = $db->prepare('SELECT ' . implode(', ', $selectParts) . " FROM {$db->prefix()}{$sourceTable} ORDER BY " . implode(', ', $orderParts) . " LIMIT {$limit}");
            $stmt->execute([]);
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            $this->logDatabaseWarning('get_available_companies', $e);
            return [];
        }
    }

    /** @return array<int, object> */
    public function getAvailableExperts(int $limit = 300): array
    {
        $sourceTable = $this->sourceTable('expert');

        if ($sourceTable === '') {
            return [];
        }

        $columns = $this->getExternalTableColumns($sourceTable);
        if ($columns === []) {
            return [];
        }

        $firstNameColumn = $this->firstExistingColumn($columns, ['first_name', 'firstname', 'given_name']);
        $lastNameColumn = $this->firstExistingColumn($columns, ['last_name', 'lastname', 'family_name']);
        $displayNameColumn = $this->firstExistingColumn($columns, ['display_name', 'name', 'full_name']);
        $emailColumn = $this->firstExistingColumn($columns, ['email', 'mail']);
        $positionColumn = $this->firstExistingColumn($columns, ['position', 'title', 'role', 'topic']);
        $companyColumn = $this->firstExistingColumn($columns, ['company', 'company_name', 'organisation']);
        $statusColumn = $this->firstExistingColumn($columns, ['status']);

        $selectParts = ['id'];
        if ($firstNameColumn !== null) {
            $selectParts[] = $firstNameColumn . ' AS first_name';
        } elseif ($displayNameColumn !== null) {
            $selectParts[] = $displayNameColumn . ' AS first_name';
        } else {
            $selectParts[] = "CONCAT('Expert #', id) AS first_name";
        }
        if ($lastNameColumn !== null) {
            $selectParts[] = $lastNameColumn . ' AS last_name';
        } else {
            $selectParts[] = "'' AS last_name";
        }
        if ($emailColumn !== null) {
            $selectParts[] = $emailColumn . ' AS email';
        }
        if ($positionColumn !== null) {
            $selectParts[] = $positionColumn . ' AS position';
        }
        if ($companyColumn !== null) {
            $selectParts[] = $companyColumn . ' AS company';
        }
        if ($statusColumn !== null) {
            $selectParts[] = $statusColumn . ' AS status';
        }

        if ($selectParts === []) {
            return [];
        }

        $db = CMS\Database::instance();
        $limit = $this->limit($limit, 300);

        $orderParts = [];
        if ($statusColumn !== null) {
            $orderParts[] = "CASE WHEN LOWER({$statusColumn}) IN ('active','published') THEN 0 WHEN LOWER({$statusColumn}) = 'draft' THEN 1 ELSE 2 END";
        }
        if ($lastNameColumn !== null) {
            $orderParts[] = $lastNameColumn . ' ASC';
        }
        if ($firstNameColumn !== null) {
            $orderParts[] = $firstNameColumn . ' ASC';
        } elseif ($displayNameColumn !== null) {
            $orderParts[] = $displayNameColumn . ' ASC';
        } else {
            $orderParts[] = 'id ASC';
        }

        try {
            $stmt = $db->prepare('SELECT ' . implode(', ', $selectParts) . " FROM {$db->prefix()}{$sourceTable} ORDER BY " . implode(', ', $orderParts) . " LIMIT {$limit}");
            $stmt->execute([]);
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            $this->logDatabaseWarning('get_available_experts', $e);
            return [];
        }
    }

    public function getLinkedCompany(?int $companyId): ?object
    {
        return $companyId ? ($this->getLinkedCompanies([$companyId])[$companyId] ?? null) : null;
    }

    /**
     * @param array<int, mixed> $ids
     * @return array<int, object> id → Firma (eine Abfrage)
     */
    public function getLinkedCompanies(array $ids): array
    {
        return $this->fetchSourceRows('company', $ids, ['id', 'name', 'website', 'logo_url', 'location_city', 'industry', 'linked_expert_id', 'linked_speaker_id', 'status']);
    }

    public function getLinkedExpert(?int $expertId): ?object
    {
        return $expertId ? ($this->getLinkedExperts([$expertId])[$expertId] ?? null) : null;
    }

    /**
     * @param array<int, mixed> $ids
     * @return array<int, object> id → Expert (eine Abfrage)
     */
    public function getLinkedExperts(array $ids): array
    {
        return $this->fetchSourceRows('expert', $ids, ['id', 'first_name', 'last_name', 'position', 'company', 'photo_url', 'location_city', 'linked_company_id', 'linked_speaker_id', 'status']);
    }

    /**
     * @param 'company'|'expert' $kind
     * @param array<int, mixed> $ids
     * @param array<int, string> $wanted
     * @return array<int, object>
     */
    private function fetchSourceRows(string $kind, array $ids, array $wanted): array
    {
        $ids = $this->cleanIdList($ids);
        $sourceTable = $ids !== [] ? $this->sourceTable($kind) : '';
        $columns = $sourceTable !== '' ? array_values(array_intersect($wanted, $this->getExternalTableColumns($sourceTable))) : [];
        if (!in_array('id', $columns, true)) {
            return [];
        }

        try {
            $db = CMS\Database::instance();
            $stmt = $db->prepare('SELECT ' . implode(', ', $columns) . " FROM {$db->prefix()}{$sourceTable} WHERE id IN (" . implode(', ', array_fill(0, count($ids), '?')) . ')');
            $stmt->execute($ids);
            $rows = [];
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $rows[(int) $row->id] = $row;
            }

            return $rows;
        } catch (Throwable $e) {
            $this->logDatabaseWarning('fetch_source_rows_' . $kind, $e);

            return [];
        }
    }

    /**
     * Verknüpfung beim Speichern: NULL = automatisch erkennen, 0 = bewusst keine Verknüpfung, sonst Datensatz-ID.
     *
     * @param 'company'|'expert' $kind
     * @param array<string, mixed> $data
     */
    private function resolveLink(string $kind, array $data, ?object $existing): ?int
    {
        $field = 'linked_' . $kind . '_id';
        $stored = $existing !== null && isset($existing->{$field}) ? (int) $existing->{$field} : null;
        if (!array_key_exists($field, $data)) {
            if ($stored !== null) {
                return $stored;
            }
        } else {
            $posted = trim((string) $data[$field]);
            if ($posted === '0') {
                return 0;
            }
            $manual = $this->cleanPositiveInt($posted);
            if ($manual !== null) {
                $record = $kind === 'company' ? $this->getLinkedCompany($manual) : $this->getLinkedExpert($manual);
                // Ohne „Experts & Companies“ lässt sich die ID nicht prüfen: die gespeicherte Verknüpfung behalten.
                if ($record !== null || ($stored === $manual && !$this->isExcompActive())) {
                    return $manual;
                }
            }
        }

        return $kind === 'company' ? $this->findCompanyIdBySignals($data) : $this->findExpertIdBySignals($data);
    }

    /**
     * Quelltabelle für Firmen bzw. Experten ('' = keine vorhanden).
     *
     * @param 'company'|'expert' $kind
     */
    private function sourceTable(string $kind): string
    {
        return $this->sourceSchema()[$kind];
    }

    /**
     * Quelltabellen und deren Spalten. Das Ergebnis steht in den Einstellungen, damit öffentliche Seiten weder
     * SHOW COLUMNS noch COUNT(*) brauchen; neu ermittelt wird es bei jeder Änderung am Nachbar-Plugin
     * (aktiv/inaktiv, Schema-Version) sowie beim Bearbeiten und Synchronisieren im Admin.
     *
     * @return array{key: string, company: string, expert: string, columns: array<string, array<int, string>>}
     */
    private function sourceSchema(): array
    {
        if ($this->sourceSchema !== null) {
            return $this->sourceSchema;
        }

        $cached = json_decode((string) ($this->loadSettingRows()['source_schema'] ?? ''), true);
        if (is_array($cached) && ($cached['key'] ?? '') === $this->sourceSchemaKey()
            && in_array($cached['company'] ?? null, ['', '365net_excomp_companies', 'companies'], true)
            && in_array($cached['expert'] ?? null, ['', '365net_excomp_experts', 'experts'], true)
            && is_array($cached['columns'] ?? null)
        ) {
            $columns = [];
            foreach ($cached['columns'] as $table => $names) {
                $columns[(string) $table] = array_values(array_filter((array) $names, static fn (mixed $name): bool => is_string($name) && preg_match('/^[A-Za-z0-9_]+$/', $name) === 1));
            }

            return $this->sourceSchema = ['key' => (string) $cached['key'], 'company' => $cached['company'], 'expert' => $cached['expert'], 'columns' => $columns];
        }

        return $this->refreshSourceSchema();
    }

    private function sourceSchemaKey(): string
    {
        $version = '';
        try {
            if (class_exists('CMS\\Services\\OptionStore')) {
                $version = (string) CMS\Services\OptionStore::getInstance()->get(self::EXCOMP_SCHEMA_OPTION, '');
            }
        } catch (Throwable) {
        }

        return ($this->isExcompActive() ? '1' : '0') . '|' . $version;
    }

    /**
     * @return array{key: string, company: string, expert: string, columns: array<string, array<int, string>>}
     */
    public function refreshSourceSchema(): array
    {
        $schema = [
            'key' => $this->sourceSchemaKey(),
            'company' => $this->resolvePreferredSourceTable(['365net_excomp_companies', 'companies']),
            'expert' => $this->resolvePreferredSourceTable(['365net_excomp_experts', 'experts']),
            'columns' => [],
        ];
        foreach (array_filter([$schema['company'], $schema['expert']]) as $table) {
            $schema['columns'][$table] = $this->readTableColumns($table);
        }

        $json = (string) json_encode($schema);
        try {
            if (($this->loadSettingRows()['source_schema'] ?? '') !== $json) {
                $this->saveSetting('source_schema', $json);
            }
        } catch (Throwable $e) {
            $this->logDatabaseWarning('source_schema', $e);
        }

        return $this->sourceSchema = $schema;
    }

    /**
     * Quelltabelle für Firmen/Experten: Tabellen von „Experts & Companies“ nur, wenn das Plugin aktiv ist.
     *
     * @param array<int, string> $candidates
     */
    private function resolvePreferredSourceTable(array $candidates): string
    {
        $available = [];
        foreach ($candidates as $candidate) {
            if (str_starts_with($candidate, '365net_excomp_') && !$this->isExcompActive()) {
                continue;
            }
            if ($this->tableExists($candidate)) {
                $available[] = $candidate;
            }
        }

        $resolved = '';
        foreach ($available as $candidate) {
            if ($this->tableRowCount($candidate) > 0) {
                $resolved = $candidate;
                break;
            }
        }
        if ($resolved === '' && $available !== []) {
            $resolved = $available[0];
        }

        return $resolved;
    }

    /**
     * Firmen-Kennzeichen „Top-Partner“ für mehrere verknüpfte Firmen in einer Abfrage (statt je Event).
     *
     * @param array<int, mixed> $companyIds
     * @return array<int, bool>
     */
    public function getTopPartnerFlags(array $companyIds): array
    {
        $ids = $this->cleanIdList($companyIds);
        $sourceTable = $this->sourceTable('company');
        if ($ids === [] || $sourceTable === '') {
            return [];
        }
        $columns = $this->getExternalTableColumns($sourceTable);
        if (!in_array('is_top_partner', $columns, true)) {
            return array_fill_keys($ids, false);
        }

        try {
            $db = CMS\Database::instance();
            $stmt = $db->prepare('SELECT id, is_top_partner FROM ' . $db->prefix() . $sourceTable . ' WHERE id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')');
            $stmt->execute($ids);
            $flags = array_fill_keys($ids, false);
            foreach ($stmt->fetchAll() as $row) {
                $flags[(int) ($row->id ?? 0)] = (int) ($row->is_top_partner ?? 0) === 1;
            }

            return $flags;
        } catch (Throwable $e) {
            $this->logDatabaseWarning('top_partner_flags', $e);

            return [];
        }
    }

    /**
     * Firmen mit exakt diesem Namen (ohne Rücksicht auf Groß-/Kleinschreibung und doppelte Leerzeichen), eine Abfrage.
     *
     * @param array<int, string> $names
     * @return array<string, int> normalisierter Name → Firmen-ID
     */
    public function matchCompanyNames(array $names): array
    {
        $names = array_values(array_unique(array_filter(array_map([$this, 'normalizeMatchValue'], $names), static fn (string $name): bool => $name !== '')));
        $sourceTable = $names !== [] ? $this->sourceTable('company') : '';
        $columns = $sourceTable !== '' ? $this->getExternalTableColumns($sourceTable) : [];
        $nameColumn = $this->firstExistingColumn($columns, ['name', 'company_name', 'title']);
        if ($nameColumn === null || !in_array('id', $columns, true)) {
            return [];
        }

        $orderParts = [];
        foreach (['is_sponsor', 'is_top_partner', 'is_partner'] as $partnerColumn) {
            if (in_array($partnerColumn, $columns, true)) {
                $orderParts[] = $partnerColumn . ' DESC';
            }
        }
        $orderParts[] = 'id ASC';

        $matches = [];
        try {
            $db = CMS\Database::instance();
            $stmt = $db->prepare("SELECT id, {$nameColumn} AS name FROM {$db->prefix()}{$sourceTable} WHERE LOWER(TRIM({$nameColumn})) IN ("
                . implode(', ', array_fill(0, count($names), '?')) . ') ORDER BY ' . implode(', ', $orderParts));
            $stmt->execute($names);
            foreach ($stmt->fetchAll() ?: [] as $row) {
                // Die Datenbank-Sortierung setzt „ü“ und „u“ gleich; hier zählt nur der exakte Name.
                $name = $this->normalizeMatchValue((string) ($row->name ?? ''));
                if (in_array($name, $names, true) && !isset($matches[$name])) {
                    $matches[$name] = (int) $row->id;
                }
            }
        } catch (Throwable $e) {
            $this->logDatabaseWarning('match_company_names', $e);
        }

        return $matches;
    }

    /** Vergleichsform eines Namens (Schlüssel von matchCompanyNames()). */
    public function normalizeMatchValue(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?: '';

        return mb_strtolower($value);
    }

    private function tableRowCount(string $table): int
    {
        try {
            $db = CMS\Database::instance();
            $stmt = $db->prepare('SELECT COUNT(*) FROM ' . $db->prefix() . $table);
            $stmt->execute([]);
            return max(0, (int) ($stmt->fetchColumn() ?: 0));
        } catch (Throwable) {
            return 0;
        }
    }

    /** @param array<int, string> $columns @param array<int, string> $candidates */
    private function firstExistingColumn(array $columns, array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $signals */
    public function detectLinkedCompanyBySignals(array $signals): ?object
    {
        $companyId = $this->findCompanyIdBySignals($signals);
        return $companyId !== null ? $this->getLinkedCompany($companyId) : null;
    }

    /** @param array<string, mixed> $signals */
    public function detectLinkedExpertBySignals(array $signals): ?object
    {
        $expertId = $this->findExpertIdBySignals($signals);
        return $expertId !== null ? $this->getLinkedExpert($expertId) : null;
    }

    /**
     * Firmen bzw. Experten, die im Nachbar-Plugin auf diese Speaker verweisen (nur aktive, eine Abfrage).
     *
     * @param 'company'|'expert' $kind
     * @param array<int, mixed> $speakerIds
     * @return array<int, int> Speaker-ID → Datensatz-ID
     */
    public function findSourceIdsBySpeakers(string $kind, array $speakerIds): array
    {
        $speakerIds = $this->cleanIdList($speakerIds);
        $sourceTable = $speakerIds !== [] ? $this->sourceTable($kind) : '';
        $columns = $sourceTable !== '' ? $this->getExternalTableColumns($sourceTable) : [];
        if (!in_array('linked_speaker_id', $columns, true)) {
            return [];
        }

        $order = $kind === 'company' ? ['is_sponsor', 'is_top_partner', 'is_partner'] : ['updated_at'];
        $order = array_map(static fn (string $column): string => $column . ' DESC', array_values(array_intersect($order, $columns)));
        $order[] = 'id DESC';
        $status = in_array('status', $columns, true) ? " AND LOWER(status) IN ('active', 'published')" : '';

        $map = [];
        try {
            $db = CMS\Database::instance();
            $stmt = $db->prepare("SELECT id, linked_speaker_id FROM {$db->prefix()}{$sourceTable} WHERE linked_speaker_id IN ("
                . implode(', ', array_fill(0, count($speakerIds), '?')) . "){$status} ORDER BY " . implode(', ', $order));
            $stmt->execute($speakerIds);
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $map[(int) $row->linked_speaker_id] ??= (int) $row->id;
            }
        } catch (Throwable $e) {
            $this->logDatabaseWarning('source_ids_by_speakers_' . $kind, $e);
        }

        return $map;
    }

    /**
     * Firma zu Veranstalter, Firma oder Kontaktname. Nur exakte Namen: Der frühere Abgleich über die Website-Domain
     * verknüpfte Events auf Plattformen wie meetup.com mit fremden Firmen.
     *
     * @param array<string, mixed> $data
     */
    private function findCompanyIdBySignals(array $data): ?int
    {
        $names = [(string) ($data['organizer'] ?? ''), (string) ($data['company'] ?? ''), (string) ($data['contact_name'] ?? '')];
        $matches = $this->matchCompanyNames($names);
        foreach ($names as $name) {
            $id = $matches[$this->normalizeMatchValue($name)] ?? 0;
            if ($id > 0) {
                return $id;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $data */
    private function findExpertIdBySignals(array $data): ?int
    {
        $sourceTable = $this->sourceTable('expert');
        if ($sourceTable === '') {
            return null;
        }

        $columns = $this->getExternalTableColumns($sourceTable);
        if ($columns === [] || !in_array('id', $columns, true)) {
            return null;
        }

        $emailColumn = $this->firstExistingColumn($columns, ['email', 'mail']);
        $firstNameColumn = $this->firstExistingColumn($columns, ['first_name', 'firstname', 'given_name']);
        $lastNameColumn = $this->firstExistingColumn($columns, ['last_name', 'lastname', 'family_name']);

        $display = $this->normalizeMatchValue((string) (($data['display_name'] ?? '') ?: ($data['contact_name'] ?? '')));
        $first = $this->normalizeMatchValue((string) ($data['first_name'] ?? ''));
        $last = $this->normalizeMatchValue((string) ($data['last_name'] ?? ''));
        $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $conditions = [];
        $params = [];

        if ($email !== '' && $emailColumn !== null) {
            $conditions[] = 'LOWER(' . $emailColumn . ') = ?';
            $params[] = $email;
        }
        if ($display !== '' && $firstNameColumn !== null && $lastNameColumn !== null) {
            $conditions[] = "LOWER(TRIM(CONCAT({$firstNameColumn}, ' ', {$lastNameColumn}))) = ?";
            $params[] = $display;
        }
        if ($first !== '' && $last !== '' && $firstNameColumn !== null && $lastNameColumn !== null) {
            $conditions[] = '(LOWER(TRIM(' . $firstNameColumn . ')) = ? AND LOWER(TRIM(' . $lastNameColumn . ')) = ?)';
            $params[] = $first;
            $params[] = $last;
        }
        if ($conditions === []) {
            return null;
        }

        $orderBy = in_array('updated_at', $columns, true) ? 'updated_at DESC, id DESC' : 'id DESC';
        $select = ['id'];
        foreach (['email' => $emailColumn, 'first_name' => $firstNameColumn, 'last_name' => $lastNameColumn] as $alias => $column) {
            if ($column !== null) {
                $select[] = $column . ' AS ' . $alias;
            }
        }

        try {
            $db = CMS\Database::instance();
            $stmt = $db->prepare('SELECT ' . implode(', ', $select) . " FROM {$db->prefix()}{$sourceTable} WHERE " . implode(' OR ', $conditions) . ' ORDER BY ' . $orderBy . ' LIMIT 50');
            $stmt->execute($params);
            $rows = $stmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            $this->logDatabaseWarning('find_expert_by_signals', $e);

            return null;
        }

        // Eindeutige E-Mail zuerst, dann der exakte Name (die Datenbank-Sortierung setzt „ü“ und „u“ gleich).
        foreach ($rows as $row) {
            if ($email !== '' && mb_strtolower(trim((string) ($row->email ?? ''))) === $email) {
                return (int) $row->id;
            }
        }
        $wantedNames = array_filter([$display, $first !== '' && $last !== '' ? $first . ' ' . $last : ''], static fn (string $name): bool => $name !== '');
        foreach ($rows as $row) {
            if (in_array($this->normalizeMatchValue((string) ($row->first_name ?? '') . ' ' . (string) ($row->last_name ?? '')), $wantedNames, true)) {
                return (int) $row->id;
            }
        }

        return null;
    }

    private function tableExists(string $table): bool
    {
        if (isset($this->tableExistsCache[$table])) {
            return $this->tableExistsCache[$table];
        }

        if (!in_array($table, ['companies', 'experts', '365net_excomp_companies', '365net_excomp_experts', '365net_events', '365net_event_speakers'], true)) {
            return false;
        }

        try {
            $db = CMS\Database::instance();
            $this->tableExistsCache[$table] = $db->tableExists($db->prefix() . $table);
        } catch (Throwable $e) {
            $this->logDatabaseWarning('table_exists_' . $table, $e);
            $this->tableExistsCache[$table] = false;
        }

        return $this->tableExistsCache[$table];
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

        return preg_replace('/^www\./i', '', mb_strtolower($host)) ?: '';
    }

    /** Ergänzt fehlende Verknüpfungen (NULL). „Keine Verknüpfung“ (0) und gesetzte Werte bleiben unangetastet. */
    public function autoLinkExistingRecords(): void
    {
        try {
            $this->refreshSourceSchema();
            $this->autoLinkTable('365net_events', ['organizer', 'contact_name']);
            $this->autoLinkTable('365net_event_speakers', ['first_name', 'last_name', 'display_name', 'company', 'email']);
        } catch (Throwable $e) {
            $this->logDatabaseWarning('auto_link_existing_records', $e);
        }
    }

    /** @param array<int, string> $signalColumns */
    private function autoLinkTable(string $table, array $signalColumns): void
    {
        $db = CMS\Database::instance();
        $fullTable = $db->prefix() . $table;
        $select = $db->prepare('SELECT id, ' . implode(', ', $signalColumns) . " FROM {$fullTable} WHERE id > ? AND (linked_company_id IS NULL OR linked_expert_id IS NULL) ORDER BY id ASC LIMIT 500");
        $update = $db->prepare("UPDATE {$fullTable} SET linked_company_id = COALESCE(linked_company_id, ?), linked_expert_id = COALESCE(linked_expert_id, ?) WHERE id = ?");
        $lastId = 0;
        do {
            // Weiter ab der letzten ID: Einträge ohne Treffer blockierten sonst alles hinter den ersten 500.
            $select->execute([$lastId]);
            $rows = $select->fetchAll() ?: [];
            foreach ($rows as $row) {
                $lastId = (int) $row->id;
                $companyId = $this->findCompanyIdBySignals((array) $row);
                $expertId = $this->findExpertIdBySignals((array) $row);
                if ($companyId !== null || $expertId !== null) {
                    $update->execute([$companyId, $expertId, $lastId]);
                }
            }
        } while (count($rows) === 500);
    }

    public function purgeNonPersonSpeakers(): void
    {
        try {
            if (!$this->tableExists('365net_event_speakers')) {
                return;
            }

            $db = CMS\Database::instance();
            $p = $db->prefix();
            // Nur importierte Seed-Datensätze (unique_id "speaker-…") bereinigen. Im Admin angelegte Speaker
            // ("manual-speaker-…") dürfen nur einen Anzeigenamen haben und wurden bisher bei jedem
            // Schema-Update und jeder Synchronisierung samt Event-Zuordnungen gelöscht.
            $stmt = $db->prepare("SELECT id, first_name, last_name, display_name FROM {$p}365net_event_speakers WHERE unique_id LIKE 'speaker-%' LIMIT 1000");
            $stmt->execute([]);
            $delete = $db->prepare("DELETE FROM {$p}365net_event_speakers WHERE id = ?");
            foreach ($stmt->fetchAll() as $speaker) {
                if (!$this->isRealPersonSpeaker((string) ($speaker->first_name ?? ''), (string) ($speaker->last_name ?? ''), (string) ($speaker->display_name ?? ''))) {
                    $delete->execute([(int) $speaker->id]);
                }
            }

            $db->prepare("UPDATE {$p}365net_event_speakers SET company = NULL")->execute([]);
        } catch (Throwable $e) {
            $this->logDatabaseWarning('purge_non_person_speakers', $e);
        }
    }

    private function isRealPersonSpeaker(string $firstName, string $lastName, string $displayName = ''): bool
    {
        $firstName = $this->cleanText($firstName, 120);
        $lastName = $this->cleanText($lastName, 120);
        $displayName = $this->cleanText($displayName, 255);

        if ($firstName === '' || $lastName === '') {
            return false;
        }

        $combinedRaw = trim($firstName . ' ' . $lastName . ' ' . $displayName);
        $combined = function_exists('mb_strtolower') ? mb_strtolower($combinedRaw, 'UTF-8') : strtolower($combinedRaw);
        $companyTerms = ['gmbh', 'ag', 'kg', 'ug', 'inc', 'ltd', 'llc', 'group', 'gruppe', 'media', 'messe', 'community', 'plattform', 'platform', 'verband', 'verein', 'team', 'experten', 'experts', 'champions', 'architekten', 'speaker', 'organisation', 'organizer'];
        foreach ($companyTerms as $term) {
            if (preg_match('/\b' . preg_quote($term, '/') . '\b/u', $combined) === 1) {
                return false;
            }
        }

        return preg_match('/^[\p{L}\p{M} .\'\-]+$/u', $firstName . ' ' . $lastName) === 1;
    }

    private function syncExcompLinksFromSpeaker(int $speakerId, ?int $linkedExpertId, ?int $linkedCompanyId): void
    {
        if ($speakerId <= 0 || !$this->isExcompActive()) {
            return;
        }

        $db = CMS\Database::instance();

        try {
            if ($this->tableExists('365net_excomp_experts')) {
                $expertColumns = $this->readTableColumns('365net_excomp_experts');
                if (in_array('linked_speaker_id', $expertColumns, true)) {
                    $expertsTable = $db->prefix() . '365net_excomp_experts';

                    if ($linkedExpertId === null || $linkedExpertId <= 0) {
                        $clearExperts = $db->prepare("UPDATE {$expertsTable} SET linked_speaker_id = NULL WHERE linked_speaker_id = ?");
                        $clearExperts->execute([$speakerId]);
                    } else {
                        $clearOtherExperts = $db->prepare("UPDATE {$expertsTable} SET linked_speaker_id = NULL WHERE linked_speaker_id = ? AND id <> ?");
                        $clearOtherExperts->execute([$speakerId, $linkedExpertId]);

                        if (in_array('linked_company_id', $expertColumns, true)) {
                            // Ohne Firma am Speaker bleibt die am Expert gepflegte Firma erhalten.
                            $updateExpert = $db->prepare("UPDATE {$expertsTable} SET linked_speaker_id = ?, linked_company_id = COALESCE(?, linked_company_id) WHERE id = ?");
                            $updateExpert->execute([$speakerId, $linkedCompanyId, $linkedExpertId]);
                        } else {
                            $updateExpert = $db->prepare("UPDATE {$expertsTable} SET linked_speaker_id = ? WHERE id = ?");
                            $updateExpert->execute([$speakerId, $linkedExpertId]);
                        }
                    }
                }
            }

            if ($this->tableExists('365net_excomp_companies')) {
                $companyColumns = $this->readTableColumns('365net_excomp_companies');
                if (in_array('linked_speaker_id', $companyColumns, true)) {
                    $companiesTable = $db->prefix() . '365net_excomp_companies';

                    if ($linkedCompanyId === null || $linkedCompanyId <= 0) {
                        $clearCompanies = $db->prepare("UPDATE {$companiesTable} SET linked_speaker_id = NULL WHERE linked_speaker_id = ?");
                        $clearCompanies->execute([$speakerId]);
                    } else {
                        $clearOtherCompanies = $db->prepare("UPDATE {$companiesTable} SET linked_speaker_id = NULL WHERE linked_speaker_id = ? AND id <> ?");
                        $clearOtherCompanies->execute([$speakerId, $linkedCompanyId]);

                        if (in_array('linked_expert_id', $companyColumns, true)) {
                            if ($linkedExpertId !== null && $linkedExpertId > 0) {
                                $updateCompany = $db->prepare("UPDATE {$companiesTable} SET linked_speaker_id = ?, linked_expert_id = COALESCE(linked_expert_id, ?) WHERE id = ?");
                                $updateCompany->execute([$speakerId, $linkedExpertId, $linkedCompanyId]);
                            } else {
                                $updateCompany = $db->prepare("UPDATE {$companiesTable} SET linked_speaker_id = ? WHERE id = ?");
                                $updateCompany->execute([$speakerId, $linkedCompanyId]);
                            }
                        } else {
                            $updateCompany = $db->prepare("UPDATE {$companiesTable} SET linked_speaker_id = ? WHERE id = ?");
                            $updateCompany->execute([$speakerId, $linkedCompanyId]);
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            $this->logDatabaseWarning('sync_excomp_links_from_speaker', $e);
        }
    }

    /** @return array<int, string> */
    private function getExternalTableColumns(string $table): array
    {
        return $this->sourceSchema()['columns'][$table] ?? [];
    }

    /** @return array<int, string> */
    private function readTableColumns(string $table): array
    {
        if (preg_match('/^[a-z0-9_]+$/', $table) !== 1) {
            return [];
        }

        try {
            $db = CMS\Database::instance();
            $fullTable = $db->prefix() . $table;
            $stmt = $db->prepare("SHOW COLUMNS FROM `{$fullTable}`");
            $stmt->execute([]);
            $columns = [];
            foreach ($stmt->fetchAll() as $row) {
                $field = is_object($row) ? ($row->Field ?? null) : ($row['Field'] ?? null);
                if (is_string($field) && $field !== '') {
                    $columns[] = $field;
                }
            }
            return $columns;
        } catch (Throwable) {
            return [];
        }
    }

    private function ensureSchemaForSave(): void
    {
        // Das Nachbar-Plugin kann seit dem letzten Einlesen erstmals Daten bekommen haben.
        $this->sourceSchema = null;
        $this->refreshSourceSchema();
        if ($this->isSchemaCurrent()) {
            return;
        }

        try {
            $this->createTables();
        } catch (Throwable $e) {
            $this->logDatabaseWarning('ensure_schema_for_save', $e);
        }
    }

    /** @param array<string, mixed> $payload @param array<string, mixed> $data @return array<string, mixed> */
    private function applyUpdateFallbacks(array $payload, array $data, ?object $existing, bool $preserveEmptyValues = false): array
    {
        if ($existing === null) {
            return $payload;
        }

        foreach ($payload as $key => $value) {
            $hasPostedValue = array_key_exists($key, $data);
            $existingValue = property_exists($existing, $key) ? $existing->{$key} : null;

            if ($hasPostedValue && (!$preserveEmptyValues || !$this->isEmptySubmittedValue($value) || $this->isEmptySubmittedValue($existingValue))) {
                continue;
            }

            if (property_exists($existing, $key)) {
                $payload[$key] = $existingValue;
            }
        }

        return $payload;
    }

    /** @param array<string, mixed> $data @param array<int, string> $keys */
    private function looksLikeSparseUpdate(array $data, ?object $existing, array $keys): bool
    {
        if ($existing === null) {
            return false;
        }

        $existingFilled = 0;
        $postedFilled = 0;
        foreach ($keys as $key) {
            if (property_exists($existing, $key) && !$this->isEmptySubmittedValue($existing->{$key})) {
                $existingFilled++;
            }
            if (array_key_exists($key, $data) && !$this->isEmptySubmittedValue($data[$key])) {
                $postedFilled++;
            }
        }

        return $existingFilled >= 3 && $postedFilled <= 1;
    }

    private function isEmptySubmittedValue(mixed $value): bool
    {
        return $value === null || trim((string) $value) === '';
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    private function filterPayloadByExistingColumns(string $table, array $payload): array
    {
        $columns = $this->getExistingColumns($table);
        if ($columns === []) {
            return $payload;
        }

        $missingColumns = array_values(array_diff(array_keys($payload), $columns));
        if ($missingColumns !== []) {
            $definitions = $table === '365net_events'
                ? $this->eventMetaColumnDefinitions()
                : ($table === '365net_event_speakers' ? $this->speakerMetaColumnDefinitions() : []);

            foreach ($missingColumns as $column) {
                if (!isset($definitions[$column])) {
                    continue;
                }

                try {
                    $this->ensureColumn($table, $column, $definitions[$column]);
                } catch (Throwable $e) {
                    $this->logDatabaseWarning('ensure_payload_column_' . $table . '_' . $column, $e);
                }
            }

            $columns = $this->getExistingColumns($table);
        }

        return array_intersect_key($payload, array_flip($columns));
    }

    /**
     * @param array<int, string> $payloadKeysBeforeFilter
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $submittedData
     */
    private function logDroppedPayloadKeys(string $table, array $payloadKeysBeforeFilter, array $payload, array $submittedData): void
    {
        $payloadKeysAfterFilter = array_keys($payload);
        $dropped = array_values(array_diff($payloadKeysBeforeFilter, $payloadKeysAfterFilter));
        if ($dropped === []) {
            return;
        }

        $criticalDropped = [];
        foreach ($dropped as $key) {
            if (!array_key_exists($key, $submittedData)) {
                continue;
            }

            $raw = $submittedData[$key];
            if (is_array($raw)) {
                $nonEmptyItems = array_filter(
                    array_map(static fn(mixed $item): string => trim((string) $item), $raw),
                    static fn(string $item): bool => $item !== ''
                );
                if ($nonEmptyItems === []) {
                    continue;
                }
            } elseif (trim((string) $raw) === '') {
                continue;
            }

            $criticalDropped[] = $key;
        }

        $message = 'Dropped payload columns in ' . $table . ': ' . implode(', ', $dropped);
        if ($criticalDropped !== []) {
            $message .= ' | non-empty submitted: ' . implode(', ', $criticalDropped);
        }

        $this->logDatabaseWarning('payload_columns_dropped_' . $table, new RuntimeException($message));
    }

    /** @return array<int, string> */
    private function getExistingColumns(string $table): array
    {
        if (isset($this->tableColumnsCache[$table])) {
            return $this->tableColumnsCache[$table];
        }

        $allowedTables = ['365net_events', '365net_event_speakers'];
        if (!in_array($table, $allowedTables, true)) {
            return [];
        }

        try {
            $db = CMS\Database::instance();
            $fullTable = $db->prefix() . $table;
            $stmt = $db->prepare("SHOW COLUMNS FROM `{$fullTable}`");
            $stmt->execute([]);
            $columns = [];
            foreach ($stmt->fetchAll() as $row) {
                $field = is_object($row) ? ($row->Field ?? null) : ($row['Field'] ?? null);
                if (is_string($field) && $field !== '') {
                    $columns[] = $field;
                }
            }
            $this->tableColumnsCache[$table] = $columns;
            return $columns;
        } catch (Throwable $e) {
            $this->logDatabaseWarning('get_existing_columns_' . $table, $e);
            return [];
        }
    }

    private function logDatabaseWarning(string $context, Throwable $error): void
    {
        if (class_exists('CMS_365NET_Events')) {
            CMS_365NET_Events::instance()->log($context, $error);
            return;
        }

        error_log('CMS 365NET Events DB [' . $context . ']: ' . $error->getMessage());
    }

    /** @return array<string, string> */
    public function getSettings(): array
    {
        if ($this->settingsCache !== null) {
            return $this->settingsCache;
        }

        $settings = $this->settingDefaults();
        foreach ($this->loadSettingRows() as $key => $value) {
            if (!in_array($key, self::INTERNAL_SETTING_KEYS, true)) {
                $settings[$key] = $value;
            }
        }

        return $this->settingsCache = $settings;
    }

    /** @var array<string, string>|null alle Zeilen der Einstellungstabelle (eine Abfrage je Anfrage) */
    private ?array $settingRowsCache = null;

    /** @return array<string, string> */
    private function loadSettingRows(): array
    {
        if ($this->settingRowsCache !== null) {
            return $this->settingRowsCache;
        }

        $rows = [];
        try {
            $db = CMS\Database::instance();
            $stmt = $db->prepare("SELECT setting_key, setting_value FROM {$db->prefix()}365net_event_settings");
            $stmt->execute([]);
            foreach ($stmt->fetchAll() as $row) {
                $rows[(string) $row->setting_key] = (string) $row->setting_value;
            }
        } catch (Throwable) {
        }

        return $this->settingRowsCache = $rows;
    }

    /** @return array<string, string> */
    private function settingDefaults(): array
    {
        return [
            'show_nav_link' => '0',
            'nav_label' => 'Events',
            'events_header_text_enabled' => '1',
            'events_header_kicker_enabled' => '1',
            'events_header_title_enabled' => '1',
            'events_header_description_enabled' => '1',
            'events_search_placeholder_enabled' => '1',
            'archive_title' => 'Events & Messen 2026',
            'archive_description' => 'Kuratiertes Event- und Speaker-Verzeichnis für IT, Cloud, Security, AI und digitale Transformation.',
            'archive_kicker' => '365NET Event Directory',
            'events_header_btn_1_text' => '',
            'events_header_btn_1_url' => '',
            'events_header_btn_2_text' => '',
            'events_header_btn_2_url' => '',
            'events_header_btn_3_text' => '',
            'events_header_btn_3_url' => '',
            'archive_search_placeholder' => 'Event, Ort, Thema oder Veranstalter suchen …',
            'archive_search_button' => 'Suchen',
            'archive_reset_label' => 'Zurücksetzen',
            'archive_past_button' => 'Vergangene Events anzeigen',
            'archive_current_button' => 'Zurück zu zukünftigen Events',
            'archive_empty_current' => 'Es wurden keine zukünftigen Events gefunden.',
            'archive_empty_past' => 'Keine vergangenen Events gefunden.',
            'speakers_header_text_enabled' => '1',
            'speakers_header_kicker_enabled' => '1',
            'speakers_header_title_enabled' => '1',
            'speakers_header_description_enabled' => '1',
            'speakers_search_placeholder_enabled' => '1',
            'speaker_archive_title' => 'Event-Speaker',
            'speaker_archive_kicker' => '365NET Speaker Directory',
            'speaker_archive_description' => 'Personen, Expertengruppen und Organisationen aus dem Event-Datensatz.',
            'speakers_header_btn_1_text' => '',
            'speakers_header_btn_1_url' => '',
            'speakers_header_btn_2_text' => '',
            'speakers_header_btn_2_url' => '',
            'speakers_header_btn_3_text' => '',
            'speakers_header_btn_3_url' => '',
            'speaker_search_placeholder' => 'Speaker, Thema oder Tag suchen …',
            'detail_back_events_label' => 'Events',
            'detail_speakers_heading' => 'Speaker & Themen',
            'detail_no_speakers_text' => 'Für dieses Event sind noch keine Speaker verknüpft.',
            'detail_register_label' => 'Registrieren',
            'detail_website_label' => 'Website öffnen',
            'layout_primary_color' => '#1d4ed8',
            'layout_accent_color' => '#f59e0b',
            'layout_event_card_top_border_color' => '#f59e0b',
            'layout_speaker_card_top_border_color' => '#8b5cf6',
            'layout_text_color' => '#0f172a',
            'layout_card_background' => '#ffffff',
            'layout_card_border' => '#e2e8f0',
            'layout_radius' => '24',
            'layout_card_radius' => '20',
            'layout_gap' => '18',
            'layout_gap_y' => '18',
            'layout_top_spacing' => '32',
            'layout_bottom_spacing' => '56',
            'layout_container_width' => '0', // 0 = Inhaltsbreite des Themes
            'layout_container_width_fallback' => '1160', // px, nur wenn das Theme keine Inhaltsbreite liefert
            'taxonomy_event_categories' => "KI & Copilot\nMicrosoft 365\nAzure\nSecurity\nModern Workplace\nBusiness Applications\nEntwicklung\nCommunity\nMesse\nKonferenz\nWebinar\nWorkshop",
            'taxonomy_event_types' => "Konferenz\nKonferenz & Messe\nKongress\nKongress & Messe\nFestival\nMesse\nWebinar\nWorkshop\nKonferenz & Workshops\nKongress & Workshops\nMeetup\nHackathon\nTraining\nRoundtable\nCommunity Event\nNetworking\nMasterclass",
            'taxonomy_event_price_classes' => "Kostenfrei\nKostenpflichtig\nAuf Einladung\nAuf Anfrage\nSponsorenfinanziert",
            'taxonomy_event_tags' => "Microsoft 365\nCopilot\nAzure\nSecurity\nAI\nPower Platform\nTeams\nSharePoint\nEntra ID\nIntune\nWindows\nGovernance\nCompliance\nAutomation\nCommunity",
            'taxonomy_speaker_categories' => "MVP\nCommunity Speaker\nConsultant\nTrainer\nVendor\nModerator\nPanelist\nExpertengruppe\nOrganisation",
            'taxonomy_speaker_types' => "MVP\nCommunity Speaker\nConsultant\nTrainer\nVendor\nModerator\nPanelist\nKeynote Speaker\nWorkshop Lead\nOrganisation",
            'taxonomy_speaker_price_classes' => "Kostenfrei\nKostenpflichtig\nAuf Einladung\nAuf Anfrage\nPro-bono",
            'taxonomy_speaker_tags' => "Microsoft 365\nCopilot\nAzure\nSecurity\nAI\nPower Platform\nTeams\nSharePoint\nLeadership\nGovernance\nDeveloper\nAdmin\nConsulting\nTraining",
        ];
    }

    public function saveSetting(string $key, string $value): void
    {
        $db = CMS\Database::instance();
        $stmt = $db->prepare("INSERT INTO {$db->prefix()}365net_event_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $stmt->execute([$this->cleanText($key, 120), $value]);
        $this->settingsCache = null;
        $this->settingRowsCache = null;
    }

    /**
     * Speichert die Einstellungen des allgemeinen Formulars. Nur bekannte Schlüssel (Standardwerte); interne
     * Werte wie schema_version oder die Google-Zugangsdaten werden hier nie überschrieben.
     *
     * @param array<string, mixed> $data
     */
    public function saveSettings(array $data): void
    {
        $allowed = array_keys($this->settingDefaults());
        $booleanKeys = [
            'show_nav_link',
            'events_header_text_enabled',
            'events_header_kicker_enabled',
            'events_header_title_enabled',
            'events_header_description_enabled',
            'events_search_placeholder_enabled',
            'speakers_header_text_enabled',
            'speakers_header_kicker_enabled',
            'speakers_header_title_enabled',
            'speakers_header_description_enabled',
            'speakers_search_placeholder_enabled',
        ];
        foreach ($allowed as $key) {
            if (str_starts_with($key, 'taxonomy_')) {
                continue;
            }
            $value = (string) ($data[$key] ?? '');
            if (in_array($key, $booleanKeys, true)) {
                $value = !empty($data[$key]) ? '1' : '0';
            } elseif (str_starts_with($key, 'layout_')) {
                $value = $this->cleanLayoutSetting($key, $value);
            } else {
                $value = $this->cleanTextarea($value, 1000);
            }
            $this->saveSetting($key, $value);
        }
    }

    /** @return array<string, array<int, string>> */
    public function getTaxonomyOptions(): array
    {
        $settings = $this->getSettings();
        $keys = [
            'event_categories' => 'taxonomy_event_categories',
            'event_types' => 'taxonomy_event_types',
            'event_price_classes' => 'taxonomy_event_price_classes',
            'event_tags' => 'taxonomy_event_tags',
            'speaker_categories' => 'taxonomy_speaker_categories',
            'speaker_types' => 'taxonomy_speaker_types',
            'speaker_price_classes' => 'taxonomy_speaker_price_classes',
            'speaker_tags' => 'taxonomy_speaker_tags',
        ];
        $options = [];
        foreach ($keys as $name => $settingKey) {
            $options[$name] = $this->splitOptionList((string) ($settings[$settingKey] ?? ''));
        }

        // Preislogik bewusst vereinfacht: keine Unterteilung kostenpflichtiger Kategorien.
        $options['event_price_classes'] = [
            'Kostenfrei',
            'Kostenpflichtig',
            'Auf Einladung',
            'Auf Anfrage',
            'Sponsorenfinanziert',
        ];
        $options['speaker_price_classes'] = [
            'Kostenfrei',
            'Kostenpflichtig',
            'Auf Einladung',
            'Auf Anfrage',
            'Pro-bono',
        ];

        return $options;
    }

    /** @param array<string, mixed> $data */
    public function saveTaxonomyOptions(array $data): void
    {
        foreach (array_keys($this->getTaxonomyOptions()) as $name) {
            if (str_ends_with($name, '_price_classes')) {
                continue; // Preisklassen sind fest vorgegeben (getTaxonomyOptions()).
            }
            $key = 'taxonomy_' . $name;
            $this->saveSetting($key, implode("\n", $this->splitOptionList((string) ($data[$key] ?? ''))));
        }
    }

    /** @return array<int, string> */
    private function splitOptionList(string $value): array
    {
        $items = preg_split('/[,;\n]+/', $value) ?: [];
        $clean = [];
        foreach ($items as $item) {
            $item = $this->cleanText((string) $item, 120);
            if ($item !== '' && !in_array($item, $clean, true)) {
                $clean[] = $item;
            }
        }

        return $clean;
    }

    /** @param array<int, string> $requiredOptions */
    private function ensureOptionListContains(string $value, array $requiredOptions): string
    {
        $options = $this->splitOptionList($value);
        foreach ($requiredOptions as $requiredOption) {
            $requiredOption = $this->cleanText((string) $requiredOption, 120);
            if ($requiredOption !== '' && !in_array($requiredOption, $options, true)) {
                $options[] = $requiredOption;
            }
        }

        return implode("\n", $options);
    }

    private function cleanLayoutSetting(string $key, string $value): string
    {
        $value = trim($value);
        if (str_contains($key, 'color') || str_contains($key, 'background') || str_contains($key, 'border')) {
            return preg_match('/^#[0-9a-f]{6}$/i', $value) === 1 ? $value : '#ffffff';
        }

        $number = (int) $value;
        if ($key === 'layout_container_width_fallback') {
            return (string) ($number > 0 ? max(320, min(1920, $number)) : 1160);
        }

        return (string) max(0, min(str_contains($key, 'width') ? 1920 : 1800, $number));
    }

    private function uniqueSlug(string $value, string $table = '365net_events', int $ignoreId = 0): string
    {
        // Platz für „-<Nummer>“ lassen (Spalte VARCHAR(255); Umlaute verlängern den Titel).
        $base = rtrim(substr($this->slugify($value), 0, 240), '-') ?: 'eintrag';
        $slug = $base;
        $db = CMS\Database::instance();
        $i = 2;

        while ($this->slugExists($table, $slug, $ignoreId)) {
            $slug = $base . '-' . $i;
            $i++;
        }

        return $slug;
    }

    private function slugExists(string $table, string $slug, int $ignoreId): bool
    {
        $db = CMS\Database::instance();
        $sql = "SELECT COUNT(*) FROM {$db->prefix()}{$table} WHERE slug = ?" . ($ignoreId > 0 ? ' AND id <> ?' : '');
        $params = $ignoreId > 0 ? [$slug, $ignoreId] : [$slug];
        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function slugify(string $value): string
    {
        $value = $this->lower($value);
        $value = str_replace(['ä','ö','ü','ß','à','á','â','ã','å','è','é','ê','ë','ì','í','î','ï','ò','ó','ô','õ','ø','ù','ú','û','ý','ÿ','ñ','ç'], ['ae','oe','ue','ss','a','a','a','a','a','e','e','e','e','i','i','i','i','o','o','o','o','o','u','u','u','y','y','n','c'], $value);
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';

        return trim($value, '-');
    }

    private function parseGermanDate(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $value, $m) === 1) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? $m[3] . '-' . $m[2] . '-' . $m[1] : null;
        }

        return null;
    }

    private function normalizeDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            [$year, $month, $day] = array_map('intval', explode('-', $value));
            return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
        }

        return $this->parseGermanDate($value);
    }

    /**
     * Übernimmt die mitgelieferten Beschreibungen. Ein Event gilt nur dann als Seed-Event, wenn es die Seed-Kennung
     * trägt oder Titel samt Quellnummer bzw. Titel, Datum und Ort exakt übereinstimmen; ähnliche Titel (z. B. die
     * Ausgabe des Folgejahres) werden nicht überschrieben.
     */
    public function backfillSeedEventDescriptionsFromSeed(): int
    {
        $seedFile = CMS_365NET_EVENTS_PLUGIN_DIR . 'defaults/seed-data.php';
        if (!is_file($seedFile) || !$this->tableExists('365net_events')) {
            return 0;
        }

        try {
            /** @var array<int, array<string, string>> $rows */
            $rows = require $seedFile;
            $seeds = [];
            $seedByFingerprint = [];
            foreach ($rows as $row) {
                $sourceNr = (int) ($row['nr'] ?? 0);
                if ($sourceNr <= 0 || isset($seeds[$sourceNr])) {
                    continue;
                }
                $seeds[$sourceNr] = $row;
                $fingerprint = $this->seedEventFingerprint(
                    (string) ($row['event_name'] ?? ''),
                    $this->parseGermanDate((string) ($row['wann'] ?? '')),
                    (string) ($row['ort'] ?? '')
                );
                if ($fingerprint !== '') {
                    $seedByFingerprint[$fingerprint] ??= $sourceNr;
                }
            }

            $db = CMS\Database::instance();
            $p = $db->prefix();
            $eventsStmt = $db->prepare("SELECT id, unique_id, source_nr, title, start_date, location FROM {$p}365net_events ORDER BY id ASC");
            $eventsStmt->execute([]);

            // description_json hat auf der Detailseite Vorrang und würde die neue Beschreibung verdecken.
            $updateStmt = $db->prepare("UPDATE {$p}365net_events
                SET description = ?, description_json = NULL, excerpt = ?, seo_description = ?, source_nr = ?
                WHERE id = ?");
            $updated = 0;

            foreach ($eventsStmt->fetchAll() ?: [] as $event) {
                $seedNr = 0;
                if (preg_match('/^event-(\d+)$/', (string) ($event->unique_id ?? ''), $match) === 1 && isset($seeds[(int) $match[1]])) {
                    $seedNr = (int) $match[1];
                } else {
                    $sourceNr = (int) ($event->source_nr ?? 0);
                    if (isset($seeds[$sourceNr]) && $this->normalizeMatchValue((string) ($seeds[$sourceNr]['event_name'] ?? '')) === $this->normalizeMatchValue((string) ($event->title ?? ''))) {
                        $seedNr = $sourceNr;
                    } else {
                        $seedNr = $seedByFingerprint[$this->seedEventFingerprint((string) ($event->title ?? ''), $this->normalizeDate((string) ($event->start_date ?? '')), (string) ($event->location ?? ''))] ?? 0;
                    }
                }

                $description = $seedNr > 0 ? $this->cleanTextarea((string) ($seeds[$seedNr]['description'] ?? ''), 10000) : '';
                if ($description === '') {
                    continue;
                }

                $eventId = (int) $event->id;
                $updateStmt->execute([$description, $this->seedExcerpt($description), $this->seedSeoDescription($description), $seedNr, $eventId]);
                if ($updateStmt->rowCount() > 0) {
                    $updated++;
                    CMS\Hooks::doAction('cms_365net_event_updated', $eventId, ['description' => $description, 'description_json' => null]);
                }
            }

            return $updated;
        } catch (Throwable $e) {
            $this->logDatabaseWarning('backfill_seed_event_descriptions', $e);
            return 0;
        }
    }

    /** @return array{configured:bool,processed:int,updated:int,skipped:int,failed:int,more:bool} */
    public function backfillSpeakerProfilesFromGoogle(): array
    {
        $result = [
            'more' => false,
            'configured' => false,
            'processed' => 0,
            'updated' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];

        if (!$this->tableExists('365net_event_speakers')) {
            return $result;
        }

        $config = $this->googleSearchConfig();
        if (!$config['configured']) {
            return $result;
        }
        $result['configured'] = true;

        try {
            $db = CMS\Database::instance();
            $p = $db->prefix();
            // Je Lauf höchstens BACKFILL_BATCH Speaker, nur solche mit fehlenden Profil-Links (spart API-Kontingent
            // und hält die Anfrage unter dem PHP-Zeitlimit). Ein Cursor setzt den nächsten Lauf beim nächsten
            // Speaker fort; am Ende beginnt er wieder vorn.
            $batch = self::BACKFILL_BATCH;
            $cursor = max(0, (int) ($this->loadSettingRows()['speaker_backfill_cursor'] ?? 0));
            $select = $db->prepare("SELECT id, first_name, last_name, display_name, company, topic, website, bio, seo_description, linkedin_url, x_url, youtube_url, github_url
                FROM {$p}365net_event_speakers
                WHERE status = ? AND id > ?
                  AND (website IS NULL OR website = '' OR linkedin_url IS NULL OR linkedin_url = '')
                ORDER BY id ASC
                LIMIT {$batch}");
            $select->execute(['published', $cursor]);
            $speakers = $select->fetchAll() ?: [];
            $result['more'] = count($speakers) >= $batch;

            $aborted = false;
            $update = $db->prepare("UPDATE {$p}365net_event_speakers
                SET website = ?, bio = ?, seo_description = ?, linkedin_url = ?, x_url = ?, youtube_url = ?, github_url = ?
                WHERE id = ?");

            foreach ($speakers as $speaker) {
                if (!is_object($speaker)) {
                    continue;
                }

                $result['processed']++;

                try {
                    $query = $this->buildSpeakerGoogleQuery($speaker);
                    if ($query === '') {
                        $result['skipped']++;
                        continue;
                    }

                    try {
                        $items = $this->fetchGoogleSearchItems($query, (string) $config['apiKey'], (string) $config['cseId']);
                    } catch (RuntimeException $e) {
                        // Kontingent, Key oder Netz: Weitere Abfragen scheitern ebenso. Abbrechen und beim nächsten
                        // Lauf mit genau diesem Speaker fortsetzen.
                        $result['failed']++;
                        $result['more'] = true;
                        $aborted = true;
                        $this->logDatabaseWarning('speaker_google_backfill_api', $e);
                        break;
                    }
                    if ($items === []) {
                        $result['skipped']++;
                        continue;
                    }

                    $payload = $this->enrichSpeakerFromSearchResults($speaker, $items);
                    if ($payload === null) {
                        $result['skipped']++;
                        continue;
                    }

                    $update->execute([
                        $payload['website'],
                        $payload['bio'],
                        $payload['seo_description'],
                        $payload['linkedin_url'],
                        $payload['x_url'],
                        $payload['youtube_url'],
                        $payload['github_url'],
                        (int) ($speaker->id ?? 0),
                    ]);

                    if ($update->rowCount() > 0) {
                        $result['updated']++;
                    } else {
                        $result['skipped']++;
                    }
                } catch (Throwable $e) {
                    $result['failed']++;
                    $this->logDatabaseWarning('speaker_google_backfill_' . (int) ($speaker->id ?? 0), $e);
                } finally {
                    if (!$aborted) {
                        // Je Speaker sichern: Nach einem Zeitlimit geht der Fortschritt nicht verloren.
                        $this->saveSetting('speaker_backfill_cursor', (string) (int) ($speaker->id ?? 0));
                    }
                }
            }
            if (!$aborted && !$result['more']) {
                $this->saveSetting('speaker_backfill_cursor', '0');
            }
        } catch (Throwable $e) {
            $this->logDatabaseWarning('speaker_google_backfill', $e);
        }

        return $result;
    }

    private function seedEventFingerprint(string $title, ?string $startDate, string $location): string
    {
        $titlePart = $this->normalizeMatchValue($title);
        if ($titlePart === '') {
            return '';
        }

        $datePart = trim((string) $startDate);
        $locationPart = $this->normalizeMatchValue($location);

        return $titlePart . '|' . $datePart . '|' . $locationPart;
    }

    /** Für das Admin-Dashboard: Ist die Google-Suche für den Speaker-Backfill konfiguriert? */
    public function isGoogleSearchConfigured(): bool
    {
        return $this->googleSearchConfig()['configured'];
    }

    /**
     * @return array{configured:bool,apiKey:string,cseId:string}
     */
    private function googleSearchConfig(): array
    {
        $apiKey = $this->readEnvValue([
            'CMS_365NETEVENTS_GOOGLE_API_KEY',
            'GOOGLE_CSE_API_KEY',
            'GOOGLE_API_KEY',
        ]);
        $cseId = $this->readEnvValue([
            'CMS_365NETEVENTS_GOOGLE_CSE_ID',
            'GOOGLE_CSE_ID',
            'GOOGLE_SEARCH_ENGINE_ID',
        ]);

        if ($apiKey === '') {
            $apiKey = $this->storedGoogleApiKey();
        }
        if ($cseId === '') {
            $cseId = $this->cleanText((string) ($this->loadSettingRows()['google_cse_id'] ?? ''), 200);
        }

        return [
            'configured' => $apiKey !== '' && $cseId !== '',
            'apiKey' => $apiKey,
            'cseId' => $cseId,
        ];
    }

    /**
     * Status der Google-Zugangsdaten für das Einstellungsformular – der API-Key selbst wird nie zurückgegeben.
     *
     * @return array{api_key_env:bool,api_key_stored:bool,cse_id_env:bool,cse_id:string,crypto:bool}
     */
    public function googleCredentialStatus(): array
    {
        $rows = $this->loadSettingRows();

        return [
            'api_key_env' => $this->readEnvValue(['CMS_365NETEVENTS_GOOGLE_API_KEY', 'GOOGLE_CSE_API_KEY', 'GOOGLE_API_KEY']) !== '',
            'api_key_stored' => trim((string) ($rows['google_api_key'] ?? '')) !== '',
            'cse_id_env' => $this->readEnvValue(['CMS_365NETEVENTS_GOOGLE_CSE_ID', 'GOOGLE_CSE_ID', 'GOOGLE_SEARCH_ENGINE_ID']) !== '',
            'cse_id' => $this->cleanText((string) ($rows['google_cse_id'] ?? ''), 200),
            'crypto' => $this->canEncrypt(),
        ];
    }

    /**
     * Speichert API-Key (verschlüsselt über CryptoService) und Suchmaschinen-ID. Ein leeres Key-Feld behält den
     * gespeicherten Wert; $clearKey entfernt ihn.
     */
    public function saveGoogleCredentials(string $apiKey, string $cseId, bool $clearKey): bool
    {
        $this->saveSetting('google_cse_id', $this->cleanText($cseId, 200));

        if ($clearKey) {
            $this->saveSetting('google_api_key', '');
            return true;
        }

        $apiKey = trim($apiKey);
        if ($apiKey === '') {
            // Altwert im Klartext beim nächsten Speichern verschlüsseln.
            $stored = (string) ($this->loadSettingRows()['google_api_key'] ?? '');
            $crypto = $this->canEncrypt() ? $this->crypto() : null;
            if ($stored !== '' && $crypto !== null && !$crypto->isEncrypted($stored)) {
                $this->saveSetting('google_api_key', $crypto->encrypt($stored, CMS\Services\CryptoService::CONTEXT_SETTINGS, 'cms365net_events.google_api_key'));
            }
            return true;
        }

        if (preg_match('/^[A-Za-z0-9_\-]{20,200}$/', $apiKey) !== 1) {
            return false;
        }

        $crypto = $this->canEncrypt() ? $this->crypto() : null;
        if ($crypto === null) {
            // Ohne sichere Verschlüsselung keinen Klartext-Key in die Datenbank schreiben.
            return false;
        }

        $this->saveSetting('google_api_key', $crypto->encrypt($apiKey, CMS\Services\CryptoService::CONTEXT_SETTINGS, 'cms365net_events.google_api_key'));

        return true;
    }

    private function storedGoogleApiKey(): string
    {
        $stored = trim((string) ($this->loadSettingRows()['google_api_key'] ?? ''));
        if ($stored === '') {
            return '';
        }

        $crypto = $this->crypto();
        if ($crypto === null) {
            return str_starts_with($stored, 'enc:') ? '' : $stored;
        }
        if (!$crypto->isEncrypted($stored)) {
            return $stored; // Altwert im Klartext (lesbar, wird beim nächsten Speichern verschlüsselt)
        }

        try {
            return $crypto->decrypt($stored, CMS\Services\CryptoService::CONTEXT_SETTINGS, 'cms365net_events.google_api_key');
        } catch (Throwable $e) {
            $this->logDatabaseWarning('google_api_key_decrypt', $e);
            return '';
        }
    }

    /**
     * Neue Werte verschlüsseln: ab 365CMS 4.3.6 nur mit sicherem Schlüssel, sonst wirft encrypt() eine
     * WeakEncryptionKeyException. Entschlüsseln vorhandener Werte geht weiterhin über crypto().
     */
    private function canEncrypt(): bool
    {
        $crypto = $this->crypto();

        return $crypto !== null && !(method_exists($crypto, 'hasWeakKey') && $crypto->hasWeakKey());
    }

    private function crypto(): ?CMS\Services\CryptoService
    {
        if (!class_exists('CMS\\Services\\CryptoService')) {
            return null;
        }

        try {
            $crypto = CMS\Services\CryptoService::getInstance();

            return $crypto->isAvailable() ? $crypto : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @param array<int, string> $keys */
    private function readEnvValue(array $keys): string
    {
        $dotenv = $this->loadDotEnv();
        foreach ($keys as $key) {
            $candidates = [
                getenv($key),
                $_ENV[$key] ?? null,
                $_SERVER[$key] ?? null,
                $dotenv[$key] ?? null,
            ];
            foreach ($candidates as $value) {
                if (!is_string($value)) {
                    continue;
                }
                $value = trim($value);
                // Leere Werte und Vorlagen-Platzhalter („__SET_…__“ aus .env.example) zählen nicht.
                if ($value === '' || str_starts_with($value, '__SET_')) {
                    continue;
                }

                return $this->cleanText($value, 400);
            }
        }

        return '';
    }

    /** @return array<string, string> */
    private function loadDotEnv(): array
    {
        if ($this->dotEnvCache !== null) {
            return $this->dotEnvCache;
        }

        $this->dotEnvCache = [];
        $paths = [
            CMS_365NET_EVENTS_PLUGIN_DIR . '.env',
            dirname((string) CMS_365NET_EVENTS_PLUGIN_DIR) . DIRECTORY_SEPARATOR . '.env',
        ];
        // 365CMS-Stammverzeichnis: .env ist dort per Core-.htaccess gesperrt.
        if (defined('ABSPATH')) {
            $paths[] = rtrim((string) ABSPATH, '/\\') . DIRECTORY_SEPARATOR . '.env';
        }

        foreach ($paths as $path) {
            if (!is_file($path) || !is_readable($path)) {
                continue;
            }

            $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (!is_array($lines)) {
                continue;
            }

            foreach ($lines as $line) {
                $line = trim((string) $line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                if (str_starts_with($line, 'export ')) {
                    $line = trim(substr($line, 7));
                }
                if (!str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $k = trim((string) $k);
                $v = trim((string) $v);
                if ($k === '') {
                    continue;
                }
                if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
                    $v = substr($v, 1, -1);
                }
                if ($v === '' || str_starts_with($v, '__SET_')) {
                    continue;
                }

                $this->dotEnvCache[$k] = $v;
            }
        }

        return $this->dotEnvCache;
    }

    private function buildSpeakerGoogleQuery(object $speaker): string
    {
        $displayName = $this->cleanText((string) ($speaker->display_name ?? ''), 255);
        if ($displayName === '') {
            $displayName = trim(
                $this->cleanText((string) ($speaker->first_name ?? ''), 120)
                . ' '
                . $this->cleanText((string) ($speaker->last_name ?? ''), 120)
            );
        }

        if ($displayName === '') {
            return '';
        }

        $parts = [$displayName];
        $company = $this->cleanText((string) ($speaker->company ?? ''), 120);
        $topic = $this->cleanText((string) ($speaker->topic ?? ''), 120);
        if ($company !== '') {
            $parts[] = $company;
        }
        if ($topic !== '') {
            $parts[] = $topic;
        }
        $parts[] = 'Speaker Profil LinkedIn';

        return trim(implode(' ', $parts));
    }

    /**
     * @return array<int, array<string, mixed>>
     * @throws RuntimeException wenn die Abfrage selbst scheitert (leeres Ergebnis = keine Treffer)
     */
    private function fetchGoogleSearchItems(string $query, string $apiKey, string $cseId): array
    {
        if (!class_exists('CMS\\Http\\Client')) {
            throw new RuntimeException('Der HTTP-Client des Cores ist nicht verfügbar.');
        }

        $url = 'https://customsearch.googleapis.com/customsearch/v1?' . http_build_query([
            'key' => $apiKey,
            'cx' => $cseId,
            'q' => $query,
            'num' => 8,
            'hl' => 'de',
            'gl' => 'de',
            'safe' => 'off',
        ], '', '&', PHP_QUERY_RFC3986);

        $response = \CMS\Http\Client::getInstance()->get($url, [
            'timeout' => 12,
            'connectTimeout' => 6,
            'maxBytes' => 512000,
            'allowedContentTypes' => ['application/json'],
        ]);

        $status = (int) ($response['status'] ?? 0);
        $decoded = json_decode((string) ($response['body'] ?? ''), true);
        if (($response['success'] ?? false) !== true || $status >= 400 || !is_array($decoded)) {
            // Ohne URL protokollieren: Sie enthält den API-Key.
            throw new RuntimeException('Google-Suche nicht erfolgreich (HTTP ' . $status . ').');
        }
        if (!is_array($decoded['items'] ?? null)) {
            return [];
        }

        return array_values(array_filter($decoded['items'], static fn(mixed $item): bool => is_array($item)));
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<string, string|null>|null
     */
    private function enrichSpeakerFromSearchResults(object $speaker, array $items): ?array
    {
        $displayName = $this->cleanText((string) ($speaker->display_name ?? ''), 255);
        $company = $this->cleanText((string) ($speaker->company ?? ''), 255);
        $topic = $this->cleanText((string) ($speaker->topic ?? ''), 255);
        $nameNeedle = $this->lower($displayName);

        $website = $this->cleanUrl((string) ($speaker->website ?? ''));
        $linkedin = $this->cleanUrl((string) ($speaker->linkedin_url ?? ''));
        $x = $this->cleanUrl((string) ($speaker->x_url ?? ''));
        $youtube = $this->cleanUrl((string) ($speaker->youtube_url ?? ''));
        $github = $this->cleanUrl((string) ($speaker->github_url ?? ''));
        $snippets = [];

        foreach ($items as $item) {
            $link = $this->cleanUrl((string) ($item['link'] ?? ''));
            $title = $this->cleanText((string) ($item['title'] ?? ''), 220);
            $snippet = $this->cleanText((string) ($item['snippet'] ?? ''), 420);
            $haystack = $this->lower(trim($title . ' ' . $snippet));

            if ($snippet !== '' && ($nameNeedle === '' || str_contains($haystack, $nameNeedle))) {
                $snippets[] = $snippet;
            }

            if ($link === null) {
                continue;
            }

            $socialField = $this->detectSocialPlatform($link);
            if ($socialField === 'linkedin_url' && $linkedin === null) {
                $linkedin = $link;
                continue;
            }
            if ($socialField === 'x_url' && $x === null) {
                $x = $link;
                continue;
            }
            if ($socialField === 'youtube_url' && $youtube === null) {
                $youtube = $link;
                continue;
            }
            if ($socialField === 'github_url' && $github === null) {
                $github = $link;
                continue;
            }

            if ($socialField === null && $website === null && $this->isLikelySpeakerWebsite($link, $title, $snippet, $displayName, $company)) {
                $website = $link;
            }
        }

        $snippets = array_values(array_unique(array_filter(array_map(static fn(string $s): string => trim($s), $snippets))));
        if ($snippets === []) {
            return null;
        }

        $maxSnippets = array_slice($snippets, 0, 3);
        $context = $topic !== '' ? $topic : 'IT-, Cloud- und Digitalisierungsthemen';
        $bioParts = [];
        $bioParts[] = $displayName !== ''
            ? $displayName . ' wird in öffentlich auffindbaren Google-Suchergebnissen im Kontext von ' . $context . ' erwähnt.'
            : 'Die Person wird in öffentlich auffindbaren Google-Suchergebnissen im Kontext von ' . $context . ' erwähnt.';
        if ($company !== '') {
            $bioParts[] = 'Häufige Zuordnung: ' . $company . '.';
        }
        $bioParts[] = 'Ausgewertete Trefferhinweise: ' . implode(' ', array_map(static fn(string $snippet): string => '„' . $snippet . '“', $maxSnippets));
        $bio = $this->cleanTextarea(implode("\n\n", $bioParts), 2500);
        if ($bio === '') {
            return null;
        }

        $currentBio = $this->cleanTextarea((string) ($speaker->bio ?? ''), 2500);
        if ($currentBio === $bio
            && $website === $this->cleanUrl((string) ($speaker->website ?? ''))
            && $linkedin === $this->cleanUrl((string) ($speaker->linkedin_url ?? ''))
            && $x === $this->cleanUrl((string) ($speaker->x_url ?? ''))
            && $youtube === $this->cleanUrl((string) ($speaker->youtube_url ?? ''))
            && $github === $this->cleanUrl((string) ($speaker->github_url ?? ''))
        ) {
            return null;
        }

        // Nur leere Felder ergänzen: gepflegte Biografien, SEO-Texte und Profil-Links bleiben unangetastet
        // (bisher wurden sie bei jedem Backfill durch den Snippet-Text bzw. den ersten Treffer ersetzt).
        $keep = fn (string $field, ?string $suggested): string => trim((string) ($speaker->{$field} ?? '')) !== ''
            ? (string) $speaker->{$field}
            : (string) $suggested;
        $payload = [
            'bio' => $keep('bio', $bio),
            'seo_description' => $keep('seo_description', $this->seedSeoDescription($bio)),
            'website' => $keep('website', $website),
            'linkedin_url' => $keep('linkedin_url', $linkedin),
            'x_url' => $keep('x_url', $x),
            'youtube_url' => $keep('youtube_url', $youtube),
            'github_url' => $keep('github_url', $github),
        ];
        foreach ($payload as $field => $value) {
            if ($value !== (string) ($speaker->{$field} ?? '')) {
                return $payload;
            }
        }

        return null;
    }

    private function detectSocialPlatform(string $url): ?string
    {
        if (preg_match('#^https?://(?:[a-z]{2,3}\.)?linkedin\.com/(?:in|pub|company)/#i', $url) === 1) {
            return 'linkedin_url';
        }
        if (preg_match('#^https?://(?:www\.)?(?:x\.com|twitter\.com)/[A-Za-z0-9_]+#i', $url) === 1) {
            return 'x_url';
        }
        if (preg_match('#^https?://(?:www\.)?youtube\.com/(?:@|channel/|c/|user/)#i', $url) === 1) {
            return 'youtube_url';
        }
        if (preg_match('#^https?://(?:www\.)?github\.com/[A-Za-z0-9_.\-]+#i', $url) === 1) {
            return 'github_url';
        }

        return null;
    }

    private function isLikelySpeakerWebsite(string $url, string $title, string $snippet, string $displayName, string $company): bool
    {
        $host = $this->extractDomain($url);
        if ($host === '') {
            return false;
        }

        $blockedHosts = [
            'linkedin.com',
            'x.com',
            'twitter.com',
            'youtube.com',
            'github.com',
            'facebook.com',
            'instagram.com',
            'tiktok.com',
            'wikipedia.org',
        ];
        foreach ($blockedHosts as $blockedHost) {
            if ($host === $blockedHost || str_ends_with($host, '.' . $blockedHost)) {
                return false;
            }
        }

        $needle = $this->lower(trim($displayName));
        $companyNeedle = $this->lower(trim($company));
        $haystack = $this->lower(trim($title . ' ' . $snippet . ' ' . $host));

        if ($needle !== '' && str_contains($haystack, $needle)) {
            return true;
        }

        if ($companyNeedle !== '' && str_contains($haystack, $companyNeedle)) {
            return true;
        }

        return false;
    }

    /**
     * Veröffentlichte Events/Speaker für die Sitemap (nur indexierbare Detailseiten).
     *
     * @param 'events'|'speakers' $type
     * @return array<int, object{slug:string,updated_at:string}>
     */
    public function getSitemapRows(string $type, int $limit = 5000): array
    {
        $table = $type === 'speakers' ? '365net_event_speakers' : '365net_events';
        $limit = max(1, min(5000, $limit));
        $db = CMS\Database::instance();
        $stmt = $db->prepare('SELECT slug, updated_at FROM ' . $db->prefix() . $table . " WHERE status = 'published' AND slug <> '' ORDER BY updated_at DESC LIMIT {$limit}");
        $stmt->execute([]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Seitensuche: veröffentlichte Events bzw. Speaker, die ALLE Suchwörter enthalten.
     *
     * @param 'events'|'speakers' $type
     * @param array<int, string> $words
     * @return array<int, object>
     */
    public function searchPublished(string $type, array $words, int $limit): array
    {
        $words = array_values(array_filter(array_map(fn(string $word): string => $this->cleanText($word, 60), $words), static fn(string $word): bool => $word !== ''));
        if ($words === []) {
            return [];
        }
        $limit = max(1, min(50, $limit));
        $db = CMS\Database::instance();
        $p = $db->prefix();

        if ($type === 'speakers') {
            $fields = ['display_name', 'topic', 'award', 'tags', 'specializations', 'bio'];
            $select = 'id, display_name AS title, slug, topic, award, bio AS excerpt, updated_at';
            $table = $p . '365net_event_speakers';
        } else {
            $fields = ['title', 'location', 'organizer', 'category', 'tags', 'excerpt'];
            $select = 'id, title, slug, excerpt, description, location, date_label, end_date_label, start_date, end_date, updated_at';
            $table = $p . '365net_events';
        }

        $where = ["status = 'published'"];
        $params = [];
        foreach (array_slice($words, 0, 6) as $word) {
            $term = '%' . $this->escapeLike($word) . '%';
            $where[] = '(' . implode(' OR ', array_map(static fn(string $field): string => $field . ' LIKE ?', $fields)) . ')';
            array_push($params, ...array_fill(0, count($fields), $term));
        }

        $stmt = $db->prepare("SELECT {$select} FROM {$table} WHERE " . implode(' AND ', $where) . " ORDER BY updated_at DESC LIMIT {$limit}");
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Speaker-Profile mit dieser E-Mail-Adresse (Selbstauskunft im Mitgliederbereich).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSpeakerProfilesByEmail(string $email): array
    {
        $email = $this->cleanEmail($email);
        if ($email === null) {
            return [];
        }

        $db = CMS\Database::instance();
        $stmt = $db->prepare('SELECT id, display_name, first_name, last_name, slug, email, phone, website, location, topic, award, linkedin_url, x_url, youtube_url, github_url, status, created_at, updated_at FROM '
            . $db->prefix() . '365net_event_speakers WHERE LOWER(email) = ? ORDER BY id ASC LIMIT 50');
        $stmt->execute([$this->lower($email)]);
        $rows = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $rows[] = (array) $row;
        }

        return $rows;
    }

    /**
     * Alle zu einer E-Mail-Adresse gespeicherten Daten (DSGVO-Auskunft): Speaker-Profile samt Auftritten und Events
     * mit dieser Kontaktadresse.
     *
     * @return array{speakers: array<int, array<string, mixed>>, event_contacts: array<int, array<string, mixed>>}
     */
    public function collectPersonalData(string $email): array
    {
        $email = $this->cleanEmail($email);
        if ($email === null) {
            return ['speakers' => [], 'event_contacts' => []];
        }

        $db = CMS\Database::instance();
        $p = $db->prefix();
        $stmt = $db->prepare('SELECT ' . $this->selectColumns('365net_event_speakers', $this->allSpeakerColumns()) . " FROM {$p}365net_event_speakers WHERE LOWER(email) = ? ORDER BY id ASC");
        $stmt->execute([$this->lower($email)]);
        $speakers = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $speakers[(int) $row->id] = (array) $row + ['events' => []];
        }
        if ($speakers !== []) {
            $relations = $db->prepare("SELECT r.speaker_id, e.title, e.start_date, r.topic, r.award, r.website
                FROM {$p}365net_event_speaker_rel r INNER JOIN {$p}365net_events e ON e.id = r.event_id
                WHERE r.speaker_id IN (" . implode(', ', array_fill(0, count($speakers), '?')) . ') ORDER BY e.start_date ASC, e.id ASC');
            $relations->execute(array_keys($speakers));
            foreach ($relations->fetchAll() ?: [] as $row) {
                $speakers[(int) $row->speaker_id]['events'][] = ['title' => $row->title, 'start_date' => $row->start_date, 'topic' => $row->topic, 'award' => $row->award, 'website' => $row->website];
            }
        }

        $contacts = $db->prepare("SELECT id, title, start_date, contact_name, contact_email, contact_phone FROM {$p}365net_events WHERE LOWER(contact_email) = ? ORDER BY id ASC");
        $contacts->execute([$this->lower($email)]);

        return [
            'speakers' => array_values($speakers),
            'event_contacts' => array_map(static fn (mixed $row): array => (array) $row, $contacts->fetchAll() ?: []),
        ];
    }

    /**
     * DSGVO-Löschung: Speaker-Profile mit dieser Adresse samt Bildverweisen, Auftritten und Verknüpfungen löschen,
     * Kontaktdaten aus Events entfernen. Die Events selbst bleiben bestehen.
     *
     * @return array{speakers: int, event_contacts: int, images: int} images = Bilddateien, die in der Mediathek verbleiben
     */
    public function deletePersonalData(string $email): array
    {
        $data = $this->collectPersonalData($email);
        $result = ['speakers' => 0, 'event_contacts' => 0, 'images' => 0];
        foreach ($data['speakers'] as $speaker) {
            if ($this->deleteSpeaker((int) $speaker['id'])) {
                $result['speakers']++;
                $result['images'] += count(array_unique(array_filter([$speaker['avatar_url'] ?? '', $speaker['theme_image_url'] ?? '', $speaker['og_image_url'] ?? ''])));
            }
        }
        if ($data['event_contacts'] !== []) {
            $db = CMS\Database::instance();
            $stmt = $db->prepare("UPDATE {$db->prefix()}365net_events SET contact_name = NULL, contact_email = NULL, contact_phone = NULL WHERE LOWER(contact_email) = ?");
            $stmt->execute([$this->lower(trim($email))]);
            $result['event_contacts'] = (int) $stmt->rowCount();
        }

        return $result;
    }

    /**
     * Zeilen für den CSV-Export (explizite Spalten, Reihenfolge = Kopfzeile).
     *
     * @param 'events'|'speakers' $type
     * @param array<string, mixed> $args Filter wie getEvents()/getSpeakers()
     * @return array{0: array<int, string>, 1: array<int, array<int, string>>}
     */
    public function exportRows(string $type, array $args = []): array
    {
        $db = CMS\Database::instance();
        $p = $db->prefix();

        if ($type === 'speakers') {
            $columns = ['id', 'display_name', 'first_name', 'last_name', 'slug', 'status', 'topic', 'award', 'speaker_type', 'categories', 'tags', 'location', 'email', 'phone', 'website', 'linkedin_url', 'x_url', 'youtube_url', 'github_url', 'created_at', 'updated_at'];
            [$where, $params] = $this->speakerWhere($args);
            $sql = 'SELECT ' . $this->selectColumns('365net_event_speakers', $columns, 's') . " FROM {$p}365net_event_speakers s WHERE " . implode(' AND ', $where) . ' ORDER BY s.display_name ASC LIMIT 20000';
        } else {
            $columns = ['id', 'title', 'slug', 'status', 'start_date', 'end_date', 'start_time', 'end_time', 'date_label', 'location', 'venue_name', 'city', 'country', 'attendance_mode', 'organizer', 'category', 'event_format', 'price_class', 'price', 'website', 'registration_url', 'ticket_url', 'created_at', 'updated_at'];
            [$where, $params] = $this->eventWhere($args);
            $sql = 'SELECT ' . $this->selectColumns('365net_events', $columns, 'e') . " FROM {$p}365net_events e WHERE " . implode(' AND ', $where) . ' ORDER BY COALESCE(e.start_date, e.created_at) ASC, e.title ASC LIMIT 20000';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = [];
        $header = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $data = (array) $row;
            if ($header === []) {
                $header = array_keys($data);
            }
            $rows[] = array_map(static fn(mixed $value): string => (string) ($value ?? ''), array_values($data));
        }

        return [$header !== [] ? $header : $columns, $rows];
    }

    private function seedExcerpt(string $description): ?string
    {
        $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags($description)));
        if ($plain === '') {
            return null;
        }

        return $this->cleanText($plain, 420);
    }

    private function seedSeoDescription(string $description): ?string
    {
        $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags($description)));
        if ($plain === '') {
            return null;
        }

        return $this->cleanText($plain, 300);
    }

    private function seedBio(string $topic, string $award, string $company): ?string
    {
        $parts = [];
        if ($company !== '') {
            $parts[] = 'Organisation/Firma: ' . $company;
        }
        if ($topic !== '') {
            $parts[] = 'Schwerpunkt: ' . $topic;
        }
        if ($award !== '') {
            $parts[] = 'Auszeichnung: ' . $award;
        }

        return $parts !== [] ? implode("\n", $parts) : null;
    }

    private function cleanText(string $value, int $maxLength): string
    {
        $value = trim(strip_tags($value));
        return function_exists('mb_substr') ? (string) mb_substr($value, 0, $maxLength, 'UTF-8') : substr($value, 0, $maxLength);
    }

    private function cleanTextarea(string $value, int $maxLength): string
    {
        $value = trim(strip_tags($value, '<p><br><strong><b><em><i><ul><ol><li><a>'));
        return function_exists('mb_substr') ? (string) mb_substr($value, 0, $maxLength, 'UTF-8') : substr($value, 0, $maxLength);
    }

    private function cleanList(mixed $value, int $maxLength): string
    {
        if (is_array($value)) {
            $value = implode("\n", array_map(static fn(mixed $item): string => (string) $item, $value));
        }
        $items = preg_split('/[,;\n]+/', (string) $value) ?: [];
        $clean = [];
        foreach ($items as $item) {
            $item = $this->cleanText((string) $item, 80);
            if ($item !== '' && !in_array($item, $clean, true)) {
                $clean[] = $item;
            }
        }

        return $this->cleanText(implode(', ', $clean), $maxLength);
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

        $allowedTextKeys = ['text', 'content', 'caption', 'title', 'message', 'quote', 'code', 'html', 'description'];
        $ignoredExactValues = ['left', 'right', 'center', 'justify', 'normal', 'small', 'medium', 'large', 'ordered', 'unordered', 'checklist', 'info', 'success', 'warning', 'danger'];
        $chunks = [];
        $appendChunk = static function (string $value) use (&$chunks, $ignoredExactValues): void {
            $value = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($value !== '') {
                $normalized = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
                if (in_array($normalized, $ignoredExactValues, true)) {
                    return;
                }
                if (preg_match('/^(left|right|center|justify)(\s+(normal|small|medium|large))*$/iu', $normalized) === 1) {
                    return;
                }
                $chunks[] = $value;
            }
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
                $nextKey = is_string($key) ? strtolower(trim($key)) : null;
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

        return $this->cleanTextarea(implode("\n\n", $deduplicated), $maxLength);
    }

    private function cleanJsonList(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $decoded = json_decode($value, true);
        if (!is_array($decoded)) {
            $decoded = preg_split('/[,;\n]+/', $value) ?: [];
        }

        $items = [];
        foreach ($decoded as $item) {
            $url = is_array($item) ? (string) ($item['url'] ?? $item['file']['url'] ?? '') : (string) $item;
            $url = $this->cleanUrl($url);
            if ($url !== null) {
                $items[] = ['url' => $url];
            }
        }

        return $items !== [] ? json_encode($items, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
    }

    private function cleanDecimal(mixed $value): ?string
    {
        $raw = str_replace(',', '.', trim((string) $value));
        if ($raw === '' || !is_numeric($raw)) {
            return null;
        }

        // Obergrenze der Spalten DECIMAL(10,2)
        return number_format(min(99999999.99, max(0.0, (float) $raw)), 2, '.', '');
    }

    private function cleanPositiveInt(mixed $value): ?int
    {
        $int = (int) $value;
        return $int > 0 ? min($int, 4294967295) : null;
    }

    /** @param array<string, mixed> $data */
    private function emailFieldValid(array $data, string $field): bool
    {
        $value = trim((string) ($data[$field] ?? ''));

        return $value === '' || (strlen($value) <= 180 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false);
    }

    private function cleanEmail(string $value): ?string
    {
        $email = trim($value);
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? substr($email, 0, 180) : null;
    }

    private function cleanHexColor(string $value, ?string $fallback = null): ?string
    {
        $normalized = $this->normalizeColorToHex($value);
        if ($normalized !== null) {
            return $normalized;
        }

        if ($fallback !== null) {
            $fallbackNormalized = $this->normalizeColorToHex((string) $fallback);
            if ($fallbackNormalized !== null) {
                return $fallbackNormalized;
            }
        }

        return null;
    }

    private function normalizeColorToHex(string $value): ?string
    {
        $normalized = strtolower(trim($value));
        if ($normalized === '') {
            return null;
        }

        if (preg_match('/^#?[0-9a-f]{6}$/', $normalized) === 1) {
            return '#' . ltrim($normalized, '#');
        }

        if (preg_match('/^#?[0-9a-f]{3}$/', $normalized) === 1) {
            $short = ltrim($normalized, '#');
            return '#' . $short[0] . $short[0] . $short[1] . $short[1] . $short[2] . $short[2];
        }

        if (preg_match('/^rgba?\(\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})(?:\s*,\s*(?:0|0?\.\d+|1(?:\.0+)?))?\s*\)$/i', $normalized, $matches) === 1) {
            $r = (int) ($matches[1] ?? 0);
            $g = (int) ($matches[2] ?? 0);
            $b = (int) ($matches[3] ?? 0);
            if ($r < 0 || $r > 255 || $g < 0 || $g > 255 || $b < 0 || $b > 255) {
                return null;
            }

            return sprintf('#%02x%02x%02x', $r, $g, $b);
        }

        return null;
    }

    private function cleanUrl(string $value): ?string
    {
        $url = html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $url = str_replace('\\', '/', $url);

        if (preg_match('#^(?:media-file\?|uploads/)#i', $url) === 1) {
            $url = '/' . ltrim($url, '/');
        }

        if ($url === '' || strlen($url) > 2048 || preg_match('/[[:cntrl:]<>"\']/', $url) === 1) {
            return null;
        }

        if (preg_match('#^(?:/|\./|\.\./)[^\s]*$#', $url) === 1 && !str_starts_with($url, '//')) {
            return $url;
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || ($parts['user'] ?? '') !== '' || ($parts['pass'] ?? '') !== '') {
            return null;
        }

        return $url;
    }

    private function cleanMediaUrl(string $value, ?string $existingValue = null): ?string
    {
        $raw = html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($raw === '') {
            return null;
        }

        $normalized = $this->normalizeMediaInputUrl($raw);
        $clean = $this->cleanUrl($normalized);
        if ($clean !== null) {
            return $clean;
        }

        $noSpaces = preg_replace('/\s+/u', '%20', $normalized) ?? $normalized;
        $clean = $this->cleanUrl($noSpaces);
        if ($clean !== null) {
            return $clean;
        }

        $fallback = $existingValue !== null ? $this->cleanUrl((string) $existingValue) : null;
        return $fallback;
    }

    private function isOwnHost(string $host): bool
    {
        $normalize = static fn (string $value): string => preg_replace('/^www\./', '', strtolower($value)) ?? '';

        return $host !== '' && $normalize($host) === $normalize((string) (parse_url((string) SITE_URL, PHP_URL_HOST) ?? ''));
    }

    private function normalizeMediaInputUrl(string $value): string
    {
        $url = html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $url = str_replace('\\', '/', $url);
        if ($url === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $url) === 1) {
            $parts = parse_url($url);
            // Nur Adressen der eigenen Website zu lokalen Pfaden kürzen; fremde Bilder unter /uploads/ bleiben extern.
            if (is_array($parts) && $this->isOwnHost((string) ($parts['host'] ?? ''))) {
                $path = (string) ($parts['path'] ?? '');
                $query = (string) ($parts['query'] ?? '');
                if (str_starts_with($path, '/uploads/')) {
                    return $path . ($query !== '' ? '?' . $query : '');
                }

                if ($path === '/media-file') {
                    parse_str($query, $params);
                    $mediaPath = trim(str_replace('\\', '/', (string) ($params['path'] ?? '')), '/');
                    if ($mediaPath !== '') {
                        return '/uploads/' . $mediaPath;
                    }
                }
            }
        }

        if (preg_match('#^media-file(?:\?|$)#i', $url) === 1 || preg_match('#^(?:uploads|media)(?:/|$)#i', $url) === 1) {
            $url = '/' . ltrim($url, '/');
        }

        if (preg_match('#^/media-file(?:\?|$)#i', $url) === 1) {
            $query = (string) (parse_url($url, PHP_URL_QUERY) ?? '');
            parse_str($query, $params);
            $mediaPath = trim(str_replace('\\', '/', (string) ($params['path'] ?? '')), '/');
            if ($mediaPath !== '') {
                return '/uploads/' . $mediaPath;
            }
        }

        if (str_starts_with($url, './')) {
            $url = '/' . ltrim(substr($url, 2), '/');
        }

        // Andere Schemata (javascript:, data:, vbscript: …) verwerfen statt sie zu einem relativen Pfad zu machen.
        if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $url) === 1 && preg_match('#^https?://#i', $url) !== 1) {
            return '';
        }

        if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://') && $url !== '' && $url[0] !== '/') {
            $url = '/' . ltrim($url, '/');
        }

        return preg_replace('/\s+/u', '%20', $url) ?? $url;
    }

    private function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    private function limit(mixed $value, int $default): int
    {
        $limit = (int) $value;
        return $limit > 0 ? min($limit, self::MAX_LIST_LIMIT) : $default;
    }
}
