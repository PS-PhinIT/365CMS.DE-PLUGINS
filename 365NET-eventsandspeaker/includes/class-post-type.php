<?php
/**
 * Router-/Controller-Klasse für 365NET Events & Speaker.
 *
 * @package CMS_365NETEvents
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_365NET_Events_Post_Type
{
    private const PUBLIC_PER_PAGE = 15;
    private static ?self $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
        if (class_exists('CMS\\Hooks')) {
            CMS\Hooks::addAction('register_routes', [$this, 'registerRoutes'], 10);
            CMS\Hooks::addAction('main_nav', [$this, 'addMenuItem'], 10);
        }
    }

    public function registerRoutes($router): void
    {
        $router->addRoute('GET', '/events', [$this, 'archiveEvents']);
        $router->addRoute('GET', '/events/:slug', [$this, 'singleEvent']);
        $router->addRoute('GET', '/speakers', [$this, 'archiveSpeakers']);
        $router->addRoute('GET', '/speakers/:slug', [$this, 'singleSpeaker']);
        $router->addRoute('GET', '/event-speakers', [$this, 'archiveSpeakers']);
        $router->addRoute('GET', '/event-speakers/:slug', [$this, 'singleSpeaker']);

        // Alte Admin-Adressen (bis 3.2.0): Lesezeichen und offene Formulare auf die Plugin-Seiten des
        // Core-AdminRouters umleiten (GET 302, POST 307 mit Formulardaten).
        $legacyGet = [
            '/admin/365netevents' => 'legacyEvents',
            '/admin/365netevents/dashboard' => 'legacyDashboard',
            '/admin/365netevents/new' => 'legacyEventNew',
            '/admin/365netevents/edit/:id' => 'legacyEventEdit',
            '/admin/365netevents/taxonomies' => 'legacyTaxonomies',
            '/admin/365netevents/settings' => 'legacySettings',
            '/admin/365netevents/speakers' => 'legacySpeakers',
            '/admin/365netevents/speakers/new' => 'legacySpeakerNew',
            '/admin/365netevents/speakers/edit/:id' => 'legacySpeakerEdit',
        ];
        foreach ($legacyGet as $path => $method) {
            $router->addRoute('GET', $path, [$this, $method]);
        }
        $legacyPost = [
            '/admin/365netevents/save' => 'legacyEventSave',
            '/admin/365netevents/delete/:id' => 'legacyEventDelete',
            '/admin/365netevents/link-sync' => 'legacyLinkSync',
            '/admin/365netevents/taxonomies/save' => 'legacyTaxonomiesSave',
            '/admin/365netevents/settings/save' => 'legacySettingsSave',
            '/admin/365netevents/settings/backfill-descriptions' => 'legacyBackfillDescriptions',
            '/admin/365netevents/settings/backfill-speakers' => 'legacyBackfillSpeakers',
            '/admin/365netevents/speakers/save' => 'legacySpeakerSave',
            '/admin/365netevents/speakers/delete/:id' => 'legacySpeakerDelete',
        ];
        foreach ($legacyPost as $path => $method) {
            $router->addRoute('POST', $path, [$this, $method]);
        }
    }

    public function addMenuItem(): void
    {
        $settings = CMS_365NET_Events_Database::instance()->getSettings();
        if (($settings['show_nav_link'] ?? '0') !== '1') {
            return;
        }

        $label = trim((string) ($settings['nav_label'] ?? 'Events')) ?: 'Events';
        $path = CMS_365NET_Events::instance()->requestPath();
        $active = $path === '/events' || str_starts_with($path, '/events/') ? 'active' : '';
        echo '<a href="' . htmlspecialchars(rtrim((string) SITE_URL, '/') . '/events', ENT_QUOTES, 'UTF-8') . '" class="nav-link ' . htmlspecialchars($active, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>';
    }

    public function archiveEvents(): void
    {
        $db = CMS_365NET_Events_Database::instance();
        $settings = $db->getSettings();
        $search = $this->cleanQuery(self::queryValue('q', ''));
        $showPast = self::queryValue('past', '') === '1';
        $page = $this->pageNumber();
        $eventArgs = [
            'status' => 'published',
            'search' => $search,
            'date_mode' => $showPast ? 'past' : 'future',
            'from' => date('Y-m-d'),
            'before' => date('Y-m-d'),
            // Events ohne Datum („Termin offen“, „Herbst 2026“) stehen am Ende der kommenden Events.
            'include_undated' => !$showPast,
            'public_counts' => true,
            'order' => $showPast ? 'date_desc' : 'date_asc_undated_last',
        ];
        $total = $db->countEvents($eventArgs);
        $pagination = $this->paginationData($page, $total, self::PUBLIC_PER_PAGE);
        if ($page > (int) $pagination['total_pages']) {
            $this->render404('Eventseite nicht gefunden.', '/events');
            return;
        }
        $eventArgs['limit'] = self::PUBLIC_PER_PAGE;
        $eventArgs['offset'] = ((int) $pagination['current'] - 1) * self::PUBLIC_PER_PAGE;
        $events = $db->getEvents($eventArgs);

        // Top-Partner-Kennzeichen gebündelt laden: je eine Abfrage für Namen und Kennzeichen statt je Event.
        $names = [];
        foreach ($events as $event) {
            if (!isset($event->linked_company_id)) {
                array_push($names, (string) ($event->organizer ?? ''), (string) ($event->contact_name ?? ''));
            }
        }
        $matches = $db->matchCompanyNames($names);
        $companyIds = [];
        foreach ($events as $event) {
            $companyId = (int) ($event->linked_company_id ?? 0);
            if (!isset($event->linked_company_id)) {
                $companyId = $matches[$db->normalizeMatchValue((string) ($event->organizer ?? ''))]
                    ?? $matches[$db->normalizeMatchValue((string) ($event->contact_name ?? ''))]
                    ?? 0;
            }
            $event->resolved_company_id = $companyId;
            if ($companyId > 0) {
                $companyIds[] = $companyId;
            }
        }
        $flags = $db->getTopPartnerFlags($companyIds);
        foreach ($events as $event) {
            $event->linked_company_is_top_partner = !empty($flags[(int) ($event->resolved_company_id ?? 0)]) ? 1 : 0;
        }

        $this->setSeoMeta([
            'title' => (string) ($settings['archive_title'] ?? 'Events'),
            'description' => $this->plainText((string) ($settings['archive_description'] ?? ''), 300),
            'canonical_url' => rtrim((string) SITE_URL, '/') . '/events' . ($showPast ? '?past=1' : ''),
            'robots_index' => $search === '' && $page === 1,
            'robots_follow' => true,
        ]);

        $this->renderWithTheme('archive-events', [
            'events' => $events,
            'settings' => $settings,
            'filters' => ['q' => $search, 'past' => $showPast ? '1' : '0'],
            'pagination' => $pagination,
        ]);
    }

    public function singleEvent(string $slug = ''): void
    {
        $slug = $slug !== '' ? $slug : self::queryValue('slug', '');
        $db = CMS_365NET_Events_Database::instance();
        $event = $db->getEventBySlug($this->cleanSlug($slug));
        if (!$event || (string) $event->status !== 'published') {
            $this->render404('Event nicht gefunden.', '/events');
            return;
        }

        // Entwürfe zuerst ausfiltern: Sie dürfen auch keine Firmen oder Experts auf die Seite bringen.
        $speakers = array_values(array_filter($db->getSpeakersForEvent((int) $event->id), static fn (mixed $speaker): bool => is_object($speaker)
            && (!isset($speaker->status) || (string) $speaker->status === 'published')));
        CMS\Hooks::doAction('cms_365net_event_viewed', (int) $event->id);

        [$linkedCompany, $linkedExpert] = $this->resolveLinks($event, [
            'organizer' => (string) ($event->organizer ?? ''),
            'contact_name' => (string) ($event->contact_name ?? ''),
        ], $speakers, true);

        $this->setSeoMeta([
            'title' => (string) (($event->seo_title ?? '') ?: ($event->title ?? '')),
            'description' => $this->plainText((string) (($event->seo_description ?? '') ?: ($event->excerpt ?? '') ?: ($event->description ?? '')), 300),
            'canonical_url' => rtrim((string) SITE_URL, '/') . '/events/' . rawurlencode((string) $event->slug),
            'og_type' => 'article',
            'og_image' => (string) (($event->og_image_url ?? '') ?: ($event->image_url ?? '')),
            'robots_index' => true,
            'robots_follow' => true,
        ]);
        $this->addJsonLd($this->eventSchema($event, $speakers));

        $this->renderWithTheme('single-event', [
            'event' => $event,
            'speakers' => $speakers,
            'linkedCompany' => $linkedCompany,
            'linkedExpert' => $linkedExpert,
            'settings' => $db->getSettings(),
        ]);
    }

    public function archiveSpeakers(): void
    {
        $db = CMS_365NET_Events_Database::instance();
        $search = $this->cleanQuery(self::queryValue('q', ''));
        $page = $this->pageNumber();
        $speakerArgs = ['status' => 'published', 'search' => $search, 'public_counts' => true];
        $total = $db->countSpeakers($speakerArgs);
        $pagination = $this->paginationData($page, $total, self::PUBLIC_PER_PAGE);
        if ($page > (int) $pagination['total_pages']) {
            $this->render404('Speakerseite nicht gefunden.', '/speakers');
            return;
        }
        $speakerArgs['limit'] = self::PUBLIC_PER_PAGE;
        $speakerArgs['offset'] = ((int) $pagination['current'] - 1) * self::PUBLIC_PER_PAGE;
        $speakers = $db->getSpeakers($speakerArgs);
        $settings = $db->getSettings();

        $this->setSeoMeta([
            'title' => (string) ($settings['speaker_archive_title'] ?? 'Speaker'),
            'description' => $this->plainText((string) ($settings['speaker_archive_description'] ?? ''), 300),
            'canonical_url' => rtrim((string) SITE_URL, '/') . '/speakers',
            'robots_index' => $search === '' && $page === 1,
            'robots_follow' => true,
        ]);

        $this->renderWithTheme('archive-speakers', [
            'speakers' => $speakers,
            'settings' => $settings,
            'filters' => ['q' => $search],
            'pagination' => $pagination,
        ]);
    }

    public function singleSpeaker(string $slug = ''): void
    {
        $slug = $slug !== '' ? $slug : self::queryValue('slug', '');
        $db = CMS_365NET_Events_Database::instance();
        $speaker = $db->getSpeakerBySlug($this->cleanSlug($slug));
        if (!$speaker || (string) $speaker->status !== 'published') {
            $this->render404('Speaker nicht gefunden.', '/speakers');
            return;
        }

        $events = $db->getEventsForSpeaker((int) $speaker->id);
        CMS\Hooks::doAction('cms_365net_speaker_viewed', (int) $speaker->id);

        [$linkedCompany, $linkedExpert] = $this->resolveLinks($speaker, [
            'display_name' => (string) ($speaker->display_name ?? ''),
            'first_name' => (string) ($speaker->first_name ?? ''),
            'last_name' => (string) ($speaker->last_name ?? ''),
            'company' => (string) ($speaker->company ?? ''),
            'email' => (string) ($speaker->email ?? ''),
        ], [$speaker]);

        $this->setSeoMeta([
            'title' => (string) (($speaker->seo_title ?? '') ?: ($speaker->display_name ?? '')),
            'description' => $this->plainText((string) (($speaker->seo_description ?? '') ?: ($speaker->bio ?? '') ?: ($speaker->topic ?? '')), 300),
            // /event-speakers/… ist ein Alias – kanonisch ist /speakers/….
            'canonical_url' => rtrim((string) SITE_URL, '/') . '/speakers/' . rawurlencode((string) $speaker->slug),
            'og_image' => (string) (($speaker->og_image_url ?? '') ?: ($speaker->avatar_url ?? '')),
            'robots_index' => true,
            'robots_follow' => true,
        ]);
        $this->addJsonLd($this->speakerSchema($speaker, $linkedCompany));

        $this->renderWithTheme('single-speaker', [
            'speaker' => $speaker,
            'relatedEvents' => $events,
            'linkedCompany' => $linkedCompany,
            'linkedExpert' => $linkedExpert,
            'settings' => $db->getSettings(),
        ]);
    }

    // --- Alte Admin-Adressen -------------------------------------------------------------------

    public function legacyEvents(): void
    {
        $query = [];
        if (self::queryValue('past', '') === '1') {
            $query['time'] = 'past';
        }
        $q = $this->cleanQuery(self::queryValue('q', ''));
        if ($q !== '') {
            $query['q'] = $q;
        }
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_EVENTS, $query);
    }

    public function legacyDashboard(): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::MENU_SLUG);
    }

    public function legacyEventNew(): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_EVENTS, ['action' => 'new']);
    }

    public function legacyEventEdit(string $id = ''): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_EVENTS, ['action' => 'edit', 'id' => max(0, (int) $id)]);
    }

    public function legacyTaxonomies(): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_TAXONOMIES);
    }

    public function legacySettings(): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_SETTINGS);
    }

    public function legacySpeakers(): void
    {
        $query = [];
        foreach (['q', 'sort'] as $key) {
            $value = $this->cleanQuery(self::queryValue($key, ''));
            if ($value !== '') {
                $query[$key] = $value;
            }
        }
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_SPEAKERS, $query);
    }

    public function legacySpeakerNew(): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_SPEAKERS, ['action' => 'new']);
    }

    public function legacySpeakerEdit(string $id = ''): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_SPEAKERS, ['action' => 'edit', 'id' => max(0, (int) $id)]);
    }

    public function legacyEventSave(): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_EVENTS, ['do' => 'save'], true);
    }

    public function legacyEventDelete(string $id = ''): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_EVENTS, ['do' => 'delete', 'id' => max(0, (int) $id)], true);
    }

    public function legacyLinkSync(): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_EVENTS, ['do' => 'link_sync'], true);
    }

    public function legacyTaxonomiesSave(): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_TAXONOMIES, ['do' => 'save'], true);
    }

    public function legacySettingsSave(): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_SETTINGS, ['do' => 'save'], true);
    }

    public function legacyBackfillDescriptions(): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_SETTINGS, ['do' => 'backfill_descriptions'], true);
    }

    public function legacyBackfillSpeakers(): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_SETTINGS, ['do' => 'backfill_speakers'], true);
    }

    public function legacySpeakerSave(): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_SPEAKERS, ['do' => 'save'], true);
    }

    public function legacySpeakerDelete(string $id = ''): void
    {
        $this->legacyRedirect(CMS_365NET_Events_Admin::PAGE_SPEAKERS, ['do' => 'delete', 'id' => max(0, (int) $id)], true);
    }

    /** @param array<string, scalar> $query */
    private function legacyRedirect(string $page, array $query = [], bool $post = false): void
    {
        $target = CMS_365NET_Events_Admin::url($page, $query);
        if (method_exists('CMS\\Security', 'safeLocalPath')) {
            $target = CMS\Security::safeLocalPath($target, '/admin/plugins/' . CMS_365NET_Events_Admin::MENU_SLUG);
        }

        header('Location: ' . rtrim((string) SITE_URL, '/') . $target, true, $post ? 307 : 302);
        exit;
    }

    // --- Verknüpfungen --------------------------------------------------------------------------

    /**
     * Öffentlich sichtbare Firma und Expert eines Events/Speakers: gespeicherte Verknüpfung, sonst Verweise der
     * Speaker und exakter Name. 0 = der Admin hat „Keine Verknüpfung“ gewählt.
     *
     * @param array<string, string> $signals
     * @param array<int, object> $speakers nur veröffentlichte Speaker
     * @param bool $namesFirst Events: Der Veranstalter geht vor den Firmen der Speaker.
     * @return array{0: ?object, 1: ?object} [Firma, Expert]
     */
    private function resolveLinks(object $record, array $signals, array $speakers, bool $namesFirst = false): array
    {
        $db = CMS_365NET_Events_Database::instance();
        $resolved = ['company' => null, 'expert' => null];
        $enabled = [];
        foreach (array_keys($resolved) as $kind) {
            $field = 'linked_' . $kind . '_id';
            $load = $kind === 'company' ? $db->getLinkedCompanies(...) : $db->getLinkedExperts(...);
            $stored = isset($record->{$field}) ? (int) $record->{$field} : null;
            $enabled[$kind] = $stored !== 0;
            if (!$enabled[$kind]) {
                continue;
            }
            if ($stored !== null) {
                $resolved[$kind] = $load([$stored])[$stored] ?? null;
            }
            $detect = fn (): ?object => $this->publicLink($kind === 'company' ? $db->detectLinkedCompanyBySignals($signals) : $db->detectLinkedExpertBySignals($signals));
            // Inaktive Datensätze weder zeigen noch ihre eigenen Verknüpfungen weiterverfolgen.
            $resolved[$kind] = $this->publicLink($resolved[$kind]);
            if ($namesFirst) {
                $resolved[$kind] ??= $detect();
            }
            if ($resolved[$kind] === null && $speakers !== []) {
                $speakerIds = array_map(static fn (object $speaker): int => (int) ($speaker->id ?? 0), $speakers);
                $reverse = $db->findSourceIdsBySpeakers($kind, $speakerIds);
                $candidates = [];
                foreach ($speakers as $speaker) {
                    $candidates[] = (int) ($speaker->{$field} ?? 0);
                    $candidates[] = $reverse[(int) ($speaker->id ?? 0)] ?? 0;
                }
                $rows = $load($candidates);
                foreach ($candidates as $id) {
                    $resolved[$kind] = $this->publicLink($rows[$id] ?? null);
                    if ($resolved[$kind] !== null) {
                        break;
                    }
                }
            }
            if (!$namesFirst) {
                $resolved[$kind] ??= $detect();
            }
        }

        if ($resolved['company'] === null && $enabled['company'] && $resolved['expert'] !== null) {
            $resolved['company'] = $this->publicLink($db->getLinkedCompany((int) ($resolved['expert']->linked_company_id ?? 0)));
        } elseif ($resolved['expert'] === null && $enabled['expert'] && $resolved['company'] !== null) {
            $resolved['expert'] = $this->publicLink($db->getLinkedExpert((int) ($resolved['company']->linked_expert_id ?? 0)));
        }

        return [$resolved['company'], $resolved['expert']];
    }

    // --- Strukturierte Daten --------------------------------------------------------------------

    /**
     * Strukturierte Daten im head ausgeben. Der SEO-Dienst des Cores kennt die Typen Event und Person nicht; Ausgabe
     * wie dort als Datenblock mit maskierten HTML-Zeichen.
     *
     * @param array<string, mixed> $schema
     */
    private function addJsonLd(array $schema): void
    {
        $json = $schema !== [] ? json_encode(
            ['@context' => 'https://schema.org'] + $schema,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE
        ) : false;
        if (is_string($json)) {
            CMS\Hooks::addAction('head', static function () use ($json): void {
                echo '<script type="application/ld+json">' . $json . '</script>' . "\n";
            }, 20);
        }
    }

    /**
     * Nur Angaben, die auch auf der Seite stehen (kein Online-/Stream-Link, keine Kontaktdaten).
     *
     * @param array<int, object> $speakers
     * @return array<string, mixed> leer ohne Startdatum (Pflichtangabe)
     */
    private function eventSchema(object $event, array $speakers): array
    {
        if (empty($event->start_date)) {
            return [];
        }

        $url = rtrim((string) SITE_URL, '/') . '/events/' . rawurlencode((string) $event->slug);
        $online = (string) ($event->attendance_mode ?? '');
        $place = $this->schemaValues([
            '@type' => 'Place',
            'name' => (string) (($event->venue_name ?? '') ?: ($event->location ?? '')),
            'address' => $this->schemaValues([
                '@type' => 'PostalAddress',
                'streetAddress' => (string) ($event->street ?? ''),
                'postalCode' => (string) ($event->postal_code ?? ''),
                'addressLocality' => (string) (($event->city ?? '') ?: ($event->location ?? '')),
                'addressCountry' => (string) ($event->country ?? ''),
            ]),
        ]);
        $virtual = ['@type' => 'VirtualLocation', 'url' => $url];
        $locations = match ($online) {
            'Online' => $virtual,
            'Hybrid' => array_values(array_filter([$place, $virtual])),
            default => $place,
        };
        $offers = [];
        foreach (['ticket_url', 'registration_url'] as $field) {
            if (!empty($event->{$field})) {
                $offers = ['@type' => 'Offer', 'url' => $this->absoluteUrl((string) $event->{$field})];
                if ((string) ($event->price_class ?? '') === 'Kostenfrei' || (float) ($event->price_min ?? 0) > 0) {
                    $offers['price'] = number_format((string) ($event->price_class ?? '') === 'Kostenfrei' ? 0.0 : (float) $event->price_min, 2, '.', '');
                    $offers['priceCurrency'] = strtoupper((string) (($event->currency ?? '') ?: 'EUR'));
                }
                break;
            }
        }

        return $this->schemaValues([
            '@type' => 'Event',
            'name' => (string) ($event->title ?? ''),
            'url' => $url,
            'description' => $this->plainText((string) (($event->excerpt ?? '') ?: ($event->description ?? '')), 500),
            'image' => $this->absoluteUrl((string) ($event->image_url ?? '')),
            'startDate' => $this->schemaDate((string) $event->start_date, (string) ($event->start_time ?? ''), (string) ($event->timezone ?? '')),
            'endDate' => $this->schemaDate((string) (($event->end_date ?? '') ?: (!empty($event->end_time) ? $event->start_date : '')), (string) ($event->end_time ?? ''), (string) ($event->timezone ?? '')),
            'eventAttendanceMode' => match ($online) {
                'Online' => 'https://schema.org/OnlineEventAttendanceMode',
                'Hybrid' => 'https://schema.org/MixedEventAttendanceMode',
                'Vor Ort' => 'https://schema.org/OfflineEventAttendanceMode',
                default => '',
            },
            'location' => $locations,
            'organizer' => $this->schemaValues(['@type' => 'Organization', 'name' => (string) ($event->organizer ?? '')]),
            'performer' => array_map(static fn (object $speaker): array => [
                '@type' => 'Person',
                'name' => (string) ($speaker->display_name ?? ''),
                'url' => rtrim((string) SITE_URL, '/') . '/speakers/' . rawurlencode((string) ($speaker->slug ?? '')),
            ], $speakers),
            'offers' => $offers,
        ]);
    }

    /** @return array<string, mixed> ohne E-Mail und Telefon (im Admin als „nicht öffentlich“ gekennzeichnet) */
    private function speakerSchema(object $speaker, ?object $linkedCompany): array
    {
        $profiles = [];
        foreach (['website', 'linkedin_url', 'x_url', 'youtube_url', 'github_url'] as $field) {
            if (!empty($speaker->{$field})) {
                $profiles[] = $this->absoluteUrl((string) $speaker->{$field});
            }
        }

        return $this->schemaValues([
            '@type' => 'Person',
            'name' => (string) ($speaker->display_name ?? ''),
            'url' => rtrim((string) SITE_URL, '/') . '/speakers/' . rawurlencode((string) $speaker->slug),
            'image' => $this->absoluteUrl((string) ($speaker->avatar_url ?? '')),
            'description' => $this->plainText((string) ($speaker->bio ?? ''), 500),
            'award' => (string) ($speaker->award ?? ''),
            'worksFor' => $this->schemaValues(['@type' => 'Organization', 'name' => (string) ($linkedCompany->name ?? '')]),
            'sameAs' => $profiles,
        ]);
    }

    /**
     * Leere Angaben entfernen; ein Objekt, von dem nur @type übrig bleibt, entfällt ganz.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function schemaValues(array $values): array
    {
        $values = array_filter($values, static fn (mixed $value): bool => $value !== '' && $value !== [] && $value !== null);

        return array_keys($values) === ['@type'] ? [] : $values;
    }

    private function schemaDate(string $date, string $time, string $timezone): string
    {
        if ($date === '' || preg_match('/^\d{2}:\d{2}/', $time) !== 1) {
            return $date;
        }
        try {
            return (new \DateTimeImmutable($date . ' ' . substr($time, 0, 5), new \DateTimeZone($timezone !== '' ? $timezone : date_default_timezone_get())))->format('c');
        } catch (\Throwable) {
            return $date;
        }
    }

    private function absoluteUrl(string $url): string
    {
        return str_starts_with($url, '/') && !str_starts_with($url, '//') ? rtrim((string) SITE_URL, '/') . $url : $url;
    }

    // --- SEO ------------------------------------------------------------------------------------

    /** @param array<string, mixed> $meta */
    private function setSeoMeta(array $meta): void
    {
        if (!class_exists('CMS\\Services\\SEOService')) {
            return;
        }

        try {
            $payload = array_filter($meta, static fn(mixed $value): bool => $value !== null && $value !== '');
            if (isset($payload['og_image']) && is_string($payload['og_image']) && str_starts_with($payload['og_image'], '/') && !str_starts_with($payload['og_image'], '//')) {
                $payload['og_image'] = rtrim((string) SITE_URL, '/') . $payload['og_image'];
            }
            CMS\Services\SEOService::getInstance()->setRequestMeta($payload);
        } catch (\Throwable $e) {
            CMS_365NET_Events::instance()->log('seo.meta', $e);
        }
    }

    private function plainText(string $value, int $length): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if (function_exists('mb_strlen') && mb_strlen($value, 'UTF-8') > $length) {
            return rtrim((string) mb_substr($value, 0, $length - 1, 'UTF-8')) . '…';
        }

        return strlen($value) > $length ? rtrim(substr($value, 0, $length - 1)) . '…' : $value;
    }

    private function renderWithTheme(string $template, array $context): void
    {
        $theme = CMS\ThemeManager::instance();
        $theme->getHeader();
        CMS_365NET_Events_Template_Loader::instance()->render($template, $context);
        $theme->getFooter();
    }

    /** Verknüpfte Firma/Expert nur öffentlich zeigen, wenn sie in Experts & Companies aktiv ist. */
    private function publicLink(?object $row): ?object
    {
        if ($row === null) {
            return null;
        }
        $status = isset($row->status) ? (string) $row->status : 'active';

        return in_array($status, ['active', 'published', ''], true) ? $row : null;
    }

    private function render404(string $message, string $backUrl): void
    {
        http_response_code(404);
        $theme = CMS\ThemeManager::instance();
        $theme->getHeader();
        echo '<div class="cms-events-public"><div class="cms-events-container"><h1>404</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p><a class="cms-events-btn" href="' . htmlspecialchars(rtrim((string) SITE_URL, '/') . $backUrl, ENT_QUOTES, 'UTF-8') . '">Zurück</a></div></div>';
        $theme->getFooter();
    }

    private function cleanQuery(mixed $value): string
    {
        $value = is_scalar($value) ? trim(strip_tags((string) $value)) : '';
        return function_exists('mb_substr') ? (string) mb_substr($value, 0, 120, 'UTF-8') : substr($value, 0, 120);
    }

    private function pageNumber(): int
    {
        $raw = $_GET['page'] ?? ($_GET['paged'] ?? 1);
        if (is_array($raw)) {
            return 1;
        }

        return max(1, min(9999, (int) $raw));
    }

    /** @return array{current:int,total:int,per_page:int,total_pages:int} */
    private function paginationData(int $page, int $total, int $perPage): array
    {
        $totalPages = max(1, (int) ceil($total / max(1, $perPage)));

        return [
            'current' => max(1, min($page, $totalPages)),
            'total' => max(0, $total),
            'per_page' => max(1, $perPage),
            'total_pages' => $totalPages,
        ];
    }

    private function cleanSlug(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('/[^a-zA-Z0-9_-]+/', '', $value) ?? '';
        return substr($value, 0, 255);
    }

    /** Suchparameter als Text; Arrays (`?q[]=`) zählen als nicht gesetzt. */
    private static function queryValue(string $key, string $default = ''): string
    {
        $value = $_GET[$key] ?? $default;

        return is_scalar($value) ? (string) $value : $default;
    }
}
