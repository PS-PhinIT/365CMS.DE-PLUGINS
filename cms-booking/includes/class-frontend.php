<?php
/**
 * CMS Booking – Frontend Controller
 *
 * Routen:
 *   GET  /booking/{provider-slug}                  → Provider-Übersicht
 *   GET  /booking/{provider-slug}/{service-slug}    → Buchungsformular
 *   POST /booking/{provider-slug}/{service-slug}    → Buchung absenden
 *   GET  /booking/confirm/{booking-id}              → Bestätigungsseite
 *   GET  /booking/ical/{booking-id}                 → ICS-Download
 *   GET  /api/booking/slots/{provider-id}/{date}    → Verfügbare Slots (JSON)
 *
 * @package CMS_Booking
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_Booking_Frontend
{
    /**
     * Öffentliche Buchungen: höchstens 10 Versuche je Stunde pro Sitzung (zählt auch abgelehnte Eingaben)
     * und 10 angelegte Buchungen je Stunde pro IP.
     */
    private const RATE_LIMIT_MAX = 10;
    private const ADDRESS_LIMIT_MAX = 5;
    private const RATE_LIMIT_WINDOW = 3600;
    /** Zeitpunkt des Formularaufrufs in der Sitzung (Mindestzeit des Core-Antispam). */
    private const FORM_STARTED_KEY = 'cms_booking_form_started';
    private const RATE_LIMIT_ACTION = 'booking_submit';

    private static ?self $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
            self::$instance->register_routes();
        }
        return self::$instance;
    }

    private function __construct() {}

    /* ================================================================== */
    /*  Routen                                                             */
    /* ================================================================== */

    private function register_routes(): void
    {
        if (!class_exists('CMS\Router')) {
            return;
        }

        $router = \CMS\Router::instance();

        // Slots-API (AJAX)
        $router->addRoute('GET', '/api/booking/slots/:providerId/:date', function (string $providerId, string $date): void {
            $this->api_get_slots((int) $providerId, $date);
        });
        $router->addRoute('GET', '/en/api/booking/slots/:providerId/:date', function (string $providerId, string $date): void {
            $this->api_get_slots((int) $providerId, $date);
        });

        // ICS-Download
        $router->addRoute('GET', '/booking/ical/:bookingId', function (string $bookingId): void {
            $this->serve_ical((int) $bookingId);
        });
        $router->addRoute('GET', '/en/booking/ical/:bookingId', function (string $bookingId): void {
            $this->serve_ical((int) $bookingId);
        });

        // Bestätigungsseite
        $router->addRoute('GET', '/booking/confirm/:bookingId', function (string $bookingId): void {
            $this->render_confirmation((int) $bookingId);
        });
        $router->addRoute('GET', '/en/booking/confirm/:bookingId', function (string $bookingId): void {
            $this->render_confirmation((int) $bookingId);
        });

        // Service-Buchungsformular
        $router->addRoute('GET', '/booking/:providerSlug/:serviceSlug', function (string $providerSlug, string $serviceSlug): void {
            $this->render_service_booking($providerSlug, $serviceSlug);
        });
        $router->addRoute('POST', '/booking/:providerSlug/:serviceSlug', function (string $providerSlug, string $serviceSlug): void {
            $this->process_booking($providerSlug, $serviceSlug);
        });
        $router->addRoute('GET', '/en/booking/:providerSlug/:serviceSlug', function (string $providerSlug, string $serviceSlug): void {
            $this->render_service_booking($providerSlug, $serviceSlug);
        });
        $router->addRoute('POST', '/en/booking/:providerSlug/:serviceSlug', function (string $providerSlug, string $serviceSlug): void {
            $this->process_booking($providerSlug, $serviceSlug);
        });

        // Provider-Übersicht (Services-Liste)
        $router->addRoute('GET', '/booking/:providerSlug', function (string $providerSlug): void {
            $this->render_provider_page($providerSlug);
        });
        $router->addRoute('GET', '/en/booking/:providerSlug', function (string $providerSlug): void {
            $this->render_provider_page($providerSlug);
        });
    }

    /* ================================================================== */
    /*  Provider-Übersicht                                                 */
    /* ================================================================== */

    /** Link-Prüfung des Cores (ab 4.5.1): Gibt es diesen Anbieter bzw. diese Leistung? Ein Text nennt den Grund, warum nicht. */
    public static function link_reachable(mixed $answer, mixed $path = ''): mixed
    {
        if ($answer !== false || preg_match('#^/(?:[a-z]{2}/)?booking/([^/]+)(?:/([^/]+))?/?$#', (string) $path, $match) !== 1 || in_array($match[1], ['confirm', 'ical'], true)) {
            return $answer;
        }
        $provider = CMS_Booking_Providers::instance()->get_by_slug(rawurldecode($match[1]));
        if ($provider === null || $provider['status'] !== 'active') {
            return 'Anbieter nicht gefunden';
        }
        if (!isset($match[2])) {
            return true;
        }
        $service = CMS_Booking_Services::instance()->get_by_slug((int) $provider['id'], rawurldecode($match[2]));

        return $service !== null && $service['status'] === 'active' ? true : 'Leistung nicht gefunden';
    }

    private function render_provider_page(string $providerSlug): void
    {
        $this->send_security_headers();
        $lang = $this->detect_lang();

        $provider = CMS_Booking_Providers::instance()->get_by_slug($providerSlug);
        if (!$provider || $provider['status'] !== 'active') {
            $this->render_404();
            return;
        }

        $services = CMS_Booking_Services::instance()->get_by_provider((int) $provider['id'], 'active');
        $i18n = $this->template_translations($lang);
        $providerTitle = $this->i18n_entity_value($provider, 'display_name', $lang, (string) ($provider['display_name'] ?? ''));
        $providerBio = $this->i18n_entity_value($provider, 'bio', $lang, (string) ($provider['bio'] ?? ''));
        $siteName = defined('SITE_NAME') ? (string) SITE_NAME : '365CMS';

        // SEO
        $this->set_seo(
            $this->t('seo_provider_title', $lang, 'Termin buchen') . ' – ' . $providerTitle,
            $this->t('seo_provider_description', $lang, 'Buchen Sie einen Termin bei') . ' ' . $providerTitle
        );

        $siteUrl = (string) (defined('SITE_URL') ? SITE_URL : '');
        $bookingBasePath = $this->localized_path('booking', $lang);
        $avatarUrl = $this->avatar_url($provider);
        include CMS_BOOKING_PLUGIN_DIR . 'templates/page-provider.php';
        exit;
    }

    /* ================================================================== */
    /*  Service-Buchung                                                    */
    /* ================================================================== */

    private function render_service_booking(string $providerSlug, string $serviceSlug): void
    {
        $this->send_security_headers();
        $lang = $this->detect_lang();

        $provider = CMS_Booking_Providers::instance()->get_by_slug($providerSlug);
        if (!$provider || $provider['status'] !== 'active') {
            $this->render_404();
            return;
        }

        $service = CMS_Booking_Services::instance()->get_by_slug((int) $provider['id'], $serviceSlug);
        if (!$service || $service['status'] !== 'active') {
            $this->render_404();
            return;
        }

        // Kontakt-Template aus cms-contact laden?
        $useContactForm = $this->should_use_contact_form($service, $provider);

        $csrfToken = '';
        if (class_exists('CMS\Security')) {
            $csrfToken = \CMS\Security::instance()->generateToken('booking_submit');
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION[self::FORM_STARTED_KEY] = time();
            }
        }

        // Die Seite enthält ein CSRF-Token: nicht in gemeinsamen Caches ablegen.
        self::send_private_cache_headers();

        // Verfügbare Tage
        $availDates = $this->bookable_dates($provider, $service);

        $error   = '';
        $success = '';
        $old     = [];
        $i18n    = $this->template_translations($lang);
        $providerTitle = $this->i18n_entity_value($provider, 'display_name', $lang, (string) ($provider['display_name'] ?? ''));
        $serviceTitle = $this->i18n_entity_value($service, 'title', $lang, (string) ($service['title'] ?? ''));
        $serviceDescription = $this->i18n_entity_value($service, 'description', $lang, (string) ($service['description'] ?? ''));
        $siteName = defined('SITE_NAME') ? (string) SITE_NAME : '365CMS';

        $this->set_seo(
            $serviceTitle . ' – ' . $providerTitle,
            mb_substr(trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($serviceDescription), ENT_QUOTES, 'UTF-8'))), 0, 160)
        );

        $siteUrl = (string) (defined('SITE_URL') ? SITE_URL : '');
        $bookingBasePath = $this->localized_path('booking', $lang);
        $slotsApiPath = $this->localized_path('api/booking/slots', $lang);
        include CMS_BOOKING_PLUGIN_DIR . 'templates/page-booking.php';
        exit;
    }

    private function process_booking(string $providerSlug, string $serviceSlug): void
    {
        $this->send_security_headers();
        $lang = $this->detect_lang();
        $i18n = $this->template_translations($lang);

        $provider = CMS_Booking_Providers::instance()->get_by_slug($providerSlug);
        $service  = $provider ? CMS_Booking_Services::instance()->get_by_slug((int) $provider['id'], $serviceSlug) : null;

        if (!$provider || !$service || $provider['status'] !== 'active' || $service['status'] !== 'active') {
            $this->render_404();
            return;
        }

        self::send_private_cache_headers();
        $error   = '';
        $success = '';
        $old     = $_POST;

        // CSRF
        if (!class_exists('CMS\Security') || !\CMS\Security::instance()->verifyToken($this->post_string('csrf_token'), 'booking_submit')) {
            $error = $this->t('error_security_check_failed', $lang, 'Sicherheitscheck fehlgeschlagen. Bitte versuchen Sie es erneut.');
        }

        // Honeypot
        if ($error === '' && !empty($_POST['website_url'])) {
            $error = $this->t('error_spam_detected', $lang, 'Spam erkannt.');
        }

        // Ratenbegrenzung: Offene Anfragen blockieren Zeitfenster – ohne Limit könnte ein Bot alle Slots belegen.
        if ($error === '' && !$this->booking_rate_limit_ok()) {
            $error = $this->t('error_rate_limited', $lang, 'Es wurden zu viele Buchungen in kurzer Zeit gesendet. Bitte versuchen Sie es später erneut.');
        }

        // Validierung
        if ($error === '') {
            // Längen wie in der Datenbank (E-Mail 255, Telefon 50): zu lange Werte endeten in „Fehler beim Speichern“.
            $customerName  = mb_substr(sanitize_text_field($this->post_string('customer_name')), 0, 120);
            $customerEmail = filter_var(trim($this->post_string('customer_email')), FILTER_VALIDATE_EMAIL);
            $customerPhone = mb_substr(sanitize_text_field($this->post_string('customer_phone')), 0, 50);
            $bookingDate   = sanitize_text_field($this->post_string('booking_date'));
            $startTime     = sanitize_text_field($this->post_string('start_time'));
            $notes         = mb_substr(trim(strip_tags($this->post_string('notes'))), 0, 2000);

            if ($customerName === '') {
                $error = $this->t('error_name_required', $lang, 'Bitte geben Sie Ihren Namen an.');
            } elseif (preg_match('~://|www\.|\.[a-z]{2,}/~i', $customerName) === 1) {
                // Der Name steht in der Mail an die angegebene Adresse: keine Links auf fremde Seiten verschicken.
                $error = $this->t('error_name_url', $lang, 'Bitte geben Sie Ihren Namen ohne Webadresse an.');
            } elseif (!$customerEmail) {
                $error = $this->t('error_valid_email_required', $lang, 'Bitte geben Sie eine gültige E-Mail-Adresse an.');
            } elseif (!$this->is_valid_date($bookingDate)) {
                $error = $this->t('error_valid_date_required', $lang, 'Bitte wählen Sie ein gültiges Datum.');
            } elseif ($startTime === '' || !$this->is_valid_time($startTime)) {
                $error = $this->t('error_valid_time_required', $lang, 'Bitte wählen Sie eine Uhrzeit.');
            }
        }

        if ($error === '' && $this->is_spam((string) $customerName, (string) $customerEmail, $notes)) {
            $error = $this->t('error_spam_detected', $lang, 'Spam erkannt.');
        }

        // Verfügbarkeit prüfen
        if ($error === '') {
            $durationMin = (int) $service['duration_min'];
            $bufferMin   = (int) $service['buffer_min'];

            // Vorlaufzeiten prüfen: dieselben Regeln wie für Kalender und Zeitfenster (booking_window()).
            $window         = $this->booking_window($provider);
            $advanceMinDays = $window['min_days'];
            $advanceMaxDays = $window['max_days'];
            $noticeHours    = $window['notice_hours'];

            if ($bookingDate < $window['min_date']) {
                $error = sprintf(
                    $this->t('error_advance_min_days', $lang, 'Buchungen sind frühestens %d Tag(e) im Voraus möglich.'),
                    $advanceMinDays
                );
            } elseif ($bookingDate > $window['max_date']) {
                $error = sprintf(
                    $this->t('error_advance_max_days', $lang, 'Buchungen sind maximal %d Tage im Voraus möglich.'),
                    $advanceMaxDays
                );
            }

            if ($error === '') {
                $now = $window['now'];
                $bookingStart = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $bookingDate . ' ' . $startTime, $now->getTimezone());
                if (!$bookingStart || $bookingStart <= $now) {
                    // Auch ohne Mindestvorlauf: bereits vergangene Zeitfenster des heutigen Tages nicht annehmen.
                    $error = $this->t('error_slot_unavailable', $lang, 'Der gewählte Zeitpunkt ist leider nicht mehr verfügbar.');
                } elseif ($noticeHours > 0 && $bookingStart < $now->modify('+' . $noticeHours . ' hours')) {
                    $error = sprintf(
                        $this->t('error_min_notice_hours', $lang, 'Buchungen müssen mindestens %d Stunde(n) im Voraus erfolgen.'),
                        $noticeHours
                    );
                }
            }

            // Prüfung und Anlage serialisieren: ohne Sperre konnten zwei gleichzeitige Anfragen
            // denselben Termin belegen (Prüfen und INSERT liefen ohne Transaktion/Lock).
            if ($error === '' && !$this->acquire_slot_lock((int) $provider['id'])) {
                $error = $this->t('error_slot_unavailable', $lang, 'Der gewählte Zeitpunkt ist leider nicht mehr verfügbar.');
            }
            if ($error === '') {
                CMS_Booking_Availability::instance()->refresh_provider((int) $provider['id']);
            }

            if ($error === '' && $this->is_daily_limit_reached((int) $provider['id'], (int) $service['id'], $bookingDate, $provider, $service)) {
                $error = $this->daily_limit_error($lang, $bookingDate, $provider, $service);
            }

            if ($error === '') {
                $isAvailable = CMS_Booking_Availability::instance()->is_slot_available(
                    (int) $provider['id'],
                    $bookingDate,
                    $startTime,
                    $durationMin,
                    $bufferMin,
                    (int) $service['id'],
                    max(1, (int) $service['max_bookings'])
                );

                if (!$isAvailable) {
                    $error = $this->t('error_slot_unavailable', $lang, 'Der gewählte Zeitpunkt ist leider nicht mehr verfügbar.');
                }
            }
            if ($error === '' && !$this->address_rate_limit_ok((string) $customerEmail)) {
                $error = $this->t('error_rate_limited', $lang, 'Es wurden zu viele Buchungen in kurzer Zeit gesendet. Bitte versuchen Sie es später erneut.');
            }
            if ($error !== '') {
                $this->release_slot_lock();
            }
        }

        // Buchung anlegen
        if ($error === '') {
            $endTime = $bookingStart->modify('+' . $durationMin . ' minutes')->format('H:i');

            // „Anfrage“ verlangt immer eine Freigabe, auch wenn sonst automatisch bestätigt wird.
            $bookingType = $service['booking_type'] ?? 'confirmation';
            $autoConfirm = $bookingType === 'instant'
                || ($bookingType !== 'request' && $this->get_setting('auto_confirm', '0') === '1');

            try {
                $bookingId = CMS_Booking_Bookings::instance()->create([
                    'provider_id'   => (int) $provider['id'],
                    'service_id'    => (int) $service['id'],
                    'user_id'       => $this->get_current_user_id(),
                    'customer_name'  => $customerName,
                    'customer_email' => $customerEmail,
                    'customer_phone' => $customerPhone,
                    'booking_date'   => $bookingDate,
                    'start_time'     => $startTime,
                    'end_time'       => $endTime,
                    'duration_min'   => $durationMin,
                    'location_type'  => $service['location_type'] ?? 'online',
                    'meeting_url'    => $service['meeting_url'] ?? null,
                    'price_cents'    => (int) $service['price_cents'],
                    'currency'       => $provider['currency'] ?? 'EUR',
                    'notes'          => $notes,
                    'meta'           => ['lang' => $lang],
                    'auto_confirm'   => $autoConfirm,
                ], function (): void {
                    // Vor dem Mailversand freigeben: sonst warten andere Kunden auf den Mailserver und
                    // bekommen nach 5 Sekunden „nicht mehr verfügbar“.
                    $this->release_slot_lock();
                    $this->record_booking_attempt();
                });

                if ($autoConfirm) {
                    CMS_Booking_Bookings::instance()->confirm($bookingId);
                }

                // Benachrichtigungen senden
                $booking = CMS_Booking_Bookings::instance()->get($bookingId);
                if (!$booking) {
                    throw new \RuntimeException('Booking record missing after creation.');
                }

                // Benachrichtigungen versendet CMS_Booking_Notifications über die Action `booking_created`
                // (ausgelöst in CMS_Booking_Bookings::create()).

                // Zugangs-Token für Bestätigungsseite generieren
                $accessToken = $this->generate_access_token($bookingId, $booking['ical_uid'] ?? '');

                // Weiterleitung zur Bestätigungsseite
                $confirmUrl = (defined('SITE_URL') ? SITE_URL : '') . $this->localized_path('booking/confirm/' . $bookingId, $lang)
                    . '?token=' . rawurlencode($accessToken);
                header('Location: ' . $confirmUrl, true, 303);
                exit;
            } catch (\Throwable $e) {
                $this->release_slot_lock();
                error_log('[cms-booking] Buchung konnte nicht gespeichert werden: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
                $error = $this->t('error_save_failed', $lang, 'Beim Speichern der Buchung ist ein Fehler aufgetreten.');
            }
        }

        // Bei Fehler: Formular erneut rendern
        $csrfToken = '';
        if (class_exists('CMS\Security')) {
            $csrfToken = \CMS\Security::instance()->generateToken('booking_submit');
        }
        $availDates    = $this->bookable_dates($provider, $service);
        $useContactForm = $this->should_use_contact_form($service, $provider);
        $providerTitle = $this->i18n_entity_value($provider, 'display_name', $lang, (string) ($provider['display_name'] ?? ''));
        $serviceTitle = $this->i18n_entity_value($service, 'title', $lang, (string) ($service['title'] ?? ''));
        $serviceDescription = $this->i18n_entity_value($service, 'description', $lang, (string) ($service['description'] ?? ''));
        $siteName = defined('SITE_NAME') ? (string) SITE_NAME : '365CMS';
        $this->set_seo($serviceTitle . ' – ' . $providerTitle, '');

        $siteUrl = (string) (defined('SITE_URL') ? SITE_URL : '');
        $bookingBasePath = $this->localized_path('booking', $lang);
        $slotsApiPath = $this->localized_path('api/booking/slots', $lang);
        include CMS_BOOKING_PLUGIN_DIR . 'templates/page-booking.php';
        exit;
    }

    /* ================================================================== */
    /*  Bestätigungsseite                                                  */
    /* ================================================================== */

    private function render_confirmation(int $bookingId): void
    {
        $this->send_security_headers();
        // Kundendaten: weder Browser noch Proxy dürfen die Seite zwischenspeichern.
        self::send_private_cache_headers();
        $lang = $this->detect_lang();
        $i18n = $this->template_translations($lang);

        $booking = CMS_Booking_Bookings::instance()->get($bookingId);

        // Token-basierter Zugangsschutz (DSGVO). Unbekannte Nummern bekommen dieselbe Antwort wie ein falscher
        // Token, sonst ließe sich ablesen, welche Buchungsnummern es gibt.
        $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
        $expectedToken = $booking ? $this->generate_access_token($bookingId, $booking['ical_uid'] ?? '') : '';
        if (!$booking || !$this->is_valid_access_token($bookingId, (string) ($booking['ical_uid'] ?? ''), $token)) {
            http_response_code(403);
            echo '<h1>' . htmlspecialchars($this->t('access_denied', $lang, 'Zugriff verweigert'), ENT_QUOTES, 'UTF-8') . '</h1>';
            echo '<p>' . htmlspecialchars($this->t('access_token_invalid', $lang, 'Ungültiger oder fehlender Zugangs-Token.'), ENT_QUOTES, 'UTF-8') . '</p>';
            exit;
        }

        $accessToken = $expectedToken;

        $calExport = CMS_Booking_Calendar_Export::instance();
        $googleUrl = $calExport->google_calendar_url($booking);
        $meetingUrl = CMS_Booking_Calendar_Export::visible_meeting_url($booking);
        $statusNote = $this->confirmation_status_text((string) $booking['status'], $lang);
        $cancelHours = max(0, (int) $this->get_setting('cancellation_hours', '0'));
        $cancelNote = $booking['status'] === CMS_Booking_Bookings::STATUS_CONFIRMED && $cancelHours > 0
            ? sprintf($this->t('confirmation_cancel_hint', $lang, 'Falls Sie den Termin nicht wahrnehmen können, sagen Sie bitte mindestens %d Stunde(n) vorher ab.'), $cancelHours)
            : '';

        $this->set_seo(
            $this->t('confirmation_page_title', $lang, 'Ihre Buchung'),
            $this->t('seo_confirmation_description', $lang, 'Ihre Buchung wurde erfolgreich registriert.'),
            false
        );

        $siteUrl = (string) (defined('SITE_URL') ? SITE_URL : '');
        $bookingBasePath = $this->localized_path('booking', $lang);
        include CMS_BOOKING_PLUGIN_DIR . 'templates/page-confirmation.php';
        exit;
    }

    /* ================================================================== */
    /*  ICS-Download                                                       */
    /* ================================================================== */

    private function serve_ical(int $bookingId): void
    {
        $this->send_security_headers();
        $lang = $this->detect_lang();

        $booking = CMS_Booking_Bookings::instance()->get($bookingId);

        // Token-basierter Zugangsschutz (DSGVO); gleiche Antwort für unbekannte Nummern
        $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
        if (!$booking || !$this->is_valid_access_token($bookingId, (string) ($booking['ical_uid'] ?? ''), $token)) {
            http_response_code(403);
            echo htmlspecialchars($this->t('access_denied', $lang, 'Zugriff verweigert'), ENT_QUOTES, 'UTF-8');
            exit;
        }

        CMS_Booking_Calendar_Export::instance()->serve_ics($booking);
    }

    /* ================================================================== */
    /*  Slots-API                                                          */
    /* ================================================================== */

    private function api_get_slots(int $providerId, string $date): void
    {
        $this->send_security_headers();
        $lang = $this->detect_lang();
        header('Content-Type: application/json; charset=utf-8');
        // Freie Zeiten ändern sich mit jeder Buchung.
        header('Cache-Control: no-store, max-age=0');

        if ($providerId <= 0 || !$this->is_valid_date($date)) {
            http_response_code(400);
            echo json_encode(['error' => $this->t('api_error_invalid_request', $lang, 'Ungültige Anfrage')], JSON_HEX_TAG | JSON_HEX_AMP);
            exit;
        }

        $provider = CMS_Booking_Providers::instance()->get($providerId);
        if (!$provider || ($provider['status'] ?? '') !== 'active') {
            http_response_code(404);
            echo json_encode(['error' => $this->t('api_error_provider_not_found', $lang, 'Anbieter nicht gefunden')], JSON_HEX_TAG | JSON_HEX_AMP);
            exit;
        }

        // Service-ID optional per GET
        $serviceId   = is_string($_GET['service_id'] ?? null) ? (int) $_GET['service_id'] : 0;
        $maxBookings = 1;
        $durationMin = 60;
        $bufferMin   = 15;

        if ($serviceId > 0) {
            $service = CMS_Booking_Services::instance()->get($serviceId);
            if ($service && (int) ($service['provider_id'] ?? 0) === $providerId && ($service['status'] ?? '') === 'active') {
                $durationMin = (int) $service['duration_min'];
                $bufferMin   = (int) $service['buffer_min'];
                $maxBookings = max(1, (int) $service['max_bookings']);
            } else {
                http_response_code(404);
                echo json_encode(['error' => $this->t('api_error_service_not_found', $lang, 'Leistung nicht gefunden')], JSON_HEX_TAG | JSON_HEX_AMP);
                exit;
            }
        }

        if ($serviceId > 0 && isset($service) && is_array($service)) {
            if ($this->is_daily_limit_reached($providerId, $serviceId, $date, $provider, $service)) {
                echo json_encode(['success' => true, 'slots' => []], JSON_HEX_TAG | JSON_HEX_AMP);
                exit;
            }
        }

        $slots = CMS_Booking_Availability::instance()->get_available_slots(
            $providerId,
            $date,
            $durationMin,
            $bufferMin,
            $serviceId,
            $maxBookings
        );
        $slots = $this->filter_slots_by_window($slots, $date, $this->booking_window($provider));

        echo json_encode(['success' => true, 'slots' => $slots], JSON_HEX_TAG | JSON_HEX_AMP);
        exit;
    }

    /* ================================================================== */
    /*  Helfer                                                             */
    /* ================================================================== */

    private function should_use_contact_form(array $service, array $provider): bool
    {
        if (!class_exists('CMS\PluginManager')) {
            return false;
        }
        if (!\CMS\PluginManager::instance()->isPluginActive('cms-contact')) {
            return false;
        }
        // Wenn der Service ein contact_template hat → ja
        return !empty($service['contact_template']) || !empty($provider['contact_form_id']);
    }

    private function set_seo(string $title, string $description, bool $index = true): void
    {
        if (!class_exists('CMS\Services\SEOService')) {
            return;
        }
        $base = rtrim((string) (defined('SITE_URL') ? SITE_URL : ''), '/');
        $path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
        // Bei Installation in einem Unterverzeichnis enthält SITE_URL den Pfad bereits.
        $sitePath = rtrim((string) parse_url($base, PHP_URL_PATH), '/');
        if ($sitePath !== '' && str_starts_with($path, $sitePath . '/')) {
            $path = substr($path, strlen($sitePath));
        }
        $germanPath = (string) preg_replace('#^/en(?=/)#', '', $path);
        \CMS\Services\SEOService::getInstance()->setRequestMeta([
            'title' => $title,
            'description' => $description,
            'canonical_url' => $base . $path,
            'robots_index' => $index,
            'robots_follow' => $index,
            // Ab 365CMS 4.4.0: hreflang beider Sprachfassungen; ältere Versionen übergehen den Schlüssel.
            'alternates' => ['de' => $base . $germanPath, 'en' => $base . '/en' . $germanPath],
        ]);
    }

    public static function send_private_cache_headers(): void
    {
        if (class_exists('CMS\CacheManager') && method_exists('CMS\CacheManager', 'instance')) {
            \CMS\CacheManager::instance()->sendResponseHeaders('private');
        } elseif (!headers_sent()) {
            header('Cache-Control: private, no-store, max-age=0');
        }
    }

    /** POST-Wert nur als Zeichenkette übernehmen (feld[]=x ergibt '' statt eines Fehlers). */
    private function post_string(string $key): string
    {
        return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    }

    /** Anbieterbild (lokaler Pfad oder http/https), sonst ''. */
    private function avatar_url(array $provider): string
    {
        $url = trim((string) ($provider['avatar_url'] ?? ''));
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $url;
        }

        return preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : '';
    }

    private function confirmation_status_text(string $status, string $lang): string
    {
        return match ($status) {
            CMS_Booking_Bookings::STATUS_PENDING   => $this->t('confirmation_subtitle_pending', $lang),
            CMS_Booking_Bookings::STATUS_CANCELLED => $this->t('confirmation_subtitle_cancelled', $lang),
            CMS_Booking_Bookings::STATUS_COMPLETED,
            CMS_Booking_Bookings::STATUS_NO_SHOW   => $this->t('confirmation_subtitle_past', $lang),
            default                                => $this->t('confirmation_subtitle_confirmed', $lang),
        };
    }

    /**
     * Buchbarer Zeitraum eines Anbieters in seiner Zeitzone. Kalender, Zeitfenster-API und Absenden
     * verwenden dieselben Regeln, damit kein angebotener Termin beim Absenden abgelehnt wird.
     *
     * @param array<string,mixed> $provider
     * @return array{now:\DateTimeImmutable,earliest:\DateTimeImmutable,min_date:string,max_date:string,min_days:int,max_days:int,notice_hours:int}
     */
    private function booking_window(array $provider): array
    {
        $now     = new \DateTimeImmutable('now', new \DateTimeZone($this->provider_timezone($provider)));
        $minDays = max(0, (int) $this->get_setting('booking_advance_min', '1'));
        $maxDays = max($minDays, (int) $this->get_setting('booking_advance_max', '90'));
        $notice  = max(0, (int) $this->get_setting('booking_min_notice_hours', '0'));

        return [
            'now'          => $now,
            'earliest'     => $now->modify('+' . $notice . ' hours'),
            'min_date'     => $now->modify('+' . $minDays . ' days')->format('Y-m-d'),
            'max_date'     => $now->modify('+' . $maxDays . ' days')->format('Y-m-d'),
            'min_days'     => $minDays,
            'max_days'     => $maxDays,
            'notice_hours' => $notice,
        ];
    }

    /**
     * @param array<int,string> $slots
     * @param array<string,mixed> $window Ergebnis von booking_window()
     * @return list<string>
     */
    private function filter_slots_by_window(array $slots, string $date, array $window): array
    {
        if ($date < $window['min_date'] || $date > $window['max_date']) {
            return [];
        }
        $earliestDate = $window['earliest']->format('Y-m-d');
        if ($date > $earliestDate) {
            return array_values($slots);
        }
        $timezone = $window['now']->getTimezone();

        return array_values(array_filter($slots, static function (string $slot) use ($date, $timezone, $window): bool {
            $start = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $slot, $timezone);

            return $start !== false && $start > $window['now'] && $start >= $window['earliest'];
        }));
    }

    /**
     * Tage mit mindestens einem wirklich buchbaren Zeitfenster.
     *
     * @param array<string,mixed> $provider
     * @param array<string,mixed> $service
     * @return array<int,string>
     */
    private function bookable_dates(array $provider, array $service): array
    {
        $window       = $this->booking_window($provider);
        $availability = CMS_Booking_Availability::instance();
        $providerId   = (int) $provider['id'];
        $duration     = (int) $service['duration_min'];
        $buffer       = (int) $service['buffer_min'];
        $serviceId    = (int) $service['id'];
        $maxBookings  = max(1, (int) $service['max_bookings']);

        $dates = [];
        foreach ($availability->get_available_dates($providerId, $duration, $window['max_days'] + 1, $buffer, $serviceId, $maxBookings) as $date) {
            $slots = $availability->get_available_slots($providerId, $date, $duration, $buffer, $serviceId, $maxBookings);
            if ($this->filter_slots_by_window($slots, $date, $window) !== []) {
                $dates[] = $date;
            }
        }

        return $this->filter_dates_by_daily_limits($dates, $provider, $service);
    }

    private function render_404(): void
    {
        $this->send_security_headers();
        $lang = $this->detect_lang();
        http_response_code(404);
        if (class_exists('CMS\ThemeManager')) {
            \CMS\ThemeManager::instance()->render('404');
        } else {
            echo '<h1>404 – ' . htmlspecialchars($this->t('not_found', $lang, 'Nicht gefunden'), ENT_QUOTES, 'UTF-8') . '</h1>';
        }
        exit;
    }

    private function get_current_user_id(): ?int
    {
        // 4.0.0: Auth::getUser() existiert nicht mehr – der angemeldete Benutzer ist ein Objekt (currentUser()).
        if (class_exists('CMS\\Auth') && \CMS\Auth::isLoggedIn()) {
            $user = \CMS\Auth::instance()->currentUser();
            $id = is_object($user) ? (int) ($user->id ?? 0) : 0;
            return $id > 0 ? $id : null;
        }
        return null;
    }

    /**
     * Generiert einen nicht-erratbaren Zugangs-Token für eine Buchung.
     */
    private function generate_access_token(int $bookingId, string $icalUid): string
    {
        // 365CMS 4.0.0 stellt AUTH_KEY/SECURE_AUTH_KEY aus der Installation bereit; CMS_SECRET_KEY bleibt für ältere Setups.
        $secret = '';
        foreach (['SECURE_AUTH_KEY', 'AUTH_KEY', 'CMS_SECRET_KEY'] as $constant) {
            if (defined($constant) && is_string(constant($constant)) && strlen((string) constant($constant)) >= 32
                && !str_starts_with((string) constant($constant), 'REPLACE_VIA_INSTALLER')) {
                $secret = (string) constant($constant);
                break;
            }
        }
        if ($secret === '') {
            // Fallback: die zufällige iCal-UID (128 Bit) macht den Token auch ohne Schlüssel unvorhersagbar.
            $secret = hash('sha256', (defined('ABSPATH') ? (string) ABSPATH : __DIR__) . '|' . (defined('SITE_URL') ? (string) SITE_URL : ''));
        }

        return hash_hmac('sha256', $bookingId . ':' . $icalUid, $secret);
    }

    /** Prüft den Zugangs-Token der Bestätigungsseite und der Kalenderdatei. */
    private function is_valid_access_token(int $bookingId, string $icalUid, string $token): bool
    {
        if ($token === '' || $icalUid === '') {
            return false;
        }

        return hash_equals($this->generate_access_token($bookingId, $icalUid), $token);
    }

    private string $slotLockName = '';

    /** Datenbank-Sperre je Anbieter für Verfügbarkeitsprüfung + Anlage (höchstens 5 s warten). */
    private function acquire_slot_lock(int $providerId): bool
    {
        try {
            $db = \CMS\Database::instance();
            $name = 'cms_booking_' . hash('crc32b', (string) $db->getPrefix()) . '_' . $providerId;
            $stmt = $db->getPdo()->prepare('SELECT GET_LOCK(?, 5)');
            $stmt->execute([$name]);
            if ((int) $stmt->fetchColumn() !== 1) {
                return false;
            }
            $this->slotLockName = $name;

            return true;
        } catch (\Throwable) {
            // Ohne Sperrfunktion (z. B. anderer DB-Treiber) wie bisher fortfahren.
            return true;
        }
    }

    private function release_slot_lock(): void
    {
        if ($this->slotLockName === '') {
            return;
        }
        try {
            $stmt = \CMS\Database::instance()->getPdo()->prepare('SELECT RELEASE_LOCK(?)');
            $stmt->execute([$this->slotLockName]);
        } catch (\Throwable) {
            // Die Sperre endet spätestens mit der Verbindung.
        }
        $this->slotLockName = '';
    }

    /** Kalenderdatum exakt prüfen (2026-02-31 wird nicht zum 3. März). */
    private function is_valid_date(string $date): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function is_valid_time(string $time): bool
    {
        if (!preg_match('/^(\d{2}):(\d{2})$/', $time, $matches)) {
            return false;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];

        return $hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59;
    }

    /** Höchstens RATE_LIMIT_MAX Buchungsversuche (Sitzung) bzw. Buchungen (IP) je RATE_LIMIT_WINDOW Sekunden. */
    private function booking_rate_limit_ok(): bool
    {
        if (!class_exists('CMS\\Security')) {
            return true;
        }
        try {
            if (!\CMS\Security::checkRateLimit(self::RATE_LIMIT_ACTION, self::RATE_LIMIT_MAX, self::RATE_LIMIT_WINDOW)) {
                return false;
            }
            $ip = $this->client_ip();
            if (filter_var($ip, FILTER_VALIDATE_IP) && method_exists(\CMS\Security::class, 'checkDbRateLimit')) {
                return \CMS\Security::checkDbRateLimit($ip, self::RATE_LIMIT_ACTION, self::RATE_LIMIT_MAX, self::RATE_LIMIT_WINDOW);
            }
        } catch (\Throwable) {
            // Die Ratenbegrenzung darf die Buchung nicht unbenutzbar machen.
        }

        return true;
    }

    /** Core-Antispam (Sperrliste, Linkanzahl, Mindestzeit …), greift nur, wenn er im Core aktiviert ist. */
    private function is_spam(string $name, string $email, string $notes): bool
    {
        if (!class_exists('CMS\\Services\\AntispamService')) {
            return false;
        }
        try {
            $result = \CMS\Services\AntispamService::getInstance()->evaluate([
                'honeypot_value' => '',
                'started_at' => (int) ($_SESSION[self::FORM_STARTED_KEY] ?? 0),
                'content' => $notes,
                'email' => $email,
                'author_name' => $name,
                'ip_address' => $this->client_ip(),
                'user_agent' => (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
                'source' => 'cms-booking',
            ]);

            return !empty($result['rejected']);
        } catch (\Throwable $e) {
            error_log('[cms-booking] Spamprüfung nicht möglich: ' . $e->getMessage());

            return false;
        }
    }

    /** Höchstens ADDRESS_LIMIT_MAX Buchungen je E-Mail-Adresse und Stunde: niemand soll über das Formular Mails an Fremde häufen. */
    private function address_rate_limit_ok(string $email): bool
    {
        try {
            return !method_exists(\CMS\Security::class, 'consumeDbIdentifierRateLimit')
                || \CMS\Security::consumeDbIdentifierRateLimit(mb_strtolower($email), 'booking_address', self::ADDRESS_LIMIT_MAX, 3600);
        } catch (\Throwable) {
            return true;
        }
    }

    private function record_booking_attempt(): void
    {
        try {
            $ip = $this->client_ip();
            if (filter_var($ip, FILTER_VALIDATE_IP) && class_exists('CMS\\Security') && method_exists(\CMS\Security::class, 'recordDbRateLimitAttempt')) {
                \CMS\Security::recordDbRateLimitAttempt($ip, self::RATE_LIMIT_ACTION);
            }
        } catch (\Throwable) {
        }
    }

    private function client_ip(): string
    {
        if (class_exists('CMS\\Security') && method_exists(\CMS\Security::class, 'getClientIp')) {
            try {
                return (string) \CMS\Security::getClientIp();
            } catch (\Throwable) {
            }
        }

        return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }

    private function send_security_headers(): void
    {
        if (headers_sent()) {
            return;
        }

        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
    }

    private function detect_lang(): string
    {
        if (function_exists('cms_plugin_public_language')) {
            return cms_plugin_public_language();
        }

        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if (preg_match('#^/en(?:/|$)#', $path) === 1) {
            return 'en';
        }

        return 'de';
    }

    private function localized_path(string $path, string $lang): string
    {
        if (function_exists('cms_plugin_public_localized_path')) {
            return cms_plugin_public_localized_path($path, $lang);
        }

        $normalized = trim($path, '/');
        if ($lang === 'en') {
            return '/en/' . $normalized;
        }

        return '/' . $normalized;
    }

    private function t(string $key, string $lang, string $fallback = ''): string
    {
        $messages = $this->public_messages();
        if (!isset($messages[$key])) {
            return $fallback !== '' ? $fallback : $key;
        }

        if (function_exists('cms_plugin_public_i18n_value')) {
            return cms_plugin_public_i18n_value($messages[$key], 'text', $lang, $fallback !== '' ? $fallback : (string) ($messages[$key]['text'] ?? ''));
        }

        if ($lang === 'en' && !empty($messages[$key]['text_en'])) {
            return (string) $messages[$key]['text_en'];
        }

        return (string) ($messages[$key]['text'] ?? ($fallback !== '' ? $fallback : $key));
    }

    /**
     * @return array<string,array<string,string>>
     */
    private function public_messages(): array
    {
        return [
            'seo_provider_title' => ['text' => 'Termin buchen', 'text_en' => 'Book appointment'],
            'seo_provider_description' => ['text' => 'Buchen Sie einen Termin bei', 'text_en' => 'Book an appointment with'],
            'seo_confirmation_description' => ['text' => 'Ihre Buchung wurde erfolgreich registriert.', 'text_en' => 'Your booking was successfully registered.'],
            'error_security_check_failed' => ['text' => 'Sicherheitscheck fehlgeschlagen. Bitte versuchen Sie es erneut.', 'text_en' => 'Security check failed. Please try again.'],
            'error_spam_detected' => ['text' => 'Spam erkannt.', 'text_en' => 'Spam detected.'],
            'error_rate_limited' => ['text' => 'Es wurden zu viele Buchungen in kurzer Zeit gesendet. Bitte versuchen Sie es später erneut.', 'text_en' => 'Too many bookings were submitted in a short time. Please try again later.'],
            'error_name_required' => ['text' => 'Bitte geben Sie Ihren Namen an.', 'text_en' => 'Please provide your name.'],
            'error_name_url' => ['text' => 'Bitte geben Sie Ihren Namen ohne Webadresse an.', 'text_en' => 'Please enter your name without a web address.'],
            'timezone_note' => ['text' => 'Alle Zeiten in der Zeitzone %s.', 'text_en' => 'All times are in the %s time zone.'],
            'calendar_prev' => ['text' => 'Vorheriger Monat', 'text_en' => 'Previous month'],
            'calendar_next' => ['text' => 'Nächster Monat', 'text_en' => 'Next month'],
            'error_valid_email_required' => ['text' => 'Bitte geben Sie eine gültige E-Mail-Adresse an.', 'text_en' => 'Please provide a valid email address.'],
            'error_valid_date_required' => ['text' => 'Bitte wählen Sie ein gültiges Datum.', 'text_en' => 'Please select a valid date.'],
            'error_valid_time_required' => ['text' => 'Bitte wählen Sie eine Uhrzeit.', 'text_en' => 'Please select a time.'],
            'error_advance_min_days' => ['text' => 'Buchungen sind frühestens %d Tag(e) im Voraus möglich.', 'text_en' => 'Bookings are possible at least %d day(s) in advance.'],
            'error_advance_max_days' => ['text' => 'Buchungen sind maximal %d Tage im Voraus möglich.', 'text_en' => 'Bookings are possible up to %d days in advance.'],
            'error_min_notice_hours' => ['text' => 'Buchungen müssen mindestens %d Stunde(n) im Voraus erfolgen.', 'text_en' => 'Bookings must be made at least %d hour(s) in advance.'],
            'error_slot_unavailable' => ['text' => 'Der gewählte Zeitpunkt ist leider nicht mehr verfügbar.', 'text_en' => 'The selected time is no longer available.'],
            'error_save_failed' => ['text' => 'Beim Speichern der Buchung ist ein Fehler aufgetreten.', 'text_en' => 'An error occurred while saving the booking.'],
            'error_daily_limit_global' => ['text' => 'Für diesen Tag ist das Tageslimit erreicht.', 'text_en' => 'The daily booking limit is reached for this day.'],
            'error_daily_limit_provider' => ['text' => 'Für diesen Anbieter ist das Tageslimit erreicht.', 'text_en' => 'The provider daily limit is reached for this day.'],
            'error_daily_limit_service' => ['text' => 'Für diese Leistung ist das Tageslimit erreicht.', 'text_en' => 'The service daily limit is reached for this day.'],
            'access_denied' => ['text' => 'Zugriff verweigert', 'text_en' => 'Access denied'],
            'access_token_invalid' => ['text' => 'Ungültiger oder fehlender Zugangs-Token.', 'text_en' => 'Invalid or missing access token.'],
            'error_booking_not_found' => ['text' => 'Buchung nicht gefunden.', 'text_en' => 'Booking not found.'],
            'api_error_invalid_request' => ['text' => 'Ungültige Anfrage', 'text_en' => 'Invalid request'],
            'api_error_provider_not_found' => ['text' => 'Anbieter nicht gefunden', 'text_en' => 'Provider not found'],
            'api_error_service_not_found' => ['text' => 'Leistung nicht gefunden', 'text_en' => 'Service not found'],
            'not_found' => ['text' => 'Nicht gefunden', 'text_en' => 'Not found'],
            'location_online' => ['text' => 'Online', 'text_en' => 'Online'],
            'location_onsite' => ['text' => 'Vor Ort', 'text_en' => 'On-site'],
            'location_hybrid' => ['text' => 'Hybrid', 'text_en' => 'Hybrid'],
            'location_online_appointment' => ['text' => 'Online-Termin', 'text_en' => 'Online meeting'],
            'location_online_or_onsite' => ['text' => 'Online oder vor Ort', 'text_en' => 'Online or on-site'],
            'location_online_slash_onsite' => ['text' => 'Online / Vor Ort', 'text_en' => 'Online / On-site'],
            'pricing_free' => ['text' => 'Kostenlos', 'text_en' => 'Free'],
            'time_o_clock' => ['text' => 'Uhr', 'text_en' => 'o\'clock'],
            'duration_minutes' => ['text' => 'Min.', 'text_en' => 'min'],
            'js_loading_slots' => ['text' => 'Zeitfenster werden geladen…', 'text_en' => 'Loading time slots...'],
            'js_no_slots' => ['text' => 'Keine freien Zeiten an diesem Tag.', 'text_en' => 'No free slots on this day.'],
            'js_slot_load_error' => ['text' => 'Fehler beim Laden der Zeitfenster.', 'text_en' => 'Error loading time slots.'],
            'js_choose_date_first' => ['text' => 'Bitte zuerst ein Datum wählen.', 'text_en' => 'Please select a date first.'],
            'js_summary_at' => ['text' => 'um', 'text_en' => 'at'],
            'month_01' => ['text' => 'Januar', 'text_en' => 'January'],
            'month_02' => ['text' => 'Februar', 'text_en' => 'February'],
            'month_03' => ['text' => 'März', 'text_en' => 'March'],
            'month_04' => ['text' => 'April', 'text_en' => 'April'],
            'month_05' => ['text' => 'Mai', 'text_en' => 'May'],
            'month_06' => ['text' => 'Juni', 'text_en' => 'June'],
            'month_07' => ['text' => 'Juli', 'text_en' => 'July'],
            'month_08' => ['text' => 'August', 'text_en' => 'August'],
            'month_09' => ['text' => 'September', 'text_en' => 'September'],
            'month_10' => ['text' => 'Oktober', 'text_en' => 'October'],
            'month_11' => ['text' => 'November', 'text_en' => 'November'],
            'month_12' => ['text' => 'Dezember', 'text_en' => 'December'],
            'weekday_mon_short' => ['text' => 'Mo', 'text_en' => 'Mon'],
            'weekday_tue_short' => ['text' => 'Di', 'text_en' => 'Tue'],
            'weekday_wed_short' => ['text' => 'Mi', 'text_en' => 'Wed'],
            'weekday_thu_short' => ['text' => 'Do', 'text_en' => 'Thu'],
            'weekday_fri_short' => ['text' => 'Fr', 'text_en' => 'Fri'],
            'weekday_sat_short' => ['text' => 'Sa', 'text_en' => 'Sat'],
            'weekday_sun_short' => ['text' => 'So', 'text_en' => 'Sun'],
            'weekday_0' => ['text' => 'Sonntag', 'text_en' => 'Sunday'],
            'weekday_1' => ['text' => 'Montag', 'text_en' => 'Monday'],
            'weekday_2' => ['text' => 'Dienstag', 'text_en' => 'Tuesday'],
            'weekday_3' => ['text' => 'Mittwoch', 'text_en' => 'Wednesday'],
            'weekday_4' => ['text' => 'Donnerstag', 'text_en' => 'Thursday'],
            'weekday_5' => ['text' => 'Freitag', 'text_en' => 'Friday'],
            'weekday_6' => ['text' => 'Samstag', 'text_en' => 'Saturday'],
            'provider_empty_title' => ['text' => 'Aktuell keine Terminart verfügbar', 'text_en' => 'Currently no appointment type available'],
            'provider_empty_text' => ['text' => 'Bitte versuchen Sie es später erneut.', 'text_en' => 'Please try again later.'],
            'provider_services_aria' => ['text' => 'Buchbare Leistungen', 'text_en' => 'Bookable services'],
            'provider_cta_book_now' => ['text' => 'Jetzt buchen →', 'text_en' => 'Book now →'],
            'booking_choose_date' => ['text' => 'Datum wählen', 'text_en' => 'Choose date'],
            'booking_choose_time' => ['text' => 'Uhrzeit wählen', 'text_en' => 'Choose time'],
            'booking_your_details' => ['text' => 'Ihre Daten', 'text_en' => 'Your details'],
            'booking_duration_label' => ['text' => 'Dauer', 'text_en' => 'Duration'],
            'booking_price_label' => ['text' => 'Preis', 'text_en' => 'Price'],
            'booking_phone_label' => ['text' => 'Telefon', 'text_en' => 'Phone'],
            'booking_notes_label' => ['text' => 'Nachricht / Anmerkungen', 'text_en' => 'Message / Notes'],
            'booking_placeholder_name' => ['text' => 'Max Mustermann', 'text_en' => 'John Doe'],
            'booking_placeholder_email' => ['text' => 'max@muster.de', 'text_en' => 'john@example.com'],
            'booking_placeholder_notes' => ['text' => 'Haben Sie besondere Wünsche?', 'text_en' => 'Do you have special requests?'],
            'booking_submit' => ['text' => 'Verbindlich buchen', 'text_en' => 'Confirm booking'],
            'confirmation_page_title' => ['text' => 'Ihre Buchung', 'text_en' => 'Your booking'],
            'confirmation_headline_cancelled' => ['text' => 'Diese Buchung wurde storniert', 'text_en' => 'This booking was cancelled'],
            'confirmation_subtitle_cancelled' => ['text' => 'Der Termin findet nicht statt.', 'text_en' => 'The appointment will not take place.'],
            'confirmation_subtitle_past' => ['text' => 'Dieser Termin ist abgeschlossen.', 'text_en' => 'This appointment is closed.'],
            'confirmation_cancel_hint' => ['text' => 'Falls Sie den Termin nicht wahrnehmen können, sagen Sie bitte mindestens %d Stunde(n) vorher ab.', 'text_en' => 'If you cannot attend, please cancel at least %d hour(s) in advance.'],
            'confirmation_thank_you' => ['text' => 'Vielen Dank für Ihre Buchung!', 'text_en' => 'Thank you for your booking!'],
            'confirmation_subtitle_confirmed' => ['text' => 'Ihr Termin wurde bestätigt.', 'text_en' => 'Your appointment has been confirmed.'],
            'confirmation_subtitle_pending' => ['text' => 'Ihre Buchung ist eingegangen und wird in Kürze bestätigt.', 'text_en' => 'Your booking was received and will be confirmed shortly.'],
            'confirmation_booking_no' => ['text' => 'Buchungs-Nr.', 'text_en' => 'Booking no.'],
            'confirmation_service' => ['text' => 'Leistung', 'text_en' => 'Service'],
            'confirmation_provider' => ['text' => 'Anbieter', 'text_en' => 'Provider'],
            'confirmation_date' => ['text' => 'Datum', 'text_en' => 'Date'],
            'confirmation_time' => ['text' => 'Uhrzeit', 'text_en' => 'Time'],
            'confirmation_location' => ['text' => 'Ort', 'text_en' => 'Location'],
            'confirmation_price' => ['text' => 'Preis', 'text_en' => 'Price'],
            'confirmation_add_to_calendar' => ['text' => 'Zum Kalender hinzufügen:', 'text_en' => 'Add to calendar:'],
            'confirmation_google_calendar' => ['text' => 'Google Kalender', 'text_en' => 'Google Calendar'],
            'confirmation_pending_notice' => ['text' => 'Sie erhalten eine E-Mail, sobald Ihre Buchung bestätigt wurde.', 'text_en' => 'You will receive an email once your booking has been confirmed.'],
            'confirmation_sent_prefix' => ['text' => 'Nachrichten zu dieser Buchung gehen an', 'text_en' => 'Messages about this booking are sent to'],
            'confirmation_back_home' => ['text' => '← Zur Startseite', 'text_en' => '← Back to homepage'],
            'confirmation_open_meeting_link' => ['text' => 'Meeting-Link öffnen ↗', 'text_en' => 'Open meeting link ↗'],
        ];
    }

    /**
     * @return array<string,string|array<int,string>>
     */
    private function template_translations(string $lang): array
    {
        return [
            'lang' => $lang,
            'bookingBasePath' => $this->localized_path('booking', $lang),
            'slotsApiPath' => $this->localized_path('api/booking/slots', $lang),
            'locationOnline' => $this->t('location_online', $lang, 'Online'),
            'locationOnsite' => $this->t('location_onsite', $lang, 'Vor Ort'),
            'locationHybrid' => $this->t('location_hybrid', $lang, 'Hybrid'),
            'locationOnlineAppointment' => $this->t('location_online_appointment', $lang, 'Online-Termin'),
            'locationOnlineOrOnsite' => $this->t('location_online_or_onsite', $lang, 'Online oder vor Ort'),
            'locationOnlineSlashOnsite' => $this->t('location_online_slash_onsite', $lang, 'Online / Vor Ort'),
            'freeLabel' => $this->t('pricing_free', $lang, 'Kostenlos'),
            'timezoneNote' => $this->t('timezone_note', $lang, 'Alle Zeiten in der Zeitzone %s.'),
            'jsCalendarPrev' => $this->t('calendar_prev', $lang, 'Vorheriger Monat'),
            'jsCalendarNext' => $this->t('calendar_next', $lang, 'Nächster Monat'),
            'clockLabel' => $this->t('time_o_clock', $lang, 'Uhr'),
            'minutesShort' => $this->t('duration_minutes', $lang, 'Min.'),
            'jsLoadingSlots' => $this->t('js_loading_slots', $lang, 'Zeitfenster werden geladen…'),
            'jsNoSlots' => $this->t('js_no_slots', $lang, 'Keine freien Zeiten an diesem Tag.'),
            'jsSlotLoadError' => $this->t('js_slot_load_error', $lang, 'Fehler beim Laden der Zeitfenster.'),
            'jsChooseDateFirst' => $this->t('js_choose_date_first', $lang, 'Bitte zuerst ein Datum wählen.'),
            'jsSummaryAt' => $this->t('js_summary_at', $lang, 'um'),
            'providerEmptyTitle' => $this->t('provider_empty_title', $lang, 'Aktuell keine Terminart verfügbar'),
            'providerEmptyText' => $this->t('provider_empty_text', $lang, 'Bitte versuchen Sie es später erneut.'),
            'providerServicesAria' => $this->t('provider_services_aria', $lang, 'Buchbare Leistungen'),
            'providerCtaBookNow' => $this->t('provider_cta_book_now', $lang, 'Jetzt buchen →'),
            'bookingChooseDate' => $this->t('booking_choose_date', $lang, 'Datum wählen'),
            'bookingChooseTime' => $this->t('booking_choose_time', $lang, 'Uhrzeit wählen'),
            'bookingYourDetails' => $this->t('booking_your_details', $lang, 'Ihre Daten'),
            'bookingDurationLabel' => $this->t('booking_duration_label', $lang, 'Dauer'),
            'bookingPriceLabel' => $this->t('booking_price_label', $lang, 'Preis'),
            'bookingPhoneLabel' => $this->t('booking_phone_label', $lang, 'Telefon'),
            'bookingNotesLabel' => $this->t('booking_notes_label', $lang, 'Nachricht / Anmerkungen'),
            'bookingPlaceholderName' => $this->t('booking_placeholder_name', $lang, 'Max Mustermann'),
            'bookingPlaceholderEmail' => $this->t('booking_placeholder_email', $lang, 'max@muster.de'),
            'bookingPlaceholderNotes' => $this->t('booking_placeholder_notes', $lang, 'Haben Sie besondere Wünsche?'),
            'bookingSubmit' => $this->t('booking_submit', $lang, 'Verbindlich buchen'),
            'confirmationPageTitle' => $this->t('confirmation_page_title', $lang),
            'confirmationHeadlineCancelled' => $this->t('confirmation_headline_cancelled', $lang),
            'confirmationThankYou' => $this->t('confirmation_thank_you', $lang, 'Vielen Dank für Ihre Buchung!'),
            'confirmationBookingNo' => $this->t('confirmation_booking_no', $lang, 'Buchungs-Nr.'),
            'confirmationService' => $this->t('confirmation_service', $lang, 'Leistung'),
            'confirmationProvider' => $this->t('confirmation_provider', $lang, 'Anbieter'),
            'confirmationDate' => $this->t('confirmation_date', $lang, 'Datum'),
            'confirmationTime' => $this->t('confirmation_time', $lang, 'Uhrzeit'),
            'confirmationLocation' => $this->t('confirmation_location', $lang, 'Ort'),
            'confirmationPrice' => $this->t('confirmation_price', $lang, 'Preis'),
            'confirmationAddToCalendar' => $this->t('confirmation_add_to_calendar', $lang, 'Zum Kalender hinzufügen:'),
            'confirmationGoogleCalendar' => $this->t('confirmation_google_calendar', $lang, 'Google Kalender'),
            'confirmationPendingNotice' => $this->t('confirmation_pending_notice', $lang, 'Sie erhalten eine E-Mail, sobald Ihre Buchung bestätigt wurde.'),
            'confirmationSentPrefix' => $this->t('confirmation_sent_prefix', $lang),
            'confirmationBackHome' => $this->t('confirmation_back_home', $lang, '← Zur Startseite'),
            'confirmationOpenMeetingLink' => $this->t('confirmation_open_meeting_link', $lang, 'Meeting-Link öffnen ↗'),
            'monthNames' => [
                $this->t('month_01', $lang, 'Januar'),
                $this->t('month_02', $lang, 'Februar'),
                $this->t('month_03', $lang, 'März'),
                $this->t('month_04', $lang, 'April'),
                $this->t('month_05', $lang, 'Mai'),
                $this->t('month_06', $lang, 'Juni'),
                $this->t('month_07', $lang, 'Juli'),
                $this->t('month_08', $lang, 'August'),
                $this->t('month_09', $lang, 'September'),
                $this->t('month_10', $lang, 'Oktober'),
                $this->t('month_11', $lang, 'November'),
                $this->t('month_12', $lang, 'Dezember'),
            ],
            'dayLabels' => [
                $this->t('weekday_mon_short', $lang, 'Mo'),
                $this->t('weekday_tue_short', $lang, 'Di'),
                $this->t('weekday_wed_short', $lang, 'Mi'),
                $this->t('weekday_thu_short', $lang, 'Do'),
                $this->t('weekday_fri_short', $lang, 'Fr'),
                $this->t('weekday_sat_short', $lang, 'Sa'),
                $this->t('weekday_sun_short', $lang, 'So'),
            ],
            'weekdayNames' => [
                $this->t('weekday_0', $lang, 'Sonntag'),
                $this->t('weekday_1', $lang, 'Montag'),
                $this->t('weekday_2', $lang, 'Dienstag'),
                $this->t('weekday_3', $lang, 'Mittwoch'),
                $this->t('weekday_4', $lang, 'Donnerstag'),
                $this->t('weekday_5', $lang, 'Freitag'),
                $this->t('weekday_6', $lang, 'Samstag'),
            ],
        ];
    }

    /**
     * @param array<string,mixed> $values
     */
    private function i18n_entity_value(array $values, string $key, string $lang, string $fallback = ''): string
    {
        if (function_exists('cms_plugin_public_i18n_value')) {
            return cms_plugin_public_i18n_value($values, $key, $lang, $fallback);
        }

        if ($lang === 'en' && isset($values[$key . '_en']) && $values[$key . '_en'] !== '') {
            return (string) $values[$key . '_en'];
        }

        if (isset($values[$key]) && $values[$key] !== '') {
            return (string) $values[$key];
        }

        return $fallback;
    }

    /**
     * @param array<string,mixed> $provider
     */
    private function provider_timezone(array $provider): string
    {
        return CMS_Booking_Providers::resolve_timezone((string) ($provider['timezone'] ?? ''));
    }

    /**
     * @param array<string,mixed> $provider
     * @param array<string,mixed> $service
     */
    private function is_daily_limit_reached(int $providerId, int $serviceId, string $date, array $provider, array $service): bool
    {
        $globalLimit = max(0, (int) $this->get_setting('booking_daily_limit', '0'));
        $providerLimit = $this->json_int_setting($provider['settings_json'] ?? null, 'daily_booking_limit');
        $serviceLimit = $this->json_int_setting($service['settings_json'] ?? null, 'daily_booking_limit');

        if ($globalLimit > 0) {
            $providerCount = CMS_Booking_Bookings::instance()->count_active_for_date($providerId, $date);
            if ($providerCount >= $globalLimit) {
                return true;
            }
        }

        if ($providerLimit > 0) {
            $providerCount = CMS_Booking_Bookings::instance()->count_active_for_date($providerId, $date);
            if ($providerCount >= $providerLimit) {
                return true;
            }
        }

        if ($serviceLimit > 0) {
            $serviceCount = CMS_Booking_Bookings::instance()->count_active_for_date($providerId, $date, $serviceId);
            if ($serviceCount >= $serviceLimit) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string,mixed> $provider
     * @param array<string,mixed> $service
     */
    private function daily_limit_error(string $lang, string $date, array $provider, array $service): string
    {
        $providerId = (int) ($provider['id'] ?? 0);
        $serviceId = (int) ($service['id'] ?? 0);

        if ($date !== '' && $serviceId > 0) {
            $serviceLimit = $this->json_int_setting($service['settings_json'] ?? null, 'daily_booking_limit');
            if ($serviceLimit > 0) {
                $serviceCount = CMS_Booking_Bookings::instance()->count_active_for_date($providerId, $date, $serviceId);
                if ($serviceCount >= $serviceLimit) {
                    return $this->t('error_daily_limit_service', $lang, 'Für diese Leistung ist das Tageslimit erreicht.');
                }
            }
        }

        if ($date !== '' && $providerId > 0) {
            $providerLimit = $this->json_int_setting($provider['settings_json'] ?? null, 'daily_booking_limit');
            if ($providerLimit > 0) {
                $providerCount = CMS_Booking_Bookings::instance()->count_active_for_date($providerId, $date);
                if ($providerCount >= $providerLimit) {
                    return $this->t('error_daily_limit_provider', $lang, 'Für diesen Anbieter ist das Tageslimit erreicht.');
                }
            }
        }

        return $this->t('error_daily_limit_global', $lang, 'Für diesen Tag ist das Tageslimit erreicht.');
    }

    /**
     * @param array<int,string> $dates
     * @param array<string,mixed> $provider
     * @param array<string,mixed> $service
     * @return array<int,string>
     */
    private function filter_dates_by_daily_limits(array $dates, array $provider, array $service): array
    {
        $providerId = (int) ($provider['id'] ?? 0);
        $serviceId = (int) ($service['id'] ?? 0);
        if ($providerId <= 0 || $serviceId <= 0 || empty($dates)) {
            return $dates;
        }

        CMS_Booking_Bookings::instance()->prime_active_counts($providerId, (string) min($dates), (string) max($dates));
        $filtered = [];
        foreach ($dates as $date) {
            if (!$this->is_daily_limit_reached($providerId, $serviceId, (string) $date, $provider, $service)) {
                $filtered[] = (string) $date;
            }
        }

        return $filtered;
    }

    private function json_int_setting(mixed $jsonValue, string $key): int
    {
        if (!is_string($jsonValue) || trim($jsonValue) === '') {
            return 0;
        }

        $decoded = json_decode($jsonValue, true);
        if (!is_array($decoded) || !array_key_exists($key, $decoded)) {
            return 0;
        }

        return max(0, (int) $decoded[$key]);
    }

    /**
     * Liest einen Booking-Setting-Wert aus der DB.
     */
    private function get_setting(string $key, string $default = ''): string
    {
        // Gemeinsamer Request-Cache des Installers (bisher eine zweite, identische Abfrage je Seite).
        return (string) (CMS_Booking_Installer::read_settings()[$key] ?? $default);
    }
}
