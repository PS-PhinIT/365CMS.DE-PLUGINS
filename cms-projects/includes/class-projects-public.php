<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class CMS_Projects_Public
{
    private static bool $renderingPublicProjectsPage = false;

    public function __construct(private readonly CMS_Projects_Service $service)
    {
        $this->requireSharedPublicI18n();
    }

    public static function isRenderingPublicProjectsPage(): bool
    {
        return self::$renderingPublicProjectsPage;
    }

    public function registerRoutes(object $router): void
    {
        if (!method_exists($router, 'addRoute')) {
            return;
        }

        $router->addRoute('GET', '/projects', [$this, 'archivePage']);
        $router->addRoute('GET', '/projects/:slug', [$this, 'singlePage']);
        $router->addRoute('GET', '/en/projects', [$this, 'archivePage']);
        $router->addRoute('GET', '/en/projects/:slug', [$this, 'singlePage']);
    }

    public function archivePage(): void
    {
        $projects = $this->service->getPublicProjects();
        $currentProject = null;
        $dashboard = null;
        $this->renderTemplate($projects, $currentProject, $dashboard, 'archive');
    }

    public function singlePage(string $slug = ''): void
    {
        $slug = trim($slug) !== '' ? $slug : (string) ($_GET['slug'] ?? '');
        $slug = preg_replace('/[^a-z0-9\-_]/i', '', $slug) ?? '';
        $slug = substr($slug, 0, 120);
        $project = $this->service->findProjectBySlug($slug, 'public');
        if ($project === null || ($project['visibility'] ?? '') !== 'public') {
            $this->renderNotFound();
            return;
        }

        $projects = $this->service->getPublicProjects();
        $dashboard = $this->service->getProjectDashboardPayload((int) $project['id'], 'public');
        if ($dashboard === null) {
            $this->renderNotFound();
            return;
        }

        $this->renderTemplate($projects, $project, $dashboard, 'single');
    }

    private function renderTemplate(array $projects, ?array $currentProject, ?array $dashboard, string $view): void
    {
        self::$renderingPublicProjectsPage = true;
        $publicLang = function_exists('cms_plugin_public_language') ? cms_plugin_public_language() : 'de';
        $this->setPageMeta($currentProject, $publicLang);
        $theme = class_exists('CMS\\ThemeManager') ? \CMS\ThemeManager::instance() : null;
        try {
            if ($theme !== null) {
                $theme->getHeader();
            }

            include CMS_PROJECTS_PLUGIN_DIR . 'templates/public-projects.php';

            if ($theme !== null) {
                $theme->getFooter();
            }
        } finally {
            self::$renderingPublicProjectsPage = false;
        }
    }

    /** Titel, Beschreibung und Canonical für den Seitenkopf; muss vor getHeader() laufen. */
    private function setPageMeta(?array $project, string $lang): void
    {
        if (!class_exists('CMS\\Services\\SEOService')) {
            return;
        }

        $title = $this->publicText('archive_title');
        $description = $this->publicText('archive_description');
        $path = 'projects';
        if ($project !== null) {
            $title = (string) ($project['name'] ?? '');
            $description = trim((string) (($project['summary'] ?? '') !== '' ? $project['summary'] : ($project['description'] ?? '')));
            $path .= '/' . rawurlencode((string) ($project['slug'] ?? ''));
        }

        try {
            \CMS\Services\SEOService::getInstance()->setRequestMeta([
                'title' => $title,
                'description' => mb_substr((string) preg_replace('/\s+/u', ' ', $description), 0, 160),
                'canonical_url' => rtrim((string) (defined('SITE_URL') ? SITE_URL : ''), '/') . ($lang === 'en' ? '/en/' : '/') . $path,
                'robots_index' => true,
                'robots_follow' => true,
            ]);
        } catch (\Throwable $e) {
            error_log('[cms-projects] SEO-Angaben nicht gesetzt: ' . $e->getMessage());
        }
    }

    private function renderNotFound(): void
    {
        http_response_code(404);
        header('X-Robots-Tag: noindex, nofollow', true);
        $lang = function_exists('cms_plugin_public_language') ? cms_plugin_public_language() : 'de';
        $archivePath = function_exists('cms_plugin_public_localized_path') ? (string) cms_plugin_public_localized_path('projects', $lang) : ($lang === 'en' ? '/en/projects' : '/projects');
        $theme = class_exists('CMS\\ThemeManager') ? \CMS\ThemeManager::instance() : null;
        self::$renderingPublicProjectsPage = true;
        try {
            $theme?->getHeader();
            echo '<div class="cp-public-shell"><h1>' . htmlspecialchars($this->publicText('project_not_found'), ENT_QUOTES, 'UTF-8') . '</h1>'
                . '<p><a href="' . htmlspecialchars($archivePath, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($this->publicText('back_to_archive'), ENT_QUOTES, 'UTF-8') . '</a></p></div>';
            $theme?->getFooter();
        } finally {
            self::$renderingPublicProjectsPage = false;
        }
    }

    private function publicText(string $key): string
    {
        $lang = function_exists('cms_plugin_public_language') ? cms_plugin_public_language() : 'de';
        $messages = [
            'project_not_found' => ['de' => 'Projekt nicht gefunden', 'en' => 'Project not found'],
            'back_to_archive' => ['de' => 'Zur Projektübersicht', 'en' => 'Back to all projects'],
            'archive_title' => ['de' => 'Öffentliche Projektübersicht', 'en' => 'Public project overview'],
            'archive_description' => ['de' => 'Projekt-Dashboards, Statusinformationen und Boards im öffentlichen Zugriff.', 'en' => 'Project dashboards, status updates, and boards available publicly.'],
        ];

        $entry = $messages[$key] ?? ['de' => $key, 'en' => $key];
        return $lang === 'en' ? (string) ($entry['en'] ?? $entry['de'] ?? $key) : (string) ($entry['de'] ?? $key);
    }

    private function requireSharedPublicI18n(): void
    {
        $pluginsRoot = realpath(dirname(CMS_PROJECTS_PLUGIN_DIR));
        if ($pluginsRoot === false) {
            return;
        }

        $sharedFile = $pluginsRoot . DIRECTORY_SEPARATOR . 'shared' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'plugin-public-i18n.php';
        $resolvedSharedFile = realpath($sharedFile);
        if ($resolvedSharedFile === false || !is_file($resolvedSharedFile)) {
            return;
        }

        $normalizedPluginsRoot = rtrim(str_replace('\\', '/', $pluginsRoot), '/');
        $normalizedSharedFile = str_replace('\\', '/', $resolvedSharedFile);
        if (!str_starts_with($normalizedSharedFile, $normalizedPluginsRoot . '/')) {
            error_log('[cms-projects] blocked shared public i18n include outside plugin root');
            return;
        }

        require_once $resolvedSharedFile;
    }
}
