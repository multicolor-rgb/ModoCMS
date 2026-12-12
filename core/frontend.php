<?php
declare(strict_types=1);

use Core\Hooks;
use Core\Router;
use Core\Database;
use Core\I18n;
use Core\LegacyEditorContent;

/**
 * Global state registry for active document, loop cursor, and SEO payload.
 */
class ThemeState {
    public static ?array $currentPage = null;
    public static ?array $currentLoopPost = null;
    public static array $seoPayload = [];
}

// Media & URL Normalization
/**
 * Normalizes an uploaded media path to always include the base subfolder.
 */
function resolve_media_url(string $path): string {
    if ($path === '' || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }

    $basePrefix = class_exists('Core\Router') ? Router::getBaseSubdirectory() : '';

    // Strip existing base prefix if already stored in database
    if ($basePrefix !== '' && str_starts_with($path, $basePrefix . '/')) {
        $path = substr($path, strlen($basePrefix));
    }

    $cleanPath = ltrim($path, '/');
    return ($basePrefix !== '' ? $basePrefix : '') . '/' . $cleanPath;
}

/**
 * Returns the WebP counterpart of a JPEG/PNG URL when the generated file exists
 * on disk (WebP conversion feature), otherwise returns the original URL.
 */
if (!function_exists('webp_url')) {
    function webp_url(string $url): string {
        static $cache = [];

        if ($url === '' || preg_match('/\.webp$/i', $url)) {
            return $url;
        }
        if (!preg_match('/\.(jpe?g|png)$/i', $url)) {
            return $url;
        }
        if (isset($cache[$url])) {
            return $cache[$url];
        }

        $candidate = (string) preg_replace('/\.(jpe?g|png)$/i', '.webp', $url);
        $basePrefix = class_exists('Core\\Router') ? Router::getBaseSubdirectory() : '';

        $toAbsolute = static function (string $target) use ($basePrefix): string {
            $path = (string) parse_url($target, PHP_URL_PATH);
            if ($basePrefix !== '' && str_starts_with($path, $basePrefix)) {
                $path = substr($path, strlen($basePrefix));
            }
            return dirname(__DIR__) . '/' . ltrim($path, '/');
        };

        $absolute = $toAbsolute($candidate);
        if (!is_file($absolute)) {
            return $cache[$url] = $url;
        }

        // A WebP sibling generated before EXIF orientation support may still be
        // landscape while the original is portrait. Fall back to the original
        // until the WebP copy is regenerated.
        if (class_exists('Core\\ImageOrientation')) {
            $sourceAbsolute = $toAbsolute($url);
            $sourceInfo = @getimagesize($sourceAbsolute);
            $webpInfo = @getimagesize($absolute);
            if (is_array($sourceInfo) && is_array($webpInfo)) {
                $orientation = \Core\ImageOrientation::read($sourceAbsolute);
                $swap = in_array($orientation, [5, 6, 7, 8], true);
                $expectedWidth = $swap ? (int) $sourceInfo[1] : (int) $sourceInfo[0];
                $expectedHeight = $swap ? (int) $sourceInfo[0] : (int) $sourceInfo[1];
                if ((int) $webpInfo[0] !== $expectedWidth || (int) $webpInfo[1] !== $expectedHeight) {
                    return $cache[$url] = $url;
                }
            }
        }

        return $cache[$url] = $candidate;
    }
}

// Site Details
function site_title(bool $echo = true): string {
    $val = Hooks::applyFilters('site_title', Router::getOption('site_title', 'Modo CMS'));
    if ($echo) echo htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    return $val;
}

function site_desc(bool $echo = true): string {
    $val = Hooks::applyFilters('site_description', Router::getOption('site_description', ''));
    if ($echo) echo htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    return $val;
}

function site_logo(bool $echo = true): string {
    $logo = Router::getOption('site_logo', '');
    $html = '';

    if ($logo !== '') {
        $logoUrl = resolve_media_url($logo);
        $html = '<img src="' . htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') . '" alt="' . htmlspecialchars(site_title(false), ENT_QUOTES, 'UTF-8') . '" class="site-logo">';
    } else {
        $html = htmlspecialchars(site_title(false), ENT_QUOTES, 'UTF-8');
    }

    if ($echo) echo $html;
    return $html;
}

