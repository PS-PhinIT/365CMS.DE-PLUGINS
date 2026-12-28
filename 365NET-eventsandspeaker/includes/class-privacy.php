<?php
/**
 * DSGVO-Anbindung: Auskunft (dsgvo_export_data) als JSON-Datei im geschützten Speicher und Löschung
 * (dsgvo_delete_data) von Speaker-Profilen und Event-Kontaktdaten. Der Core übergibt nur bestätigte
 * E-Mail-Adressen; Speaker sind keine CMS-Konten, der Abgleich läuft deshalb allein über die E-Mail.
 *
 * @package CMS_365NETEvents
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_365NET_Events_Privacy
{
    private const AREA = '365net-events/privacy-exports';
    private const PATTERN = '/^events-\d{8}-\d{6}-[a-f0-9]{12}\.json$/';

    /** Auskunftsdateien werden nach dieser Zeit automatisch entfernt. */
    public const KEEP_DAYS = 30;

    private static ?self $instance = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        if (!class_exists('CMS\\Hooks')) {
            return;
        }

        CMS\Hooks::addAction('dsgvo_export_data', [self::class, 'export'], 20);
        CMS\Hooks::addAction('dsgvo_delete_data', [self::class, 'delete'], 20);
        CMS\Hooks::addAction('cms_cron_daily', [self::class, 'pruneExports'], 20);
    }

    /** Hook dsgvo_export_data: Auskunftsdatei schreiben (nur wenn Daten vorhanden sind). */
    public static function export(mixed $userId = null, mixed $email = null): void
    {
        $email = is_string($email) ? trim($email) : '';
        if ($email === '' || !class_exists('CMS_365NET_Events_Database')) {
            return;
        }

        try {
            $data = CMS_365NET_Events_Database::instance()->collectPersonalData($email);
            $count = count($data['speakers']) + count($data['event_contacts']);
            if ($count === 0) {
                return;
            }

            $dir = self::directory();
            $json = json_encode([
                'type' => 'events_speaker',
                'generated_at' => date('c'),
                'subject' => ['user_id' => is_numeric($userId) && (int) $userId > 0 ? (int) $userId : null, 'email' => $email],
                'count' => $count,
            ] + $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            $name = 'events-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.json';
            if ($dir === null || !is_string($json) || file_put_contents($dir . $name, $json, LOCK_EX) === false) {
                throw new RuntimeException('Auskunftsdatei konnte nicht geschrieben werden.');
            }
            @chmod($dir . $name, 0640);
            self::audit('events.privacy.export', 'DSGVO-Auskunft: Events & Speaker exportiert', ['file' => $name, 'count' => $count], 'info');
        } catch (\Throwable $e) {
            self::log('privacy.export', $e);
        }
    }

    /** Hook dsgvo_delete_data: Speaker-Profile löschen, Kontaktdaten in Events leeren. */
    public static function delete(mixed $userId = null, mixed $email = null): void
    {
        $email = is_string($email) ? trim($email) : '';
        if ($email === '' || !class_exists('CMS_365NET_Events_Database')) {
            return;
        }

        try {
            self::deleteExportsFor(is_numeric($userId) ? (int) $userId : 0, $email);
            $result = CMS_365NET_Events_Database::instance()->deletePersonalData($email);
            if ($result['speakers'] + $result['event_contacts'] > 0) {
                $message = 'DSGVO-Löschung: Events & Speaker bereinigt';
                if ($result['images'] > 0) {
                    // Dateien können auch anderswo verwendet werden, daher nur der Hinweis.
                    $message .= ' – Bilddateien des Profils bitte in der Mediathek prüfen und löschen';
                }
                self::audit('events.privacy.delete', $message, $result, 'warning');
            }
        } catch (\Throwable $e) {
            self::log('privacy.delete', $e);
        }
    }

    /** Vorhandene Auskunftsdateien der Person löschen, auch vor Ablauf der Frist. */
    private static function deleteExportsFor(int $userId, string $email): void
    {
        $email = mb_strtolower($email);
        foreach (self::exports() as $file) {
            $path = self::resolve($file['name']);
            $data = $path !== null ? json_decode((string) @file_get_contents($path), true) : null;
            $subject = is_array($data) && is_array($data['subject'] ?? null) ? $data['subject'] : [];
            if (($userId > 0 && (int) ($subject['user_id'] ?? 0) === $userId)
                || ($email !== '' && mb_strtolower(trim((string) ($subject['email'] ?? ''))) === $email)) {
                self::deleteExport($file['name']);
            }
        }
    }

    /** @return list<array{name: string, size: int, created_at: string}> neueste zuerst */
    public static function exports(): array
    {
        $files = [];
        foreach (self::files() as $path) {
            $files[] = ['name' => basename($path), 'size' => (int) filesize($path), 'created_at' => date('d.m.Y H:i', (int) filemtime($path))];
        }
        usort($files, static fn (array $a, array $b): int => strcmp($b['name'], $a['name']));

        return $files;
    }

    /** Download (Berechtigung und Token prüft der Aufrufer). false = Datei nicht vorhanden. */
    public static function stream(string $name): bool
    {
        $path = self::resolve($name);
        if ($path === null) {
            return false;
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        header('Content-Length: ' . (string) filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, private');
        readfile($path);
        exit;
    }

    public static function deleteExport(string $name): bool
    {
        $path = self::resolve($name);

        return $path !== null && @unlink($path);
    }

    /** Hook cms_cron_daily: abgelaufene Auskunftsdateien entfernen. */
    public static function pruneExports(): void
    {
        $cutoff = time() - self::KEEP_DAYS * 86400;
        foreach (self::files() as $path) {
            if ((int) filemtime($path) < $cutoff) {
                @unlink($path);
            }
        }
    }

    /** Beim Löschen des Plugins. */
    public static function deleteAllExports(): void
    {
        foreach (self::files() as $path) {
            @unlink($path);
        }
    }

    /** @return list<string> */
    private static function files(): array
    {
        $dir = self::directory();

        return $dir !== null
            ? array_values(array_filter(glob($dir . 'events-*.json') ?: [], static fn (string $path): bool => preg_match(self::PATTERN, basename($path)) === 1))
            : [];
    }

    private static function directory(): ?string
    {
        if (!class_exists('CMS\\Services\\PrivateStorageService')) {
            return null;
        }
        try {
            return CMS\Services\PrivateStorageService::getInstance()->path(self::AREA);
        } catch (\Throwable $e) {
            self::log('privacy.storage', $e);

            return null;
        }
    }

    private static function resolve(string $name): ?string
    {
        if (preg_match(self::PATTERN, $name) !== 1 || self::directory() === null) {
            return null;
        }
        $path = CMS\Services\PrivateStorageService::getInstance()->resolve(self::AREA, $name);

        return is_string($path) && is_file($path) ? $path : null;
    }

    /** @param array<string, mixed> $context */
    private static function audit(string $action, string $message, array $context, string $severity): void
    {
        if (!class_exists('CMS\\AuditLogger')) {
            return;
        }
        try {
            CMS\AuditLogger::instance()->log(CMS\AuditLogger::CAT_SETTING, $action, $message, 'plugin', null, $context, $severity);
        } catch (\Throwable) {
        }
    }

    private static function log(string $context, \Throwable $error): void
    {
        if (class_exists('CMS_365NET_Events')) {
            CMS_365NET_Events::instance()->log($context, $error);
        }
    }
}
