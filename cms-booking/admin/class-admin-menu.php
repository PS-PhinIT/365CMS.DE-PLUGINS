<?php
/**
 * CMS Booking – Admin-Menü
 *
 * @package CMS_Booking
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_Booking_Admin_Menu
{
    public const MENU_SLUG = 'booking';

    /** Callback je Unterseite (Slugs bleiben für bestehende Links und page_fallback() unverändert). */
    private const SUBPAGES = [
        'booking' => 'dispatch_dashboard',
        'bookings' => 'dispatch_bookings',
        'providers' => 'dispatch_providers',
        'availability' => 'dispatch_availability',
        'services' => 'dispatch_services',
        'settings' => 'dispatch_settings',
    ];

    public static function register(): void
    {
        if (!function_exists('add_menu_page') || !function_exists('add_submenu_page')) {
            return;
        }

        add_menu_page(
            'Buchungen',
            '365CMS | Buchungen',
            CMS_Booking_Admin_Pages::CAPABILITY,
            self::MENU_SLUG,
            [CMS_Booking_Admin_Pages::class, 'dispatch_dashboard'],
            'ti-calendar-event',
            55
        );

        foreach (self::SUBPAGES as $slug => $method) {
            $label = CMS_Booking_Admin_Pages::PAGES[$slug]['label'];
            add_submenu_page(self::MENU_SLUG, $label, $label, CMS_Booking_Admin_Pages::CAPABILITY, $slug, [CMS_Booking_Admin_Pages::class, $method]);
        }
    }

    /**
     * Filter `cms_plugin_admin_page_fallback` (365CMS 4.3.6): Seiten unter /admin/plugins/booking/…, die nicht im Menü
     * stehen, z. B. die früheren Adressen booking-dashboard oder booking-bookings. Die Berechtigung prüft render_page().
     *
     * @return array{title:string,callback:callable}|mixed
     */
    public static function page_fallback(mixed $fallback = null, mixed $plugin = '', mixed $page = ''): mixed
    {
        if (is_array($fallback) || $plugin !== self::MENU_SLUG || !is_string($page)) {
            return $fallback;
        }
        $slug = $page === 'booking-dashboard' ? 'booking' : preg_replace('/^booking-/', '', $page);
        if (!isset(self::SUBPAGES[$slug])) {
            return $fallback;
        }

        return [
            'title' => in_array($slug, ['booking', 'bookings'], true) ? 'Buchungen' : 'Buchungen – ' . CMS_Booking_Admin_Pages::PAGES[$slug]['label'],
            'callback' => [CMS_Booking_Admin_Pages::class, self::SUBPAGES[$slug]],
        ];
    }
}