function site_url(string $path = '', bool $echo = true): string {
    // Utilize Router helper to detect installation subfolder
    $basePrefix = class_exists('Core\Router') ? Router::getBaseSubdirectory() : '';

    $langPrefix = '';
    if (Router::getOption('multilingual_frontend', '0') === '1') {
        $cur = I18n::getLocale();
        $def = I18n::getDefaultLocale();
        if ($cur !== $def) {
            $langPrefix = '/' . $cur;
        }
    }

    $cleanPath = ltrim($path, '/');
    $url = $basePrefix . $langPrefix . ($cleanPath !== '' ? '/' . $cleanPath : '');
    $url = $url === '' ? '/' : $url;

    if ($echo) echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    return $url;
}

// Current Page / Single Post Details
function page_title(bool $echo = true): string {
    $val = ThemeState::$currentPage['title'] ?? '';
    $val = Hooks::applyFilters('the_title', $val);
    if ($echo) echo htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    return $val;
}

function page_content(bool $echo = true): string {
    $val = ThemeState::$currentPage['content'] ?? '';
    Hooks::doAction('before_the_content');
    $val = Hooks::applyFilters('the_content', $val);
    if ($echo) echo $val;
    Hooks::doAction('after_the_content');
    return $val;
}

function page_date(string $format = 'd.m.Y', bool $echo = true): string {
    $raw = ThemeState::$currentPage['created_at'] ?? 'now';
    $val = date($format, strtotime($raw));
    $val = Hooks::applyFilters('page_date', $val);
    if ($echo) echo htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    return $val;
}

function page_author(bool $echo = true): string {
    $val = ThemeState::$currentPage['author_name'] ?? __('Editorial');
    $val = Hooks::applyFilters('page_author', $val);
    if ($echo) echo htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    return $val;
}

function has_image(): bool {
    return !empty(ThemeState::$currentPage['featured_image']);
}

function page_image(bool $echo = true): string {
    $rawVal = ThemeState::$currentPage['featured_image'] ?? '';
    $val = resolve_media_url($rawVal);
    $val = Hooks::applyFilters('featured_image_url', $val);
    if ($echo) echo htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    return $val;
}

/**
 * Returns the thumbnail URL of the current page's featured image.
 *
 * The thumbnail is generated by the media library (default 480 px) and falls
 * back to the original image when it is not available.
 */
function page_thumbnail_image(int $width = 480, bool $echo = true): string {
    $rawVal = (string) (ThemeState::$currentPage['featured_image'] ?? '');
    $fallback = resolve_media_url($rawVal);
    $val = $fallback;

    if ($rawVal !== '' && class_exists('Core\\MediaLibrary')) {
        try {
            $val = \Core\MediaLibrary::frontendThumbnailUrl($rawVal, $width, $fallback);
        } catch (\Throwable $e) {
            $val = $fallback;
        }
    }

    $val = (string) Hooks::applyFilters('featured_thumbnail_url', $val, $width);
    if ($echo) echo htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    return $val;
}

/**
 * Returns the responsive srcset for the current page's featured image.
 */
function page_image_srcset(bool $echo = true): string {
    $rawVal = (string) (ThemeState::$currentPage['featured_image'] ?? '');
    $fallback = resolve_media_url($rawVal);
    $val = '';

    if ($rawVal !== '' && class_exists('Core\\MediaLibrary')) {
        try {
            $sources = \Core\MediaLibrary::frontendImageSources($rawVal, null, $fallback, false);
            $val = (string) ($sources['srcset'] ?? '');
        } catch (\Throwable $e) {
            $val = '';
        }
    }

    $val = (string) Hooks::applyFilters('featured_image_srcset', $val);
    if ($echo) echo htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    return $val;
}

/**
 * Resolves full hierarchical URL for the current or specified page.
 */
