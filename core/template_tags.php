<?php
declare(strict_types=1);

use Core\Database;
use Core\Hooks;
use Core\Router;
use Core\Security;
use Core\I18n;
use Core\ContentOrder;

/**
 * Modo CMS — Theme Template Tags.
 *
 * These helpers extend the theme API. Every function is wrapped in a
 * function_exists() guard so this file can be loaded safely next to
 * GetSimpleCompat.php and frontend.php (which already define get_header(),
 * get_footer(), get_site_url() and theme_footer()).
 */

/**
 * Executes head hooks (plugins, injected assets).
 */
if (!function_exists('get_header')) {
    function get_header(): void {
        Hooks::doAction('theme-header');
    }
}

/**
 * Executes footer hooks (scripts, analytics, plugin modules).
 */
if (!function_exists('get_footer')) {
    function get_footer(): void {
        Hooks::doAction('theme-footer');
    }
}

/**
 * Outputs the sanitized site title.
 */
if (!function_exists('get_site_title')) {
    function get_site_title(): string {
        return Security::sanitize(Router::getOption('site_title', 'Modo CMS'));
    }
}

/**
 * Outputs the sanitized site description/tagline.
 */
if (!function_exists('get_site_description')) {
    function get_site_description(): string {
        return Security::sanitize(Router::getOption('site_description', ''));
    }
}

/**
 * Outputs the absolute site URL (with trailing slash).
 */
if (!function_exists('get_site_url')) {
    function get_site_url(): string {
        return site_url('', false);
    }
}

/**
 * Resolves the active theme directory URL (base subfolder aware).
 */
if (!function_exists('get_theme_url')) {
    function get_theme_url(): string {
        $theme = Router::getOption('active_theme', 'default');
        $base = class_exists('Core\\Router') ? Router::getBaseSubdirectory() : '';
        return rtrim($base, '/') . '/themes/' . $theme;
    }
}

/**
 * Returns the id of the CSS grid / framework selected in Settings
 * (e.g. "bootstrap", "bulma", "uikit"… or "none").
 */
if (!function_exists('active_grid')) {
    function active_grid(): string {
        return class_exists('Core\\CssFramework') ? \Core\CssFramework::active() : 'none';
    }
}

/**
 * Returns the public URLs of the active grid framework's bundled stylesheets.
 * The frontend <head> injection already emits them through theme_head(), so
 * this helper is mainly meant for advanced theme customisation.
 *
 * @return array<int,string>
 */
if (!function_exists('grid_css_urls')) {
    function grid_css_urls(): array {
        return class_exists('Core\\CssFramework') ? \Core\CssFramework::cssUrls() : [];
    }
}

/**
 * Renders an accessible Bootstrap navigation bar built from top-level pages.
 * Outputs <li class="nav-item"><a class="nav-link"> items, ready for .navbar-nav.
 */
