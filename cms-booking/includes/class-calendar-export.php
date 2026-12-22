<?php
/**
 * CMS Booking – iCal / ICS-Export
 *
 * @package CMS_Booking
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_Booking_Calendar_Export
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct() {}

    /**
     * ICS-String für eine einzelne Buchung generieren.
     */
    public function generate_ics(array $booking): string
    {
        $uid   = $this->sanitize_ical_token((string) ($booking['ical_uid'] ?? bin2hex(random_bytes(16)) . '@' . ($this->get_host())));
        $now   = gmdate('Ymd\THis\Z');
        $utc   = new \DateTimeZone('UTC');
        $start = (self::local_datetime($booking, 'start_time') ?? new \DateTimeImmutable('now'))->setTimezone($utc)->format('Ymd\THis\Z');
        $end   = (self::local_datetime($booking, 'end_time') ?? new \DateTimeImmutable('now'))->setTimezone($utc)->format('Ymd\THis\Z');

        // Status und Meeting-Link folgen dem Buchungsstatus: Offene Anfragen sind nur vorgemerkt.
        $status      = (string) ($booking['status'] ?? '');
        $icalStatus  = match ($status) {
            CMS_Booking_Bookings::STATUS_PENDING   => 'TENTATIVE',
            CMS_Booking_Bookings::STATUS_CANCELLED => 'CANCELLED',
            default                                => 'CONFIRMED',
        };
        $meetingUrl  = self::visible_meeting_url($booking);

        $summary     = $this->ical_escape($booking['service_title'] ?? 'Termin');
        $description = $this->ical_escape(
            "Buchung #{$booking['id']}\n"
            . "Kunde: {$booking['customer_name']}\n"
            . "E-Mail: {$booking['customer_email']}\n"
            . ($meetingUrl !== '' ? "Link: {$meetingUrl}\n" : '')
            . ($booking['notes'] ? "Notizen: {$booking['notes']}\n" : '')
        );
        $location = $this->ical_escape(match ((string) ($booking['location_type'] ?? 'online')) {
            'online' => $meetingUrl !== '' ? $meetingUrl : 'Online',
            'hybrid' => 'Online / Vor Ort',
            default  => 'Vor Ort',
        });
        $organizer = $this->sanitize_mailto((string) ($booking['provider_email'] ?? ''));
        $attendee  = $this->sanitize_mailto((string) ($booking['customer_email'] ?? ''));

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//365CMS//CMS Booking//DE',
            'CALSCALE:GREGORIAN',
            'METHOD:' . ($icalStatus === 'CANCELLED' ? 'CANCEL' : 'REQUEST'),
            'BEGIN:VEVENT',
            "UID:{$uid}",
            "DTSTAMP:{$now}",
            "DTSTART:{$start}",
            "DTEND:{$end}",
            "SUMMARY:{$summary}",
            "DESCRIPTION:{$description}",
            "LOCATION:{$location}",
            "STATUS:{$icalStatus}",
            'SEQUENCE:' . match ($icalStatus) {
                'TENTATIVE' => '0',
                'CONFIRMED' => '1',
                default     => '2',
            },
        ];

        if ($organizer !== '') {
            $lines[] = "ORGANIZER;CN={$this->ical_param((string) ($booking['provider_name'] ?? ''))}:mailto:{$organizer}";
        }
        if ($attendee !== '') {
            $lines[] = "ATTENDEE;CN={$this->ical_param((string) $booking['customer_name'])}:mailto:{$attendee}";
        }

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([$this, 'fold_line'], $lines)) . "\r\n";
    }

    /**
     * ICS-Datei als HTTP-Download ausliefern.
     */
    public function serve_ics(array $booking): void
    {
        $ics      = $this->generate_ics($booking);
        $filename = 'buchung-' . (int) ($booking['id'] ?? 0) . '.ics';

        header('Content-Type: text/calendar; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        // Enthält Kundendaten: weder Browser noch Proxy dürfen die Datei zwischenspeichern.
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($ics));
        echo $ics;
        exit;
    }

    /**
     * Google Calendar URL generieren.
     */
    public function google_calendar_url(array $booking): string
    {
        // Ortszeit des Anbieters plus Zeitzone (ctz): sonst deutet Google die Uhrzeit in der Zeitzone des Kunden.
        $startAt = self::local_datetime($booking, 'start_time') ?? new \DateTimeImmutable('now');
        $start   = $startAt->format('Ymd\THis');
        $end     = (self::local_datetime($booking, 'end_time') ?? $startAt)->format('Ymd\THis');
        $title   = $booking['service_title'] ?? 'Termin';
        $details = "Buchung #{$booking['id']} bei {$booking['provider_name']}";

        return 'https://calendar.google.com/calendar/render?action=TEMPLATE'
            . '&text='    . urlencode($title)
            . '&dates='   . $start . '/' . $end
            . '&ctz='     . urlencode($startAt->getTimezone()->getName())
            . '&details=' . urlencode($details)
            . '&location=' . urlencode(self::visible_meeting_url($booking));
    }

    /* ================================================================== */
    /*  Helfer                                                             */
    /* ================================================================== */

    /**
     * Beginn/Ende einer Buchung in der Zeitzone des Anbieters (in dieser Zeitzone wählt der Kunde seinen Termin).
     *
     * @param array<string,mixed> $booking
     */
    public static function local_datetime(array $booking, string $column): ?\DateTimeImmutable
    {
        $timezone = new \DateTimeZone(CMS_Booking_Providers::resolve_timezone((string) ($booking['provider_timezone'] ?? '')));
        $value = (string) ($booking['booking_date'] ?? '') . ' ' . substr((string) ($booking[$column] ?? ''), 0, 5);

        return \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $value, $timezone) ?: null;
    }

    /**
     * Meeting-Link nur für bestätigte Termine (http/https), wie im Leistungsformular zugesagt.
     *
     * @param array<string,mixed> $booking
     */
    public static function visible_meeting_url(array $booking): string
    {
        $url = trim((string) ($booking['meeting_url'] ?? ''));
        if ($url === '' || (string) ($booking['status'] ?? '') !== CMS_Booking_Bookings::STATUS_CONFIRMED) {
            return '';
        }

        return preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : '';
    }

    /** Parameterwert (z. B. CN) nach RFC 5545: in Anführungszeichen, ohne Steuerzeichen und Anführungszeichen. */
    private function ical_param(string $value): string
    {
        return '"' . trim(preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', str_replace('"', '', $value)) ?? '') . '"';
    }

    /** Zeilen über 75 Byte nach RFC 5545 umbrechen, ohne UTF-8-Zeichen zu zerteilen. */
    private function fold_line(string $line): string
    {
        $folded = '';
        while (strlen($line) > 73) {
            $chunk = mb_strcut($line, 0, 73, 'UTF-8');
            $folded .= $chunk . "\r\n ";
            $line = substr($line, strlen($chunk));
        }

        return $folded . $line;
    }

    private function ical_escape(string $text): string
    {
        $text = str_replace(['\\', ';', ',', "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', ''], $text);
        return $text;
    }

    private function sanitize_ical_token(string $value): string
    {
        return preg_replace('/[^A-Za-z0-9@._\-]/', '', $value) ?: bin2hex(random_bytes(16)) . '@' . $this->get_host();
    }

    private function sanitize_mailto(string $email): string
    {
        $email = filter_var($email, FILTER_VALIDATE_EMAIL);
        return is_string($email) ? $email : '';
    }

    private function get_host(): string
    {
        return defined('SITE_URL') ? (parse_url(SITE_URL, PHP_URL_HOST) ?: 'localhost') : 'localhost';
    }
}
