<?php
/**
 * @package CMS_Promos
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_Promos_Repository
{
    private const WEBHOOK_SECRET_BINDING = 'cms_promos.webhook_url';

    private static ?self $instance = null;

    /** Spaltenbreite von `target_url` und `image_url`. */
    private const MAX_URL_LENGTH = 500;

    private const MAX_CONTENT_LENGTH = 20000;

    /**
     * Interne Vorgabetexte der bis 4.1.2 angelegten Platzierungen; unverändert gehören sie nicht auf öffentliche Seiten.
     *
     * @var array<string,string>
     */
    private const INTERNAL_PLACEMENT_TEXTS = [
        'Homepage Hero' => 'Prominente Hero-Fläche auf der Startseite.',
        'Sidebar CTA' => 'Seitliche CTA-Boxen und Conversion-Elemente.',
        'Home Content Highlights' => 'Promo-Karten im Inhaltsbereich der Startseite.',
    ];

    /** @var array<string,string> */
    public const THEME_HOOK_OPTIONS = [
        'manual' => 'Nur manuell / Archiv',
        'body_start' => 'body_start – direkt nach <body>',
        'after_header' => 'after_header – unter dem Header',
        'home_content' => 'home_content – im Startseiten-Inhalt (nur wenn das Theme den Hook auslöst)',
        'before_footer' => 'before_footer – oberhalb des Footers',
    ];

    /** Spalten einer Promo (statt SELECT *). */
    private const PROMO_COLUMNS = 'pr.id, pr.placement_id, pr.title, pr.title_en, pr.slug, pr.teaser, pr.teaser_en, pr.content_html, pr.content_html_en, pr.target_url, pr.button_label, pr.button_label_en, pr.image_url, pr.status, pr.start_at, pr.end_at, pr.priority, pr.is_featured, pr.frequency_cap, pr.frequency_window_hours, pr.utm_source, pr.utm_medium, pr.utm_campaign, pr.utm_term, pr.utm_content, pr.impression_count, pr.click_count, pr.created_at, pr.updated_at';

    /** Spalten einer Platzierung (statt SELECT *). */
    private const PLACEMENT_COLUMNS = 'p.id, p.name, p.slug, p.description, p.status, p.theme_hook, p.hook_priority, p.max_items, p.created_at, p.updated_at';

    /** @var array<string,string> */
    public const STATUS_LABELS = [
        'draft' => 'Entwurf',
        'active' => 'Aktiv',
        'paused' => 'Pausiert',
        'archived' => 'Archiviert',
    ];

    private \CMS\Database $db;
    private string $prefix;
    private ?array $settingsCache = null;
    private ?array $placementsCache = null;
    private ?array $promosCache = null;
    /** @var array<string,array<int,array<string,mixed>>> */
    private array $activePromosCache = [];
    /** @var array<string,array<int,array<string,mixed>>> */
    private array $hookPlacementsCache = [];
    /** @var array<string,array<int,array<string,mixed>>> */
    private array $placementPromosCache = [];

    /** @var array<string,string> */
    private const DEFAULT_SETTINGS = [
        'archive_title' => 'Promotions & Highlights',
        'archive_title_en' => 'Promotions & Highlights',
        'archive_description' => 'Zentrale Übersicht aktiver Kampagnen, CTA-Flächen und Teaser-Aktionen.',
        'archive_description_en' => 'Central overview of active campaigns, CTA slots, and teaser actions.',
        'default_button_label' => 'Mehr erfahren',
        'default_button_label_en' => 'Learn more',
        'default_target_behavior' => 'same_tab',
        'click_export_enabled' => '0',
        'click_export_webhook_url' => '',
        'content_width_fallback' => '1160', // px, nur wenn das Theme keine Inhaltsbreite liefert
    ];

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        $this->db = \CMS\Database::instance();
        $this->prefix = $this->db->getPrefix();
    }

    public function seed_defaults(): void
    {
        // Fehlende Standardwerte in einem Statement ergänzen, vorhandene Werte bleiben unverändert.
        $stmt = $this->db->prepare("INSERT IGNORE INTO {$this->prefix}promo_settings (setting_key, setting_value) VALUES (?, ?)");
        foreach (self::DEFAULT_SETTINGS as $key => $value) {
            $stmt->execute([$key, $value]);
        }

        $placementStmt = $this->db->prepare("SELECT id FROM {$this->prefix}promo_placements LIMIT 1");
        $placementStmt->execute();
        // Nur bei der Erstinstallation: bewusst gelöschte Platzierungen kommen beim erneuten Aktivieren nicht zurück.
        if (CMS_Promos_Installer::installed_version() === '' && $placementStmt->fetchColumn() === false) {
            $stmt = $this->db->prepare("INSERT INTO {$this->prefix}promo_placements (name, slug, description, status, theme_hook, hook_priority, max_items) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute(['Aktuelle Aktionen', 'homepage-hero', '', 'active', 'after_header', 5, 1]);
            $stmt->execute(['Empfehlungen', 'sidebar-cta', '', 'active', 'before_footer', 20, 3]);
            $stmt->execute(['Highlights', 'home-content-highlights', '', 'active', 'home_content', 15, 2]);
        }
    }

    public function get_dashboard_stats(): array
    {
        try {
            $stmt = $this->db->prepare(
                "SELECT 
                    COUNT(*) AS promos,
                    COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) AS active_promos,
                    COALESCE(SUM(CASE WHEN is_featured = 1 THEN 1 ELSE 0 END), 0) AS featured_promos,
                    COALESCE(SUM(impression_count), 0) AS impressions,
                    COALESCE(SUM(click_count), 0) AS clicks
                FROM {$this->prefix}promos"
            );
            $stmt->execute();
            $promoStats = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];

            return [
                'promos' => (int) ($promoStats['promos'] ?? 0),
                'active_promos' => (int) ($promoStats['active_promos'] ?? 0),
                'featured_promos' => (int) ($promoStats['featured_promos'] ?? 0),
                'placements' => (int) $this->db->get_var("SELECT COUNT(*) FROM {$this->prefix}promo_placements"),
                'impressions' => (int) ($promoStats['impressions'] ?? 0),
                'clicks' => (int) ($promoStats['clicks'] ?? 0),
            ];
        } catch (\Throwable $e) {
            $this->log_error('Failed to load dashboard stats', $e);
            return [
                'promos' => 0,
                'active_promos' => 0,
                'featured_promos' => 0,
                'placements' => 0,
                'impressions' => 0,
                'clicks' => 0,
            ];
        }
    }

    public function get_settings(): array
    {
        if ($this->settingsCache !== null) {
            return $this->settingsCache;
        }

        try {
            $stmt = $this->db->prepare("SELECT setting_key, setting_value FROM {$this->prefix}promo_settings");
            $stmt->execute();
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            $settings = self::DEFAULT_SETTINGS;
            foreach ($rows as $row) {
                $settings[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
            }
            $this->settingsCache = $settings;
            return $this->settingsCache;
        } catch (\Throwable $e) {
            $this->log_error('Failed to load settings', $e);
            return self::DEFAULT_SETTINGS;
        }
    }

    public function save_settings(array $post): array
    {
        try {
            // Webhook-URL (kann ein Token enthalten): leeres Feld behält den gespeicherten Wert,
            // Checkbox entfernt ihn, neue Werte werden geprüft und per CryptoService verschlüsselt.
            $webhook = (string) ($this->get_settings()['click_export_webhook_url'] ?? '');
            $postedWebhook = trim((string) ($post['click_export_webhook_url'] ?? ''));
            if (!empty($post['click_export_webhook_remove'])) {
                $webhook = '';
            } elseif ($postedWebhook !== '') {
                $cleanWebhook = $this->clean_url($postedWebhook);
                if ($cleanWebhook === '') {
                    return ['success' => false, 'error' => 'Die Webhook-URL ist ungültig: erlaubt sind öffentliche http(s)-Adressen ohne Zugangsdaten in der URL.'];
                }
                $webhook = $this->encrypt_secret($cleanWebhook);
            }

            $settings = [
                'archive_title' => $this->clean_text($post['archive_title'] ?? ''),
                'archive_title_en' => $this->clean_text($post['archive_title_en'] ?? ''),
                'archive_description' => $this->clean_textarea($post['archive_description'] ?? ''),
                'archive_description_en' => $this->clean_textarea($post['archive_description_en'] ?? ''),
                'default_button_label' => $this->clean_text($post['default_button_label'] ?? 'Mehr erfahren'),
                'default_button_label_en' => $this->clean_text($post['default_button_label_en'] ?? ''),
                'default_target_behavior' => in_array(($post['default_target_behavior'] ?? 'same_tab'), ['same_tab', 'new_tab'], true) ? (string) $post['default_target_behavior'] : 'same_tab',
                'click_export_enabled' => !empty($post['click_export_enabled']) ? '1' : '0',
                'click_export_webhook_url' => $webhook,
                'content_width_fallback' => (string) max(600, min(1920, (int) ($post['content_width_fallback'] ?? 0) ?: 1160)),
            ];

            if ($settings['default_button_label'] === '') {
                $settings['default_button_label'] = self::DEFAULT_SETTINGS['default_button_label'];
            }
            if ($settings['click_export_enabled'] === '1' && $settings['click_export_webhook_url'] === '') {
                return ['success' => false, 'error' => 'Für den Klick-Export wird eine gültige öffentliche http(s)-Webhook-URL benötigt.'];
            }

            $this->write_settings($settings);
            return ['success' => true, 'message' => 'Promo-Einstellungen gespeichert.'];
        } catch (\CMS\Services\WeakEncryptionKeyException) {
            // Ab 365CMS 4.3.6: ohne sicheren Schlüssel verschlüsselt der Core keine neuen Geheimnisse.
            return ['success' => false, 'error' => 'Nichts gespeichert: Die Webhook-URL wird verschlüsselt abgelegt, dafür fehlt ein sicherer Schlüssel. In config/app.php einen zufälligen CMS_ENCRYPTION_KEY setzen oder ohne neue Webhook-URL speichern.'];
        } catch (\Throwable $e) {
            $this->log_error('Failed to save settings', $e);
            return ['success' => false, 'error' => 'Die Einstellungen konnten nicht gespeichert werden.'];
        }
    }

    /**
     * Entschlüsselte, erneut geprüfte Webhook-URL für den Klick-Export. Klartext-Altwerte (vor 4.0.2)
     * bleiben lesbar und werden beim nächsten Speichern mit neuer URL verschlüsselt; nicht
     * entschlüsselbare Werte (z. B. nach Schlüsselwechsel) ergeben '' und werden protokolliert.
     */
    public function get_webhook_url(): string
    {
        $stored = trim((string) ($this->get_settings()['click_export_webhook_url'] ?? ''));
        if ($stored === '') {
            return '';
        }

        if (class_exists('CMS\\Services\\CryptoService')) {
            try {
                $crypto = \CMS\Services\CryptoService::getInstance();
                if ($crypto->isEncrypted($stored)) {
                    $stored = $crypto->decrypt($stored, \CMS\Services\CryptoService::CONTEXT_SETTINGS, self::WEBHOOK_SECRET_BINDING);
                }
            } catch (\Throwable $e) {
                $this->log_error('Failed to decrypt webhook URL', $e);
                return '';
            }
        }

        return $this->clean_url($stored);
    }

    public function has_webhook_url(): bool
    {
        return trim((string) ($this->get_settings()['click_export_webhook_url'] ?? '')) !== '';
    }

    private function encrypt_secret(string $plain): string
    {
        if (!class_exists('CMS\\Services\\CryptoService')) {
            return $plain;
        }

        $crypto = \CMS\Services\CryptoService::getInstance();

        return $crypto->isAvailable()
            ? $crypto->encrypt($plain, \CMS\Services\CryptoService::CONTEXT_SETTINGS, self::WEBHOOK_SECRET_BINDING)
            : $plain;
    }

    /**
     * Setzt alle Einstellungen auf die Standardwerte zurück.
     *
     * @return array{success:bool,message?:string,error?:string}
     */
    public function reset_settings(): array
    {
        try {
            $this->write_settings(self::DEFAULT_SETTINGS);
            return ['success' => true, 'message' => 'Einstellungen auf Standardwerte zurückgesetzt.'];
        } catch (\Throwable $e) {
            $this->log_error('Failed to reset settings', $e);
            return ['success' => false, 'error' => 'Die Einstellungen konnten nicht zurückgesetzt werden.'];
        }
    }

    /**
     * @param array<string,string> $settings
     */
    private function write_settings(array $settings): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO {$this->prefix}promo_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
        );
        foreach ($settings as $key => $value) {
            $stmt->execute([$key, $value]);
        }
        $this->settingsCache = null;
    }

    public function get_placements(): array
    {
        if ($this->placementsCache !== null) {
            return $this->placementsCache;
        }

        try {
            $sql = 'SELECT ' . self::PLACEMENT_COLUMNS . ", COALESCE(c.promo_count, 0) AS promo_count, COALESCE(c.active_count, 0) AS active_count
                    FROM {$this->prefix}promo_placements p
                    LEFT JOIN (
                        SELECT placement_id, COUNT(*) AS promo_count, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count
                        FROM {$this->prefix}promos
                        WHERE placement_id IS NOT NULL
                        GROUP BY placement_id
                    ) c ON c.placement_id = p.id
                    ORDER BY CASE WHEN p.theme_hook = 'manual' THEN 1 ELSE 0 END ASC, p.theme_hook ASC, p.hook_priority ASC, p.name ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
            $this->placementsCache = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            return $this->placementsCache;
        } catch (\Throwable $e) {
            $this->log_error('Failed to load placements', $e);
            return [];
        }
    }

    public function get_theme_hook_options(): array
    {
        return self::THEME_HOOK_OPTIONS;
    }

    public function get_theme_hook_label(?string $hook): string
    {
        $hook = (string) ($hook ?? 'manual');
        return self::THEME_HOOK_OPTIONS[$hook] ?? self::THEME_HOOK_OPTIONS['manual'];
    }

    public function get_placement(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT ' . self::PLACEMENT_COLUMNS . " FROM {$this->prefix}promo_placements p WHERE p.id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function get_placement_by_slug(string $slug): ?array
    {
        $stmt = $this->db->prepare('SELECT ' . self::PLACEMENT_COLUMNS . " FROM {$this->prefix}promo_placements p WHERE p.slug = ? LIMIT 1");
        $stmt->execute([$slug]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function save_placement(array $post): array
    {
        try {
            $id = (int) ($post['placement_id'] ?? 0);
            $name = $this->clean_text($post['name'] ?? '');
            if ($name === '') {
                return ['success' => false, 'error' => 'Bitte einen Platzierungsnamen angeben.'];
            }
            if (mb_strlen($name) > 180) {
                return ['success' => false, 'error' => 'Der Platzierungsname darf höchstens 180 Zeichen lang sein.'];
            }

            $slug = $this->ensure_unique_placement_slug($this->slugify(trim((string) ($post['slug'] ?? '')) !== '' ? (string) $post['slug'] : $name), $id);
            $status = ($post['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            $themeHook = $this->normalize_theme_hook($post['theme_hook'] ?? 'manual');
            $values = [$name, $slug, $this->clean_textarea($post['description'] ?? ''), $status, $themeHook, max(-100, min(1000, (int) ($post['hook_priority'] ?? 10))), max(1, min(24, (int) ($post['max_items'] ?? 3)))];

            if ($id > 0) {
                $stmt = $this->db->prepare("UPDATE {$this->prefix}promo_placements SET name = ?, slug = ?, description = ?, status = ?, theme_hook = ?, hook_priority = ?, max_items = ? WHERE id = ?");
                $stmt->execute([...$values, $id]);
                $this->invalidate_read_caches();
                return ['success' => true, 'message' => 'Platzierung aktualisiert.'];
            }

            $stmt = $this->db->prepare("INSERT INTO {$this->prefix}promo_placements (name, slug, description, status, theme_hook, hook_priority, max_items) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute($values);
            $this->invalidate_read_caches();
            return ['success' => true, 'message' => 'Platzierung angelegt.'];
        } catch (\Throwable $e) {
            $this->log_error('Failed to save placement', $e);
            return ['success' => false, 'error' => 'Die Platzierung konnte nicht gespeichert werden.'];
        }
    }

    public function delete_placement(int $id): array
    {
        if ($id <= 0) {
            return ['success' => false, 'error' => 'Ungueltige Platzierung.'];
        }

        $pdo = $this->db->getPdo();
        try {
            // Atomar: Scheiterte das Löschen, verloren die Promos sonst trotzdem ihre Platzierung.
            $pdo->beginTransaction();
            $stmt = $this->db->prepare("UPDATE {$this->prefix}promos SET placement_id = NULL WHERE placement_id = ?");
            $stmt->execute([$id]);
            $stmt = $this->db->prepare("DELETE FROM {$this->prefix}promo_placements WHERE id = ?");
            $stmt->execute([$id]);
            $pdo->commit();
            $this->invalidate_read_caches();
            return ['success' => true, 'message' => 'Platzierung gelöscht.'];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->log_error('Failed to delete placement', $e);
            return ['success' => false, 'error' => 'Die Platzierung konnte nicht gelöscht werden.'];
        }
    }

    public function get_promos(): array
    {
        if ($this->promosCache !== null) {
            return $this->promosCache;
        }

        try {
            $sql = 'SELECT ' . self::PROMO_COLUMNS . ", p.name AS placement_name, p.slug AS placement_slug, p.theme_hook AS placement_theme_hook
                    FROM {$this->prefix}promos pr
                    LEFT JOIN {$this->prefix}promo_placements p ON p.id = pr.placement_id
                    ORDER BY pr.priority DESC, pr.updated_at DESC, pr.id DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
            $this->promosCache = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            return $this->promosCache;
        } catch (\Throwable $e) {
            $this->log_error('Failed to load promos', $e);
            return [];
        }
    }

    public function get_active_promos(?string $placementSlug = null): array
    {
        $cacheKey = $placementSlug ?? '__all__';
        if (array_key_exists($cacheKey, $this->activePromosCache)) {
            return $this->activePromosCache[$cacheKey];
        }

        $sql = 'SELECT ' . self::PROMO_COLUMNS . ", p.name AS placement_name, p.slug AS placement_slug, p.max_items
                FROM {$this->prefix}promos pr
                LEFT JOIN {$this->prefix}promo_placements p ON p.id = pr.placement_id
                WHERE pr.status = 'active'
                  AND (pr.placement_id IS NULL OR p.status = 'active')
                  AND (pr.start_at IS NULL OR pr.start_at <= NOW())
                  AND (pr.end_at IS NULL OR pr.end_at >= NOW())";
        $params = [];
        if ($placementSlug !== null && $placementSlug !== '') {
            $sql .= ' AND p.slug = ?';
            $params[] = $placementSlug;
        }
        $sql .= ' ORDER BY pr.is_featured DESC, pr.priority DESC, pr.updated_at DESC, pr.id DESC';
        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $this->activePromosCache[$cacheKey] = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            return $this->activePromosCache[$cacheKey];
        } catch (\Throwable $e) {
            $this->log_error('Failed to load active promos', $e);
            return [];
        }
    }

    public function get_hook_placements(string $themeHook): array
    {
        $themeHook = $this->normalize_theme_hook($themeHook);
        if ($themeHook === 'manual') {
            return [];
        }
        if (array_key_exists($themeHook, $this->hookPlacementsCache)) {
            return $this->hookPlacementsCache[$themeHook];
        }

        // Alle aktiven Hook-Platzierungen einmal je Anfrage laden (bisher eine Abfrage je Theme-Hook).
        $sql = 'SELECT ' . self::PLACEMENT_COLUMNS . "
                FROM {$this->prefix}promo_placements p
                WHERE p.status = 'active' AND p.theme_hook <> 'manual'
                ORDER BY p.hook_priority ASC, p.name ASC";
        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
            foreach (array_keys(self::THEME_HOOK_OPTIONS) as $hook) {
                $this->hookPlacementsCache[$hook] = [];
            }
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $row) {
                $this->hookPlacementsCache[(string) $row['theme_hook']][] = $row;
            }
            return $this->hookPlacementsCache[$themeHook] ?? [];
        } catch (\Throwable $e) {
            $this->log_error('Failed to load hook placements', $e);
            return [];
        }
    }

    public function get_active_promos_for_placement(int $placementId, int $limit = 0): array
    {
        $safeLimit = max(0, min(100, $limit));
        $cacheKey = $placementId . ':' . $safeLimit;
        if (array_key_exists($cacheKey, $this->placementPromosCache)) {
            return $this->placementPromosCache[$cacheKey];
        }

        $sql = 'SELECT ' . self::PROMO_COLUMNS . ", p.name AS placement_name, p.slug AS placement_slug, p.theme_hook AS placement_theme_hook
                FROM {$this->prefix}promos pr
                INNER JOIN {$this->prefix}promo_placements p ON p.id = pr.placement_id
                WHERE pr.placement_id = ?
                  AND pr.status = 'active'
                  AND p.status = 'active'
                  AND (pr.start_at IS NULL OR pr.start_at <= NOW())
                  AND (pr.end_at IS NULL OR pr.end_at >= NOW())
                ORDER BY pr.is_featured DESC, pr.priority DESC, pr.updated_at DESC, pr.id DESC";

        if ($safeLimit > 0) {
            $sql .= sprintf(' LIMIT %d', $safeLimit);
        }

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute([$placementId]);
            $this->placementPromosCache[$cacheKey] = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            return $this->placementPromosCache[$cacheKey];
        } catch (\Throwable $e) {
            $this->log_error('Failed to load placement promos', $e);
            return [];
        }
    }

    public function get_promo(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT ' . self::PROMO_COLUMNS . " FROM {$this->prefix}promos pr WHERE pr.id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function get_promo_by_slug(string $slug): ?array
    {
        $stmt = $this->db->prepare('SELECT ' . self::PROMO_COLUMNS . " FROM {$this->prefix}promos pr WHERE pr.slug = ? LIMIT 1");
        $stmt->execute([$slug]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function save_promo(array $post): array
    {
        try {
            $id = (int) ($post['promo_id'] ?? 0);
            $title = $this->clean_text($post['title'] ?? '');
            if ($title === '') {
                return ['success' => false, 'error' => 'Bitte einen Promo-Titel angeben.'];
            }

            $lengthError = $this->validate_promo_lengths($post);
            if ($lengthError !== '') {
                return ['success' => false, 'error' => $lengthError];
            }

            $slug = $this->ensure_unique_promo_slug($this->slugify(trim((string) ($post['slug'] ?? '')) !== '' ? (string) $post['slug'] : $title), $id);
            $status = (string) ($post['status'] ?? 'draft');
            if (!in_array($status, ['draft', 'active', 'paused', 'archived'], true)) {
                $status = 'draft';
            }

            $placementId = max(0, (int) ($post['placement_id'] ?? 0));
            if ($placementId === 0) {
                $placementId = null;
            }

            $startAt = $this->normalize_datetime((string) ($post['start_at'] ?? ''));
            $endAt = $this->normalize_datetime((string) ($post['end_at'] ?? ''));
            // Ungültige Zeitpunkte melden: ohne Hinweis liefe die Promo sofort bzw. unbegrenzt.
            foreach (['Startdatum' => [$startAt, 'start_at'], 'Enddatum' => [$endAt, 'end_at']] as $label => [$parsed, $field]) {
                if ($parsed === null && trim((string) ($post[$field] ?? '')) !== '') {
                    return ['success' => false, 'error' => 'Das ' . $label . ' ist ungültig.'];
                }
            }
            if ($startAt !== null && $endAt !== null && strtotime($endAt) < strtotime($startAt)) {
                return ['success' => false, 'error' => 'Das Enddatum darf nicht vor dem Startdatum liegen.'];
            }

            // Ungültige Adressen nicht still verwerfen, sondern melden (sonst fehlen Link/Bild ohne Hinweis).
            $targetUrl = $this->clean_url((string) ($post['target_url'] ?? ''));
            if ($targetUrl === '' && trim((string) ($post['target_url'] ?? '')) !== '') {
                return ['success' => false, 'error' => 'Die Ziel-URL ist ungültig. Erlaubt sind öffentliche http(s)-Adressen.'];
            }
            $imageUrl = $this->clean_image_url((string) ($post['image_url'] ?? ''));
            if ($imageUrl === '' && trim((string) ($post['image_url'] ?? '')) !== '') {
                return ['success' => false, 'error' => 'Die Bild-URL ist ungültig. Erlaubt sind Pfade der eigenen Website (z. B. /uploads/…) oder öffentliche http(s)-Adressen.'];
            }

            $values = [
                $placementId,
                $title,
                $this->clean_text($post['title_en'] ?? ''),
                $slug,
                $this->clean_text($post['teaser'] ?? ''),
                $this->clean_text($post['teaser_en'] ?? ''),
                $this->clean_html($post['content_html'] ?? ''),
                $this->clean_html($post['content_html_en'] ?? ''),
                $targetUrl,
                $this->clean_text($post['button_label'] ?? 'Mehr erfahren'),
                $this->clean_text($post['button_label_en'] ?? ''),
                $imageUrl,
                $status,
                $startAt,
                $endAt,
                max(0, min(9999, (int) ($post['priority'] ?? 0))),
                !empty($post['is_featured']) ? 1 : 0,
                max(0, min(50, (int) ($post['frequency_cap'] ?? 0))),
                max(1, min(24 * 14, (int) ($post['frequency_window_hours'] ?? 24))),
                $this->clean_utm_token($post['utm_source'] ?? '', 80),
                $this->clean_utm_token($post['utm_medium'] ?? '', 80),
                $this->clean_utm_token($post['utm_campaign'] ?? '', 120),
                $this->clean_utm_token($post['utm_term'] ?? '', 120),
                $this->clean_utm_token($post['utm_content'] ?? '', 120),
            ];

            if ($id > 0) {
                $stmt = $this->db->prepare("UPDATE {$this->prefix}promos SET placement_id = ?, title = ?, title_en = ?, slug = ?, teaser = ?, teaser_en = ?, content_html = ?, content_html_en = ?, target_url = ?, button_label = ?, button_label_en = ?, image_url = ?, status = ?, start_at = ?, end_at = ?, priority = ?, is_featured = ?, frequency_cap = ?, frequency_window_hours = ?, utm_source = ?, utm_medium = ?, utm_campaign = ?, utm_term = ?, utm_content = ? WHERE id = ?");
                $stmt->execute([...$values, $id]);
                $this->invalidate_read_caches();
                \CMS_Promos_Media_Usage::touch('promo', $id);
                return ['success' => true, 'message' => 'Promo aktualisiert.'];
            }

            $stmt = $this->db->prepare("INSERT INTO {$this->prefix}promos (placement_id, title, title_en, slug, teaser, teaser_en, content_html, content_html_en, target_url, button_label, button_label_en, image_url, status, start_at, end_at, priority, is_featured, frequency_cap, frequency_window_hours, utm_source, utm_medium, utm_campaign, utm_term, utm_content) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute($values);
            $newId = (int) $this->db->lastInsertId();
            $this->invalidate_read_caches();
            \CMS_Promos_Media_Usage::touch('promo', $newId);
            return ['success' => true, 'message' => 'Promo angelegt.', 'id' => $newId];
        } catch (\Throwable $e) {
            $this->log_error('Failed to save promo', $e);
            return ['success' => false, 'error' => 'Die Promo konnte nicht gespeichert werden.'];
        }
    }

    /**
     * Überlange Eingaben melden statt still zu kürzen bzw. am Datenbankfehler zu scheitern.
     *
     * @param array<string,mixed> $post
     */
    private function validate_promo_lengths(array $post): string
    {
        $limits = [
            'title' => ['Titel', 180],
            'title_en' => ['Titel (EN)', 180],
            'teaser' => ['Teaser', 255],
            'teaser_en' => ['Teaser (EN)', 255],
            'button_label' => ['Button-Label', 80],
            'button_label_en' => ['Button-Label (EN)', 80],
            'target_url' => ['Ziel-URL', self::MAX_URL_LENGTH],
            'image_url' => ['Bild-URL', self::MAX_URL_LENGTH],
            'content_html' => ['Zusatztext', self::MAX_CONTENT_LENGTH],
            'content_html_en' => ['Zusatztext (EN)', self::MAX_CONTENT_LENGTH],
        ];
        foreach ($limits as $field => [$label, $max]) {
            if (mb_strlen(trim(str_replace("\r\n", "\n", (string) ($post[$field] ?? '')))) > $max) {
                return sprintf('%s ist zu lang: erlaubt sind höchstens %s Zeichen.', $label, number_format($max, 0, ',', '.'));
            }
        }

        return '';
    }

    public function delete_promo(int $id): array
    {
        if ($id <= 0) {
            return ['success' => false, 'error' => 'Ungueltige Promo.'];
        }

        try {
            $stmt = $this->db->prepare("DELETE FROM {$this->prefix}promos WHERE id = ?");
            $stmt->execute([$id]);
            $this->invalidate_read_caches();
            \CMS_Promos_Media_Usage::forget('promo', $id);
            return ['success' => true, 'message' => 'Promo gelöscht.'];
        } catch (\Throwable $e) {
            $this->log_error('Failed to delete promo', $e);
            return ['success' => false, 'error' => 'Die Promo konnte nicht gelöscht werden.'];
        }
    }

    /**
     * Sammelaktion für markierte Promos: aktivieren, pausieren, archivieren oder löschen.
     *
     * @param array<int|string,mixed> $ids
     * @return array{success:bool,message?:string,error?:string}
     */
    public function bulk_promos(array $ids, string $operation): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        $ids = array_slice($ids, 0, 500);
        $statusMap = ['activate' => 'active', 'pause' => 'paused', 'archive' => 'archived'];
        if ($ids === []) {
            return ['success' => false, 'error' => 'Bitte mindestens eine Promo markieren.'];
        }
        if ($operation !== 'delete' && !isset($statusMap[$operation])) {
            return ['success' => false, 'error' => 'Bitte eine Sammelaktion wählen.'];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        try {
            if ($operation === 'delete') {
                $stmt = $this->db->prepare("DELETE FROM {$this->prefix}promos WHERE id IN ({$placeholders})");
                $stmt->execute($ids);
                $message = sprintf('%d Promo(s) gelöscht.', $stmt->rowCount());
                foreach ($ids as $deletedId) {
                    \CMS_Promos_Media_Usage::forget('promo', $deletedId);
                }
            } else {
                $stmt = $this->db->prepare("UPDATE {$this->prefix}promos SET status = ?, updated_at = NOW() WHERE id IN ({$placeholders})");
                $stmt->execute(array_merge([$statusMap[$operation]], $ids));
                $message = sprintf('%d Promo(s) auf „%s“ gesetzt.', $stmt->rowCount(), $this->status_label($statusMap[$operation]));
            }
            $this->invalidate_read_caches();

            return ['success' => true, 'message' => $message];
        } catch (\Throwable $e) {
            $this->log_error('Failed to run bulk action', $e);
            return ['success' => false, 'error' => 'Die Sammelaktion konnte nicht ausgeführt werden.'];
        }
    }

    public function increment_click(int $id): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE {$this->prefix}promos SET click_count = click_count + 1, updated_at = updated_at WHERE id = ?");
            $stmt->execute([$id]);
            // updated_at ausdrücklich beibehalten (Spalte hat ON UPDATE), sonst bestimmten Aufrufe die Reihenfolge.
            // Damit ändern Zähler weder Auswahl noch Reihenfolge und die Lese-Caches bleiben gültig.
        } catch (\Throwable $e) {
            $this->log_error('Failed to increment click count', $e);
        }
    }

    public function increment_impression(int $id): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE {$this->prefix}promos SET impression_count = impression_count + 1, updated_at = updated_at WHERE id = ?");
            $stmt->execute([$id]);
            // updated_at ausdrücklich beibehalten (Spalte hat ON UPDATE), sonst bestimmten Aufrufe die Reihenfolge.
            // Damit ändern Zähler weder Auswahl noch Reihenfolge und die Lese-Caches bleiben gültig.
        } catch (\Throwable $e) {
            $this->log_error('Failed to increment impression count', $e);
        }
    }

    /**
     * @param array<int,mixed> $ids
     */
    public function increment_impressions(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return;
        }

        try {
            $placeholders = implode(', ', array_fill(0, count($ids), '?'));
            $stmt = $this->db->prepare("UPDATE {$this->prefix}promos SET impression_count = impression_count + 1, updated_at = updated_at WHERE id IN ({$placeholders})");
            $stmt->execute($ids);
            // updated_at ausdrücklich beibehalten (Spalte hat ON UPDATE), sonst bestimmten Aufrufe die Reihenfolge.
            // Damit ändern Zähler weder Auswahl noch Reihenfolge und die Lese-Caches bleiben gültig.
        } catch (\Throwable $e) {
            $this->log_error('Failed to increment impressions', $e);
        }
    }

    /**
     * Promo-Liste mit Status-/Suchfilter für die Verwaltung.
     *
     * @return list<array<string,mixed>>
     */
    public function find_promos(string $status = '', string $search = '', int $placementId = 0): array
    {
        $where = [];
        $params = [];
        if ($status === 'expired') {
            $where[] = "pr.status = 'active' AND pr.end_at IS NOT NULL AND pr.end_at < NOW()";
        } elseif ($status === 'live') {
            $where[] = "pr.status = 'active' AND (pr.start_at IS NULL OR pr.start_at <= NOW()) AND (pr.end_at IS NULL OR pr.end_at >= NOW())";
        } elseif (array_key_exists($status, self::STATUS_LABELS)) {
            $where[] = 'pr.status = ?';
            $params[] = $status;
        }
        $search = trim($search);
        if ($search !== '') {
            $like = '%' . addcslashes(mb_substr($search, 0, 100), '%_\\') . '%';
            $where[] = '(pr.title LIKE ? OR pr.slug LIKE ? OR pr.teaser LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if ($placementId > 0) {
            $where[] = 'pr.placement_id = ?';
            $params[] = $placementId;
        }

        $sql = 'SELECT ' . self::PROMO_COLUMNS . ", p.name AS placement_name, p.slug AS placement_slug, p.theme_hook AS placement_theme_hook
                FROM {$this->prefix}promos pr
                LEFT JOIN {$this->prefix}promo_placements p ON p.id = pr.placement_id"
            . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY pr.priority DESC, pr.updated_at DESC, pr.id DESC LIMIT 500';

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            $this->log_error('Failed to filter promos', $e);
            return [];
        }
    }

    /**
     * Zuletzt geänderte Promos für das Dashboard.
     *
     * @return list<array<string,mixed>>
     */
    public function get_recent_promos(int $limit = 6): array
    {
        $limit = max(1, min(50, $limit));
        try {
            $stmt = $this->db->prepare(
                "SELECT pr.id, pr.title, pr.status, pr.end_at, pr.impression_count, pr.click_count, pr.updated_at, p.name AS placement_name
                 FROM {$this->prefix}promos pr
                 LEFT JOIN {$this->prefix}promo_placements p ON p.id = pr.placement_id
                 ORDER BY pr.updated_at DESC, pr.id DESC
                 LIMIT {$limit}"
            );
            $stmt->execute();
            return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            $this->log_error('Failed to load recent promos', $e);
            return [];
        }
    }

    /** Aktive Promos mit überschrittenem Enddatum. */
    public function count_expired_active(): int
    {
        try {
            return (int) $this->db->get_var("SELECT COUNT(*) FROM {$this->prefix}promos WHERE status = 'active' AND end_at IS NOT NULL AND end_at < NOW()");
        } catch (\Throwable $e) {
            $this->log_error('Failed to count expired promos', $e);
            return 0;
        }
    }

    /** true, wenn zwischen zwei Zeitpunkten die Laufzeit einer aktiven Promo begonnen oder geendet hat. */
    public function has_window_change(string $since, string $until): bool
    {
        $value = $this->db->get_var(
            "SELECT 1 FROM {$this->prefix}promos
             WHERE status = 'active' AND ((start_at > ? AND start_at <= ?) OR (end_at >= ? AND end_at < ?))
             LIMIT 1",
            [$since, $until, $since, $until]
        );

        return $value !== null && $value !== false;
    }

    /** Aktuell ausgespielte Promos (aktiv und innerhalb der Laufzeit). */
    public function count_live_promos(): int
    {
        try {
            return (int) $this->db->get_var(
                "SELECT COUNT(*) FROM {$this->prefix}promos pr
                 LEFT JOIN {$this->prefix}promo_placements p ON p.id = pr.placement_id
                 WHERE pr.status = 'active' AND (pr.placement_id IS NULL OR p.status = 'active')
                   AND (pr.start_at IS NULL OR pr.start_at <= NOW()) AND (pr.end_at IS NULL OR pr.end_at >= NOW())"
            );
        } catch (\Throwable $e) {
            $this->log_error('Failed to count live promos', $e);
            return 0;
        }
    }

    /** Letzte Änderung einer Promo (für die Sitemap). */
    public function get_last_modified(): string
    {
        try {
            $value = (string) $this->db->get_var("SELECT MAX(updated_at) FROM {$this->prefix}promos WHERE status = 'active'");
            return $value !== '' ? $value : date('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return date('Y-m-d H:i:s');
        }
    }

    /**
     * true, wenn mindestens eine aktive Hook-Platzierung eine ausspielbare Promo hat
     * (steuert das Laden des öffentlichen Stylesheets; eine Abfrage pro Request).
     */
    public function has_live_hook_placements(): bool
    {
        static $result = null;
        if ($result !== null) {
            return $result;
        }

        try {
            $value = $this->db->get_var(
                "SELECT 1 FROM {$this->prefix}promo_placements p
                 INNER JOIN {$this->prefix}promos pr ON pr.placement_id = p.id
                 WHERE p.status = 'active' AND p.theme_hook <> 'manual' AND pr.status = 'active'
                   AND (pr.start_at IS NULL OR pr.start_at <= NOW()) AND (pr.end_at IS NULL OR pr.end_at >= NOW())
                 LIMIT 1"
            );
            $result = $value !== null && $value !== false;
        } catch (\Throwable $e) {
            $this->log_error('Failed to check hook placements', $e);
            $result = false;
        }

        return $result;
    }

    /**
     * Dupliziert eine Promo als Entwurf (Zähler auf 0).
     *
     * @return array{success:bool,message?:string,error?:string,id?:int}
     */
    public function duplicate_promo(int $id): array
    {
        $promo = $id > 0 ? $this->get_promo($id) : null;
        if ($promo === null) {
            return ['success' => false, 'error' => 'Promo nicht gefunden.'];
        }

        $copy = $promo;
        $copy['promo_id'] = 0;
        $copy['title'] = mb_substr((string) $promo['title'] . ' (Kopie)', 0, 180);
        $copy['slug'] = (string) $promo['slug'] . '-kopie';
        $copy['status'] = 'draft';
        foreach (['start_at', 'end_at'] as $key) {
            $copy[$key] = !empty($promo[$key]) ? date('Y-m-d\\TH:i', (int) strtotime((string) $promo[$key])) : '';
        }

        $result = $this->save_promo($copy);
        if (!empty($result['success'])) {
            $result['message'] = 'Promo als Entwurf dupliziert.';
            $result['id'] = (int) ($result['id'] ?? 0);
        }

        return $result;
    }

    /**
     * Setzt Impressions und Klicks zurück (einzelne Promo oder alle).
     *
     * @return array{success:bool,message?:string,error?:string}
     */
    public function reset_stats(int $id = 0): array
    {
        try {
            if ($id > 0) {
                $stmt = $this->db->prepare("UPDATE {$this->prefix}promos SET impression_count = 0, click_count = 0, updated_at = updated_at WHERE id = ?");
                $stmt->execute([$id]);
            } else {
                $this->db->query("UPDATE {$this->prefix}promos SET impression_count = 0, click_count = 0, updated_at = updated_at");
            }
            $this->invalidate_read_caches();
            return ['success' => true, 'message' => $id > 0 ? 'Statistik der Promo zurückgesetzt.' : 'Statistik aller Promos zurückgesetzt.'];
        } catch (\Throwable $e) {
            $this->log_error('Failed to reset stats', $e);
            return ['success' => false, 'error' => 'Die Statistik konnte nicht zurückgesetzt werden.'];
        }
    }

    /**
     * Export-Zeilen (Leistungsdaten) für CSV/JSON.
     *
     * @return list<array<string,mixed>>
     */
    public function get_export_rows(): array
    {
        $rows = [];
        foreach ($this->get_promos() as $promo) {
            $impressions = (int) ($promo['impression_count'] ?? 0);
            $clicks = (int) ($promo['click_count'] ?? 0);
            $rows[] = [
                'id' => (int) $promo['id'],
                'title' => (string) $promo['title'],
                'slug' => (string) $promo['slug'],
                'status' => (string) $promo['status'],
                'placement' => (string) ($promo['placement_name'] ?? ''),
                'target_url' => (string) ($promo['target_url'] ?? ''),
                'start_at' => (string) ($promo['start_at'] ?? ''),
                'end_at' => (string) ($promo['end_at'] ?? ''),
                'priority' => (int) ($promo['priority'] ?? 0),
                'featured' => (int) ($promo['is_featured'] ?? 0),
                'impressions' => $impressions,
                'clicks' => $clicks,
                'ctr_percent' => $impressions > 0 ? round($clicks / $impressions * 100, 2) : 0.0,
                'updated_at' => (string) ($promo['updated_at'] ?? ''),
            ];
        }

        return $rows;
    }

    public function status_label(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    private function normalize_datetime(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value)
            ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value)
            ?: DateTimeImmutable::createFromFormat('Y-m-d H:i', $value);

        // createFromFormat() rechnet „31.02.“ stillschweigend in den März um.
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date instanceof DateTimeImmutable || (is_array($errors) && $errors['warning_count'] + $errors['error_count'] > 0)) {
            return null;
        }

        return $date->format('Y-m-d H:i:s');
    }

    private function clean_text(string $value): string
    {
        return mb_substr(trim(strip_tags(str_replace("\r\n", "\n", $value))), 0, 255);
    }

    private function clean_textarea(string $value): string
    {
        return mb_substr(trim(strip_tags($value)), 0, 2000);
    }

    private function clean_html(string $value): string
    {
        return $this->sanitize_html($value);
    }

    /** Tag-Whitelist ohne Event- und Style-Attribute; Links nur mit erlaubtem Ziel (Speichern und Ausgabe). */
    public function sanitize_html(string $value): string
    {
        $html = trim(strip_tags($value, '<p><a><strong><em><ul><ol><li><br><h2><h3><h4><span>'));
        $html = preg_replace_callback('/<[a-z][^>]*>/i', static fn (array $tag): string => preg_replace('/(?<=[\s"\'\/])on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $tag[0]) ?? '', $html) ?? ''; // Event-Handler auch ohne Leerzeichen davor
        $html = preg_replace('/\s+style\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? '';

        return preg_replace_callback('/(?:\s+|(?<=["\'])|(?<=\/))href\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', function (array $matches): string {
            $href = html_entity_decode((string) (($matches[2] ?? '') . ($matches[3] ?? '') . ($matches[4] ?? '')), ENT_QUOTES, 'UTF-8');
            $safeHref = $this->clean_content_href($href);
            return $safeHref !== '' ? ' href="' . htmlspecialchars($safeHref, ENT_QUOTES, 'UTF-8') . '"' : '';
        }, $html) ?? '';
    }

    /** Linkziel im Zusatztext: interner absoluter Pfad, öffentliche http(s)-Adresse, mailto: oder tel:. */
    private function clean_content_href(string $value): string
    {
        $url = trim($value);
        if (str_starts_with($url, '/')) {
            return \CMS\Security::safeLocalPath($url);
        }
        if (preg_match('/^mailto:([^?\s]+)(?:\?[^\s<>"\']*)?$/i', $url, $matches) === 1) {
            return filter_var(rawurldecode($matches[1]), FILTER_VALIDATE_EMAIL) !== false ? $url : '';
        }
        if (preg_match('/^tel:\+?[0-9().\/-]{2,30}$/i', $url) === 1) {
            return $url;
        }

        return $this->clean_url($url);
    }

    /**
     * Bild-URL: Pfad der eigenen Website (Mediathek, z. B. /uploads/2026/11/bild.webp) oder öffentliche http(s)-Adresse.
     * Lokale Pfade sind der Normalfall, weil die Produktiv-CSP Bilder nur von 'self' lädt.
     */
    private function clean_image_url(string $value): string
    {
        $url = trim($value);
        if ($url !== '' && strlen($url) <= 2048 && str_starts_with($url, '/') && !str_starts_with($url, '//')
            && preg_match('#^/[A-Za-z0-9._~!$&()*+,;=:@%/?-]*$#', $url) === 1 && !str_contains($url, '/../')) {
            return $url;
        }

        return $this->clean_url($url);
    }

    /**
     * Name und Beschreibung einer Platzierung für öffentliche Seiten; unveränderte interne Vorgabetexte ergeben ''.
     *
     * @param array<string,mixed> $placement
     * @return array{name:string,description:string}
     */
    public function public_placement_texts(array $placement): array
    {
        $name = trim((string) ($placement['name'] ?? ''));
        $description = trim((string) ($placement['description'] ?? ''));

        return [
            'name' => array_key_exists($name, self::INTERNAL_PLACEMENT_TEXTS) ? '' : $name,
            'description' => in_array($description, self::INTERNAL_PLACEMENT_TEXTS, true) ? '' : $description,
        ];
    }

    private function clean_url(string $value): string
    {
        $url = trim($value);
        if ($url === '' || strlen($url) > 2048 || preg_match('/[[:cntrl:]]/', $url) === 1 || !filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return '';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return '';
        }

        if (($parts['user'] ?? '') !== '' || ($parts['pass'] ?? '') !== '') {
            return '';
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '' || in_array($host, ['localhost', 'localhost.localdomain'], true) || str_ends_with($host, '.local')) {
            return '';
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP);
        if ($ip !== false && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return '';
        }

        return $url;
    }

    private function clean_utm_token(string $value, int $maxLength = 120): string
    {
        $token = strtolower(trim(strip_tags($value)));
        $token = preg_replace('/\s+/', '-', $token) ?? '';
        $token = preg_replace('/[^a-z0-9._~-]+/', '-', $token) ?? '';
        $token = trim($token, '-');

        return mb_substr($token, 0, max(1, $maxLength));
    }

    private function normalize_theme_hook(string $value): string
    {
        $value = trim($value);
        return array_key_exists($value, self::THEME_HOOK_OPTIONS) ? $value : 'manual';
    }

    private function slugify(string $value): string
    {
        $slug = mb_strtolower(trim(strip_tags($value)), 'UTF-8');
        $slug = strtr($slug, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $slug = preg_replace('/[^a-z0-9\-]+/', '-', $slug) ?? '';
        // Erst kürzen, dann trimmen: Die öffentlichen Routen entfernen Bindestriche am Rand, sonst liefe der Link auf 404.
        return trim(mb_substr(trim($slug, '-'), 0, 120), '-') ?: 'promo';
    }

    private function suffix_slug(string $base, int $number): string
    {
        $suffix = '-' . $number;

        return rtrim(substr($base, 0, 120 - strlen($suffix)), '-') . $suffix;
    }

    private function ensure_unique_placement_slug(string $slug, int $ignoreId = 0): string
    {
        $base = $slug;
        $i = 2;
        while (true) {
            $stmt = $this->db->prepare("SELECT id FROM {$this->prefix}promo_placements WHERE slug = ? AND id != ? LIMIT 1");
            $stmt->execute([$slug, $ignoreId]);
            if ($stmt->fetchColumn() === false) {
                return $slug;
            }
            $slug = $this->suffix_slug($base, $i);
            $i++;
        }
    }

    /** Nur für Altbestände ohne Spalte `theme_hook` (siehe CMS_Promos_Installer::ensure_schema()). */
    public function assign_default_theme_hooks(): void
    {
        $defaults = [
            'homepage-hero' => ['after_header', 5],
            'sidebar-cta' => ['before_footer', 20],
            'home-content-highlights' => ['home_content', 15],
        ];

        foreach ($defaults as $slug => [$themeHook, $priority]) {
            $stmt = $this->db->prepare("UPDATE {$this->prefix}promo_placements SET theme_hook = ?, hook_priority = ? WHERE slug = ? AND (theme_hook IS NULL OR theme_hook = '' OR theme_hook = 'manual')");
            $stmt->execute([$themeHook, $priority, $slug]);
        }
    }

    private function ensure_unique_promo_slug(string $slug, int $ignoreId = 0): string
    {
        $base = $slug;
        $i = 2;
        while (true) {
            $stmt = $this->db->prepare("SELECT id FROM {$this->prefix}promos WHERE slug = ? AND id != ? LIMIT 1");
            $stmt->execute([$slug, $ignoreId]);
            if ($stmt->fetchColumn() === false) {
                return $slug;
            }
            $slug = $this->suffix_slug($base, $i);
            $i++;
        }
    }

    private function invalidate_read_caches(): void
    {
        $this->settingsCache = null;
        $this->placementsCache = null;
        $this->promosCache = null;
        $this->activePromosCache = [];
        $this->hookPlacementsCache = [];
        $this->placementPromosCache = [];
    }

    private function log_error(string $message, \Throwable $e): void
    {
        error_log('[cms-promos] ' . $message . ': ' . $e->getMessage());
    }
}