function page_url(?array $page = null, bool $echo = true): string {
    $targetPage = $page ?? ThemeState::$currentPage;
    if (!$targetPage) return site_url('', $echo);

    // Root homepage alias check
    if (($targetPage['slug'] ?? '') === 'home' && (int)($targetPage['parent_id'] ?? 0) === 0) {
        return site_url('', $echo);
    }

    // Posts live under the configured blog (posts) page slug
    if (($targetPage['type'] ?? '') === 'post') {
        $postsBaseSlug = Router::getPostsPageSlug();
        return site_url($postsBaseSlug . '/' . $targetPage['slug'], $echo);
    }

    $segments = [];
    if (($targetPage['slug'] ?? '') !== 'home') {
        $segments[] = $targetPage['slug'];
    }

    $parentId = (int)($targetPage['parent_id'] ?? 0);

    if ($parentId > 0) {
        $db = Database::getConnection();
        $visited = [];
        $depth = 0;
        while ($parentId > 0 && !isset($visited[$parentId]) && $depth++ < 100) {
            $visited[$parentId] = true;
            $stmt = $db->prepare("SELECT slug, parent_id FROM pages WHERE id = :id AND deleted_at IS NULL LIMIT 1");
            $stmt->execute([':id' => $parentId]);
            $parent = $stmt->fetch();
            if (!$parent) break;

            // Never include home in URL path segments
            if ($parent['slug'] !== 'home') {
                array_unshift($segments, $parent['slug']);
            }
            $parentId = (int)$parent['parent_id'];
        }
    }

    $fullPath = implode('/', $segments);
    return site_url($fullPath, $echo);
}

/**
 * Resolves full hierarchical path for a page slug taking parent_id into account.
 */
function resolve_page_hierarchy_path(string $slug): string {
    $cleanSlug = trim($slug, '/');
    if ($cleanSlug === '' || $cleanSlug === 'home') {
        return '';
    }

    $db = Database::getConnection();
    $stmt = $db->prepare("SELECT id, slug, parent_id, type FROM pages WHERE slug = :s AND deleted_at IS NULL LIMIT 1");
    $stmt->execute([':s' => $cleanSlug]);
    $page = $stmt->fetch();

    // Posts are addressed under the configured blog parent slug
    if ($page && ($page['type'] ?? '') === 'post') {
        return Router::getPostsPageSlug() . '/' . $cleanSlug;
    }

    if (!$page || empty($page['parent_id'])) {
        return $cleanSlug;
    }

    $segments = [$page['slug']];
    $parentId = (int)$page['parent_id'];
    $visited = [];
    $depth = 0;

    while ($parentId > 0 && !isset($visited[$parentId]) && $depth++ < 100) {
        $visited[$parentId] = true;
        $parentStmt = $db->prepare("SELECT id, slug, parent_id FROM pages WHERE id = :id LIMIT 1");
        $parentStmt->execute([':id' => $parentId]);
        $parent = $parentStmt->fetch();
        if (!$parent) break;

        // Skip home slug from parent chain
        if ($parent['slug'] !== 'home') {
            array_unshift($segments, $parent['slug']);
        }
        $parentId = (int)$parent['parent_id'];
    }

    return implode('/', $segments);
}

// Loop Functions
function have_posts(): bool {
    global $clean_posts_iterator;
    return isset($clean_posts_iterator) && $clean_posts_iterator->valid();
}

function the_post(): void {
    global $clean_posts_iterator;
    ThemeState::$currentLoopPost = $clean_posts_iterator->current();
    ThemeState::$currentPage = ThemeState::$currentLoopPost;
    $clean_posts_iterator->next();
}

function post_title(bool $echo = true): string {
    return page_title($echo);
}

function post_url(bool $echo = true): string {
    return page_url(ThemeState::$currentLoopPost, $echo);
}

function post_image(bool $echo = true): string {
    return page_image($echo);
}

function post_thumbnail_image(int $width = 480, bool $echo = true): string {
    return page_thumbnail_image($width, $echo);
}

function post_image_srcset(bool $echo = true): string {
    return page_image_srcset($echo);
}

function post_excerpt(int $limit = 140, bool $echo = true): string {
    $post = ThemeState::$currentLoopPost ?? [];
    if (!empty($post['meta_description'])) {
        $excerpt = $post['meta_description'];
    } else {
        // Legacy Editor.js documents are rendered to HTML first.
        $clean = strip_tags(LegacyEditorContent::render($post['content'] ?? ''));
        $clean = trim((string) preg_replace('/\s+/', ' ', html_entity_decode($clean, ENT_QUOTES, 'UTF-8')));
        $excerpt = mb_strlen($clean) > $limit ? mb_substr($clean, 0, $limit) . '...' : $clean;
    }
    $excerpt = Hooks::applyFilters('the_excerpt', $excerpt);
    if ($echo) echo htmlspecialchars($excerpt, ENT_QUOTES, 'UTF-8');
    return $excerpt;
}

