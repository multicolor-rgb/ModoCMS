<?php
if (!defined('IN_ADMIN')) {
    define('IN_ADMIN', true);
}
require_once __DIR__ . '/../../core/bootstrap.php';

use Core\Auth;
use Core\Hooks;
use Core\I18n;
use Core\Router;
use Core\Security;

if (!Auth::check()) {
    header('Location: login.php');
    exit;
}

$currentPage = basename($_SERVER['PHP_SELF']);

// Dynamically compute the admin directory base URL for asset resolution
$scriptDir = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$adminBase = ($scriptDir !== '' ? '/' . $scriptDir : '') . '/';
$adminTheme = Auth::adminTheme();
$adminNavLayout = Auth::adminNavLayout();
$adminNavAlign = Auth::navPrefs()['align'];
$adminColorScheme = Auth::adminColorScheme();
$resetThemeCache = !empty($_SESSION['admin_theme_reset']);
unset($_SESSION['admin_theme_reset']);
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(I18n::getAdminLocale(), ENT_QUOTES, 'UTF-8') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(Security::generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <base href="<?= htmlspecialchars($adminBase, ENT_QUOTES, 'UTF-8') ?>">
    <title>Modo CMS &bull; <?= _e('Dashboard') ?></title>
    <script>window.MODO_CSRF = document.querySelector('meta[name="csrf-token"]').content;</script>
    
    <!-- Instant theme init (prevents FOUC). The account preference wins; the
         localStorage value is a cache and a migration path for old keys. -->
    <script>
        window.MODO_ADMIN_THEME = <?= json_encode($adminTheme) ?>;
        (function () {
            var KEY = 'modo_cms_theme';
            var resetCache = <?= $resetThemeCache ? 'true' : 'false' ?>;
            if (resetCache) {
                try {
                    localStorage.removeItem(KEY);
                    localStorage.removeItem('clean_cms_theme');
                    localStorage.removeItem('theme');
                } catch (e) {}
            }

            var stored = localStorage.getItem(KEY);
            var legacy = localStorage.getItem('clean_cms_theme') || localStorage.getItem('theme');
            if (!stored && legacy) {
                stored = legacy;
                try { localStorage.setItem(KEY, stored); } catch (e) {}
            }

            var theme = window.MODO_ADMIN_THEME || 'auto';
            if (theme === 'auto') {
                theme = (stored === 'dark' || stored === 'light')
                    ? stored
                    : (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            }
            document.documentElement.setAttribute('data-theme', theme);
        })();
    </script>

    <link rel="stylesheet" href="assets/css/admin.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/admin.css') ?>">
    <script src="assets/js/field-order.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/field-order.js') ?>"></script>
    <?php if ($currentPage === 'media.php'): ?>
    <link rel="stylesheet" href="assets/vendor/cropperjs/cropper.min.css">
    <?php endif; ?>
    <?php Hooks::doAction('admin_head'); ?>
</head>
<body class="admin-nav-<?= $adminNavLayout ?> nav-align-<?= htmlspecialchars($adminNavAlign, ENT_QUOTES, 'UTF-8') ?> admin-scheme-<?= htmlspecialchars($adminColorScheme, ENT_QUOTES, 'UTF-8') ?>">
    <aside id="admin-sidebar">
        <div class="sidebar-header">
            <div class="brand-badge">M</div>
            <span class="brand-name">Modo CMS</span>
        </div>
        <nav class="sidebar-nav">
            <span class="nav-section-title"><?= _e('System Overview') ?></span>

            <a href="index.php" class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>">
                <svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                <span class="nav-text"><?= _e('Dashboard') ?></span>
            </a>

            <?php
            $navItemDefs = [
                'content' => [
                    'href' => 'pages.php',
                    'label' => 'Content',
                    'active' => in_array($currentPage, ['pages.php', 'page-edit.php'], true),
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>',
                ],
                'categories' => [
                    'href' => 'categories.php',
                    'label' => 'Categories',
                    'active' => $currentPage === 'categories.php',
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7a2 2 0 012-2h3.586a1 1 0 01.707.293L11 7h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"/></svg>',
                ],
                'page_types' => [
                    'href' => 'page-types.php',
                    'label' => 'Page Types',
                    'active' => $currentPage === 'page-types.php',
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z"/></svg>',
                ],
                'media' => [
                    'href' => 'media.php',
                    'label' => 'Media',
                    'active' => $currentPage === 'media.php',
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>',
                ],
                'navigation' => [
                    'href' => 'menus.php',
                    'label' => 'Navigation',
                    'active' => $currentPage === 'menus.php',
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h7"/></svg>',
                ],
                'snippets' => [
                    'href' => 'snippets.php',
                    'label' => 'Snippets',
                    'active' => $currentPage === 'snippets.php',
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>',
                ],
                'theme_editor' => [
                    'href' => 'theme-edit.php',
                    'label' => 'Theme Editor',
                    'active' => $currentPage === 'theme-edit.php',
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"/></svg>',
                ],
                'customizer' => [
                    'href' => 'customize.php',
                    'label' => 'Customizer',
                    'active' => $currentPage === 'customize.php',
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>',
                ],
                'plugins' => [
                    'href' => 'plugins.php',
                    'label' => 'Plugins',
                    'active' => $currentPage === 'plugins.php' && empty($_GET['id']),
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 4a2 2 0 114 0v1a1 1 0 001 1h3a1 1 0 011 1v3a1 1 0 01-1 1h-1a2 2 0 100 4h1a1 1 0 011 1v3a1 1 0 01-1 1h-3a1 1 0 01-1-1v-1a2 2 0 10-4 0v1a1 1 0 01-1 1H7a1 1 0 01-1-1v-3a1 1 0 00-1-1H4a2 2 0 110-4h1a1 1 0 001-1V7a1 1 0 011-1h3a1 1 0 001-1V4z"/></svg>',
                ],
                'users' => [
                    'href' => 'users.php',
                    'label' => 'Users',
                    'active' => $currentPage === 'users.php',
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>',
                ],
                'security' => [
                    'href' => 'security.php',
                    'label' => 'Security',
                    'active' => $currentPage === 'security.php',
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 3v5c0 4.6-3 8.7-7 10-4-1.3-7-5.4-7-10V6l7-3zm-2.5 9l1.8 1.8 3.2-3.6"/></svg>',
                ],
                'languages' => [
                    'href' => 'languages.php',
                    'label' => 'Languages',
                    'active' => $currentPage === 'languages.php',
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5h12M9 3v2m1.048 9.5A18.022 18.022 0 016.412 9m6.088 9h7M11 21l5-10 5 10M12.751 5C11.783 10.77 8.07 15.61 3 18.129"/></svg>',
                ],
                'backups' => [
                    'href' => 'backup.php',
                    'label' => 'Backups',
                    'active' => $currentPage === 'backup.php',
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>',
                ],
                'settings' => [
                    'href' => 'settings.php',
                    'label' => 'Settings',
                    'active' => $currentPage === 'settings.php',
                    'icon' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>',
                ],
            ];

            // Only keep items the user may access; administrator-hidden sections never appear.
            $availableNav = Auth::availableNavItems();
            $navItems = [];
            foreach ($navItemDefs as $navKey => $navDef) {
                if (isset($availableNav[$navKey])) {
                    $navItems[$navKey] = $navDef;
                }
            }

            // Dynamic GetSimple & Plugin navigation items
            $extensionsHtml = '';
            $hasPluginItems = !empty(\Core\GSRegistry::$adminSidebarItems) || Hooks::hasAction('plugins-sidebar');
            if ($hasPluginItems && Auth::can('manage_settings') && Auth::canAccessSection('plugins')) {
                ob_start();
                if (function_exists('render_admin_plugin_navigation')) {
                    render_admin_plugin_navigation('nav-link');
                } else {
                    $activeId = $_GET['id'] ?? '';
                    foreach (\Core\GSRegistry::$adminSidebarItems as $item) {
                        $isActive = ($currentPage === 'plugins.php' && $activeId === $item['id']);
                        $url = 'plugins.php?id=' . urlencode($item['id']);
                        if (!empty($item['action']) && $item['action'] !== $item['id']) {
                            $url .= '&action=' . urlencode($item['action']);
                        }
                        ?>
                        <a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" class="nav-link <?= $isActive ? 'active' : '' ?>" title="<?= htmlspecialchars(function_exists('i18n_r') ? i18n_r($item['title']) : $item['title'], ENT_QUOTES, 'UTF-8') ?>">
                            <?= function_exists('render_admin_sidebar_icon') ? render_admin_sidebar_icon($item['icon'] ?? '') : '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>' ?>
                            <span class="nav-text"><?= htmlspecialchars(function_exists('i18n_r') ? i18n_r($item['title']) : $item['title'], ENT_QUOTES, 'UTF-8') ?></span>
                        </a>
                        <?php
                    }
                    Hooks::doAction('plugins-sidebar');
                }
                $extensionsHtml = trim((string) ob_get_clean());
            }

            $navPrefs = Auth::navPrefs();
            $navVisible = [];
            foreach ($navItems as $navKey => $navDef) {
                if (!in_array($navKey, $navPrefs['hidden'], true)) {
                    $navVisible[$navKey] = $navDef;
                }
            }

            $renderNavLink = static function (array $item): void {
                ?>
                <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>" class="nav-link <?= !empty($item['active']) ? 'active' : '' ?>">
                    <?= $item['icon'] ?>
                    <span class="nav-text"><?= _e($item['label']) ?></span>
                </a>
                <?php
            };

            $navGroupOrder = ['content', 'design', 'system', 'more'];
            $navGroupLabels = ['content' => 'Content', 'design' => 'Design', 'system' => 'System', 'more' => 'More'];
            $navGroupIcons = [
                'content' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>',
                'design' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3a9 9 0 100 18h1.5a2.5 2.5 0 000-5H13a2 2 0 01-2-2V6a3 3 0 013-3z"/></svg>',
                'system' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h10M18 6h2M4 12h2M10 12h10M4 18h10M18 18h2M14 4v4M6 10v4M14 16v4"/></svg>',
                'more' => '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h.01M12 12h.01M19 12h.01"/></svg>',
            ];
            $extensionsIcon = '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>';
            ?>

            <?php if (!$navPrefs['dropdowns']): ?>
                <?php foreach ($navVisible as $navKey => $navDef): ?>
                    <?php $renderNavLink($navDef); ?>
                <?php endforeach; ?>
                <?php if ($extensionsHtml !== ''): ?>
                    <span class="nav-section-title" style="margin-top: 16px;"><?= _e('Extensions') ?></span>
                    <?= $extensionsHtml ?>
                <?php endif; ?>
                <?php if ($adminNavLayout === 'horizontal' && empty($navVisible) && $extensionsHtml === ''): ?>
                    <span class="nav-text" style="font-size: 12px; opacity: .7; padding: 4px 8px;"><?= _e('No menu items') ?></span>
                <?php endif; ?>
            <?php else: ?>
                <?php
                // Direct top-level items first, then dropdown groups in a fixed order.
                foreach ($navVisible as $navKey => $navDef) {
                    if (($navPrefs['groups'][$navKey] ?? 'content') === 'top') {
                        $renderNavLink($navDef);
                    }
                }
                $navGrouped = [];
                foreach ($navVisible as $navKey => $navDef) {
                    $navGroup = $navPrefs['groups'][$navKey] ?? 'content';
                    if (in_array($navGroup, $navGroupOrder, true)) {
                        $navGrouped[$navGroup][$navKey] = $navDef;
                    }
                }
                foreach ($navGroupOrder as $navGroup):
                    if (empty($navGrouped[$navGroup])) {
                        continue;
                    }
                    $groupItems = $navGrouped[$navGroup];
                    $groupActive = false;
                    foreach ($groupItems as $groupItem) {
                        if (!empty($groupItem['active'])) {
                            $groupActive = true;
                            break;
                        }
                    }
                ?>
                <div class="nav-dropdown<?= $groupActive ? ' has-active' : '' ?>" data-nav-dropdown>
                    <button type="button" class="nav-dropdown-toggle<?= $groupActive ? ' active' : '' ?>" aria-expanded="false" aria-haspopup="true">
                        <?= $navGroupIcons[$navGroup] ?>
                        <span class="nav-text"><?= _e($navGroupLabels[$navGroup]) ?></span>
                        <svg class="nav-caret" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                    </button>
                    <div class="nav-dropdown-menu">
                        <?php foreach ($groupItems as $groupItem): ?>
                            <?php $renderNavLink($groupItem); ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if ($extensionsHtml !== ''): ?>
                <div class="nav-dropdown" data-nav-dropdown>
                    <button type="button" class="nav-dropdown-toggle" aria-expanded="false" aria-haspopup="true">
                        <?= $extensionsIcon ?>
                        <span class="nav-text"><?= _e('Extensions') ?></span>
                        <svg class="nav-caret" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                    </button>
                    <div class="nav-dropdown-menu">
                        <span class="nav-section-title" style="margin-top: 8px;"><?= _e('Extensions') ?></span>
                        <?= $extensionsHtml ?>
                    </div>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </nav>
        <div class="sidebar-footer">
            <button id="collapse-trigger" class="collapse-trigger" type="button" title="Toggle Sidebar">
                <svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/></svg>
            </button>
        </div>
    </aside>

    <div id="sidebar-overlay"></div>

    <div id="main-wrapper">
        <header id="topbar">
            <div style="display: flex; align-items: center; gap: 12px; min-width: 0;">
                <button type="button" id="mobile-menu-btn" class="mobile-menu-btn" aria-label="<?= _e('Toggle Menu') ?>">
                    <svg style="width: 20px; height: 20px;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div class="topbar-visit">
                    <a href="<?= site_url('', false) ?>" target="_blank" class="btn btn-secondary" style="font-size: 12px; padding: 5px 10px;"><?= _e('View Website') ?> &nearr;</a>
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 14px;">
                <!-- Menu Layout Toggle Button -->
                <button type="button" id="layout-toggle" class="theme-toggle-btn" title="<?= _e('Toggle Menu Layout') ?>" data-layout="<?= htmlspecialchars($adminNavLayout, ENT_QUOTES, 'UTF-8') ?>">
                    <svg style="width: 16px; height: 16px;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5h16M4 12h16M4 19h16"/></svg>
                </button>

                <!-- Dark Mode Toggle Button -->
                <button type="button" id="theme-toggle" class="theme-toggle-btn" title="Toggle Light/Dark Theme">
                    <svg id="theme-icon-moon" style="width: 16px; height: 16px; display: none;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                    <svg id="theme-icon-sun" style="width: 16px; height: 16px; display: none;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                </button>

                <a href="profile.php" style="text-decoration:none; color:inherit;" class="user-profile">
                    <div class="user-avatar"><?= strtoupper(substr($_SESSION['user_name'] ?? 'A', 0, 1)) ?></div>
                    <span><?= htmlspecialchars($_SESSION['user_name'] ?? 'Admin', ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="badge" style="background:#e0e7ff; color:#3730a3; font-size:11px;"><?= strtoupper(Auth::role()) ?></span>
                </a>
                <a href="logout.php" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;"><?= _e('Sign Out') ?></a>
            </div>
        </header>
        <main class="content-area">