if (!function_exists('get_theme_menu_items')) {
    /**
     * Returns the links of a menu built in the Navigation manager
     * (admin/menus.php) as a nested tree. Empty array when the menu does not
     * exist or holds no links.
     *
     * @return array<int,array<string,mixed>>
     */
    function get_theme_menu_items(string $slug = 'main-menu'): array {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT id FROM menus WHERE slug = :s LIMIT 1");
            $stmt->execute([':s' => $slug]);
            $menuId = $stmt->fetchColumn();
            if (!$menuId) {
                return [];
            }

            $stmt = $db->prepare("SELECT * FROM menu_items WHERE menu_id = :m ORDER BY parent_id ASC, sort_order ASC, id ASC");
            $stmt->execute([':m' => $menuId]);
            $items = $stmt->fetchAll();
            if (empty($items)) {
                return [];
            }

            $items = Hooks::applyFilters('clean_menu_raw_items', $items, $slug);

            $lookup = [];
            foreach ($items as $item) {
                $item['children'] = [];
                $lookup[$item['id']] = $item;
            }

            $tree = [];
            foreach ($lookup as $id => &$item) {
                if ($item['parent_id'] && isset($lookup[$item['parent_id']])) {
                    $lookup[$item['parent_id']]['children'][] = &$item;
                } else {
                    $tree[] = &$item;
                }
            }
            unset($item);

            return $tree;
        } catch (\Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('render_pages_fallback_menu')) {
    /**
     * Fallback navigation used when no Navigation-manager menu is available:
     * auto-generates a Bootstrap nav from top-level published pages.
     */
    function render_pages_fallback_menu(string $ulClass): void {
        $db = Database::getConnection();
        $currentLang = I18n::getLocale();

        $stmt = $db->prepare("
            SELECT title, slug
            FROM pages
            WHERE type = 'page' AND status = 'published' AND deleted_at IS NULL AND (published_at IS NULL OR published_at <= datetime('now')) AND parent_id = 0
              AND (lang = :lg OR lang = '')
            ORDER BY " . ContentOrder::pagesOrder('') . "
        ");
        $stmt->execute([':lg' => $currentLang]);
        $pages = $stmt->fetchAll();

        $currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $basePrefix = class_exists('Core\\Router') ? Router::getBaseSubdirectory() : '';
        $homePath = $basePrefix === '' ? '/' : $basePrefix . '/';

        echo '<ul class="' . htmlspecialchars($ulClass, ENT_QUOTES, 'UTF-8') . '">';

        // Home link
        $homeActive = (rtrim($currentPath, '/') === rtrim($homePath, '/')) ? ' active' : '';
        echo '<li class="nav-item"><a class="nav-link' . $homeActive . '" href="' . htmlspecialchars(site_url('', false), ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars(__('Home'), ENT_QUOTES, 'UTF-8') . '</a></li>';

        foreach ($pages as $p) {
            $url = page_url($p, false);
            $isActive = (rtrim($currentPath, '/') === rtrim($url, '/')) ? ' active' : '';
            echo '<li class="nav-item">';
            echo '<a class="nav-link' . $isActive . '" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . Security::sanitize($p['title']) . '</a>';
            echo '</li>';
        }

        echo '</ul>';
    }
}
if (!function_exists('get_theme_menu')) {
    /**
     * Renders an accessible Bootstrap navigation bar.
     *
     * The links come from the Navigation manager (admin/menus.php); the menu is
     * selected via the "Header Menu" setting (option `header_menu_slug`). When
     * that menu is missing or empty the renderer falls back to an
     * auto-generated list of top-level published pages.
     */
    function get_theme_menu(string $ulClass = 'navbar-nav ms-auto mb-2 mb-lg-0'): void {
        $currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $basePrefix = class_exists('Core\\Router') ? Router::getBaseSubdirectory() : '';
        $homePath = $basePrefix === '' ? '/' : $basePrefix . '/';

        $menuSlug = class_exists('Core\\Router') ? Router::getOption('header_menu_slug', 'main-menu') : 'main-menu';
        $tree = get_theme_menu_items($menuSlug);

        // Fallback: no configured menu -> auto-generate from pages.
        if (empty($tree)) {
            render_pages_fallback_menu($ulClass);
            return;
        }

        $isActive = static function (string $targetUrl) use ($currentPath, $basePrefix, $homePath): bool {
            if ($targetUrl === $currentPath || rtrim($targetUrl, '/') === rtrim($currentPath, '/')) {
                return true;
            }
            if ($targetUrl !== '/' && $targetUrl !== $homePath && str_starts_with((string)$currentPath, rtrim($targetUrl, '/') . '/')) {
                return true;
            }
            return false;
        };

        $resolveUrl = static function (string $rawUrl): string {
            if ($rawUrl === '') {
                return '#';
            }
            if (str_starts_with($rawUrl, 'http://') || str_starts_with($rawUrl, 'https://') || str_starts_with($rawUrl, '#') || str_starts_with($rawUrl, 'mailto:') || str_starts_with($rawUrl, 'tel:')) {
                return $rawUrl;
            }
            return site_url(resolve_page_hierarchy_path($rawUrl), false);
        };

        $renderChildren = static function (array $nodes, int $depth) use (&$renderChildren, $resolveUrl, $isActive): void {
            echo '<ul class="dropdown-menu">';
            foreach ($nodes as $node) {
                $hasChild = !empty($node['children']);
                $targetUrl = $resolveUrl((string)$node['url']);
                $active = $isActive($targetUrl) ? ' active' : '';
                $target = htmlspecialchars((string)($node['target'] ?? '_self'), ENT_QUOTES, 'UTF-8');
                $href = htmlspecialchars($targetUrl, ENT_QUOTES, 'UTF-8');
                $title = htmlspecialchars((string)$node['title'], ENT_QUOTES, 'UTF-8');

                if ($hasChild) {
                    echo '<li class="dropdown-submenu">';
                    echo '<a class="dropdown-item dropdown-toggle' . $active . '" href="' . $href . '" target="' . $target . '" data-bs-toggle="dropdown" aria-expanded="false">' . $title . '</a>';
                    $renderChildren($node['children'], $depth + 1);
                    echo '</li>';
                } else {
                    echo '<li><a class="dropdown-item' . $active . '" href="' . $href . '" target="' . $target . '">' . $title . '</a></li>';
                }
            }
            echo '</ul>';
        };

        echo '<ul class="' . htmlspecialchars($ulClass, ENT_QUOTES, 'UTF-8') . '">';
        foreach ($tree as $node) {
            $hasChild = !empty($node['children']);
            $targetUrl = $resolveUrl((string)$node['url']);
            $active = $isActive($targetUrl) ? ' active' : '';
            $target = htmlspecialchars((string)($node['target'] ?? '_self'), ENT_QUOTES, 'UTF-8');
            $href = htmlspecialchars($targetUrl, ENT_QUOTES, 'UTF-8');
            $title = htmlspecialchars((string)$node['title'], ENT_QUOTES, 'UTF-8');

            if ($hasChild) {
                echo '<li class="nav-item dropdown">';
                echo '<a class="nav-link dropdown-toggle' . $active . '" href="' . $href . '" target="' . $target . '" role="button" data-bs-toggle="dropdown" aria-expanded="false">' . $title . '</a>';
                $renderChildren($node['children'], 1);
                echo '</li>';
            } else {
                echo '<li class="nav-item">';
                echo '<a class="nav-link' . $active . '" href="' . $href . '" target="' . $target . '">' . $title . '</a>';
                echo '</li>';
            }
        }
        echo '</ul>';
    }
}

/**
 * Fetches recent published blog posts for listings/sidebars.
 */
if (!function_exists('get_recent_posts')) {
    function get_recent_posts(int $limit = 6): array {
        $db = Database::getConnection();
        $currentLang = I18n::getLocale();

        $stmt = $db->prepare("
            SELECT p.*, u.username as author_name
            FROM pages p
            LEFT JOIN users u ON p.author_id = u.id
            WHERE p.type = 'post' AND p.status = 'published' AND p.deleted_at IS NULL AND (p.published_at IS NULL OR p.published_at <= datetime('now'))
              AND (p.lang = :lg OR p.lang = '')
            ORDER BY " . ContentOrder::postsOrder('p', 'created_at') . "
            LIMIT :limit
        ");
        $stmt->bindValue(':lg', $currentLang, PDO::PARAM_STR);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}

/**
 * Returns published pages, optionally filtered by parent, language and limit.
 * When manual content ordering is enabled the result follows the order set in
 * the Content list; otherwise it keeps the historical id order.
 *
 * Supported arguments: parent_id (int), lang (string|'all'), limit (int).
 */
if (!function_exists('get_pages')) {
    function get_pages(array $args = []): array {
        $db = Database::getConnection();
        $lang = isset($args['lang']) ? (string) $args['lang'] : I18n::getLocale();
        $parentId = array_key_exists('parent_id', $args) ? (int) $args['parent_id'] : null;
        $limit = max(0, (int) ($args['limit'] ?? 0));

        $where = [
            "p.type = 'page'",
            "p.status = 'published'",
            "p.deleted_at IS NULL",
            "(p.published_at IS NULL OR p.published_at <= datetime('now'))",
        ];
        $params = [];

        if ($parentId !== null) {
            $where[] = 'p.parent_id = :parent_id';
            $params[':parent_id'] = $parentId;
        }
        if ($lang !== 'all') {
            $where[] = "(p.lang = :lang OR p.lang = '')";
            $params[':lang'] = $lang;
        }

        $sql = 'SELECT p.* FROM pages p WHERE ' . implode(' AND ', $where)
            . ' ORDER BY ' . ContentOrder::pagesOrder('p');
        if ($limit > 0) {
            $sql .= ' LIMIT :limit';
        }

        $stmt = $db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        if ($limit > 0) {
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt->fetchAll();
    }
}

/**
 * Outputs header scripts (settings + plugin hooks).
 */
if (!function_exists('theme_header')) {
    function theme_header(): void {
        $headScripts = Router::getOption('custom_head_scripts', '');
        if ($headScripts !== '') {
            echo $headScripts . "\n";
        }

        if (class_exists('Hooks')) {
            Hooks::doAction('theme-header');
        }
    }
}

/**
 * Outputs footer scripts (settings + plugin hooks).
 */
if (!function_exists('theme_footer')) {
    function theme_footer(): void {
        $footerScripts = Router::getOption('custom_footer_scripts', '');
        if ($footerScripts !== '') {
            echo $footerScripts . "\n";
        }

        if (class_exists('Hooks')) {
            Hooks::doAction('theme-footer');
        }
    }
}

/**
 * Resolves a live-customizer theme modification (theme_mods) value.
 *
 * Values published from the Customizer are read here; while a live preview
 * session is active the unsaved draft overlay is returned instead.
 */
if (!function_exists('get_theme_mod')) {
    function get_theme_mod(string $key, mixed $default = ''): mixed {
        if (!class_exists('Core\\Customizer')) {
            return $default;
        }
        return \Core\Customizer::getMod($key, $default);
    }
}

/**
 * Echoes a sanitized live-customizer value (escaped for HTML output).
 */
if (!function_exists('the_theme_mod')) {
    function the_theme_mod(string $key, mixed $default = ''): void {
        $value = get_theme_mod($key, $default);
        echo htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Resolves a customizer link value for use in href/src attributes.
 *
 * Internal-link controls store a site-relative path (already including the
 * language prefix). This helper prepends the installation subfolder without
 * adding the language prefix a second time. Absolute URLs, mailto:, tel: and
 * fragments are returned unchanged.
 */
if (!function_exists('get_theme_mod_link')) {
    function get_theme_mod_link(string $key, string $default = ''): string {
        $value = trim((string) get_theme_mod($key, $default));
        if ($value === '') {
            return '';
        }
        if (preg_match('/^(javascript|data|vbscript|file):/i', $value) === 1) {
            return '';
        }

        if (preg_match('#^(https?:)?//#i', $value)
            || preg_match('/^(mailto:|tel:|#)/i', $value)) {
            return $value;
        }

        if (str_starts_with($value, '/')) {
            $base = class_exists('Core\\Router') ? \Core\Router::getBaseSubdirectory() : '';
            return $base . $value;
        }

        return site_url($value, false);
    }
}

if (!function_exists('the_theme_mod_link')) {
    function the_theme_mod_link(string $key, string $default = ''): void {
        echo htmlspecialchars(get_theme_mod_link($key, $default), ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Returns a rich-text (TinyMCE) customizer value without escaping it.
 * Only administrators can edit these values; never use it for untrusted input.
 */
if (!function_exists('get_theme_mod_html')) {
    function get_theme_mod_html(string $key, string $default = ''): string {
        return (string) get_theme_mod($key, $default);
    }
}

if (!function_exists('the_theme_mod_html')) {
    function the_theme_mod_html(string $key, string $default = ''): void {
        echo get_theme_mod_html($key, $default);
    }
}

/**
 * Outputs the CSS custom properties generated from the customizer controls that
 * declare a "css_var" mapping. Instant, hook-free live updates for colours,
 * sizes, etc. Safe to call inside <head>.
 */
if (!function_exists('customizer_css')) {
    function customizer_css(): void {
        if (!class_exists('Core\\Customizer')) {
            return;
        }
        echo \Core\Customizer::renderCssVars();
    }
}

/**
 * Loads every custom field for a page once per request. Templates often read
 * several fields; without this cache each get_meta() call is a separate query.
 *
 * @return array<string,array{value:string,type:string}>
 */
if (!function_exists('modo_page_meta_all')) {
    function modo_page_meta_all(int $pageId): array {
        static $cache = [];

        if ($pageId <= 0) {
            return [];
        }
        if (isset($cache[$pageId])) {
            return $cache[$pageId];
        }

        $cache[$pageId] = [];
        try {
            $stmt = Database::getConnection()->prepare("SELECT meta_key, meta_value, meta_type FROM page_meta WHERE page_id = :pid ORDER BY sort_order ASC, id ASC");
            $stmt->execute([':pid' => $pageId]);
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $cache[$pageId][(string)$row['meta_key']] = [
                    'value' => (string)($row['meta_value'] ?? ''),
                    'type'  => (string)($row['meta_type'] ?? 'text'),
                ];
            }
        } catch (\Throwable $e) {
            // Keep the empty map; the caller returns its default.
        }

        return $cache[$pageId];
    }
}

/**
 * Reads a custom field (metadata) attached to a page/post.
 *
 * When $pageId is omitted the value is resolved for the current page in the
 * loop. Values are cast according to the field "meta_type" (text, number,
 * boolean, json, gallery) so themes can use them directly.
 */
if (!function_exists('get_meta')) {
    function get_meta(string $key, mixed $default = '', ?int $pageId = null): mixed {
        $pageId = $pageId ?? (int) (ThemeState::$currentPage['id'] ?? 0);
        if ($pageId <= 0 || $key === '') {
            return $default;
        }
        try {
            $rows = modo_page_meta_all($pageId);
            if (!isset($rows[$key])) {
                return $default;
            }

            $row = ['meta_value' => $rows[$key]['value'], 'meta_type' => $rows[$key]['type']];
            $value = $row['meta_value'];
            return match ($row['meta_type'] ?? 'text') {
                'number'   => is_numeric($value) ? ($value + 0) : $default,
                'boolean', 'checkbox' => (bool) (int) $value,
                'json'     => (json_decode((string) $value, true) ?? $default),
                'gallery'  => \Core\MetaGallery::normalize($value),
                default    => (string) $value,
            };
        } catch (\Throwable $e) {
            return $default;
        }
    }
}

/**
 * Echoes a custom field value (escaped for safe HTML output).
 */
if (!function_exists('the_meta')) {
    function the_meta(string $key, mixed $default = ''): void {
        $value = get_meta($key, $default);
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value);
        }
        echo htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Returns all custom fields of a page as an associative array (key => value).
 *
 * @return array<string,mixed>
 */
if (!function_exists('get_all_meta')) {
    function get_all_meta(?int $pageId = null): array {
        $pageId = $pageId ?? (int) (ThemeState::$currentPage['id'] ?? 0);
        if ($pageId <= 0) {
            return [];
        }
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT meta_key, meta_value, meta_type FROM page_meta WHERE page_id = :pid ORDER BY sort_order ASC, id ASC");
            $stmt->execute([':pid' => $pageId]);
            $out = [];
            foreach ($stmt->fetchAll() as $row) {
                $value = $row['meta_value'];
                $out[$row['meta_key']] = match ($row['meta_type'] ?? 'text') {
                    'number'   => is_numeric($value) ? ($value + 0) : $value,
                    'boolean', 'checkbox' => (bool) (int) $value,
                    'json'     => (json_decode((string) $value, true) ?? $value),
                    'gallery'  => \Core\MetaGallery::normalize($value),
                    default    => (string) $value,
                };
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }
}

/**
 * Returns the predefined page type assigned to a document, including its
 * default field definitions. Returns null for classic pages/posts.
 *
 * @return array<string,mixed>|null
 */
if (!function_exists('get_page_type')) {
    function get_page_type(?int $pageId = null): ?array {
        $pageId = $pageId ?? (int) (ThemeState::$currentPage['id'] ?? 0);
        if ($pageId <= 0) {
            return null;
        }
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT page_type_id FROM pages WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $pageId]);
            $typeId = (int) $stmt->fetchColumn();
            if ($typeId <= 0) {
                return null;
            }

            return \Core\PageTypes::find($typeId);
        } catch (\Throwable $e) {
            return null;
        }
    }
}

/**
 * Returns the slug of the document's page type, or an empty string.
 */
if (!function_exists('page_type_slug')) {
    function page_type_slug(?int $pageId = null): string {
        $type = get_page_type($pageId);

        return (string) ($type['slug'] ?? '');
    }
}

/**
 * Checks whether the current (or given) document uses a page type slug.
 */
if (!function_exists('is_page_type')) {
    function is_page_type(string $slug, ?int $pageId = null): bool {
        $slug = trim($slug);
        if ($slug === '') {
            return false;
        }

        return page_type_slug($pageId) === $slug;
    }
}

/**
 * Returns a normalized custom-field gallery (items + options) for a page/post.
 *
 * @return array{
 *     items: array<int,array{image:string,alt:string,caption:string,link:string}>,
 *     options: array<string,string>
 * }
 */
if (!function_exists('get_meta_gallery')) {
    function get_meta_gallery(string $key, ?int $pageId = null): array {
        $pageId = $pageId ?? (int) (ThemeState::$currentPage['id'] ?? 0);
        if ($pageId <= 0 || $key === '') {
            return ['items' => [], 'options' => \Core\MetaGallery::defaultOptions()];
        }
        try {
            $rows = modo_page_meta_all($pageId);
            $value = $rows[$key]['value'] ?? '';
            return \Core\MetaGallery::normalize($value);
        } catch (\Throwable $e) {
            return ['items' => [], 'options' => \Core\MetaGallery::defaultOptions()];
        }
    }
}

/**
 * Renders a custom-field gallery as HTML. $args may override stored options,
 * e.g. echo meta_gallery('galeria', ['columns' => 4, 'lightbox' => 0]);
 *
 * @param array<string,mixed> $args
 */
if (!function_exists('meta_gallery')) {
    function meta_gallery(string $key, array $args = [], ?int $pageId = null): string {
        $pageId = $pageId ?? (int) (ThemeState::$currentPage['id'] ?? 0);
        if ($pageId <= 0 || $key === '') {
            return '';
        }
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT meta_value FROM page_meta WHERE page_id = :pid AND meta_key = :k LIMIT 1");
            $stmt->execute([':pid' => $pageId, ':k' => $key]);
            $value = $stmt->fetchColumn();
            $uid = 'cf-' . substr(md5($pageId . ':' . $key), 0, 10);
            return \Core\MetaGallery::render($value === false ? '' : $value, $args, $uid);
        } catch (\Throwable $e) {
            return '';
        }
    }
}

/**
 * Echoes a custom-field gallery.
 *
 * @param array<string,mixed> $args
 */
if (!function_exists('the_meta_gallery')) {
    function the_meta_gallery(string $key, array $args = [], ?int $pageId = null): void {
        echo meta_gallery($key, $args, $pageId);
    }
}


/**
 * Resolves a reusable snippet (global HTML/text block) by its shortcode name.
 * Snippet content is expanded recursively (nested [snippet:...] tags) with a
 * safeguard against infinite loops. Disabled or missing snippets yield ''.
 */
if (!function_exists('snippet_content')) {
    function snippet_content(string $name, string $default = ''): string {
        static $cache = [];
        static $rendering = [];

        $name = strtolower(trim($name));
        if ($name === '') {
            return $default;
        }
        if (isset($rendering[$name])) {
            return '';
        }

        if (!array_key_exists($name, $cache)) {
            try {
                $db = Database::getConnection();
                $stmt = $db->prepare("SELECT content FROM snippets WHERE name = :n AND enabled = 1 LIMIT 1");
                $stmt->execute([':n' => $name]);
                $val = $stmt->fetchColumn();
                $cache[$name] = ($val === false || $val === null) ? null : (string) $val;
            } catch (\Throwable $e) {
                $cache[$name] = null;
            }
        }

        if ($cache[$name] === null) {
            return $default;
        }

        $rendering[$name] = true;
        // A snippet may still contain a legacy Editor.js document.
        $out = \Core\LegacyEditorContent::render((string) $cache[$name]);
        $out = render_snippets($out);
        unset($rendering[$name]);

        return $out;
    }
}

/**
 * Expands every [snippet:name] shortcode found in a string of content.
 */
if (!function_exists('render_snippets')) {
    function render_snippets(string $content): string {
        if ($content === '' || !str_contains($content, '[snippet:')) {
            return $content;
        }
        return (string) preg_replace_callback(
            '/\[snippet:([a-zA-Z0-9_\-]+)\]/i',
            static fn (array $m): string => snippet_content($m[1]),
            $content
        );
    }
}

/**
 * Echoes a reusable snippet by name (expanded, raw HTML).
 */
if (!function_exists('the_snippet')) {
    function the_snippet(string $name): void {
        echo snippet_content($name);
    }
}

// Expand snippet shortcodes inside every rendered content stream.

/**
 * Renders a content value and returns it as plain text, truncated to $limit
 * characters. Legacy Editor.js documents are converted first.
 */
if (!function_exists('content_to_text')) {
    function content_to_text(?string $content, int $limit = 0): string {
        return \Core\LegacyEditorContent::toPlainText($content, $limit);
    }
}

/**
 * Short excerpt built from any content value (see content_to_text()).
 */
if (!function_exists('content_excerpt')) {
    function content_excerpt(?string $content, int $limit = 140): string {
        return content_to_text($content, $limit);
    }
}

/**
 * Compact page-number window for archive pagination. A zero represents an
 * ellipsis between two ranges.
 *
 * @return array<int,int>
 */
if (!function_exists('modo_pagination_numbers')) {
    function modo_pagination_numbers(int $current, int $total, int $radius = 2): array {
        $total = max(1, $total);
        $current = max(1, min($current, $total));
        $numbers = [];
        $last = 0;

        for ($page = 1; $page <= $total; $page++) {
            if ($page !== 1 && $page !== $total && abs($page - $current) > $radius) {
                continue;
            }
            if ($last > 0 && $page - $last > 1) {
                $numbers[] = 0;
            }
            $numbers[] = $page;
            $last = $page;
        }

        return $numbers;
    }
}

if (class_exists('Core\\Hooks')) {
    Hooks::addFilter('the_content', 'render_snippets', 5);
}