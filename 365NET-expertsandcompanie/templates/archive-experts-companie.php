<?php
/**
 * Public Archive Template – Experts & Companie Hub.
 *
 * @package CMS_365NET_ExpertsAndCompanie
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

// Styles (style.css + Design-Variablen) bindet der Hook `head` als Stylesheet-Link ein – keine Inline-Styles (CSP).

$experts = array_values(array_filter(array_map(
    static fn($item): ?object => is_object($item) ? $item : (is_array($item) ? (object) $item : null),
    (array) ($experts ?? [])
)));
$companies = array_values(array_filter(array_map(
    static fn($item): ?object => is_object($item) ? $item : (is_array($item) ? (object) $item : null),
    (array) ($companies ?? [])
)));

$filters = is_array($filters ?? null) ? $filters : [];
$q = trim((string) ($filters['q'] ?? ''));
$city = trim((string) ($filters['city'] ?? ''));
$settings = is_array($settings ?? null) ? $settings : [];
$type = trim((string) ($filters['type'] ?? 'all'));
if (!in_array($type, ['all', 'experts', 'companies'], true)) {
    $type = 'all';
}

$showExperts = in_array($type, ['all', 'experts'], true);
$showCompanies = in_array($type, ['all', 'companies'], true);

$hubUrl = CMS_365NET_Experts_And_Companie_I18n::baseUrl() . '/experts-companie';

// Der Hub zeigt nur die ersten Karten je Bereich; vollständig (mit Seiten) sind die Verzeichnisse.
$expertsTotal = max(count($experts), (int) ($totals['experts'] ?? 0));
$companiesTotal = max(count($companies), (int) ($totals['companies'] ?? 0));
$listQuery = http_build_query(array_filter(['q' => $q, 'city' => $city], static fn(string $value): bool => $value !== ''));
$listUrl = static fn(string $path): string => CMS_365NET_Experts_And_Companie_I18n::baseUrl() . $path . ($listQuery !== '' ? '?' . $listQuery : '');

$e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$mediaUrl = static fn(mixed $value): string => class_exists('CMS_365NET_Experts_And_Companie') ? CMS_365NET_Experts_And_Companie::normalizeMediaUrl((string) $value) : trim((string) $value);

$setting = static function (string $key, string $default) use ($settings): string {
    $value = trim((string) ($settings[$key] ?? ''));
    return $value !== '' ? $value : CMS_365NET_Experts_And_Companie_I18n::text($default);
};

$hubHeaderTextEnabled = $setting('hub_header_text_enabled', '1') !== '0';
$hubHeaderHasTextContent = $hubHeaderTextEnabled;
$isAllowedHeaderUrl = static function (string $url): bool {
    $url = trim($url);
    if ($url === '') {
        return false;
    }

    return str_starts_with($url, '/') || preg_match('#^https?://#i', $url) === 1;
};
$hubHeaderButtons = [];
for ($buttonIndex = 1; $buttonIndex <= 3; $buttonIndex++) {
    $text = trim($setting('hub_header_btn_' . $buttonIndex . '_text', ''));
    $url = trim($setting('hub_header_btn_' . $buttonIndex . '_url', ''));
    if ($text === '' || !$isAllowedHeaderUrl($url)) {
        continue;
    }

    $hubHeaderButtons[] = ['text' => $text, 'url' => $url];
}

$expertInitials = static function (object $expert): string {
    $first = trim((string) ($expert->first_name ?? ''));
    $last = trim((string) ($expert->last_name ?? ''));
    return CMS_365NET_Experts_And_Companie::initials(mb_substr($first, 0, 1, 'UTF-8') . ' ' . $last, 'EX');
};

$expertName = static function (object $expert): string {
    $first = trim((string) ($expert->first_name ?? ''));
    $last = trim((string) ($expert->last_name ?? ''));
    $full = trim($first . ' ' . $last);
    return $full !== '' ? $full : 'Expert #' . (int) ($expert->id ?? 0);
};

$companyInitials = static function (object $company): string {
    return CMS_365NET_Experts_And_Companie::initials((string) ($company->name ?? ''), 'CO');
};

$companyPartnerLabel = static function (object $company): string {
    if ((int) ($company->is_sponsor ?? 0) === 1) {
        return 'Sponsor';
    }
    if ((int) ($company->is_top_partner ?? 0) === 1) {
        return 'Top-Partner';
    }
    if ((int) ($company->is_partner ?? 0) === 1) {
        return 'Partner';
    }

    return 'Unternehmen';
};
?>

<div class="cms-excomp-public">
    <div class="cms-excomp-container">
        <section class="cms-excomp-hero cms-excomp-hero--compact<?= $hubHeaderButtons !== [] ? ' cms-excomp-hero--has-actions' : '' ?><?= !$hubHeaderHasTextContent ? ' cms-excomp-hero--no-text' : '' ?>" aria-label="Experts and Companies Hub">
            <?php if ($hubHeaderTextEnabled): ?>
                <span class="cms-excomp-kicker"><?= $e($setting('hub_archive_kicker', '365 Network Hub')) ?></span>
                <h1><?= $e($setting('hub_archive_title', 'Experts & Companie')) ?></h1>
                <p class="cms-excomp-hero__description"><?= $e($setting('hub_archive_description', 'Gemeinsame Übersicht im Event-&-Speaker-Stil: Experten in Orange, Firmen in Grün. Datenquelle ist vollständig die integrierte Plugin-Datenbank.')) ?></p>
            <?php endif; ?>
            <?php if ($hubHeaderButtons !== []): ?>
                <div class="cms-excomp-hero__actions" aria-label="<?= $t('Header-Aktionen') ?>">
                    <?php foreach ($hubHeaderButtons as $button): ?>
                        <a class="cms-excomp-hero__action" href="<?= $e((string) $button['url']) ?>"><?= $e((string) $button['text']) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <form method="GET" action="<?= $e($hubUrl) ?>" class="cms-excomp-search" role="search" aria-label="<?= $t('Experts and Companies Suche') ?>">
            <input type="search" name="q" value="<?= $e($q) ?>" placeholder="<?= $t('Name, Firma, Branche, Position …') ?>" aria-label="<?= $t('Suche nach Name, Firma, Branche oder Position') ?>">
            <input type="text" name="city" value="<?= $e($city) ?>" placeholder="<?= $t('Stadt …') ?>" aria-label="<?= $t('Stadt') ?>">
            <select name="type" aria-label="<?= $t('Typ wählen') ?>">
                <option value="all"<?= $type === 'all' ? ' selected' : '' ?>><?= $t('Alle') ?></option>
                <option value="experts"<?= $type === 'experts' ? ' selected' : '' ?>><?= $t('Nur Experts') ?></option>
                <option value="companies"<?= $type === 'companies' ? ' selected' : '' ?>><?= $t('Nur Companies') ?></option>
            </select>
            <button type="submit"><?= $e($setting('search_button_label', 'Suchen')) ?></button>
            <?php if ($q !== '' || $city !== '' || $type !== 'all'): ?>
                <a href="<?= $e($hubUrl) ?>" class="cms-excomp-reset"><?= $e($setting('reset_button_label', 'Zurücksetzen')) ?></a>
            <?php endif; ?>
        </form>
    </div>

    <div class="cms-excomp-container cms-excomp-content">
        <?php if ($showExperts): ?>
            <section class="cms-excomp-section cms-excomp-section--experts" aria-label="Experts">
                <header class="cms-excomp-section-head">
                    <h2>Experts</h2>
                    <span><?= $expertsTotal ?> <?= $t('Treffer') ?><?php if ($expertsTotal > count($experts)): ?> · <a href="<?= $e($listUrl('/experts')) ?>"><?= $t('Alle Experts anzeigen') ?></a><?php endif; ?></span>
                </header>

                <?php if (empty($experts)): ?>
                    <div class="cms-excomp-empty">
                        <p><?= $t('Keine Experts für den aktuellen Filter gefunden.') ?></p>
                    </div>
                <?php else: ?>
                    <div class="cms-excomp-grid">
                        <?php foreach ($experts as $expert): ?>
                            <?php
                            $name = $expertName($expert);
                            $detailUrl = trim((string) ($expert->detail_url ?? ''));
                            $availability = trim((string) ($expert->availability ?? ''));
                            $position = trim((string) ($expert->position ?? ''));
                            $company = trim((string) ($expert->company ?? ''));
                            $location = trim((string) ($expert->location_city ?? ''));
                            $photo = $mediaUrl($expert->photo_url ?? '');
                            $linkedSpeaker = is_object($expert->linked_speaker ?? null) ? $expert->linked_speaker : null;
                            $linkedCompany = is_object($expert->linked_company ?? null) ? $expert->linked_company : null;
                            $speakerSlug = trim((string) ($linkedSpeaker->slug ?? ''));
                            $speakerName = trim((string) ($linkedSpeaker->display_name ?? ''));
                            $linkedCompanyName = trim((string) ($linkedCompany->name ?? ''));
                            ?>
                            <article class="cms-excomp-card cms-excomp-card--expert">
                                <div class="cms-excomp-card-head">
                                    <?php if ($photo !== ''): ?>
                                        <img src="<?= $e($photo) ?>" alt="<?= $e($name) ?>" loading="lazy" class="cms-excomp-avatar">
                                    <?php else: ?>
                                        <span class="cms-excomp-avatar cms-excomp-avatar--fallback"><?= $e($expertInitials($expert)) ?></span>
                                    <?php endif; ?>
                                    <div>
                                        <h3><?= $e($name) ?></h3>
                                        <?php if ($position !== ''): ?><p><?= $e($position) ?></p><?php endif; ?>
                                    </div>
                                </div>

                                <div class="cms-excomp-card-meta">
                                    <?php if ($company !== ''): ?><span><?= $e($company) ?></span><?php endif; ?>
                                    <?php if ($location !== ''): ?><span><?= $e($location) ?></span><?php endif; ?>
                                    <?php if ($availability !== ''): ?><span class="cms-excomp-badge"><?= $e(CMS_365NET_Experts_And_Companie_I18n::value($availability)) ?></span><?php endif; ?>
                                </div>

                                <?php if ($linkedSpeaker !== null || $linkedCompany !== null): ?>
                                    <div class="cms-excomp-linked">
                                        <?php if ($linkedSpeaker !== null): ?>
                                            <a class="cms-excomp-linked-item" href="<?= $e($speakerSlug !== '' ? (CMS_365NET_Experts_And_Companie_I18n::baseUrl() . '/speakers/' . rawurlencode($speakerSlug)) : (CMS_365NET_Experts_And_Companie_I18n::baseUrl() . '/speakers')) ?>">🎤 <?= $e($speakerName !== '' ? $speakerName : 'Speaker') ?></a>
                                        <?php endif; ?>
                                        <?php if ($linkedCompany !== null): ?>
                                            <?php $linkedCompanyId = (int) ($linkedCompany->id ?? 0); ?>
                                            <a class="cms-excomp-linked-item" href="<?= $e($linkedCompanyId > 0 ? (CMS_365NET_Experts_And_Companie_I18n::baseUrl() . '/companies/' . $linkedCompanyId) : (CMS_365NET_Experts_And_Companie_I18n::baseUrl() . '/companies')) ?>">🏢 <?= $e($linkedCompanyName !== '' ? $linkedCompanyName : 'Company') ?></a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ($detailUrl !== ''): ?>
                                    <a class="cms-excomp-card-link" href="<?= $e($detailUrl) ?>"><?= $t('Profil öffnen') ?></a>
                                <?php else: ?>
                                    <span class="cms-excomp-card-link is-disabled"><?= $t('Kein Profil verfügbar') ?></span>
                                <?php endif; ?>

                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($showCompanies): ?>
            <section class="cms-excomp-section cms-excomp-section--companies" aria-label="Companies">
                <header class="cms-excomp-section-head">
                    <h2><?= $t('Firmen') ?></h2>
                    <span><?= $companiesTotal ?> <?= $t('Treffer') ?><?php if ($companiesTotal > count($companies)): ?> · <a href="<?= $e($listUrl('/companies')) ?>"><?= $t('Alle Firmen anzeigen') ?></a><?php endif; ?></span>
                </header>

                <?php if (empty($companies)): ?>
                    <div class="cms-excomp-empty">
                        <p><?= $t('Keine Firmen für den aktuellen Filter gefunden.') ?></p>
                    </div>
                <?php else: ?>
                    <div class="cms-excomp-grid">
                        <?php foreach ($companies as $company): ?>
                            <?php
                            $name = trim((string) ($company->name ?? ''));
                            $name = $name !== '' ? $name : 'Company #' . (int) ($company->id ?? 0);
                            $detailUrl = trim((string) ($company->detail_url ?? ''));
                            $industry = trim((string) ($company->industry ?? ''));
                            $location = trim((string) ($company->location_city ?? ''));
                            $website = trim((string) ($company->website ?? ''));
                            $logo = $mediaUrl($company->logo_url ?? '');
                            $linkedExperts = is_array($company->linked_experts ?? null) ? $company->linked_experts : [];
                            $linkedSpeakers = is_array($company->linked_speakers ?? null) ? $company->linked_speakers : [];
                            ?>
                            <article class="cms-excomp-card cms-excomp-card--company">
                                <div class="cms-excomp-card-head">
                                    <?php if ($logo !== ''): ?>
                                        <img src="<?= $e($logo) ?>" alt="<?= $e($name) ?>" loading="lazy" class="cms-excomp-avatar cms-excomp-avatar--company">
                                    <?php else: ?>
                                        <span class="cms-excomp-avatar cms-excomp-avatar--fallback cms-excomp-avatar--company"><?= $e($companyInitials($company)) ?></span>
                                    <?php endif; ?>
                                    <div>
                                        <h3><?= $e($name) ?></h3>
                                        <?php if ($industry !== ''): ?><p><?= $e($industry) ?></p><?php endif; ?>
                                    </div>
                                </div>

                                <div class="cms-excomp-card-meta">
                                    <span><?= $t($companyPartnerLabel($company)) ?></span>
                                    <?php if ($location !== ''): ?><span><?= $e($location) ?></span><?php endif; ?>
                                    <?php if ($website !== ''): ?><span><?= $e(parse_url($website, PHP_URL_HOST) ?: $website) ?></span><?php endif; ?>
                                </div>

                                <?php if ($linkedExperts !== [] || $linkedSpeakers !== []): ?>
                                    <div class="cms-excomp-linked">
                                        <?php foreach (array_slice($linkedExperts, 0, 2) as $linkedExpert): ?>
                                            <?php
                                            if (!is_object($linkedExpert)) {
                                                continue;
                                            }
                                            $linkedExpertName = trim((string) (($linkedExpert->first_name ?? '') . ' ' . ($linkedExpert->last_name ?? '')));
                                            if ($linkedExpertName === '') {
                                                $linkedExpertName = 'Expert #' . (int) ($linkedExpert->id ?? 0);
                                            }
                                            $linkedExpertId = (int) ($linkedExpert->id ?? 0);
                                            ?>
                                            <a class="cms-excomp-linked-item" href="<?= $e($linkedExpertId > 0 ? (CMS_365NET_Experts_And_Companie_I18n::baseUrl() . '/experts/' . $linkedExpertId) : (CMS_365NET_Experts_And_Companie_I18n::baseUrl() . '/experts')) ?>">👤 <?= $e($linkedExpertName) ?></a>
                                        <?php endforeach; ?>

                                        <?php foreach (array_slice($linkedSpeakers, 0, 2) as $linkedSpeaker): ?>
                                            <?php
                                            if (!is_object($linkedSpeaker)) {
                                                continue;
                                            }
                                            $linkedSpeakerName = trim((string) ($linkedSpeaker->display_name ?? ''));
                                            if ($linkedSpeakerName === '') {
                                                $linkedSpeakerName = 'Speaker #' . (int) ($linkedSpeaker->id ?? 0);
                                            }
                                            $linkedSpeakerSlug = trim((string) ($linkedSpeaker->slug ?? ''));
                                            $linkedSpeakerUrl = $linkedSpeakerSlug !== ''
                                                ? (CMS_365NET_Experts_And_Companie_I18n::baseUrl() . '/speakers/' . rawurlencode($linkedSpeakerSlug))
                                                : (CMS_365NET_Experts_And_Companie_I18n::baseUrl() . '/speakers');
                                            ?>
                                            <a class="cms-excomp-linked-item" href="<?= $e($linkedSpeakerUrl) ?>">🎤 <?= $e($linkedSpeakerName) ?></a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ($detailUrl !== ''): ?>
                                    <a class="cms-excomp-card-link" href="<?= $e($detailUrl) ?>"><?= $t('Company öffnen') ?></a>
                                <?php else: ?>
                                    <span class="cms-excomp-card-link is-disabled"><?= $t('Kein Profil verfügbar') ?></span>
                                <?php endif; ?>

                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
</div><?php /* kein zweites <main>: das Theme liefert die Hauptregion */ ?>
