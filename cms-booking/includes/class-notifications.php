<?php
/**
 * CMS Booking – E-Mail-Benachrichtigungen
 *
 * @package CMS_Booking
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_Booking_Notifications
{
    private static ?self $instance = null;

    /** Letzter Versand scheiterte vorübergehend (Klassifizierung des Core-MailService). */
    private bool $lastFailureRetryable = false;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        if (class_exists('CMS\Hooks')) {
            \CMS\Hooks::addAction('booking_created',          [$this, 'on_booking_created'],    10);
            \CMS\Hooks::addAction('booking_status_confirmed', [$this, 'on_booking_confirmed'],  10);
            \CMS\Hooks::addAction('booking_status_cancelled', [$this, 'on_booking_cancelled'],  10);
        }
    }

    /* ================================================================== */
    /*  Hook-Callbacks                                                     */
    /* ================================================================== */

    /** @param array<string,mixed> $fields Felder der Buchung; `auto_confirm` => true: Bestätigung folgt direkt. */
    public function on_booking_created(int $bookingId, array $fields = []): void
    {
        $booking = CMS_Booking_Bookings::instance()->get($bookingId);
        if (!$booking) {
            return;
        }

        $autoConfirm = !empty($fields['auto_confirm']);

        // Eingangsbestätigung an den Kunden. Bei sofort bestätigten Terminen folgt unmittelbar die
        // Bestätigung (booking_status_confirmed); zwei Mails mit widersprüchlichem Inhalt entfallen.
        if (!$autoConfirm) {
            $this->send_customer_confirmation($booking);
        }

        // Provider-Benachrichtigung
        $this->send_provider_notification($booking, $autoConfirm);

        // Admin-Info
        $this->send_admin_notification($booking);
    }

    public function on_booking_confirmed(int $bookingId): void
    {
        $booking = CMS_Booking_Bookings::instance()->get($bookingId);
        if (!$booking) {
            return;
        }
        $this->send_customer_status_update($booking, 'bestätigt');
    }

    public function on_booking_cancelled(int $bookingId): void
    {
        $booking = CMS_Booking_Bookings::instance()->get($bookingId);
        if (!$booking) {
            return;
        }
        $this->send_customer_status_update($booking, 'storniert');
        $this->send_provider_cancellation($booking);
    }

    /* ================================================================== */
    /*  Kunden-Mails                                                       */
    /* ================================================================== */

    private function send_customer_confirmation(array $booking): void
    {
        $lang    = $this->customer_lang($booking);
        $subject = ($lang === 'en' ? 'We received your booking – ' : 'Ihre Buchung ist eingegangen – ')
            . $this->service_title($booking, $lang);
        $body    = $this->render_template('customer-confirmation', $booking, $lang);
        $this->send($booking['customer_email'], $subject, $body);
    }

    private function send_customer_status_update(array $booking, string $statusText): void
    {
        $lang = $this->customer_lang($booking);
        if ($lang === 'en') {
            $statusText = $statusText === 'bestätigt' ? 'confirmed' : 'cancelled';
        }
        $subject = ($lang === 'en' ? 'Booking ' : 'Buchung ') . $statusText . ' – ' . $this->service_title($booking, $lang);
        $body    = $this->render_template('customer-status-update', [
            ...$booking,
            'status_text' => $statusText,
        ], $lang);
        $this->send($booking['customer_email'], $subject, $body);
    }

    /* ================================================================== */
    /*  Provider-Mails                                                     */
    /* ================================================================== */

    private function send_provider_notification(array $booking, bool $autoConfirm = false): void
    {
        $email = $booking['provider_email'] ?? '';
        if ($email === '') {
            return;
        }

        $subject = 'Neue Buchung von ' . $booking['customer_name'];
        $body    = $this->render_template('provider-new-booking', [
            ...$booking,
            'provider_hint' => $autoConfirm
                ? 'Der Termin wurde automatisch bestätigt.'
                : 'Bitte bestätigen oder bearbeiten Sie die Buchung im Admin-Bereich.',
        ]);
        $this->send($email, $subject, $body);
    }

    private function send_provider_cancellation(array $booking): void
    {
        $email = $booking['provider_email'] ?? '';
        if ($email === '') {
            return;
        }

        $subject = 'Stornierung – ' . $booking['customer_name'];
        $body    = $this->render_template('provider-cancellation', $booking);
        $this->send($email, $subject, $body);
    }

    /* ================================================================== */
    /*  Admin-Mail                                                         */
    /* ================================================================== */

    private function send_admin_notification(array $booking): void
    {
        $adminEmail = $this->get_setting('admin_email');
        if ($adminEmail === '') {
            return;
        }

        $subject = '[CMS Booking] Neue Buchung #' . $booking['id'];
        $body    = $this->render_template('admin-new-booking', $booking);
        $this->send($adminEmail, $subject, $body);
    }

    /* ================================================================== */
    /*  Template-Engine                                                    */
    /* ================================================================== */

    private function render_template(string $templateName, array $data, string $lang = 'de'): string
    {
        // Absendername aus den Einstellungen, sonst der Name der Website.
        $siteName = trim($this->get_setting('from_name')) ?: (defined('SITE_NAME') ? (string) SITE_NAME : '365CMS');
        $siteUrl  = defined('SITE_URL')  ? SITE_URL  : '';
        $date     = isset($data['booking_date'])
            ? date('d.m.Y', strtotime($data['booking_date']))
            : '';
        $time = substr((string) ($data['start_time'] ?? ''), 0, 5) . ' – ' . substr((string) ($data['end_time'] ?? ''), 0, 5)
            . ($lang === 'en' ? '' : ' Uhr');
        $timezone = CMS_Booking_Providers::timezone_note((string) ($data['provider_timezone'] ?? ''));
        if ($timezone !== '') {
            $time .= ' (' . $timezone . ')';
        }
        $cancelHours = max(0, (int) $this->get_setting('cancellation_hours'));
        $cancelHint  = match (true) {
            $lang === 'en' && $cancelHours > 0 => "If you cannot attend, please cancel at least {$cancelHours} hour(s) in advance.",
            $lang === 'en'                     => 'If you cannot attend, please let us know in good time.',
            $cancelHours > 0                   => "Falls Sie den Termin nicht wahrnehmen können, sagen Sie bitte mindestens {$cancelHours} Stunde(n) vorher ab.",
            default                            => 'Falls Sie den Termin nicht wahrnehmen können, sagen Sie bitte rechtzeitig ab.',
        };

        $vars = [
            '{{site_name}}'      => htmlspecialchars($siteName),
            '{{site_url}}'       => htmlspecialchars($siteUrl),
            '{{booking_id}}'     => (string) ($data['id'] ?? ''),
            '{{customer_name}}'  => htmlspecialchars($data['customer_name'] ?? ''),
            '{{customer_email}}' => htmlspecialchars($data['customer_email'] ?? ''),
            '{{customer_phone}}' => htmlspecialchars($data['customer_phone'] ?? ''),
            '{{provider_name}}'  => htmlspecialchars($data['provider_name'] ?? ''),
            '{{service_title}}'  => htmlspecialchars($this->service_title($data, $lang)),
            '{{date}}'           => $date,
            '{{time}}'           => htmlspecialchars($time),
            '{{location_type}}'  => htmlspecialchars($data['location_type'] ?? ''),
            '{{place}}'          => $this->place_html($data, $lang),
            '{{cancel_hint}}'    => ($data['status'] ?? '') === CMS_Booking_Bookings::STATUS_CONFIRMED ? htmlspecialchars($cancelHint) : '',
            '{{provider_hint}}'  => htmlspecialchars($data['provider_hint'] ?? ''),
            '{{status}}'         => htmlspecialchars($data['status'] ?? ''),
            '{{status_text}}'    => htmlspecialchars($data['status_text'] ?? ''),
            '{{notes}}'          => nl2br(htmlspecialchars($data['notes'] ?? '')),
            '{{price}}'          => CMS_Booking_Services::format_price(
                (int) ($data['price_cents'] ?? 0),
                (string) ($data['currency'] ?? 'EUR'),
                $lang === 'en' ? 'Free' : 'Kostenlos'
            ),
        ];

        $html = $this->get_template_html($templateName);
        if ($lang === 'en') {
            // Vor dem Einsetzen der Werte übersetzen, damit Kundeneingaben unverändert bleiben.
            $html = strtr($html, self::ENGLISH);
        }
        return str_replace(array_keys($vars), array_values($vars), $html);
    }

    /** Feste Texte der Kundenmails für Buchungen über die englische Seite (/en/booking/…). */
    private const ENGLISH = [
        '✅ Ihre Buchung ist eingegangen' => '✅ We received your booking',
        'Terminerinnerung' => 'Appointment reminder',
        '📋 Buchungs-Update' => '📋 Booking update',
        'Hallo {{customer_name}},' => 'Hello {{customer_name}},',
        'Ihre Buchung wurde erfolgreich registriert.' => 'Your booking has been registered.',
        'Sie erhalten eine weitere E-Mail, sobald Ihre Buchung bestätigt wird.' => 'You will receive another email once your booking has been confirmed.',
        'wir erinnern Sie an Ihren bestätigten Termin.' => 'this is a reminder of your confirmed appointment.',
        'Der Status Ihrer Buchung <strong>#{{booking_id}}</strong> wurde auf <strong>{{status_text}}</strong> geändert.' => 'Your booking <strong>#{{booking_id}}</strong> is now <strong>{{status_text}}</strong>.',
        'Buchung:' => 'Booking:',
        'Leistung:' => 'Service:',
        'Anbieter:' => 'Provider:',
        'Datum:' => 'Date:',
        'Uhrzeit:' => 'Time:',
        'Preis:' => 'Price:',
        'Ort / Link:' => 'Location / link:',
    ];

    /** Sprache, in der der Kunde gebucht hat (Meta `lang`, ältere Buchungen: Deutsch). */
    private function customer_lang(array $booking): string
    {
        return CMS_Booking_Bookings::instance()->get_meta((int) ($booking['id'] ?? 0), 'lang') === 'en' ? 'en' : 'de';
    }

    private function service_title(array $booking, string $lang): string
    {
        $title = trim((string) ($booking['service_title'] ?? ''));

        return $title !== '' ? $title : ($lang === 'en' ? 'Appointment' : 'Termin');
    }

    /** Ort und – nur bei bestätigten Terminen – der Meeting-Link als fertiges HTML. */
    private function place_html(array $booking, string $lang): string
    {
        $place = match ((string) ($booking['location_type'] ?? 'online')) {
            'onsite' => $lang === 'en' ? 'On-site' : 'Vor Ort',
            'hybrid' => $lang === 'en' ? 'Online / on-site' : 'Online / Vor Ort',
            default  => $lang === 'en' ? 'Online meeting' : 'Online-Termin',
        };
        $url = CMS_Booking_Calendar_Export::visible_meeting_url($booking);
        if ($url === '') {
            return htmlspecialchars($place);
        }
        $url = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');

        return htmlspecialchars($place) . '<br><a href="' . $url . '">' . $url . '</a>';
    }

    private function get_template_html(string $name): string
    {
        $templates = [
            'customer-confirmation' => $this->tpl_customer_confirmation(),
            'customer-status-update' => $this->tpl_customer_status_update(),
            'provider-new-booking'  => $this->tpl_provider_new_booking(),
            'provider-cancellation' => $this->tpl_provider_cancellation(),
            'admin-new-booking'     => $this->tpl_admin_new_booking(),
            'customer-reminder'     => $this->tpl_customer_reminder(),
        ];

        return $templates[$name] ?? '<p>{{customer_name}}, Ihre Buchung #{{booking_id}} wurde registriert.</p>';
    }

    /* ================================================================== */
    /*  HTML-Templates                                                     */
    /* ================================================================== */

    private function tpl_customer_confirmation(): string
    {
        return <<<'HTML'
<div style="max-width:600px;margin:0 auto;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e293b;">
    <div style="background:#3b82f6;color:#fff;padding:1.5rem;text-align:center;border-radius:8px 8px 0 0;">
        <h2 style="margin:0;font-size:1.25rem;">✅ Ihre Buchung ist eingegangen</h2>
    </div>
    <div style="padding:1.5rem;background:#fff;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 8px 8px;">
        <p>Hallo {{customer_name}},</p>
        <p>Ihre Buchung wurde erfolgreich registriert.</p>
        <table style="width:100%;border-collapse:collapse;margin:1rem 0;">
            <tr><td style="padding:.5rem;color:#64748b;">Buchung:</td><td style="padding:.5rem;">#{{booking_id}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Leistung:</td><td style="padding:.5rem;">{{service_title}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Anbieter:</td><td style="padding:.5rem;">{{provider_name}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Datum:</td><td style="padding:.5rem;">{{date}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Uhrzeit:</td><td style="padding:.5rem;">{{time}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Preis:</td><td style="padding:.5rem;">{{price}}</td></tr>
        </table>
        <p style="color:#64748b;font-size:.875rem;">Sie erhalten eine weitere E-Mail, sobald Ihre Buchung bestätigt wird.</p>
        <p style="margin-top:1.5rem;color:#94a3b8;font-size:.8rem;">– {{site_name}}</p>
    </div>
</div>
HTML;
    }

    private function tpl_customer_reminder(): string
    {
        return <<<'HTML'
<div style="max-width:600px;margin:0 auto;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e293b;">
    <div style="background:#3b82f6;color:#fff;padding:1.5rem;text-align:center;border-radius:8px 8px 0 0;">
        <h2 style="margin:0;font-size:1.25rem;">Terminerinnerung</h2>
    </div>
    <div style="padding:1.5rem;background:#fff;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 8px 8px;">
        <p>Hallo {{customer_name}},</p>
        <p>wir erinnern Sie an Ihren bestätigten Termin.</p>
        <table style="width:100%;border-collapse:collapse;margin:1rem 0;">
            <tr><td style="padding:.5rem;color:#64748b;">Leistung:</td><td style="padding:.5rem;">{{service_title}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Anbieter:</td><td style="padding:.5rem;">{{provider_name}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Datum:</td><td style="padding:.5rem;">{{date}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Uhrzeit:</td><td style="padding:.5rem;">{{time}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Ort / Link:</td><td style="padding:.5rem;">{{place}}</td></tr>
        </table>
        <p style="color:#64748b;font-size:.875rem;">{{cancel_hint}}</p>
        <p style="margin-top:1.5rem;color:#94a3b8;font-size:.8rem;">– {{site_name}}</p>
    </div>
</div>
HTML;
    }

    private function tpl_customer_status_update(): string
    {
        return <<<'HTML'
<div style="max-width:600px;margin:0 auto;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e293b;">
    <div style="background:#3b82f6;color:#fff;padding:1.5rem;text-align:center;border-radius:8px 8px 0 0;">
        <h2 style="margin:0;font-size:1.25rem;">📋 Buchungs-Update</h2>
    </div>
    <div style="padding:1.5rem;background:#fff;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 8px 8px;">
        <p>Hallo {{customer_name}},</p>
        <p>Der Status Ihrer Buchung <strong>#{{booking_id}}</strong> wurde auf <strong>{{status_text}}</strong> geändert.</p>
        <table style="width:100%;border-collapse:collapse;margin:1rem 0;">
            <tr><td style="padding:.5rem;color:#64748b;">Leistung:</td><td style="padding:.5rem;">{{service_title}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Anbieter:</td><td style="padding:.5rem;">{{provider_name}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Datum:</td><td style="padding:.5rem;">{{date}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Uhrzeit:</td><td style="padding:.5rem;">{{time}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Ort / Link:</td><td style="padding:.5rem;">{{place}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Preis:</td><td style="padding:.5rem;">{{price}}</td></tr>
        </table>
        <p style="color:#64748b;font-size:.875rem;">{{cancel_hint}}</p>
        <p style="margin-top:1.5rem;color:#94a3b8;font-size:.8rem;">– {{site_name}}</p>
    </div>
</div>
HTML;
    }

    private function tpl_provider_new_booking(): string
    {
        return <<<'HTML'
<div style="max-width:600px;margin:0 auto;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e293b;">
    <div style="background:#059669;color:#fff;padding:1.5rem;text-align:center;border-radius:8px 8px 0 0;">
        <h2 style="margin:0;font-size:1.25rem;">📥 Neue Buchungsanfrage</h2>
    </div>
    <div style="padding:1.5rem;background:#fff;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 8px 8px;">
        <p>Hallo {{provider_name}},</p>
        <p>Sie haben eine neue Buchungsanfrage erhalten:</p>
        <table style="width:100%;border-collapse:collapse;margin:1rem 0;">
            <tr><td style="padding:.5rem;color:#64748b;">Kunde:</td><td style="padding:.5rem;">{{customer_name}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">E-Mail:</td><td style="padding:.5rem;">{{customer_email}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Telefon:</td><td style="padding:.5rem;">{{customer_phone}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Leistung:</td><td style="padding:.5rem;">{{service_title}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Datum:</td><td style="padding:.5rem;">{{date}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Uhrzeit:</td><td style="padding:.5rem;">{{time}}</td></tr>
        </table>
        <p>{{provider_hint}}</p>
    </div>
</div>
HTML;
    }

    private function tpl_provider_cancellation(): string
    {
        return <<<'HTML'
<div style="max-width:600px;margin:0 auto;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e293b;">
    <div style="background:#ef4444;color:#fff;padding:1.5rem;text-align:center;border-radius:8px 8px 0 0;">
        <h2 style="margin:0;font-size:1.25rem;">❌ Stornierung</h2>
    </div>
    <div style="padding:1.5rem;background:#fff;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 8px 8px;">
        <p>Hallo {{provider_name}},</p>
        <p>Die folgende Buchung wurde storniert:</p>
        <table style="width:100%;border-collapse:collapse;margin:1rem 0;">
            <tr><td style="padding:.5rem;color:#64748b;">Buchung:</td><td style="padding:.5rem;">#{{booking_id}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Kunde:</td><td style="padding:.5rem;">{{customer_name}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Datum:</td><td style="padding:.5rem;">{{date}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Uhrzeit:</td><td style="padding:.5rem;">{{time}}</td></tr>
        </table>
    </div>
</div>
HTML;
    }

    private function tpl_admin_new_booking(): string
    {
        return <<<'HTML'
<div style="max-width:600px;margin:0 auto;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e293b;">
    <div style="background:#1e293b;color:#fff;padding:1.5rem;text-align:center;border-radius:8px 8px 0 0;">
        <h2 style="margin:0;font-size:1.25rem;">🔔 Neue Buchung</h2>
    </div>
    <div style="padding:1.5rem;background:#fff;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 8px 8px;">
        <table style="width:100%;border-collapse:collapse;">
            <tr><td style="padding:.5rem;color:#64748b;">Buchung:</td><td style="padding:.5rem;">#{{booking_id}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Kunde:</td><td style="padding:.5rem;">{{customer_name}} ({{customer_email}})</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Anbieter:</td><td style="padding:.5rem;">{{provider_name}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Leistung:</td><td style="padding:.5rem;">{{service_title}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Datum:</td><td style="padding:.5rem;">{{date}} {{time}}</td></tr>
            <tr><td style="padding:.5rem;color:#64748b;">Preis:</td><td style="padding:.5rem;">{{price}}</td></tr>
        </table>
    </div>
</div>
HTML;
    }

    /* ================================================================== */
    /*  Mail-Versand                                                       */
    /* ================================================================== */

    /**
     * Versand über den Core-MailService (SMTP/Graph, Mail-Log, Zustellfehler-Klassifizierung).
     * Die Absenderadresse aus den Booking-Einstellungen wird als Reply-To gesetzt; der Absender
     * selbst folgt der zentralen Mail-Konfiguration (SPF/DKIM). Ist die Mail-Warteschlange des Cores aktiv, übernimmt sie
     * Versand und Wiederholungen; sonst wartet der Kunde beim Absenden nicht auf den Mailserver.
     */
    private function send(string $to, string $subject, string $htmlBody): bool
    {
        $this->lastFailureRetryable = false;
        $to = $this->sanitize_email($to);
        if ($to === '') {
            return false;
        }

        $subject = $this->sanitize_header_value($subject);
        $headers = ['X-365CMS-Test-Source' => 'cms-booking'];
        $replyTo = $this->sanitize_email($this->get_setting('from_email'));
        if ($replyTo !== '') {
            $headers['Reply-To'] = $replyTo;
        }

        if (!class_exists('CMS\\Services\\MailService')) {
            $this->log_notice('MailService nicht verfügbar – Benachrichtigung nicht gesendet');
            return false;
        }

        if ($this->enqueue($to, $subject, $htmlBody, $headers)) {
            return true;
        }

        try {
            $result = \CMS\Services\MailService::getInstance()->sendDetailed($to, $subject, $htmlBody, $headers);
        } catch (\Throwable $e) {
            $this->log_notice('booking notification failed: ' . $e->getMessage());
            return false;
        }

        if (empty($result['success'])) {
            $this->lastFailureRetryable = !empty($result['retryable']);
            $this->log_notice('booking notification mail not sent: ' . (string) ($result['error'] ?? 'unbekannt'));
            return false;
        }

        return true;
    }

    /**
     * In die Mail-Warteschlange des Cores stellen. `false`: Warteschlange aus oder nicht nutzbar, dann direkt senden.
     *
     * @param array<string,string> $headers
     */
    private function enqueue(string $to, string $subject, string $htmlBody, array $headers): bool
    {
        if (!class_exists('CMS\\Services\\MailQueueService')) {
            return false;
        }

        try {
            $queue = \CMS\Services\MailQueueService::getInstance();
            if (!$queue->shouldQueue($headers)) {
                return false;
            }
            $result = $queue->enqueue($to, $subject, $htmlBody, $headers, null, 'cms-booking');
            if (!empty($result['success'])) {
                return true;
            }
            $this->log_notice('booking notification not queued: ' . (string) ($result['error'] ?? 'unbekannt'));
        } catch (\Throwable $e) {
            $this->log_notice('booking notification not queued: ' . $e->getMessage());
        }

        return false;
    }

    /**
     * Cron (stündlich): Erinnerungen für bestätigte Termine innerhalb von `reminder_hours` versenden.
     * Liefert die Anzahl versendeter Erinnerungen.
     */
    public function send_due_reminders(): int
    {
        if ($this->get_setting('send_reminders') === '0') {
            return 0;
        }

        $hours = max(1, (int) ($this->get_setting('reminder_hours') ?: 24));
        $bookings = CMS_Booking_Bookings::instance();
        $sent = 0;
        $failures = 0;
        foreach ($bookings->get_due_reminders($hours) as $booking) {
            $lang = $this->customer_lang($booking);
            $subject = ($lang === 'en' ? 'Appointment reminder – ' : 'Terminerinnerung – ') . $this->service_title($booking, $lang);
            if ($this->send((string) $booking['customer_email'], $subject, $this->render_template('customer-reminder', $booking, $lang))) {
                $sent++;
                $failures = 0;
            } elseif ($this->lastFailureRetryable) {
                // Vorübergehender Fehler: nicht markieren, der nächste Lauf versucht es erneut. Nach mehreren Fehlern
                // hintereinander ist der Mailserver nicht erreichbar, dann nicht auf jede weitere Mail warten.
                if (++$failures >= 5) {
                    break;
                }
                continue;
            }
            // Bei dauerhaften Zustellfehlern (ungültige Adresse) markieren, damit kein Mail-Sturm entsteht.
            $bookings->mark_reminder_sent((int) $booking['id']);
        }

        return $sent;
    }

    private function get_setting(string $key): string
    {
        return (string) (CMS_Booking_Installer::read_settings()[$key] ?? '');
    }

    private function sanitize_email(string $email): string
    {
        $clean = filter_var(trim($email), FILTER_VALIDATE_EMAIL);
        return is_string($clean) ? $clean : '';
    }

    private function sanitize_header_value(string $value): string
    {
        $value = str_replace(["\r", "\n"], ' ', trim($value));
        return $value === '' ? '365CMS' : $value;
    }

    private function log_notice(string $message): void
    {
        error_log('[cms-booking] ' . $message);
    }
}
