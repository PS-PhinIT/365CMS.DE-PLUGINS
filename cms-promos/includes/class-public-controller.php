<?php
/**
 * @package CMS_Promos
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_Promos_Public_Controller
{
    private const FREQUENCY_COOKIE = 'cms_promos_freq';
    private const CLICK_LIMIT = 10;
    /** Obergrenze des kodierten Cookies; Browser verwerfen Cookies über 4 KB vollständig. */
    private const FREQUENCY_COOKIE_MAX_BYTES = 3500;
    private static ?self $instance = null;

    /** @var array<int,true> in dieser Anfrage bereits für das Frequency-Cap gezählte Promos */
    private array $cappedShown = [];

    private function __construct()
    {
        $this->register_theme_hooks();
    }

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function register_theme_hooks(): void
    {
        if (!class_exists('CMS\\Hooks')) {
            return;
        }

        \CMS\Hooks::addFilter('cms_link_is_reachable', [$this, 'link_reachable'], 10);
        \CMS\Hooks::addAction('body_start', [$this, 'render_body_start_promos'], 20);
        \CMS\Hooks::addAction('after_header', [$this, 'render_after_header_promos'], 20);
        \CMS\Hooks::addAction('home_content', [$this, 'render_home_content_promos'], 20);
        \CMS\Hooks::addAction('before_footer', [$this, 'render_before_footer_promos'], 20);
    }

    public function register_routes($router): void
    {
        if (!is_object($router) || !method_exists($router, 'addRoute')) {
            return;
        }

        $router->addRoute('GET', '/promos', [$this, 'archive_page']);
        $router->addRoute('GET', '/en/promos', [$this, 'archive_page']);
        $router->addRoute('GET', '/promos/placement/:slug', [$this, 'archive_page']);
        $router->addRoute('GET', '/en/promos/placement/:slug', [$this, 'archive_page']);
        $router->addRoute('GET', '/promo/click/:slug', [$this, 'redirect_promo']);
        $router->addRoute('GET', '/en/promo/click/:slug', [$this, 'redirect_promo']);
    }

    public function archive_page(string $slug = ''): void
    {
        $lang = $this->current_public_lang();
        $slug = $this->normalize_slug($slug);
        $repository = CMS_Promos_Repository::instance();
        $settings = $repository->get_settings();
        $placements = array_values(array_filter($repository->get_placements(), static fn (array $placement): bool => ($placement['status'] ?? '') === 'active'));
        $currentPlacement = $slug !== '' ? $repository->get_placement_by_slug($slug) : null;
        if ($slug !== '' && ($currentPlacement === null || (string) ($currentPlacement['status'] ?? 'active') !== 'active')) {
            // Unbekannte oder deaktivierte Platzierung: 404 statt indexierbarer leerer Seite.
            $this->render_not_found($lang);
            return;
        }
        $promos = $this->apply_frequency_cap($repository->get_active_promos($slug !== '' ? $slug : null));
        $this->count_impressions($promos);

        $this->set_archive_meta($settings, $currentPlacement, $lang, $slug);

        $theme = class_exists('CMS\\ThemeManager') ? \CMS\ThemeManager::instance() : null;
        if ($theme !== null) {
            $theme->getHeader();
        }

        $template = CMS_PROMOS_PLUGIN_DIR . 'templates/archive-promos.php';
        if (is_file($template)) {
            include $template;
        } else {
            $this->log_error('Archive template missing: ' . $template);
        }

        if ($theme !== null) {
            $theme->getFooter();
        }
    }

    public function redirect_promo(string $slug): void
    {
        $lang = $this->current_public_lang();
        $slug = $this->normalize_slug($slug);
        $promo = CMS_Promos_Repository::instance()->get_promo_by_slug($slug);
        $targetUrl = $promo !== null ? $this->build_target_url($promo) : '';
        if ($promo === null || $targetUrl === '' || !$this->is_promo_live($promo)) {
            $this->render_not_found($lang);
            return;
        }

        $repository = CMS_Promos_Repository::instance();
        if ($this->should_count_request() && $this->click_within_limit((int) $promo['id'])) {
            $repository->increment_click((int) $promo['id']);
            $this->dispatch_click_export_event($promo, $targetUrl, $lang, $repository->get_settings());
        }
        if (headers_sent()) {
            $this->log_error('Cannot redirect promo click because headers were already sent');
            echo '<a href="' . $this->escape_attr($targetUrl) . '">' . $this->escape_html($this->public_label('continue_cta', $lang)) . '</a>';
            return;
        }

        header('Cache-Control: no-store, private');
        header('X-Robots-Tag: noindex, nofollow');
        header('Location: ' . $targetUrl, true, 302);
        exit;
    }

    public function render_body_start_promos(): void
    {
        if (self::is_public_theme_page()) {
            $this->render_theme_hook('body_start');
        }
    }

    public function render_after_header_promos(): void
    {
        $this->render_theme_hook('after_header');
    }

    public function render_home_content_promos(): void
    {
        $this->render_theme_hook('home_content');
    }

    public function render_before_footer_promos(): void
    {
        $this->render_theme_hook('before_footer');
    }

    /**
     * Mitgliederbereich und Feed-Einbettung (iframe) lösen `head` und `body_start` ebenfalls aus, sind aber keine
     * öffentlichen Theme-Seiten: dort weder Promos noch Impressions.
     */
    public static function is_public_theme_page(): bool
    {
        $path = trim((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: ''), '/');
        if (function_exists('cms_plugin_public_path_without_lang')) {
            $path = cms_plugin_public_path_without_lang();
        }
        if ($path === 'member' || str_starts_with($path, 'member/')) {
            return false;
        }

        // Die Feed-Einbettung (/<archiv>/embed) läuft ohne Theme-Kopf; echte Theme-Seiten lösen vorher `before_header` aus.
        return !str_ends_with($path, '/embed')
            || !method_exists('CMS\\Hooks', 'didAction')
            || \CMS\Hooks::didAction('before_header') > 0;
    }

    /**
     * @param array<int,array<string,mixed>> $promos
     */
    private function count_impressions(array $promos): void
    {
        if ($promos !== [] && $this->should_count_request()) {
            CMS_Promos_Repository::instance()->increment_impressions(array_map(static fn (array $promo): int => (int) ($promo['id'] ?? 0), $promos));
        }
    }

    /**
     * Höchstens CLICK_LIMIT Klicks je Besucher (IP), Promo und Stunde zählen und an den Webhook melden, sonst ließe sich die
     * Statistik mit wiederholten Aufrufen beliebig hochtreiben. Die Weiterleitung selbst funktioniert immer.
     */
    private function click_within_limit(int $promoId): bool
    {
        try {
            if (!method_exists(\CMS\Security::class, 'consumeDbRateLimit')) {
                return \CMS\Security::checkRateLimit('promo_click_' . $promoId, self::CLICK_LIMIT, 3600);
            }
            $ip = method_exists(\CMS\Security::class, 'getClientIp') ? (string) \CMS\Security::getClientIp() : (string) ($_SERVER['REMOTE_ADDR'] ?? '');

            return \CMS\Security::consumeDbRateLimit($ip, 'promo_click_' . $promoId, self::CLICK_LIMIT, 3600);
        } catch (\Throwable $e) {
            $this->log_error('Click limit failed: ' . $e->getMessage());

            return true;
        }
    }

    /**
     * Nur echte Aufrufe zählen: HEAD, Prefetch und Crawler/Monitoring verfälschen sonst die Statistik
     * (gleiche Regeln wie der Beitragszähler des Core, ThemeRouter::shouldCountPostView()).
     */
    private function should_count_request(): bool
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
            return false;
        }

        $purpose = strtolower((string) ($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? $_SERVER['HTTP_X_MOZ'] ?? ''));
        if (str_contains($purpose, 'prefetch')) {
            return false;
        }

        $userAgent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');

        return $userAgent !== ''
            && preg_match('/bot|crawl|spider|slurp|scrape|preview|monitor|uptime|headless|lighthouse|curl|wget|python|java\/|go-http|okhttp|httpclient|facebookexternalhit|embedly/i', $userAgent) !== 1;
    }

    private function render_theme_hook(string $themeHook): void
    {
        $lang = $this->current_public_lang();
        $repository = CMS_Promos_Repository::instance();
        $placements = $repository->get_hook_placements($themeHook);
        if ($placements === []) {
            return;
        }

        $settings = $repository->get_settings();

        foreach ($placements as $placement) {
            $placementId = (int) ($placement['id'] ?? 0);
            if ($placementId <= 0) {
                continue;
            }

            // max_items erst nach dem Frequency-Cap anwenden, damit die nächste Promo nachrückt.
            $promos = $this->apply_frequency_cap($repository->get_active_promos_for_placement($placementId), (int) ($placement['max_items'] ?? 0));
            if ($promos === []) {
                continue;
            }

            $this->count_impressions($promos);

            echo '<section class="promos-hook-zone promos-hook-zone--' . $this->escape_attr($themeHook) . '">';
            echo '<div class="promos-hook-zone__inner">';
            $placementTexts = $repository->public_placement_texts($placement);
            if ($placementTexts['name'] !== '' || $placementTexts['description'] !== '') {
                echo '<div class="promos-hook-zone__header">';
                if ($placementTexts['name'] !== '') {
                    echo '<h2 class="promos-hook-zone__title">' . $this->escape_html($placementTexts['name']) . '</h2>';
                }
                if ($placementTexts['description'] !== '') {
                    echo '<p class="promos-hook-zone__lead">' . $this->escape_html($placementTexts['description']) . '</p>';
                }
                echo '</div>';
            }
            echo '<div class="promos-hook-grid">';

            foreach ($promos as $promo) {
                $buttonLabel = trim((string) ($promo['button_label'] ?? ''));
                if ($buttonLabel === '') {
                    $buttonLabel = $this->i18n_value($settings, 'default_button_label', $lang, $this->public_label('default_button', $lang));
                } else {
                    $buttonLabel = $this->i18n_value($promo, 'button_label', $lang, $buttonLabel);
                }

                $linkAttributes = $this->promo_link_attributes($settings, !empty($promo['target_url']));
                $redirectUrl = !empty($promo['target_url'])
                    ? $this->localized_path('promo/click/' . rawurlencode((string) ($promo['slug'] ?? '')), $lang)
                    : $this->localized_path('promos', $lang);

                echo '<article class="promos-hook-card' . (!empty($promo['is_featured']) ? ' promos-hook-card--featured' : '') . '">';
                if (!empty($promo['image_url'])) {
                    echo '<div class="promos-hook-card__media">';
                    echo '<img src="' . $this->escape_attr((string) $promo['image_url']) . '" alt="' . $this->escape_attr($this->i18n_value($promo, 'title', $lang, $this->public_label('promo_generic', $lang))) . '" loading="lazy">';
                    echo '</div>';
                }
                echo '<div class="promos-hook-card__content">';
                echo '<span class="promos-card__eyebrow">' . $this->escape_html($placementTexts['name'] !== '' ? $placementTexts['name'] : $this->public_label('promo_generic', $lang)) . '</span>';
                echo '<h3 class="promos-card__title">' . $this->escape_html($this->i18n_value($promo, 'title', $lang, $this->public_label('promo_generic', $lang))) . '</h3>';
                $teaser = $this->i18n_value($promo, 'teaser', $lang);
                if ($teaser !== '') {
                    echo '<p>' . $this->escape_html($teaser) . '</p>';
                }
                $contentHtml = $this->i18n_value($promo, 'content_html', $lang);
                if ($contentHtml !== '') {
                    echo '<div class="promos-hook-card__body">' . $repository->sanitize_html($contentHtml) . '</div>';
                }
                echo '<a class="promos-card__button" href="' . $this->escape_attr($redirectUrl) . '"' . $linkAttributes . '>' . $this->escape_html($buttonLabel) . '</a>';
                echo '</div>';
                echo '</article>';
            }

            echo '</div>';
            echo '</div>';
            echo '</section>';
        }
    }

    /**
     * Promo-Klicklinks sind Werbelinks: Suchmaschinen sollen der Zähl-Route nicht folgen.
     *
     * @param array<string,string> $settings
     */
    private function promo_link_attributes(array $settings, bool $tracked): string
    {
        $newTab = (string) ($settings['default_target_behavior'] ?? 'same_tab') === 'new_tab';
        $rel = trim(($tracked ? 'nofollow sponsored' : '') . ($newTab ? ' noopener noreferrer' : ''));

        return ($newTab ? ' target="_blank"' : '') . ($rel !== '' ? ' rel="' . $rel . '"' : '');
    }

    /** Link-Prüfung des Cores (ab 4.5.1): Gibt es diese Platzierung bzw. Promo? Ein Text nennt den Grund, warum nicht. */
    public function link_reachable(mixed $answer, mixed $path = ''): mixed
    {
        if ($answer !== false || preg_match('#^/(?:[a-z]{2}/)?(promos/placement|promo/click)/([^/]+)/?$#', (string) $path, $match) !== 1) {
            return $answer;
        }
        $slug = $this->normalize_slug(rawurldecode($match[2]));
        if ($match[1] === 'promo/click') {
            $promo = CMS_Promos_Repository::instance()->get_promo_by_slug($slug);

            return $promo !== null && $this->is_promo_live($promo) ? true : 'Promo läuft nicht oder fehlt';
        }
        $placement = CMS_Promos_Repository::instance()->get_placement_by_slug($slug);

        return $placement !== null && (string) ($placement['status'] ?? 'active') === 'active' ? true : 'Platzierung nicht gefunden';
    }

    /**
     * Titel, Beschreibung und Canonical der Archivseite für den Core-SEO-Dienst.
     *
     * @param array<string,string>     $settings
     * @param array<string,mixed>|null $placement
     */
    private function set_archive_meta(array $settings, ?array $placement, string $lang, string $slug): void
    {
        if (!class_exists('CMS\\Services\\SEOService')) {
            return;
        }

        $title = $this->i18n_value($settings, 'archive_title', $lang, 'Promotions & Highlights');
        if ($placement !== null) {
            $title = $this->i18n_value($placement, 'name', $lang, $title) . ' – ' . $title;
        }
        $path = $slug !== '' ? 'promos/placement/' . rawurlencode($slug) : 'promos';

        $base = rtrim((string) (defined('SITE_URL') ? SITE_URL : ''), '/');
        try {
            \CMS\Services\SEOService::getInstance()->setRequestMeta([
                'title' => $title,
                'description' => mb_substr($this->i18n_value($settings, 'archive_description', $lang), 0, 160),
                'canonical_url' => $base . ($lang === 'en' ? '/en/' : '/') . $path,
                'robots_index' => $placement === null,
                'robots_follow' => true,
                // Ab 365CMS 4.4.0: hreflang beider Sprachfassungen; ältere Versionen übergehen den Schlüssel.
                'alternates' => ['de' => $base . '/' . $path, 'en' => $base . '/en/' . $path],
            ]);
        } catch (\Throwable $e) {
            $this->log_error('SEO meta could not be set: ' . $e->getMessage());
        }
    }

    /** Nur aktive Promos innerhalb ihrer Laufzeit dürfen per Klick-Route weiterleiten. */
    private function is_promo_live(array $promo): bool
    {
        if ((string) ($promo['status'] ?? '') !== 'active') {
            return false;
        }

        $now = time();
        $start = !empty($promo['start_at']) ? strtotime((string) $promo['start_at']) : false;
        $end = !empty($promo['end_at']) ? strtotime((string) $promo['end_at']) : false;

        return ($start === false || $start <= $now) && ($end === false || $end >= $now);
    }

    private function escape_html(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private function escape_attr(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private function normalize_slug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        $slug = preg_replace('/[^a-z0-9\-]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-');
        return substr($slug, 0, 120);
    }

    private function sanitize_redirect_url(string $url): string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2048 || preg_match('/[[:cntrl:]]/', $url) === 1) {
            return '';
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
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

    private function build_target_url(array $promo): string
    {
        $targetUrl = $this->sanitize_redirect_url((string) ($promo['target_url'] ?? ''));
        if ($targetUrl === '') {
            return '';
        }

        $utm = [
            'utm_source' => (string) ($promo['utm_source'] ?? ''),
            'utm_medium' => (string) ($promo['utm_medium'] ?? ''),
            'utm_campaign' => (string) ($promo['utm_campaign'] ?? ''),
            'utm_term' => (string) ($promo['utm_term'] ?? ''),
            'utm_content' => (string) ($promo['utm_content'] ?? ''),
        ];
        $utm = array_filter($utm, static fn (string $value): bool => trim($value) !== '');
        if ($utm === []) {
            return $targetUrl;
        }

        $parts = parse_url($targetUrl);
        if (!is_array($parts)) {
            return $targetUrl;
        }

        // Vorhandene Abfrage unverändert lassen (id=1&id=2, a.b=3, Schalter ohne Wert) und nur Fehlendes anhängen.
        $pairs = array_filter(explode('&', (string) ($parts['query'] ?? '')), static fn (string $pair): bool => $pair !== '');
        foreach ($utm as $key => $value) {
            $own = array_filter($pairs, static fn (string $pair): bool => rawurldecode(explode('=', $pair, 2)[0]) === $key);
            $filled = array_filter($own, static fn (string $pair): bool => trim(urldecode(explode('=', $pair, 2)[1] ?? '')) !== '');
            if ($filled === []) {
                $pairs = array_diff_key($pairs, $own);
                $pairs[] = $key . '=' . rawurlencode($value);
            }
        }

        $parts['query'] = implode('&', $pairs);
        return $this->unparse_url($parts);
    }

    /**
     * @param array<string,mixed> $parts
     */
    private function unparse_url(array $parts): string
    {
        $scheme = isset($parts['scheme']) ? $parts['scheme'] . '://' : '';
        $user = (string) ($parts['user'] ?? '');
        $pass = (string) ($parts['pass'] ?? '');
        $auth = $user !== '' ? $user . ($pass !== '' ? ':' . $pass : '') . '@' : '';
        $host = (string) ($parts['host'] ?? '');
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $path = (string) ($parts['path'] ?? '');
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . (string) $parts['query'] : '';
        $fragment = isset($parts['fragment']) && $parts['fragment'] !== '' ? '#' . (string) $parts['fragment'] : '';

        return $scheme . $auth . $host . $port . $path . $query . $fragment;
    }

    /**
     * Filtert Promos, deren Frequency-Cap für diesen Besucher erreicht ist, und begrenzt auf $limit (0 = alle).
     *
     * @param array<int,array<string,mixed>> $promos
     * @return array<int,array<string,mixed>>
     */
    private function apply_frequency_cap(array $promos, int $limit = 0): array
    {
        $history = null;
        $now = time();
        $countable = $this->should_count_request();
        $changed = false;
        $cappedVisible = false;
        $cappedHidden = false;
        $filtered = [];

        foreach ($promos as $promo) {
            if ($limit > 0 && count($filtered) >= $limit) {
                break;
            }

            $promoId = (int) ($promo['id'] ?? 0);
            if ($promoId <= 0) {
                continue;
            }

            $cap = max(0, (int) ($promo['frequency_cap'] ?? 0));
            if ($cap <= 0) {
                $filtered[] = $promo;
                continue;
            }

            // Zweite Fläche derselben Seite (z. B. Archiv und Theme-Hook): anzeigen, aber nicht erneut zählen.
            if (isset($this->cappedShown[$promoId])) {
                $filtered[] = $promo;
                $cappedVisible = true;
                continue;
            }

            $history ??= $this->read_frequency_history();
            $windowSeconds = max(1, (int) ($promo['frequency_window_hours'] ?? 24)) * 3600;
            [$start, $count] = $history[$promoId] ?? [$now, 0];
            if ($start > $now || $start <= $now - $windowSeconds) {
                [$start, $count] = [$now, 0];
            }

            if ($count >= $cap) {
                $cappedHidden = true;
                continue;
            }

            $filtered[] = $promo;
            $cappedVisible = true;
            if ($countable) {
                $this->cappedShown[$promoId] = true;
                $history[$promoId] = [$start, $count + 1];
                $changed = true;
            }
        }

        if ($changed) {
            $this->write_frequency_history($history ?? []);
        }
        if ($cappedVisible || $cappedHidden) {
            $this->restrict_page_cache($cappedVisible);
        }

        return $filtered;
    }

    /**
     * Seiten mit Frequency-Cap hängen vom Besucher ab. Ohne ETag/Last-Modified liefert der Core kein 304 mit altem
     * Promo-Stand; privat (nicht gemeinsam cachebar) wird nur die Antwort, die eine begrenzte Promo wirklich zeigt.
     */
    private function restrict_page_cache(bool $cappedVisible): void
    {
        if (headers_sent()) {
            return;
        }

        header_remove('ETag');
        header_remove('Last-Modified');
        if ($cappedVisible && class_exists('CMS\\CacheManager')) {
            \CMS\CacheManager::instance()->sendResponseHeaders('private');
        }
    }

    /**
     * Cookie-Format: `<id>.<Fensterbeginn base36>.<Anzahl>`, mit `_` verbunden. Bis 4.1.2 lag ein JSON-Objekt mit
     * einzelnen Zeitstempeln je Promo vor; es wird weiter gelesen und beim nächsten Schreiben ersetzt.
     *
     * @return array<int,array{0:int,1:int}> Promo-ID => [Fensterbeginn, Anzahl]
     */
    private function read_frequency_history(): array
    {
        $raw = $_COOKIE[self::FREQUENCY_COOKIE] ?? '';
        if (!is_string($raw) || $raw === '' || strlen($raw) > 8192) {
            return [];
        }

        $history = [];
        if ($raw[0] === '{') {
            foreach ((array) json_decode($raw, true) as $promoId => $timestamps) {
                $timestamps = is_array($timestamps) ? array_filter($timestamps, static fn (mixed $value): bool => is_int($value) && $value > 0) : [];
                if ((int) $promoId > 0 && $timestamps !== []) {
                    $history[(int) $promoId] = [min($timestamps), count($timestamps)];
                }
            }

            return $history;
        }

        foreach (explode('_', $raw) as $entry) {
            if (preg_match('/^([1-9]\d{0,9})\.([0-9a-z]{1,8})\.(\d{1,3})$/', $entry, $matches) === 1) {
                $history[(int) $matches[1]] = [(int) base_convert($matches[2], 36, 10), (int) $matches[3]];
            }
        }

        return $history;
    }

    /**
     * @param array<int,array{0:int,1:int}> $history
     */
    private function write_frequency_history(array $history): void
    {
        if (headers_sent()) {
            return;
        }

        $now = time();
        $cutoff = $now - (14 * 24 * 3600);
        $history = array_filter($history, static fn (array $entry): bool => $entry[0] >= $cutoff);
        uasort($history, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

        // Neueste zuerst; passt nicht alles in das Cookie, entfallen die ältesten Einträge.
        $payload = '';
        foreach ($history as $promoId => [$start, $count]) {
            $entry = $promoId . '.' . base_convert((string) $start, 10, 36) . '.' . $count;
            if (strlen($payload) + strlen($entry) + 1 > self::FREQUENCY_COOKIE_MAX_BYTES) {
                break;
            }
            $payload .= ($payload !== '' ? '_' : '') . $entry;
        }

        setcookie(self::FREQUENCY_COOKIE, $payload, [
            'expires' => $now + (30 * 24 * 3600),
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::FREQUENCY_COOKIE] = $payload;
    }

    private function dispatch_click_export_event(array $promo, string $targetUrl, string $lang, array $settings): void
    {
        $payload = [
            'event' => 'promo_click',
            'timestamp' => gmdate('c'),
            'lang' => $lang,
            'promo_id' => (int) ($promo['id'] ?? 0),
            'promo_slug' => (string) ($promo['slug'] ?? ''),
            'promo_title' => $this->i18n_value($promo, 'title', $lang),
            'placement_id' => isset($promo['placement_id']) ? (int) $promo['placement_id'] : null,
            'target_url' => $targetUrl,
            'request_path' => (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'),
            'utm_source' => (string) ($promo['utm_source'] ?? ''),
            'utm_medium' => (string) ($promo['utm_medium'] ?? ''),
            'utm_campaign' => (string) ($promo['utm_campaign'] ?? ''),
            'utm_term' => (string) ($promo['utm_term'] ?? ''),
            'utm_content' => (string) ($promo['utm_content'] ?? ''),
        ];

        if (class_exists('CMS\\Hooks') && method_exists('CMS\\Hooks', 'doAction')) {
            \CMS\Hooks::doAction('cms_promos_click_export', $payload);
        }

        if ((string) ($settings['click_export_enabled'] ?? '0') !== '1') {
            return;
        }

        $webhookUrl = CMS_Promos_Repository::instance()->get_webhook_url();
        if ($webhookUrl === '') {
            return;
        }

        $this->queue_webhook($webhookUrl, $payload);
    }

    /**
     * Webhook erst nach der abgeschlossenen Antwort senden, damit ein langsamer Empfänger die Weiterleitung nicht aufhält.
     *
     * @param array<string,mixed> $payload
     */
    private function queue_webhook(string $url, array $payload): void
    {
        register_shutdown_function(function () use ($url, $payload): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            @ignore_user_abort(true);

            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            } elseif (!headers_sent()) {
                // mod_php/CGI: Weiterleitung hat keinen Inhalt – mit Content-Length: 0 ist sie für den Browser vollständig.
                while (ob_get_level() > 0 && @ob_end_clean()) {
                }
                header('Content-Length: 0');
                header('Connection: close');
                flush();
            }

            $this->send_webhook_json($url, $payload);
        });
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function send_webhook_json(string $url, array $payload): void
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($body)) {
            return;
        }

        // Ausschließlich über den Core-HTTP-Client (SSRF-Schutz: keine privaten/internen Ziele).
        if (!class_exists('CMS\\Http\\Client')) {
            return;
        }

        try {
            $response = \CMS\Http\Client::getInstance()->post($url, $body, [
                'headers' => ['Content-Type: application/json'],
                'timeout' => 2,
                'connectTimeout' => 1,
                'maxBytes' => 4096,
                'userAgent' => '365CMS-Promos/' . CMS_PROMOS_VERSION,
            ]);
            if (empty($response['success'])) {
                $this->log_error('Click export webhook failed: ' . (string) ($response['error'] ?? ('HTTP ' . (int) ($response['status'] ?? 0))));
            }
        } catch (\Throwable $e) {
            $this->log_error('Click export webhook failed: ' . $e->getMessage());
        }
    }

    private function current_public_lang(): string
    {
        if (function_exists('cms_plugin_public_language')) {
            return cms_plugin_public_language();
        }

        $path = trim((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'), '/');
        return $path === 'en' || str_starts_with($path, 'en/') ? 'en' : 'de';
    }

    private function localized_path(string $path, string $lang): string
    {
        if (function_exists('cms_plugin_public_localized_path')) {
            return cms_plugin_public_localized_path($path, $lang);
        }

        $path = trim($path, '/');
        if ($path === '') {
            return $lang === 'en' ? '/en' : '/';
        }
        return $lang === 'en' ? '/en/' . $path : '/' . $path;
    }

    /**
     * @param array<string,mixed> $values
     */
    private function i18n_value(array $values, string $key, string $lang, string $fallback = ''): string
    {
        if (function_exists('cms_plugin_public_i18n_value')) {
            return cms_plugin_public_i18n_value($values, $key, $lang, $fallback);
        }

        if ($lang === 'en' && isset($values[$key . '_en']) && (string) $values[$key . '_en'] !== '') {
            return (string) $values[$key . '_en'];
        }
        if (isset($values[$key]) && (string) $values[$key] !== '') {
            return (string) $values[$key];
        }
        return $fallback;
    }

    private function public_label(string $key, string $lang): string
    {
        $labels = [
            'default_button' => ['de' => 'Mehr erfahren', 'en' => 'Learn more'],
            'promo_generic' => ['de' => 'Promo', 'en' => 'Promo'],
            'not_found_title' => ['de' => '404 - Promo nicht gefunden', 'en' => '404 - Promo not found'],
            'continue_cta' => ['de' => 'Weiter zur Promo', 'en' => 'Continue to promo'],
            'back_to_archive' => ['de' => 'Zur Promo-Übersicht', 'en' => 'Back to all promos'],
        ];

        return $labels[$key][$lang] ?? $labels[$key]['de'] ?? '';
    }

    private function render_not_found(string $lang): void
    {
        http_response_code(404);
        header('X-Robots-Tag: noindex, nofollow', true);
        $theme = class_exists('CMS\\ThemeManager') ? \CMS\ThemeManager::instance() : null;
        $theme?->getHeader();
        echo '<div class="promos-shell promos-shell--404"><h1>' . $this->escape_html($this->public_label('not_found_title', $lang)) . '</h1>'
            . '<p><a href="' . $this->escape_attr($this->localized_path('promos', $lang)) . '">' . $this->escape_html($this->public_label('back_to_archive', $lang)) . '</a></p></div>';
        $theme?->getFooter();
    }

    private function log_error(string $message): void
    {
        error_log('[cms-promos] ' . $message);
    }
}