// Tag Management Functions
function get_post_tags(?int $pageId = null): array {
    $id = $pageId ?? (ThemeState::$currentPage['id'] ?? null);
    if (!$id) return [];

    $db = Database::getConnection();
    $stmt = $db->prepare("
        SELECT t.id, t.name, t.slug 
        FROM tags t
        JOIN page_tags pt ON pt.tag_id = t.id
        WHERE pt.page_id = :pid
        ORDER BY t.name ASC
    ");
    $stmt->execute([':pid' => $id]);
    return $stmt->fetchAll();
}

function has_tags(?int $pageId = null): bool {
    $tags = get_post_tags($pageId);
    return !empty($tags);
}

function post_tags(?int $pageId = null, string $cssClass = 'post-tags', bool $echo = true): string {
    $tags = get_post_tags($pageId);
    if (empty($tags)) return '';

    $html = '<div class="' . htmlspecialchars($cssClass, ENT_QUOTES, 'UTF-8') . '">';
    foreach ($tags as $tag) {
        $url = site_url(Router::getPostsPageSlug() . '/tag/' . $tag['slug'], false);
        $html .= '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="tag-badge">#' . htmlspecialchars($tag['name'], ENT_QUOTES, 'UTF-8') . '</a> ';
    }
    $html .= '</div>';

    if ($echo) echo $html;
    return $html;
}

// Category Management Functions
/**
 * Returns the category hierarchy as a flat pre-order list with a "depth" key.
 *
 * @param array{with_post_counts?:bool} $args
 * @return array<int,array<string,mixed>>
 */
function get_categories(array $args = []): array {
    return \Core\CategoryTree::flatten(\Core\CategoryTree::all(!empty($args['with_post_counts'])));
}

/**
 * Returns the category hierarchy as a nested tree (entries contain "children").
 *
 * @param array{with_post_counts?:bool} $args
 * @return array<int,array<string,mixed>>
 */
function get_category_tree(array $args = []): array {
    return \Core\CategoryTree::tree(\Core\CategoryTree::all(!empty($args['with_post_counts'])));
}

/**
 * Returns the direct children of a category (0 = top level), each with its own
 * nested "children" array.
 *
 * @param array{with_post_counts?:bool} $args
 * @return array<int,array<string,mixed>>
 */
function get_category_children(int $parentId = 0, array $args = []): array {
    $parentId = max(0, $parentId);
    if ($parentId === 0) {
        return get_category_tree($args);
    }

    $find = static function (array $nodes) use (&$find, $parentId): ?array {
        foreach ($nodes as $node) {
            if ((int) ($node['id'] ?? 0) === $parentId) {
                return $node['children'] ?? [];
            }
            $found = $find($node['children'] ?? []);
            if ($found !== null) {
                return $found;
            }
        }
        return null;
    };

    return $find(get_category_tree($args)) ?? [];
}

function get_post_categories(?int $pageId = null): array {
    $id = $pageId ?? (ThemeState::$currentPage['id'] ?? null);
    if (!$id) return [];

    $db = Database::getConnection();
    $stmt = $db->prepare("
        SELECT c.id, c.parent_id, c.name, c.slug, c.description
        FROM categories c
        JOIN page_categories pc ON pc.category_id = c.id
        WHERE pc.page_id = :pid
        ORDER BY c.name ASC
    ");
    $stmt->execute([':pid' => $id]);
    $categories = $stmt->fetchAll();

    $depthById = [];
    foreach (\Core\CategoryTree::flatten(\Core\CategoryTree::all()) as $category) {
        $depthById[(int) $category['id']] = (int) $category['depth'];
    }

    foreach ($categories as &$category) {
        $category['id'] = (int) $category['id'];
        $category['parent_id'] = (int) ($category['parent_id'] ?? 0);
        $category['depth'] = $depthById[$category['id']] ?? 0;
    }
    unset($category);

    return $categories;
}

function has_categories(?int $pageId = null): bool {
    $categories = get_post_categories($pageId);
    return !empty($categories);
}

function post_categories(?int $pageId = null, string $cssClass = 'post-categories', bool $echo = true): string {
    $categories = get_post_categories($pageId);
    if (empty($categories)) return '';

    $html = '<div class="' . htmlspecialchars($cssClass, ENT_QUOTES, 'UTF-8') . '">';
    foreach ($categories as $category) {
        $url = site_url(Router::getPostsPageSlug() . '/category/' . $category['slug'], false);
        $html .= '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="category-badge">' . htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') . '</a> ';
    }
    $html .= '</div>';

    if ($echo) echo $html;
    return $html;
}

// Navigation & Language Switcher
function menu(string $slug, string $cssClass = 'nav-menu'): void {
    $db = Database::getConnection();
    $stmt = $db->prepare("SELECT id FROM menus WHERE slug = :s LIMIT 1");
    $stmt->execute([':s' => $slug]);
    $menuId = $stmt->fetchColumn();
    if (!$menuId) return;

    $stmt = $db->prepare("SELECT * FROM menu_items WHERE menu_id = :m ORDER BY parent_id ASC, sort_order ASC, id ASC");
    $stmt->execute([':m' => $menuId]);
    $items = $stmt->fetchAll();
    if (empty($items)) return;

    $items = Hooks::applyFilters('clean_menu_raw_items', $items, $slug);

    $tree = [];
    $lookup = [];
    foreach ($items as $item) {
        $item['children'] = [];
        $lookup[$item['id']] = $item;
    }
    foreach ($lookup as $id => &$item) {
        if ($item['parent_id'] && isset($lookup[$item['parent_id']])) {
            $lookup[$item['parent_id']]['children'][] = &$item;
        } else {
            $tree[] = &$item;
        }
    }
    unset($item);

    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $basePrefix = class_exists('Core\Router') ? Router::getBaseSubdirectory() : '';

    $renderTree = function(array $nodes, bool $isSub = false) use (&$renderTree, $cssClass, $uri, $basePrefix) {
        $classAttr = $isSub ? 'class="sub-menu"' : 'class="' . htmlspecialchars($cssClass, ENT_QUOTES, 'UTF-8') . '"';
        echo "<ul {$classAttr}>";
        foreach ($nodes as $node) {
            $hasChild = !empty($node['children']);
            $rawUrl = $node['url'];

            // External URLs vs internal page URLs
            if (str_starts_with($rawUrl, 'http://') || str_starts_with($rawUrl, 'https://') || str_starts_with($rawUrl, '#')) {
                $targetUrl = $rawUrl;
            } else {
                // Automatically resolve full hierarchical path if it's an internal slug
                $resolvedPath = resolve_page_hierarchy_path($rawUrl);
                $targetUrl = site_url($resolvedPath, false);
            }

            // Detect active link state
            $active = ($targetUrl === $uri || ($targetUrl !== '/' && $targetUrl !== ($basePrefix . '/') && str_starts_with((string)$uri, rtrim($targetUrl, '/') . '/')));

            $cls = [];
            if ($hasChild) $cls[] = 'has-children';
            if ($active) $cls[] = 'current-menu-item';
            $clsStr = !empty($cls) ? ' class="' . implode(' ', $cls) . '"' : '';

            echo "<li{$clsStr}>";
            echo '<a href="' . htmlspecialchars($targetUrl, ENT_QUOTES, 'UTF-8') . '" target="' . htmlspecialchars($node['target'] ?? '_self', ENT_QUOTES, 'UTF-8') . '">';
            echo htmlspecialchars($node['title'], ENT_QUOTES, 'UTF-8');
            echo '</a>';
            if ($hasChild) $renderTree($node['children'], true);
            echo "</li>";
        }
        echo "</ul>";
    };

    Hooks::doAction('before_render_menu', $slug);
    $renderTree($tree);
    Hooks::doAction('after_render_menu', $slug);
}

/**
 * Builds a locale-aware, hierarchy-aware URL for a page row in a target language.
 */
function modo_locale_url(array $page, string $lang, string $defaultLang, string $basePrefix): string {
    $segments = [];

    if (($page['type'] ?? '') === 'post') {
        $segments[] = Router::getPostsPageSlug();
        $segments[] = $page['slug'];
    } else {
        if (($page['slug'] ?? '') !== 'home') {
            $segments[] = $page['slug'];
        }
        $parentId = (int)($page['parent_id'] ?? 0);
        $db = Database::getConnection();
        $guard = 0;
        $visited = [];
        while ($parentId > 0 && !isset($visited[$parentId]) && $guard++ < 50) {
            $visited[$parentId] = true;
            $stmt = $db->prepare("SELECT slug, parent_id FROM pages WHERE id = :id AND deleted_at IS NULL LIMIT 1");
            $stmt->execute([':id' => $parentId]);
            $parent = $stmt->fetch();
            if (!$parent) break;
            if ($parent['slug'] !== 'home') {
                array_unshift($segments, $parent['slug']);
            }
            $parentId = (int)$parent['parent_id'];
        }
    }

    $path = implode('/', array_map('rawurlencode', $segments));
    $prefix = ($lang === $defaultLang) ? '' : '/' . rawurlencode($lang);
    $full = $basePrefix . $prefix . ($path !== '' ? '/' . $path : '');

    return $full === '' ? '/' : $full;
}

/**
 * Emits <link rel="alternate" hreflang="..."> tags for the current document,
 * or for the language homepages when no translated document context exists.
 */
function hreflang_tags(bool $echo = true): string {
    if (Router::getOption('multilingual_frontend', '0') !== '1') return '';
    if (Router::getOption('hreflang_enabled', '0') !== '1') return '';

    $available = I18n::getAvailableLanguages();
    if (count($available) < 2) return '';

    $default = I18n::getDefaultLocale();
    $basePrefix = Router::getBaseSubdirectory();
    $group = ThemeState::$currentPage['translation_group'] ?? null;

    $urlsByLang = [];
    if ($group) {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM pages WHERE translation_group = :g AND status = 'published' AND deleted_at IS NULL AND (published_at IS NULL OR published_at <= datetime('now'))");
        $stmt->execute([':g' => $group]);
        foreach ($stmt->fetchAll() as $row) {
            $urlsByLang[$row['lang']] = modo_locale_url($row, (string)$row['lang'], $default, $basePrefix);
        }
    } else {
        foreach ($available as $code => $label) {
            $urlsByLang[$code] = modo_locale_url(['slug' => 'home', 'type' => 'page', 'parent_id' => 0], (string)$code, $default, $basePrefix);
        }
    }

    $out = '';
    foreach ($available as $code => $label) {
        if (!isset($urlsByLang[$code])) continue;
        $out .= '<link rel="alternate" hreflang="' . htmlspecialchars((string)$code, ENT_QUOTES, 'UTF-8') . '" href="' . htmlspecialchars($urlsByLang[$code], ENT_QUOTES, 'UTF-8') . '">' . PHP_EOL;
    }
    if (isset($urlsByLang[$default])) {
        $out .= '<link rel="alternate" hreflang="x-default" href="' . htmlspecialchars($urlsByLang[$default], ENT_QUOTES, 'UTF-8') . '">' . PHP_EOL;
    }

    if ($echo) echo $out;
    return $out;
}

function lang_switch(string $cssClass = 'lang-switcher'): void {
    if (Router::getOption('multilingual_frontend', '0') !== '1') return;

    $cur = I18n::getLocale();
    $def = I18n::getDefaultLocale();
    $available = I18n::getAvailableLanguages();
    $group = ThemeState::$currentPage['translation_group'] ?? null;
    $translations = [];

    // Unified subfolder prefix
    $basePrefix = class_exists('Core\Router') ? Router::getBaseSubdirectory() : '';

    if ($group) {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM pages WHERE translation_group = :g AND status = 'published' AND deleted_at IS NULL AND (published_at IS NULL OR published_at <= datetime('now'))");
        $stmt->execute([':g' => $group]);
        while ($r = $stmt->fetch()) {
            $translations[$r['lang']] = $r;
        }
    }

    // Build a normalized list of languages with resolved URLs.
    $langs = [];
    foreach ($available as $code => $label) {
        $code = (string)$code;
        if (isset($translations[$code])) {
            $url = modo_locale_url($translations[$code], $code, $def, $basePrefix);
        } else {
            $prefix = ($code === $def) ? '' : '/' . rawurlencode($code);
            $url = $basePrefix . $prefix . '/';
        }
        $langs[] = [
            'code'   => $code,
            'label'  => (string)$label,
            'url'    => $url,
            'isCur'  => ($code === $cur),
        ];
    }

    $style = class_exists('Core\\Router') ? Router::getOption('lang_switcher_style', 'inline') : 'inline';
    $wrapClass = htmlspecialchars($cssClass, ENT_QUOTES, 'UTF-8');

    // Emoji flag resolver for the "flags" variant.
    $flagFor = static function (string $code): string {
        $map = [
            'en' => '🇬🇧', 'pl' => '🇵🇱', 'de' => '🇩🇪', 'fr' => '🇫🇷', 'es' => '🇪🇸',
            'it' => '🇮🇹', 'pt' => '🇵🇹', 'nl' => '🇳🇱', 'ru' => '🇷🇺', 'uk' => '🇺🇦',
            'cs' => '🇨🇿', 'sk' => '🇸🇰', 'sv' => '🇸🇪', 'no' => '🇳🇴', 'da' => '🇩🇰',
            'fi' => '🇫🇮', 'tr' => '🇹🇷', 'ja' => '🇯🇵', 'zh' => '🇨🇳', 'ko' => '🇰🇷',
            'ar' => '🇸🇦', 'he' => '🇮🇱', 'el' => '🇬🇷', 'hu' => '🇭🇺', 'ro' => '🇷🇴',
            'bg' => '🇧🇬', 'hr' => '🇭🇷', 'lt' => '🇱🇹', 'lv' => '🇱🇻', 'et' => '🇪🇪',
        ];
        $key = strtolower(substr($code, 0, 2));
        return $map[$key] ?? '';
    };

    switch ($style) {
        case 'dropdown':
            $curLang = null;
            foreach ($langs as $l) {
                if ($l['isCur']) { $curLang = $l; break; }
            }
            $curLang = $curLang ?? ($langs[0] ?? null);
            echo '<div class="dropdown ' . $wrapClass . '">';
            echo '<button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">';
            echo htmlspecialchars($curLang ? strtoupper($curLang['code']) : '', ENT_QUOTES, 'UTF-8');
            echo '</button>';
            echo '<ul class="dropdown-menu dropdown-menu-end">';
            foreach ($langs as $l) {
                $active = $l['isCur'] ? ' active' : '';
                echo '<li><a class="dropdown-item' . $active . '" href="' . htmlspecialchars($l['url'], ENT_QUOTES, 'UTF-8') . '">';
                echo htmlspecialchars($l['label'] . ' (' . strtoupper($l['code']) . ')', ENT_QUOTES, 'UTF-8');
                echo '</a></li>';
            }
            echo '</ul></div>';
            break;

        case 'select':
            echo '<form class="lang-switcher-select ' . $wrapClass . '" method="get" action="">';
            echo '<select class="form-select form-select-sm" onchange="if(this.value){window.location.href=this.value;}">';
            foreach ($langs as $l) {
                $sel = $l['isCur'] ? ' selected' : '';
                echo '<option value="' . htmlspecialchars($l['url'], ENT_QUOTES, 'UTF-8') . '"' . $sel . '>';
                echo htmlspecialchars($l['label'] . ' (' . strtoupper($l['code']) . ')', ENT_QUOTES, 'UTF-8');
                echo '</option>';
            }
            echo '</select></form>';
            break;

        case 'flags':
            echo '<div class="' . $wrapClass . '">';
            foreach ($langs as $l) {
                $activeAttr = $l['isCur'] ? ' class="active" style="font-weight:bold;"' : '';
                $flag = $flagFor($l['code']);
                echo '<a href="' . htmlspecialchars($l['url'], ENT_QUOTES, 'UTF-8') . '"' . $activeAttr . ' title="' . htmlspecialchars($l['label'], ENT_QUOTES, 'UTF-8') . '">';
                if ($flag !== '') {
                    echo '<span class="lang-flag">' . $flag . '</span> ';
                }
                echo htmlspecialchars(strtoupper($l['code']), ENT_QUOTES, 'UTF-8');
                echo '</a> ';
            }
            echo '</div>';
            break;

        case 'inline_full':
            echo '<div class="' . $wrapClass . '">';
            foreach ($langs as $l) {
                $activeAttr = $l['isCur'] ? ' class="active" style="font-weight:bold;"' : '';
                echo '<a href="' . htmlspecialchars($l['url'], ENT_QUOTES, 'UTF-8') . '"' . $activeAttr . '>';
                echo htmlspecialchars($l['label'], ENT_QUOTES, 'UTF-8');
                echo '</a> ';
            }
            echo '</div>';
            break;

        case 'inline':
        default:
            echo '<div class="' . $wrapClass . '">';
            foreach ($langs as $l) {
                $activeAttr = $l['isCur'] ? ' class="active" style="font-weight:bold;"' : '';
                echo '<a href="' . htmlspecialchars($l['url'], ENT_QUOTES, 'UTF-8') . '"' . $activeAttr . '>';
                echo htmlspecialchars(strtoupper($l['code']), ENT_QUOTES, 'UTF-8');
                echo '</a> ';
            }
            echo '</div>';
            break;
    }
}

function theme_head(): void {
    $seo = ThemeState::$seoPayload;
    $title = $seo['title'] ?? Router::getOption('site_title', 'Modo CMS');
    $desc = $seo['description'] ?? Router::getOption('site_description', '');

    // Resolve OpenGraph Image (page featured image or fallback global setting)
    $img = $seo['og_image'] ?? '';
    if ($img === '') {
        $img = Router::getOption('og_default_image', '');
    }

    if ($img !== '') {
        $img = resolve_media_url($img);
        if (!str_starts_with($img, 'http://') && !str_starts_with($img, 'https://')) {
            $img = Router::getSiteOrigin() . $img;
        }
    }

    // Resolve Favicon
    $favicon = Router::getOption('site_favicon', '');
    $ogSiteName = Router::getOption('og_site_name', Router::getOption('site_title', 'Modo CMS'));

    // Resolve the canonical URL for the current request (uses the configured domain when set)
    $basePrefix = class_exists('Core\\Router') ? Router::getBaseSubdirectory() : '';
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($basePrefix !== '' && str_starts_with($requestPath, $basePrefix)) {
        $requestPath = substr($requestPath, strlen($basePrefix));
    }
    if ($requestPath === '' || $requestPath[0] !== '/') {
        $requestPath = '/' . ltrim($requestPath, '/');
    }
    $canonicalUrl = rtrim(Router::getSiteUrl(), '/') . $requestPath;

    // Output metadata
    echo '<title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>' . PHP_EOL;

    if ($favicon !== '') {
        $faviconUrl = resolve_media_url($favicon);
        echo '<link rel="icon" href="' . htmlspecialchars($faviconUrl, ENT_QUOTES, 'UTF-8') . '">' . PHP_EOL;
    }

    if ($desc !== '') {
        echo '<meta name="description" content="' . htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') . '">' . PHP_EOL;
        echo '<meta property="og:description" content="' . htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') . '">' . PHP_EOL;
    }

    echo '<meta property="og:title" content="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '">' . PHP_EOL;
    echo '<meta property="og:type" content="website">' . PHP_EOL;
    echo '<link rel="canonical" href="' . htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') . '">' . PHP_EOL;
    echo '<meta property="og:url" content="' . htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') . '">' . PHP_EOL;

    if (class_exists('Core\Feed')) {
        echo '<link rel="alternate" type="application/rss+xml" title="'
            . htmlspecialchars(Router::getOption('site_title', 'Modo CMS') . ' RSS', ENT_QUOTES, 'UTF-8')
            . '" href="' . htmlspecialchars(\Core\Feed::url(), ENT_QUOTES, 'UTF-8') . '">' . PHP_EOL;
    }

    // Multilingual hreflang alternates (Settings → SEO).
    if (function_exists('hreflang_tags')) {
        hreflang_tags();
    }

    if ($ogSiteName !== '') {
        echo '<meta property="og:site_name" content="' . htmlspecialchars($ogSiteName, ENT_QUOTES, 'UTF-8') . '">' . PHP_EOL;
    }

    if ($img !== '') {
        echo '<meta property="og:image" content="' . htmlspecialchars($img, ENT_QUOTES, 'UTF-8') . '">' . PHP_EOL;
    }

    // Injected custom head scripts (Settings) + plugin hooks
    $headScripts = Router::getOption('custom_head_scripts', '');
    if ($headScripts !== '') {
        echo $headScripts . PHP_EOL;
    }

    // Live customizer CSS variables (theme_mods -> :root custom properties)
    if (function_exists('customizer_css')) {
        customizer_css();
    }

    Hooks::doAction('theme_head');
    Hooks::doAction('theme-header');
}

function theme_footer(): void {
    // Injected custom footer scripts (Settings) + plugin hooks
    $footerScripts = Router::getOption('custom_footer_scripts', '');
    if ($footerScripts !== '') {
        echo $footerScripts . PHP_EOL;
    }

    Hooks::doAction('theme_footer');
    Hooks::doAction('theme-footer');
}