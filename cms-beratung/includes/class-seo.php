<?php
/**
 * CMS Beratung – SEO meta and structured data.
 *
 * @package CMS_Beratung
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_Beratung_SEO
{
    /**
     * Titel, Beschreibung, Robots, Canonical und Social-Daten an den Core übergeben. Muss vor dem Theme-Header laufen.
     * Das Theme gibt die Kopfdaten des Cores aus; eigene Tags des Plugins standen bisher doppelt und teils
     * widersprüchlich daneben (z. B. „index,follow“ und „noindex“, Seitentitel statt Meta Title).
     *
     * @param array<string,mixed> $page
     */
    public static function apply_request_meta(array $page): void
    {
        if (!class_exists('CMS\\Services\\SEOService')) {
            return;
        }
        $settings = CMS_Beratung_Settings::all();
        $on = static fn (string $key): bool => ($settings[$key] ?? '1') === '1';
        $seo = is_array($page['seo'] ?? null) ? $page['seo'] : [];
        $title = trim((string) ($page['meta_title'] ?? '')) ?: (string) ($page['public_title'] ?? 'CMS Beratung');
        $description = trim((string) ($page['meta_description'] ?? ''));

        $meta = [
            'title' => $on('seo_meta_title_enabled') ? $title : (string) ($page['public_title'] ?? 'CMS Beratung'),
            'description' => $on('seo_meta_description_enabled') ? $description : '',
            'robots_index' => !($on('seo_noindex_per_page_enabled') && !empty($page['noindex'])),
            'robots_follow' => !($on('seo_nofollow_per_page_enabled') && !empty($page['nofollow'])),
            'og_type' => 'website',
        ];
        if ($on('seo_canonical_enabled')) {
            $meta['canonical_url'] = self::absolute_url(trim((string) ($page['canonical_url'] ?? '')) ?: '/beratung/' . trim((string) ($page['slug'] ?? ''), '/'));
        }
        if ($on('seo_open_graph_enabled')) {
            $meta['og_title'] = trim((string) ($seo['og_title'] ?? '')) ?: $title;
            $meta['og_description'] = trim((string) ($seo['og_description'] ?? '')) ?: $description;
            $meta['og_image'] = self::absolute_url((string) ($seo['og_image'] ?? ''));
        }
        if ($on('seo_twitter_card_enabled')) {
            $meta['twitter_card'] = 'summary_large_image';
            $meta['twitter_title'] = trim((string) ($seo['twitter_title'] ?? '')) ?: ($meta['og_title'] ?? $title);
            $meta['twitter_description'] = trim((string) ($seo['twitter_description'] ?? '')) ?: ($meta['og_description'] ?? $description);
            $meta['twitter_image'] = self::absolute_url((string) ($seo['twitter_image'] ?? ''));
        }

        \CMS\Services\SEOService::getInstance()->setRequestMeta($meta);
    }

    /** Crawler und der Core erwarten absolute URLs; gespeichert sind auch Pfade wie /uploads/…. */
    private static function absolute_url(string $url): string
    {
        $url = trim($url);
        if (!str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return $url;
        }

        return (defined('SITE_URL') ? rtrim((string) SITE_URL, '/') : '') . $url;
    }

    /**
     * Strukturierte Daten der Landingpage (Titel und Meta-Angaben: apply_request_meta()).
     *
     * @param array<string,mixed> $page
     */
    public static function output_head(array $page): void
    {
        $settings = CMS_Beratung_Settings::all();
        self::output_schema($page, $settings);
        self::output_faq_schema($page, $settings);
        self::output_breadcrumb_schema($page, $settings);
        self::output_org_schema($page);
    }

    /** @param array<string,mixed> $page @param array<string,string> $settings */
    private static function output_schema(array $page, array $settings): void
    {
        if (($settings['seo_service_schema_enabled'] ?? '1') !== '1') {
            return;
        }
        $seo = is_array($page['seo'] ?? null) ? $page['seo'] : [];
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Service',
            'name' => trim((string) ($seo['service_name'] ?? '')) ?: (string) ($page['public_title'] ?? 'CMS Beratung'),
            'description' => trim((string) ($seo['service_description'] ?? '')) ?: (string) ($page['meta_description'] ?? ''),
            'provider' => [
                '@type' => 'Organization',
                'name' => (string) ($seo['provider_name'] ?? '365CMS'),
            ],
            'areaServed' => (string) ($seo['area_served'] ?? 'DE'),
            'audience' => (string) ($seo['audience'] ?? 'IT Administratoren und Unternehmen'),
            'serviceType' => (string) ($seo['category'] ?? 'Microsoft 365 Consulting'),
        ];
        echo '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . "\n";
    }

    /** @param array<string,mixed> $page @param array<string,string> $settings */
    private static function output_faq_schema(array $page, array $settings): void
    {
        $seo = is_array($page['seo'] ?? null) ? $page['seo'] : [];
        if (($settings['seo_faq_schema_enabled'] ?? '1') !== '1' || (array_key_exists('faq_schema_enabled', $seo) && empty($seo['faq_schema_enabled']))) {
            return;
        }
        $entities = [];
        $faq = CMS_Beratung_Storage::instance()->m365_faq_config();
        if (empty($faq['enabled']) || empty($faq['schema_enabled'])) {
            return;
        }
        $items = is_array($faq['items'] ?? null) ? $faq['items'] : [];
        foreach ($items as $item) {
            if (!is_array($item) || empty($item['enabled'])) {
                continue;
            }
            $question = trim((string) ($item['question'] ?? ''));
            $answer = trim((string) ($item['answer'] ?? ''));
            if ($question === '' || $answer === '') {
                continue;
            }
            $entities[] = [
                '@type' => 'Question',
                'name' => $question,
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $answer,
                ],
            ];
        }
        if ($entities === []) {
            return;
        }
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $entities,
        ];
        echo '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . "\n";
    }

    /** @param array<string,mixed> $page @param array<string,string> $settings */
    private static function output_breadcrumb_schema(array $page, array $settings): void
    {
        $seo = is_array($page['seo'] ?? null) ? $page['seo'] : [];
        if (($settings['seo_breadcrumb_schema_enabled'] ?? '1') !== '1' || (array_key_exists('breadcrumb_schema_enabled', $seo) && empty($seo['breadcrumb_schema_enabled']))) {
            return;
        }
        $base = defined('SITE_URL') ? rtrim((string) SITE_URL, '/') : '';
        $schema = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Startseite', 'item' => $base . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => (string) ($page['public_title'] ?? 'Beratung'), 'item' => $base . '/beratung/' . trim((string) ($page['slug'] ?? ''), '/')],
        ]];
        echo '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . "\n";
    }

    /** @param array<string,mixed> $page */
    private static function output_org_schema(array $page): void
    {
        $seo = is_array($page['seo'] ?? null) ? $page['seo'] : [];
        if (empty($seo['organization_schema_enabled']) && empty($seo['local_business_schema_enabled'])) {
            return;
        }
        $schema = ['@context' => 'https://schema.org', '@type' => !empty($seo['local_business_schema_enabled']) ? 'LocalBusiness' : 'Organization', 'name' => (string) ($seo['provider_name'] ?? '365CMS'), 'url' => self::absolute_url((string) ($seo['provider_url'] ?? '')) ?: (defined('SITE_URL') ? (string) SITE_URL : '')];
        if (!empty($seo['region'])) { $schema['areaServed'] = (string) $seo['region']; }
        echo '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . "\n";
    }
}
