<?php
define('IN_ADMIN', true);
require_once __DIR__ . '/../core/bootstrap.php';

use Core\Auth;
use Core\Database;
use Core\Security;
use Core\Router;
use Core\I18n;
use Core\Sitemap;
use Core\DomainMigration;
use Core\Setup;
use Core\Config;
use Core\Analytics;
use Core\MediaLibrary;
use Core\Updater;
use Core\ContentOrder;

Auth::requireCapability('manage_settings');
Auth::requireSection('settings');

$db = Database::getConnection();
$saved = false;
$migrationReport = null;
$migrationError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }

    \Core\Router::clearOptionCache();

    // ---------------------------------------------------------------------
    // Domain migration tool (rendered as a separate form on this page)
    // ---------------------------------------------------------------------
    if (($_POST['action'] ?? '') === 'save_dashboard_defaults') {
        $dashboardDefaults = Auth::dashboardPrefsFromPost($_POST, Auth::defaultDashboardPrefs());
        if (Auth::setDashboardDefaults($dashboardDefaults)) {
            \Core\Audit::log('settings.dashboard_defaults', 'admin:' . Auth::id(), ['columns' => $dashboardDefaults['columns']]);
            $saved = true;
        }
    } elseif (($_POST['action'] ?? '') === 'domain_migration') {
        $oldDomain = trim($_POST['old_domain'] ?? '');
        $newDomain = trim($_POST['new_domain'] ?? '');
        $includeWww = isset($_POST['include_www']);
        $isPreview = ($_POST['mode'] ?? '') === 'preview';

        try {
            if ($isPreview) {
                $migrationReport = [
                    'mode'  => 'preview',
                    'stats' => DomainMigration::preview($oldDomain, $newDomain, $includeWww),
                ];
            } else {
                $migrationReport = [
                    'mode'  => 'run',
                    'stats' => DomainMigration::migrate($oldDomain, $newDomain, $includeWww),
                ];
            }
        } catch (\Throwable $e) {
            $migrationError = $e->getMessage();
        }
    } elseif (($_POST['action'] ?? '') === 'setup_htaccess_deploy') {
        // Settings -> System: repair the managed .htaccess files. The report is
        // handed over through the session so a page reload does not repeat it.
        $_SESSION['setup_deploy'] = [
            'force'   => isset($_POST['force_custom']),
            'results' => Setup::deployHtaccess(isset($_POST['force_custom'])),
        ];
        header('Location: settings.php?tab=system&htaccess_deployed=1');
        exit;
    } elseif (($_POST['action'] ?? '') === 'update_check') {
        // Settings -> System: query GitHub for the latest published release.
        $_SESSION['update_report'] = [
            'mode'   => 'check',
            'result' => Updater::check(true),
        ];
        header('Location: settings.php?tab=system&update_checked=1');
        exit;
    } elseif (($_POST['action'] ?? '') === 'update_run') {
        // Settings -> System: download, back up and install the latest release.
        $_SESSION['update_report'] = [
            'mode'   => 'update',
            'result' => Updater::update(),
        ];
        header('Location: settings.php?tab=system&update_done=1');
        exit;
    } elseif (($_POST['action'] ?? '') === 'config_save') {
        // Settings -> System: persist the hardening options in modoconfig.php.
        // Empty text/number/select fields remove the override again, switches are
        // always stored with their current position (an unchecked box means "off").
        $posted = is_array($_POST['config'] ?? null) ? $_POST['config'] : [];
        $configValues = [];

        foreach (Config::definitions() as $configKey => $configDefinition) {
            $configType = (string)($configDefinition['type'] ?? 'text');

            if ($configType === 'bool') {
                $configValues[$configKey] = !empty($posted[$configKey]);
                continue;
            }

            $raw = isset($posted[$configKey]) && is_string($posted[$configKey]) ? trim($posted[$configKey]) : '';
            if ($raw === '') {
                $configValues[$configKey] = null;
                continue;
            }

            if ($configType === 'int') {
                $intValue = (int)$raw;
                if (isset($configDefinition['min'])) {
                    $intValue = max((int)$configDefinition['min'], $intValue);
                }
                if (isset($configDefinition['max'])) {
                    $intValue = min((int)$configDefinition['max'], $intValue);
                }
                $configValues[$configKey] = $intValue;
                continue;
            }

            if ($configType === 'select') {
                $allowed = array_map('strval', array_keys((array)($configDefinition['options'] ?? [])));
                $configValues[$configKey] = in_array($raw, $allowed, true) ? $raw : null;
                continue;
            }

            $configValues[$configKey] = $raw;
        }

        $configResult = Config::save($configValues);

        // The custom robots.txt is stored in the physical file, so it has to be
        // rewritten as soon as the override changes.
        if (class_exists('Core\Sitemap')) {
            try {
                Sitemap::generateRobotsTxt();
            } catch (\Throwable $e) {
            }
        }

        // HTTPS redirect, maintenance mode and the debug flags change the output.
        if (class_exists(\Core\PageCache::class)) {
            \Core\PageCache::purge();
        }

        $_SESSION['config_report'] = [
            'ok'      => (bool)$configResult['ok'],
            'message' => $configResult['ok'] ? __('Hardening options saved to modoconfig.php.') : (string)$configResult['message'],
        ];
        header('Location: settings.php?tab=system&config_saved=1');
        exit;
    } elseif (($_POST['action'] ?? '') === 'config_sample') {
        $sampleWritten = Config::writeSample();
        $_SESSION['config_report'] = [
            'ok'      => $sampleWritten,
            'message' => $sampleWritten
                ? sprintf(__('Sample file written to %s.'), Config::SAMPLE_FILENAME)
                : __('The sample file could not be written - the project root is not writable.'),
        ];
        header('Location: settings.php?tab=system&config_sample=1');
        exit;
    } elseif (($_POST['action'] ?? '') === 'config_delete') {
        $configResult = Config::delete();

        // Removing modoconfig.php also removes the custom robots.txt override.
        if (class_exists('Core\Sitemap')) {
            try {
                Sitemap::generateRobotsTxt();
            } catch (\Throwable $e) {
            }
        }

        if (class_exists(\Core\PageCache::class)) {
            \Core\PageCache::purge();
        }

        $_SESSION['config_report'] = [
            'ok'      => (bool)$configResult['ok'],
            'message' => $configResult['ok']
                ? __('Configuration file removed - every option follows the Settings screen and the built-in defaults again.')
                : (string)$configResult['message'],
        ];
        header('Location: settings.php?tab=system&config_deleted=1');
        exit;
    } elseif (($_POST['action'] ?? '') === 'purge_cache') {
        if (class_exists(\Core\PageCache::class)) {
            \Core\PageCache::purge();
        }
        header('Location: settings.php?cache_purged=1');
        exit;
    } elseif (($_POST['action'] ?? '') === 'analytics_reset') {
        $_SESSION['analytics_reset_report'] = Analytics::reset();
        header('Location: settings.php?tab=analytics&analytics_reset=1');
        exit;
    } elseif (($_POST['action'] ?? '') === 'clear_redirects') {
        if (class_exists(\Core\Redirects::class)) {
            \Core\Redirects::clear();
        }
        header('Location: settings.php?redirects_cleared=1');
        exit;
    } elseif (($_POST['action'] ?? '') === 'delete_redirect') {
        if (class_exists(\Core\Redirects::class)) {
            \Core\Redirects::delete((int)($_POST['redirect_id'] ?? 0));
        }
        header('Location: settings.php?redirect_deleted=1');
        exit;
    } elseif (($_POST['action'] ?? '') === 'run_cron') {
        \Core\Scheduler::run();
        header('Location: settings.php?tab=tools&cron_run=1');
        exit;
    } elseif (($_POST['action'] ?? '') === 'send_test_email') {
        $testEmail = filter_var($_POST['test_email'] ?? '', FILTER_VALIDATE_EMAIL);
        if (!$testEmail) {
            header('Location: settings.php?tab=email&test_mail=invalid');
            exit;
        }

        $ok = \Core\Mailer::send(
            $testEmail,
            __('Modo CMS test e-mail'),
            __('This is a test message sent from Settings -> Email. If you can read it, the mail transport works.')
        );
        $_SESSION['test_mail_error'] = $ok ? '' : \Core\Mailer::lastError();
        \Core\Audit::log('settings.test_email', $testEmail, ['ok' => $ok]);
        header('Location: settings.php?tab=email&test_mail=' . ($ok ? '1' : '0'));
        exit;
    } else {
        // -------------------------------------------------------------
        // Standard settings save
        // -------------------------------------------------------------
        $multilingual = isset($_POST['multilingual_frontend']) ? '1' : '0';
        $manualOrderWasEnabled = ContentOrder::isEnabled();

        $settings = [
            'site_title'             => trim($_POST['site_title'] ?? ''),
            'site_description'       => trim($_POST['site_description'] ?? ''),
            'site_url'               => trim($_POST['site_url'] ?? ''),
            'posts_per_page'         => (string)max(1, (int)($_POST['posts_per_page'] ?? 6)),
            'manual_content_order'   => isset($_POST['manual_content_order']) ? '1' : '0',
            'active_theme'           => basename(trim($_POST['active_theme'] ?? 'default')),
            'homepage_type'          => in_array($_POST['homepage_type'] ?? '', ['page', 'posts'], true) ? $_POST['homepage_type'] : 'page',
            'homepage_page_id'       => (string)(int)($_POST['homepage_page_id'] ?? 0),
            'posts_page_id'          => (string)(int)($_POST['posts_page_id'] ?? 0),
            'multilingual_frontend'  => $multilingual,
            'default_language'       => trim($_POST['default_language'] ?? 'en'),
            'admin_language'         => trim($_POST['admin_language'] ?? 'en'),
            'header_menu_slug'       => trim($_POST['header_menu_slug'] ?? 'main-menu'),
            'lang_switcher_style'    => in_array($_POST['lang_switcher_style'] ?? '', ['inline', 'inline_full', 'dropdown', 'select', 'flags'], true) ? $_POST['lang_switcher_style'] : 'inline',
            'site_logo'              => trim($_POST['site_logo'] ?? ''),
            'site_favicon'           => trim($_POST['site_favicon'] ?? ''),
            'og_default_image'       => trim($_POST['og_default_image'] ?? ''),
            'og_site_name'           => trim($_POST['og_site_name'] ?? ''),
            'editor_engine'          => in_array($_POST['editor_engine'] ?? '', Auth::editorEngineNames(), true) ? $_POST['editor_engine'] : 'tinymce',
            'tinymce_preset'         => trim($_POST['tinymce_preset'] ?? 'standard'),
            'tinymce_custom_toolbar' => trim($_POST['tinymce_custom_toolbar'] ?? ''),
            'tiptap_preset'          => in_array($_POST['tiptap_preset'] ?? '', ['basic', 'standard'], true) ? $_POST['tiptap_preset'] : 'standard',
            'quill_preset'           => in_array($_POST['quill_preset'] ?? '', ['basic', 'standard', 'advanced', 'custom'], true) ? $_POST['quill_preset'] : 'standard',
            'quill_custom_toolbar'   => trim($_POST['quill_custom_toolbar'] ?? ''),
            'css_grid'               => (\Core\CssFramework::get(trim($_POST['css_grid'] ?? 'none')) !== null) ? trim($_POST['css_grid'] ?? 'none') : 'none',
            'css_grid_inject_frontend' => isset($_POST['css_grid_inject_frontend']) ? '1' : '0',
            'css_grid_inject_editor'   => isset($_POST['css_grid_inject_editor']) ? '1' : '0',
            'css_grid_custom_css'    => trim($_POST['css_grid_custom_css'] ?? ''),
            'custom_head_scripts'    => trim($_POST['custom_head_scripts'] ?? ''),
            'custom_footer_scripts'  => trim($_POST['custom_footer_scripts'] ?? ''),
            'security_brute_force_enabled' => isset($_POST['security_brute_force_enabled']) ? '1' : '0',
            'security_brute_force_max'     => (string)max(1, (int)($_POST['security_brute_force_max'] ?? 5)),
            'security_brute_force_ip_max'  => (string)max(1, (int)($_POST['security_brute_force_ip_max'] ?? 30)),
            'security_brute_force_window'  => (string)max(1, (int)($_POST['security_brute_force_window'] ?? 15)),
            'security_headers_enabled'     => isset($_POST['security_headers_enabled']) ? '1' : '0',
            'security_csp_enabled'         => isset($_POST['security_csp_enabled']) ? '1' : '0',
            'security_2fa_enabled'         => isset($_POST['security_2fa_enabled']) ? '1' : '0',
            'session_idle_timeout'         => (string)max(0, (int)($_POST['session_idle_timeout'] ?? 180)),
            'login_attempts_retention_days' => (string)max(1, (int)($_POST['login_attempts_retention_days'] ?? 30)),
            'analytics_retention_days'     => (string)max(30, (int)($_POST['analytics_retention_days'] ?? 365)),
            'audit_retention_days'         => (string)max(30, (int)($_POST['audit_retention_days'] ?? 365)),
            'trash_retention_days'         => (string)max(1, (int)($_POST['trash_retention_days'] ?? 30)),
            'api_token_lifetime_days'      => (string)max(0, (int)($_POST['api_token_lifetime_days'] ?? 0)),
            'cache_enabled'                => isset($_POST['cache_enabled']) ? '1' : '0',
            'cache_ttl'                    => (string)max(1, (int)($_POST['cache_ttl'] ?? 3600)),
            'webp_enabled'                 => isset($_POST['webp_enabled']) ? '1' : '0',
            'webp_quality'                 => (string)max(1, min(100, (int)($_POST['webp_quality'] ?? 82))),
            'gallery_thumbnails_enabled'   => isset($_POST['gallery_thumbnails_enabled']) ? '1' : '0',
            'gallery_thumbnails_auto'      => isset($_POST['gallery_thumbnails_auto']) ? '1' : '0',
            'gallery_thumbnail_widths'     => MediaLibrary::normalizeThumbnailWidths((string)($_POST['gallery_thumbnail_widths'] ?? '480,960')),
            'gallery_thumbnail_quality'    => (string)max(1, min(100, (int)($_POST['gallery_thumbnail_quality'] ?? 78))),
            'redirects_enabled'            => isset($_POST['redirects_enabled']) ? '1' : '0',
            'hreflang_enabled'             => isset($_POST['hreflang_enabled']) ? '1' : '0',
            'title_separator'              => substr(trim($_POST['title_separator'] ?? '|'), 0, 10),
            'homepage_title_format'        => in_array($_POST['homepage_title_format'] ?? '', ['site_only', 'page_site', 'site_page', 'page_only'], true) ? $_POST['homepage_title_format'] : 'page_site',
            'subpage_title_format'         => in_array($_POST['subpage_title_format'] ?? '', ['site_only', 'page_site', 'site_page', 'page_only'], true) ? $_POST['subpage_title_format'] : 'page_site',
            'mail_driver'                  => in_array($_POST['mail_driver'] ?? '', ['mail', 'smtp'], true) ? $_POST['mail_driver'] : 'mail',
            'mail_from_email'              => trim($_POST['mail_from_email'] ?? ''),
            'mail_from_name'               => trim($_POST['mail_from_name'] ?? ''),
            'mail_smtp_host'               => trim($_POST['mail_smtp_host'] ?? ''),
            'mail_smtp_port'               => (string)max(1, min(65535, (int)($_POST['mail_smtp_port'] ?? 587))),
            'mail_smtp_user'               => trim($_POST['mail_smtp_user'] ?? ''),
            'mail_smtp_pass'               => (string)($_POST['mail_smtp_pass'] ?? ''),
            'mail_smtp_secure'             => in_array($_POST['mail_smtp_secure'] ?? '', ['none', 'tls', 'ssl'], true) ? $_POST['mail_smtp_secure'] : 'tls',
            'mail_smtp_auth'               => isset($_POST['mail_smtp_auth']) ? '1' : '0',
            'mail_smtp_timeout'            => (string)max(1, (int)($_POST['mail_smtp_timeout'] ?? 15)),
            'revisions_enabled'            => isset($_POST['revisions_enabled']) ? '1' : '0',
            'revisions_max'                => (string)max(1, min(500, (int)($_POST['revisions_max'] ?? 30))),
            'autosave_interval'            => (string)max(15, min(3600, (int)($_POST['autosave_interval'] ?? 60))),
            'analytics_mode'               => in_array($_POST['analytics_mode'] ?? '', ['both', 'unique', 'all'], true) ? (string)$_POST['analytics_mode'] : 'both',
            'analytics_chart_type'         => in_array($_POST['analytics_chart_type'] ?? '', ['bar', 'line', 'area'], true) ? (string)$_POST['analytics_chart_type'] : 'bar',
            'analytics_chart_palette'      => (($analyticsPalette = is_string($_POST['analytics_chart_palette'] ?? null) ? $_POST['analytics_chart_palette'] : 'primary') === 'custom' || array_key_exists($analyticsPalette, Analytics::palettes())) ? $analyticsPalette : 'primary',
            'analytics_chart_custom_color' => preg_match('/^#[0-9a-fA-F]{6}$/', ($analyticsColor = is_string($_POST['analytics_chart_custom_color'] ?? null) ? trim($_POST['analytics_chart_custom_color']) : '')) === 1 ? strtolower($analyticsColor) : '#6366f1',
            'analytics_chart_height'       => (string)max(80, min(260, (int)($_POST['analytics_chart_height'] ?? 110))),
            'analytics_chart_period'       => in_array((int)($_POST['analytics_chart_period'] ?? 7), [7, 14, 30], true) ? (string)(int)$_POST['analytics_chart_period'] : '7',
            'analytics_chart_show_values'  => isset($_POST['analytics_chart_show_values']) ? '1' : '0',
            'analytics_chart_show_legend'  => isset($_POST['analytics_chart_show_legend']) ? '1' : '0',
            'analytics_chart_show_grid'    => isset($_POST['analytics_chart_show_grid']) ? '1' : '0',
        ];

        $stmt = $db->prepare("
            INSERT INTO settings (key, value) 
            VALUES (:k, :v) 
            ON CONFLICT(key) DO UPDATE SET value = :v
        ");

        foreach ($settings as $k => $v) {
            $stmt->execute([':k' => $k, ':v' => $v]);
        }

        if (!$manualOrderWasEnabled && ($settings['manual_content_order'] ?? '0') === '1') {
            ContentOrder::normalizeMissing();
        }

        if (class_exists('Core\Sitemap')) {
            try {
                Sitemap::generate();
                Sitemap::generateRobotsTxt();
            } catch (\Throwable $e) {}
        }

        // Refresh the full-page cache after configuration changes.
        if (class_exists(\Core\PageCache::class)) {
            \Core\PageCache::purge();
        }

        \Core\Audit::log('settings.save');
        $saved = true;
    }
}

// System tab: server requirements, filesystem permissions and the .htaccess report.
$setupDeploy = $_SESSION['setup_deploy'] ?? null;
unset($_SESSION['setup_deploy']);
$setupAudit = Setup::audit();
$setupSummary = Setup::auditSummary($setupAudit);
$setupRequirements = Setup::requirements();
$setupRequirementErrors = Setup::requirementErrors($setupRequirements);
$setupPermissions = Setup::permissions();
$setupPermissionErrors = Setup::permissionErrors($setupPermissions);
$setupOwner = Setup::processOwner();

// Hardening options (Core\Config::definitions()) rendered as a form in the System tab.
$advancedDefinitions = Config::definitions();
$advancedFileValues  = Config::all();
$advancedValues      = [];
$advancedSettings    = [];
$advancedGroups      = [];

foreach ($advancedDefinitions as $advancedKey => $advancedDefinition) {
    $advancedGroups[(string)($advancedDefinition['group'] ?? 'misc')][$advancedKey] = $advancedDefinition;

    $advancedValue = $advancedFileValues[$advancedKey] ?? null;

    if ($advancedValue === null) {
        $overridesKey = $advancedDefinition['overrides'] ?? null;
        if (is_string($overridesKey) && $overridesKey !== '' && class_exists('Core\\Router')) {
            $settingValue = Router::getOption($overridesKey, "\0");
            if ($settingValue !== "\0" && $settingValue !== '' && $settingValue !== null) {
                $advancedValue = $settingValue;
                $advancedSettings[$advancedKey] = true;
            }
        }
    }

    if ($advancedValue === null) {
        $advancedValue = $advancedDefinition['default'] ?? '';
    }

    $advancedValues[$advancedKey] = $advancedValue;
}

$advancedFile = [
    'path'     => Config::path(),
    'exists'   => Config::exists(),
    'writable' => Config::isWritable(),
    'count'    => count($advancedFileValues),
    'sample'   => is_file(Config::samplePath()),
    'source'   => Config::exists() ? (string)@file_get_contents(Config::path()) : Config::exportSource($advancedFileValues),
];

$configReport = $_SESSION['config_report'] ?? null;
unset($_SESSION['config_report']);

// System tab: updater state from the local cache (no network request on every
// page load) and the report from the last check/update action.
$updateState = Updater::state();
$updateReport = $_SESSION['update_report'] ?? null;
unset($_SESSION['update_report']);

// Tab the admin asked for through the URL (e.g. after the repair redirect).
$settingsTabs = ['general', 'content', 'seo', 'security', 'performance', 'email', 'analytics', 'tools', 'system'];
$requestedTab = in_array($_GET['tab'] ?? '', $settingsTabs, true) ? (string)$_GET['tab'] : '';

$analyticsResetReport = $_SESSION['analytics_reset_report'] ?? null;
unset($_SESSION['analytics_reset_report']);

$themes = array_filter(glob(__DIR__ . '/../themes/*'), 'is_dir');
$basePrefix = class_exists('Core\Router') ? Router::getBaseSubdirectory() : '';

// Pobieranie opublikowanych stron statycznych do wyboru w ustawieniach
$availablePages = $db->query("
    SELECT id, title, slug, lang 
    FROM pages 
    WHERE type = 'page' AND status = 'published' AND deleted_at IS NULL
    ORDER BY lang ASC, title ASC
")->fetchAll();

// Menus created in the Navigation manager (admin/menus.php)
$availableMenus = $db->query("SELECT id, name, slug FROM menus ORDER BY name ASC")->fetchAll();

require_once __DIR__ . '/views/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title"><?= _e('System Settings') ?></h1>
        <p style="color: var(--text-muted); font-size: 13px;"><?= _e('Configure global parameters, homepage display, analytics tags, editor, and localization') ?></p>
    </div>
</div>

<?php if ($saved): ?>
    <div class="card" style="border-left: 4px solid var(--success, #10b981); background: rgba(16, 185, 129, 0.08); padding: 12px 16px; margin-bottom: 24px; color: #34d399; font-weight: 500;">
        <?= _e('Settings saved successfully.') ?>
    </div>
<?php endif; ?>

<?php if (isset($_GET['cache_purged'])): ?>
    <div class="card" style="border-left: 4px solid var(--success, #10b981); padding: 12px 16px; margin-bottom: 24px;">
        <?= _e('Page cache cleared successfully.') ?>
    </div>
<?php endif; ?>
<?php if (isset($_GET['redirects_cleared'])): ?>
    <div class="card" style="border-left: 4px solid var(--success, #10b981); padding: 12px 16px; margin-bottom: 24px;">
        <?= _e('All automatic redirects have been removed.') ?>
    </div>
<?php endif; ?>
<?php if (isset($_GET['cron_run'])): ?>
    <div class="card" style="border-left: 4px solid var(--success, #10b981); padding: 12px 16px; margin-bottom: 24px;">
        <?= _e('Scheduled tasks completed.') ?>
    </div>
<?php endif; ?>
<?php if (isset($_GET['redirect_deleted'])): ?>
    <div class="card" style="border-left: 4px solid var(--success, #10b981); padding: 12px 16px; margin-bottom: 24px;">
        <?= _e('Redirect removed.') ?>
    </div>
<?php endif; ?>
<?php if (isset($_GET['test_mail'])): ?>
    <?php $testMailError = (string)($_SESSION['test_mail_error'] ?? ''); unset($_SESSION['test_mail_error']); ?>
    <div class="card" style="border-left: 4px solid <?= $_GET['test_mail'] === '1' ? 'var(--success, #10b981)' : 'var(--danger, #ef4444)' ?>; padding: 12px 16px; margin-bottom: 24px;">
        <?= $_GET['test_mail'] === '1' ? _e('Test e-mail sent successfully.') : _e('The test e-mail could not be sent.') ?>
        <?php if ($testMailError !== ''): ?><br><code style="font-size:12px;"><?= htmlspecialchars($testMailError, ENT_QUOTES, 'UTF-8') ?></code><?php endif; ?>
    </div>
<?php endif; ?>
<?php if (isset($_GET['analytics_reset']) && $analyticsResetReport !== null): ?>
    <div class="card" style="border-left: 4px solid var(--success, #10b981); background: rgba(16, 185, 129, 0.08); padding: 12px 16px; margin-bottom: 24px; color: #34d399; font-weight: 500;">
        <?= sprintf(__('Statistics reset successfully. Removed %d record(s).'), (int)$analyticsResetReport) ?>
    </div>
<?php endif; ?>

<div class="settings-wrap" id="settings-wrap">
<div class="settings-tabs">
    <button type="button" class="settings-tab active" data-tab="general"><?= _e('General') ?></button>
    <button type="button" class="settings-tab" data-tab="content"><?= _e('Content') ?></button>
    <button type="button" class="settings-tab" data-tab="seo"><?= _e('SEO & Social') ?></button>
    <button type="button" class="settings-tab" data-tab="security"><?= _e('Security') ?></button>
    <button type="button" class="settings-tab" data-tab="performance"><?= _e('Performance') ?></button>
    <button type="button" class="settings-tab" data-tab="email"><?= _e('Email') ?></button>
    <button type="button" class="settings-tab" data-tab="analytics"><?= _e('Statistics') ?></button>
    <button type="button" class="settings-tab" data-tab="tools"><?= _e('Tools') ?></button>
    <button type="button" class="settings-tab" data-tab="system"><?= _e('System') ?></button>
</div>
<script>document.getElementById('settings-wrap').classList.add('tabs-ready');</script>
<style>
.settings-tabs { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 20px; border-bottom: 1px solid var(--border-subtle); }
.settings-tab { appearance: none; border: 1px solid transparent; border-bottom: none; background: transparent; color: var(--text-muted, #94a3b8); font-size: 13px; font-weight: 600; padding: 10px 16px; border-radius: 8px 8px 0 0; cursor: pointer; margin-bottom: -1px; }
.settings-tab:hover { color: var(--text-main, #0f172a); }
.settings-tab.active { color: var(--primary, #3b82f6); border-color: var(--border-subtle); background: var(--bg-card, #fff); }
.settings-wrap.tabs-ready .settings-panel:not(.active) { display: none !important; }
</style>

<form method="POST" action="">
    <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">

    <div style="display: flex; flex-direction: column; gap: 24px; width: 100%;">
        
        <!-- 1. Site Identity & Presentation -->
        <div class="card settings-panel" data-tab="general">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('General Configuration') ?>
            </h3>

            <div class="form-group">
                <label class="form-label" for="site_title"><?= _e('Site Title') ?></label>
                <input class="form-control" type="text" id="site_title" name="site_title" value="<?= Security::sanitize(Router::getOption('site_title', 'Modo CMS')) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="site_description"><?= _e('Tagline / Description') ?></label>
                <textarea class="form-control" id="site_description" name="site_description" rows="2"><?= Security::sanitize(Router::getOption('site_description', '')) ?></textarea>
            </div>

            <div class="form-group">
                <label class="form-label" for="site_url"><?= _e('Site Address (Domain)') ?></label>
                <input class="form-control" type="text" id="site_url" name="site_url" value="<?= Security::sanitize(Router::getOption('site_url', '')) ?>" placeholder="<?= Security::sanitize(Router::getSiteUrl()) ?>">
                <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 5px; line-height: 1.4;">
                    <?= _e('Canonical domain used to build absolute URLs (canonical links, OpenGraph, sitemap and robots.txt). Enter just the domain (e.g. https://example.com) and the installation subfolder is added automatically, or the full address including the subfolder (e.g. https://example.com/modocms). Leave empty to auto-detect it from the current request.') ?>
                </small>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group">
                    <label class="form-label" for="posts_per_page"><?= _e('Posts Per Page') ?></label>
                    <input class="form-control" type="number" id="posts_per_page" name="posts_per_page" min="1" max="50" value="<?= Security::sanitize(Router::getOption('posts_per_page', '6')) ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="active_theme"><?= _e('Active Theme') ?></label>
                    <select class="form-control" name="active_theme" id="active_theme">
                        <?php foreach ($themes as $th): $tName = basename($th); ?>
                            <option value="<?= $tName ?>" <?= Router::getOption('active_theme', 'default') === $tName ? 'selected' : '' ?>>
                                <?= Security::sanitize($tName) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Homepage & Posts Reading Settings -->
            <?php 
                $homepageType = Router::getOption('homepage_type', 'page');
                $homePageId = (int)Router::getOption('homepage_page_id', 0);
                $postsPageId = (int)Router::getOption('posts_page_id', 0);
            ?>
            <div style="background: var(--bg-surface, #1e293b); padding: 16px; border-radius: var(--radius-sm, 8px); border: 1px solid var(--border-subtle); margin-top: 10px;">
                <label class="form-label" style="font-weight: 700; color: var(--text-main); margin-bottom: 10px;"><?= _e('Homepage Displays') ?></label>
                
                <div style="display: flex; gap: 20px; margin-bottom: 14px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 13px;">
                        <input type="radio" name="homepage_type" value="page" <?= $homepageType === 'page' ? 'checked' : '' ?> onchange="toggleHomepageDropdowns()">
                        <?= _e('A static page (select below)') ?>
                    </label>
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 13px;">
                        <input type="radio" name="homepage_type" value="posts" <?= $homepageType === 'posts' ? 'checked' : '' ?> onchange="toggleHomepageDropdowns()">
                        <?= _e('Your latest blog posts') ?>
                    </label>
                </div>

                <div id="static-pages-selection" style="display: <?= $homepageType === 'page' ? 'grid' : 'none' ?>; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" for="homepage_page_id" style="font-size: 12px;"><?= _e('Homepage') ?></label>
                        <select class="form-control" name="homepage_page_id" id="homepage_page_id">
                            <option value="0">&mdash; <?= _e('Default (slug: "home")') ?> &mdash;</option>
                            <?php foreach ($availablePages as $p): ?>
                                <option value="<?= $p['id'] ?>" <?= $homePageId === (int)$p['id'] ? 'selected' : '' ?>>
                                    <?= Security::sanitize($p['title']) ?> (/<?= Security::sanitize($p['slug']) ?>) [<?= strtoupper($p['lang']) ?>]
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" for="posts_page_id" style="font-size: 12px;"><?= _e('Posts Page (Blog)') ?></label>
                        <select class="form-control" name="posts_page_id" id="posts_page_id">
                            <option value="0">&mdash; <?= _e('Default (/blog)') ?> &mdash;</option>
                            <?php foreach ($availablePages as $p): ?>
                                <option value="<?= $p['id'] ?>" <?= $postsPageId === (int)$p['id'] ? 'selected' : '' ?>>
                                    <?= Security::sanitize($p['title']) ?> (/<?= Security::sanitize($p['slug']) ?>) [<?= strtoupper($p['lang']) ?>]
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Regional & Localization Settings -->
        <div class="card settings-panel" data-tab="general">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Language & Regional Settings') ?>
            </h3>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group">
                    <label class="form-label" for="default_language"><?= _e('Frontend Default Language') ?></label>
                    <select class="form-control" name="default_language" id="default_language">
                        <?php foreach (I18n::getAvailableLanguages() as $code => $name): ?>
                            <option value="<?= $code ?>" <?= Router::getOption('default_language', 'en') === $code ? 'selected' : '' ?>>
                                <?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?> (<?= strtoupper($code) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="admin_language"><?= _e('Admin Panel Language') ?></label>
                    <select class="form-control" name="admin_language" id="admin_language">
                        <?php foreach (I18n::getAvailableLanguages() as $code => $name): ?>
                            <option value="<?= $code ?>" <?= Router::getOption('admin_language', 'en') === $code ? 'selected' : '' ?>>
                                <?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?> (<?= strtoupper($code) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="header_menu_slug"><?= _e('Header Menu') ?></label>
                <select class="form-control" name="header_menu_slug" id="header_menu_slug">
                    <?php foreach ($availableMenus as $mn): ?>
                        <option value="<?= htmlspecialchars($mn['slug'], ENT_QUOTES, 'UTF-8') ?>" <?= Router::getOption('header_menu_slug', 'main-menu') === $mn['slug'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($mn['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($mn['slug'], ENT_QUOTES, 'UTF-8') ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <small style="color: var(--text-muted);"><?= _e('Menu rendered in the header of the default themes. Built in Navigation & Menus.') ?></small>
            </div>

            <div class="form-group" style="padding: 14px; background: var(--bg-surface, #1e293b); border-radius: var(--radius-sm); border: 1px solid var(--border-subtle); margin-top: 4px;">
                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 600; color: var(--text-main);">
                    <input type="checkbox" name="multilingual_frontend" value="1" <?= Router::getOption('multilingual_frontend', '0') === '1' ? 'checked' : '' ?>>
                    <?= _e('Enable Multilingual Frontend') ?>
                </label>
                <p style="font-size: 12px; color: var(--text-muted); margin-top: 6px; margin-left: 24px; line-height: 1.4;">
                    <?= _e('When disabled, the frontend routes straight to single-language URLs without language prefix segments.') ?>
                </p>

                <div class="form-group" style="margin-top: 14px;">
                    <label class="form-label" for="lang_switcher_style"><?= _e('Language Switcher Style') ?></label>
                    <select class="form-control" name="lang_switcher_style" id="lang_switcher_style">
                        <?php
                        $switcherStyles = [
                            'inline'      => __('Inline codes (EN PL)'),
                            'inline_full' => __('Inline full names (English Polski)'),
                            'dropdown'    => __('Dropdown menu'),
                            'select'      => __('Native select box'),
                            'flags'       => __('Flags with codes'),
                        ];
                        $currentSwitcher = Router::getOption('lang_switcher_style', 'inline');
                        foreach ($switcherStyles as $val => $lbl): ?>
                            <option value="<?= $val ?>" <?= $currentSwitcher === $val ? 'selected' : '' ?>><?= htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small style="color: var(--text-muted);"><?= _e('Applies to the language switcher rendered by the lang_switch() template tag.') ?></small>
                </div>
            </div>
        </div>

        <!-- 3. Branding Images (Logo & Favicon) -->
        <div class="card settings-panel" data-tab="general">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Branding Assets') ?>
            </h3>

            <!-- Logo Section -->
            <div class="form-group" style="margin-bottom: 20px;">
                <label class="form-label"><?= _e('Website Logo') ?></label>
                <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 8px;">
                    <div id="logo-preview-box" style="width: 140px; height: 50px; background: var(--bg-surface, #1e293b); border: 1px solid var(--border-subtle); border-radius: var(--radius-sm); display: flex; align-items: center; justify-content: center; overflow: hidden; padding: 4px;">
                        <?php $currentLogo = Router::getOption('site_logo', ''); ?>
                        <img id="logo-preview-img" src="<?= $currentLogo ? htmlspecialchars($currentLogo, ENT_QUOTES, 'UTF-8') : '' ?>" alt="Logo" style="max-width: 100%; max-height: 100%; object-fit: contain; <?= empty($currentLogo) ? 'display:none;' : '' ?>">
                        <span id="logo-placeholder" style="font-size: 11px; color: var(--text-muted); <?= !empty($currentLogo) ? 'display:none;' : '' ?>"><?= _e('No Logo') ?></span>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <input type="hidden" name="site_logo" id="site_logo" value="<?= htmlspecialchars($currentLogo, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="button" class="btn btn-secondary" style="font-size: 12px;" onclick="triggerUpload('site_logo', 'logo-preview-img', 'logo-placeholder')"><?= _e('Change') ?></button>
                        <button type="button" class="btn btn-danger-ghost" style="font-size: 12px;" onclick="clearAsset('site_logo', 'logo-preview-img', 'logo-placeholder')"><?= _e('Remove') ?></button>
                    </div>
                </div>
                <small style="font-size: 11px; color: var(--text-muted);"><?= _e('Recommended formats: SVG or transparent PNG') ?></small>
            </div>

            <!-- Favicon Section -->
            <div class="form-group">
                <label class="form-label"><?= _e('Favicon (.ico, .png, .svg)') ?></label>
                <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 8px;">
                    <div id="favicon-preview-box" style="width: 44px; height: 44px; background: var(--bg-surface, #1e293b); border: 1px solid var(--border-subtle); border-radius: var(--radius-sm); display: flex; align-items: center; justify-content: center; overflow: hidden;">
                        <?php $currentFavicon = Router::getOption('site_favicon', ''); ?>
                        <img id="favicon-preview-img" src="<?= $currentFavicon ? htmlspecialchars($currentFavicon, ENT_QUOTES, 'UTF-8') : '' ?>" alt="Favicon" style="width: 24px; height: 24px; object-fit: contain; <?= empty($currentFavicon) ? 'display:none;' : '' ?>">
                        <span id="favicon-placeholder" style="font-size: 10px; color: var(--text-muted); <?= !empty($currentFavicon) ? 'display:none;' : '' ?>"><?= _e('None') ?></span>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <input type="hidden" name="site_favicon" id="site_favicon" value="<?= htmlspecialchars($currentFavicon, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="button" class="btn btn-secondary" style="font-size: 12px;" onclick="triggerUpload('site_favicon', 'favicon-preview-img', 'favicon-placeholder')"><?= _e('Change') ?></button>
                        <button type="button" class="btn btn-danger-ghost" style="font-size: 12px;" onclick="clearAsset('site_favicon', 'favicon-preview-img', 'favicon-placeholder')"><?= _e('Remove') ?></button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. OpenGraph Social Metadata -->
        <div class="card settings-panel" data-tab="seo">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('OpenGraph & Social Sharing') ?>
            </h3>

            <div class="form-group">
                <label class="form-label" for="og_site_name"><?= _e('OG Site Name') ?></label>
                <input class="form-control" type="text" id="og_site_name" name="og_site_name" value="<?= Security::sanitize(Router::getOption('og_site_name', '')) ?>" placeholder="<?= _e('e.g. My Organization Brand') ?>">
            </div>

            <div class="form-group">
                <label class="form-label"><?= _e('Default Social Share Image (OG Image)') ?></label>
                <div style="margin-bottom: 10px;">
                    <?php $currentOgImage = Router::getOption('og_default_image', ''); ?>
                    <div id="og-preview-box" style="width: 100%; max-width: 480px; height: 160px; background: var(--bg-surface, #1e293b); border: 1px solid var(--border-subtle); border-radius: var(--radius-sm); display: flex; align-items: center; justify-content: center; overflow: hidden; margin-bottom: 10px;">
                        <img id="og-preview-img" src="<?= $currentOgImage ? htmlspecialchars($currentOgImage, ENT_QUOTES, 'UTF-8') : '' ?>" alt="OG Preview" style="width: 100%; height: 100%; object-fit: cover; <?= empty($currentOgImage) ? 'display:none;' : '' ?>">
                        <span id="og-placeholder" style="font-size: 12px; color: var(--text-muted); <?= !empty($currentOgImage) ? 'display:none;' : '' ?>"><?= _e('No Social Card Configured') ?></span>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <input type="hidden" name="og_default_image" id="og_default_image" value="<?= htmlspecialchars($currentOgImage, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="button" class="btn btn-secondary" style="font-size: 12px;" onclick="triggerUpload('og_default_image', 'og-preview-img', 'og-placeholder')"><?= _e('Select Image') ?></button>
                        <button type="button" class="btn btn-danger-ghost" style="font-size: 12px;" onclick="clearAsset('og_default_image', 'og-preview-img', 'og-placeholder')"><?= _e('Remove') ?></button>
                    </div>
                </div>
                <small style="font-size: 11px; color: var(--text-muted);"><?= _e('Recommended dimension: 1200x630px JPG or PNG') ?></small>
            </div>
        </div>

        <!-- 5. Content Editor (TinyMCE) -->
        <div class="card settings-panel" data-tab="content">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Content Editor') ?>
            </h3>

            <?php
                $engineOption = (string)Router::getOption('editor_engine', 'tinymce');
                $currentEngine = in_array($engineOption, Auth::editorEngineNames(), true) ? $engineOption : 'tinymce';
                $currentTiptap = Router::getOption('tiptap_preset', 'standard');
                $currentQuill = Router::getOption('quill_preset', 'standard');
                $currentQuillCustom = Router::getOption('quill_custom_toolbar', '');
                $currentPreset = Router::getOption('tinymce_preset', 'standard');
                $currentCustom = Router::getOption('tinymce_custom_toolbar', '');
            ?>

            <div class="form-group">
                <label class="form-label" for="editor_engine"><?= _e('Editor Engine') ?></label>
                <select class="form-control" name="editor_engine" id="editor_engine">
                    <option value="tinymce" <?= $currentEngine === 'tinymce' ? 'selected' : '' ?>>TinyMCE (WYSIWYG)</option>
                    <option value="tiptap" <?= $currentEngine === 'tiptap' ? 'selected' : '' ?>>TipTap (WYSIWYG)</option>
                    <option value="quill" <?= $currentEngine === 'quill' ? 'selected' : '' ?>>Quill (WYSIWYG)</option>
                    <option value="html" <?= $currentEngine === 'html' ? 'selected' : '' ?>><?= _e('HTML code (CodeMirror)') ?></option>
                </select>
                <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 4px; line-height: 1.4;">
                    <?= _e('All editors work on HTML, so switching never converts existing content. Custom fields of type TinyMCE always use TinyMCE.') ?>
                </small>
            </div>

            <div id="tinymce-settings" style="<?= $currentEngine === 'tinymce' ? '' : 'display: none;' ?>">
            <div class="form-group">
                <label class="form-label" for="tinymce_preset"><?= _e('TinyMCE Toolbar Preset') ?></label>
                <select class="form-control" name="tinymce_preset" id="tinymce_preset">
                    <option value="basic" <?= $currentPreset === 'basic' ? 'selected' : '' ?>>
                        <?= _e('Basic (Headings, bold, italic, lists, link)') ?>
                    </option>
                    <option value="standard" <?= $currentPreset === 'standard' ? 'selected' : '' ?>>
                        <?= _e('Standard (Headings, formatting, lists, media, table, code, fullscreen)') ?>
                    </option>
                    <option value="advanced" <?= $currentPreset === 'advanced' ? 'selected' : '' ?>>
                        <?= _e('Advanced (Full dual-row toolbar, colors, sub/superscript, media, tables)') ?>
                    </option>
                    <option value="custom" <?= $currentPreset === 'custom' ? 'selected' : '' ?>>
                        <?= _e('Custom Toolbar Configuration') ?>
                    </option>
                </select>
            </div>

            <div class="form-group" id="custom-toolbar-group" style="<?= $currentPreset === 'custom' ? '' : 'display: none;' ?>">
                <label class="form-label" for="tinymce_custom_toolbar"><?= _e('Custom Toolbar String') ?></label>
                <textarea class="form-control" id="tinymce_custom_toolbar" name="tinymce_custom_toolbar" rows="3" placeholder="undo redo | blocks | bold italic | alignleft aligncenter | bullist numlist | link mediamanager | code"><?= Security::sanitize($currentCustom) ?></textarea>
                <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 4px; line-height: 1.4;">
                    <?= _e('Use pipe (|) to group items. Available tokens: undo, redo, blocks, bold, italic, underline, strikethrough, alignleft, aligncenter, alignright, alignjustify, bullist, numlist, outdent, indent, link, image, mediamanager, table, forecolor, backcolor, removeformat, code, fullscreen.') ?>
                </small>
            </div>
            </div>

            <div id="tiptap-settings" style="<?= $currentEngine === 'tiptap' ? '' : 'display: none;' ?>">
                <div class="form-group">
                    <label class="form-label" for="tiptap_preset"><?= _e('TipTap Toolbar Preset') ?></label>
                    <select class="form-control" name="tiptap_preset" id="tiptap_preset">
                        <option value="basic" <?= $currentTiptap === 'basic' ? 'selected' : '' ?>><?= _e('Basic (undo, headings, bold, italic, underline, lists, link, image)') ?></option>
                        <option value="standard" <?= $currentTiptap !== 'basic' ? 'selected' : '' ?>><?= _e('Advanced (adds strikethrough, alignment, quotes, code block, table, horizontal rule)') ?></option>
                    </select>
                    <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 4px; line-height: 1.4;">
                        <?= _e('TipTap has no free toolbar builder: pick one of the two presets. Use TinyMCE if you need a custom toolbar string or the grid editor buttons.') ?>
                    </small>
                </div>
            </div>

            <div id="quill-settings" style="<?= $currentEngine === 'quill' ? '' : 'display: none;' ?>">
                <div class="form-group">
                    <label class="form-label" for="quill_preset"><?= _e('Quill Toolbar Preset') ?></label>
                    <select class="form-control" name="quill_preset" id="quill_preset">
                        <option value="basic" <?= $currentQuill === 'basic' ? 'selected' : '' ?>><?= _e('Basic (headings, bold, italic, underline, lists, link, image)') ?></option>
                        <option value="standard" <?= $currentQuill === 'standard' ? 'selected' : '' ?>><?= _e('Standard (adds strikethrough, alignment, quote, code block, media)') ?></option>
                        <option value="advanced" <?= $currentQuill === 'advanced' ? 'selected' : '' ?>><?= _e('Advanced (adds colors, sub/superscript, indent, quote, code block, media)') ?></option>
                        <option value="custom" <?= $currentQuill === 'custom' ? 'selected' : '' ?>><?= _e('Custom Toolbar Configuration') ?></option>
                    </select>
                    <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 4px; line-height: 1.4;">
                        <?= _e('Quill has no table or fullscreen button in the core build. Use TinyMCE if you need them.') ?>
                    </small>
                </div>

                <div class="form-group" id="quill-custom-toolbar-group" style="<?= $currentQuill === 'custom' ? '' : 'display: none;' ?>">
                    <label class="form-label" for="quill_custom_toolbar"><?= _e('Custom Toolbar String') ?></label>
                    <textarea class="form-control" id="quill_custom_toolbar" name="quill_custom_toolbar" rows="3" placeholder="undo redo | blocks | bold italic underline | alignleft aligncenter alignright | bullist numlist | link image | removeformat"><?= Security::sanitize($currentQuillCustom) ?></textarea>
                    <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 4px; line-height: 1.4;">
                        <?= _e('Use pipe (|) to group items. Available tokens: undo, redo, blocks, bold, italic, underline, strikethrough, alignleft, aligncenter, alignright, alignjustify, bullist, numlist, outdent, indent, link, image, upload, mediamanager, forecolor, backcolor, removeformat, code, blockquote, subscript, superscript, fullscreen.') ?>
                    </small>
                </div>
            </div>

            <div id="html-editor-settings" style="<?= $currentEngine === 'html' ? '' : 'display: none;' ?>">
                <p style="font-size: 12px; color: var(--text-muted); line-height: 1.5; margin: 0;">
                    <?= _e('The HTML code editor shows the raw content in CodeMirror. It has no toolbar settings.') ?>
                </p>
            </div>
        </div>

        <!-- 5b. CSS Grid / Framework (frontend + editor, no CDN) -->
        <div class="card settings-panel" data-tab="content">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('CSS Grid / Framework') ?>
            </h3>

            <?php
                $activeGrid = Router::getOption('css_grid', 'none');
                $gridRegistry = \Core\CssFramework::all();
            ?>

            <div class="form-group">
                <label class="form-label" for="css_grid"><?= _e('Grid framework') ?></label>
                <select class="form-control" name="css_grid" id="css_grid">
                    <?php foreach ($gridRegistry as $gridId => $gridDef): ?>
                        <option value="<?= htmlspecialchars($gridId, ENT_QUOTES, 'UTF-8') ?>" <?= $activeGrid === $gridId ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $gridDef['label'], ENT_QUOTES, 'UTF-8') ?>
                            <?= $gridDef['version'] !== '' ? ' (' . htmlspecialchars((string) $gridDef['version'], ENT_QUOTES, 'UTF-8') . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 4px; line-height: 1.4;">
                    <?= _e('All grid stylesheets are bundled locally — no CDN is used. The same CSS is loaded on the frontend and inside the content editor so grids match exactly.') ?>
                </small>
            </div>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main); margin-top: 6px;">
                <input type="checkbox" name="css_grid_inject_frontend" value="1" <?= Router::getOption('css_grid_inject_frontend', '1') === '1' ? 'checked' : '' ?>>
                <?= _e('Load the grid CSS on the frontend') ?>
            </label>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main); margin-top: 10px;">
                <input type="checkbox" name="css_grid_inject_editor" value="1" <?= Router::getOption('css_grid_inject_editor', '1') === '1' ? 'checked' : '' ?>>
                <?= _e('Load the grid CSS in the content editor') ?>
            </label>

            <div class="form-group" style="margin-top: 16px;">
                <label class="form-label" for="css_grid_custom_css"><?= _e('Custom grid CSS (optional)') ?></label>
                <textarea class="form-control" id="css_grid_custom_css" name="css_grid_custom_css" rows="4" placeholder=".my-grid { display: grid; gap: 1rem; }" style="font-family: monospace; font-size: 12px;"><?= Security::sanitize(Router::getOption('css_grid_custom_css', '')) ?></textarea>
                <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 4px; line-height: 1.4;">
                    <?= _e('Extra CSS appended after the selected framework (frontend and editor). Useful with the "Custom" framework.') ?>
                </small>
            </div>
        </div>

        <!-- Manual content ordering -->
        <div class="card settings-panel" data-tab="content">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Content Ordering') ?>
            </h3>

            <div class="form-group" style="padding: 14px; background: var(--bg-surface, #1e293b); border-radius: var(--radius-sm); border: 1px solid var(--border-subtle); margin-bottom: 0;">
                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 600; color: var(--text-main);">
                    <input type="checkbox" name="manual_content_order" value="1" <?= Router::getOption('manual_content_order', '0') === '1' ? 'checked' : '' ?>>
                    <?= _e('Enable manual ordering for posts and pages') ?>
                </label>
                <p style="font-size: 12px; color: var(--text-muted); margin: 6px 0 0; line-height: 1.5;">
                    <?= _e('When enabled, drag posts and pages in the Content list to set their order in theme loops. Posts are ordered separately from pages; pages are reordered within their sibling group. Turning this off restores the default date-based order.') ?>
                </p>
            </div>
        </div>

        <!-- Content revisions / version history -->
        <div class="card settings-panel" data-tab="content">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Content Revisions') ?>
            </h3>

            <div class="form-group" style="padding: 14px; background: var(--bg-surface, #1e293b); border-radius: var(--radius-sm); border: 1px solid var(--border-subtle);">
                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 600; color: var(--text-main);">
                    <input type="checkbox" name="revisions_enabled" value="1" <?= Router::getOption('revisions_enabled', '1') === '1' ? 'checked' : '' ?>>
                    <?= _e('Enable version history for posts & pages') ?>
                </label>
                <p style="font-size: 12px; color: var(--text-muted); margin: 6px 0 0; line-height: 1.5;">
                    <?= _e('The previous version is saved automatically before each update, and a snapshot is stored periodically while editing (autosave). You can review and restore any version from the editor.') ?>
                </p>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 16px;">
                <div class="form-group">
                    <label class="form-label" for="revisions_max"><?= _e('Maximum revisions per document') ?></label>
                    <input class="form-control" type="number" id="revisions_max" name="revisions_max" min="1" max="500" value="<?= (int) Router::getOption('revisions_max', '30') ?>">
                    <small style="font-size: 11px; color: var(--text-muted);"><?= _e('Older versions beyond this limit are removed automatically.') ?></small>
                </div>

                <div class="form-group">
                    <label class="form-label" for="autosave_interval"><?= _e('Autosave interval (seconds)') ?></label>
                    <input class="form-control" type="number" id="autosave_interval" name="autosave_interval" min="15" max="3600" value="<?= (int) Router::getOption('autosave_interval', '60') ?>">
                    <small style="font-size: 11px; color: var(--text-muted);"><?= _e('How often (in seconds) unsaved changes are stored as a draft revision while editing.') ?></small>
                </div>
            </div>
        </div>


        <!-- 6. Custom Scripts & Tracking (Google Analytics, Search Console, Pixels) -->
        <div class="card settings-panel" data-tab="seo">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Custom Scripts & Tracking (SEO / Analytics)') ?>
            </h3>

            <div class="form-group">
                <label class="form-label" for="custom_head_scripts">
                    <?= _e('Header Scripts (Inside <head>)') ?>
                </label>
                <textarea class="form-control" id="custom_head_scripts" name="custom_head_scripts" rows="6" style="font-family: monospace; font-size: 12px; line-height: 1.4;" placeholder="<!-- Google tag (gtag.js) -->&#10;<script async src=&quot;https://www.googletagmanager.com/gtag/js?id=G-XXXXX&quot;></script>&#10;<meta name=&quot;google-site-verification&quot; content=&quot;...&quot; />"><?= htmlspecialchars(Router::getOption('custom_head_scripts', ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 5px; line-height: 1.4;">
                    <?= _e('Injected before </head>. Suitable for Google Analytics, Google Tag Manager, Google Search Console meta verification tags, and custom CSS.') ?>
                </small>
            </div>

            <div class="form-group" style="margin-top: 16px;">
                <label class="form-label" for="custom_footer_scripts">
                    <?= _e('Footer Scripts (Before </body>)') ?>
                </label>
                <textarea class="form-control" id="custom_footer_scripts" name="custom_footer_scripts" rows="5" style="font-family: monospace; font-size: 12px; line-height: 1.4;" placeholder="<script>&#10;  // Custom tracking or chat widget&#10;</script>"><?= htmlspecialchars(Router::getOption('custom_footer_scripts', ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 5px; line-height: 1.4;">
                    <?= _e('Injected immediately before </body>. Suitable for live chat scripts, conversion tracking, or deferred JavaScript.') ?>
                </small>
            </div>
        </div>

        <!-- 7. Security Hardening -->
        <div class="card settings-panel" data-tab="security">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Security Hardening') ?>
            </h3>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main);">
                <input type="checkbox" name="security_brute_force_enabled" value="1" <?= Router::getOption('security_brute_force_enabled', '1') === '1' ? 'checked' : '' ?>>
                <?= _e('Brute-Force protection (limit failed sign-in attempts per account and per IP)') ?>
            </label>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 16px; margin: 14px 0 16px 0;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="security_brute_force_max"><?= _e('Max failed attempts per account') ?></label>
                    <input class="form-control" type="number" min="1" id="security_brute_force_max" name="security_brute_force_max" value="<?= (int)Router::getOption('security_brute_force_max', '5') ?>">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="security_brute_force_ip_max"><?= _e('Max failed attempts per IP (all accounts)') ?></label>
                    <input class="form-control" type="number" min="1" id="security_brute_force_ip_max" name="security_brute_force_ip_max" value="<?= (int)Router::getOption('security_brute_force_ip_max', '30') ?>">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="security_brute_force_window"><?= _e('Detection window (minutes)') ?></label>
                    <input class="form-control" type="number" min="1" id="security_brute_force_window" name="security_brute_force_window" value="<?= (int)Router::getOption('security_brute_force_window', '15') ?>">
                </div>
            </div>

            <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; padding: 12px 14px; margin-bottom: 16px; border: 1px solid var(--border-subtle); border-radius: var(--radius-sm); background: var(--bg-surface, #1e293b);">
                <div>
                    <strong style="display: block; font-size: 13px; color: var(--text-main); margin-bottom: 3px;"><?= _e('Security log and IP exceptions') ?></strong>
                    <span style="font-size: 12px; color: var(--text-muted);"><?= _e('Review failed sign-ins, unblock an account or IP, and manage trusted IP addresses.') ?></span>
                </div>
                <a href="security.php" class="btn btn-secondary" style="white-space: nowrap;"><?= _e('Open security log') ?> &rarr;</a>
            </div>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main); margin-bottom: 12px;">
                <input type="checkbox" name="security_headers_enabled" value="1" <?= Router::getOption('security_headers_enabled', '1') === '1' ? 'checked' : '' ?>>
                <?= _e('Send security headers (HSTS, X-Frame-Options, Referrer-Policy, Permissions-Policy)') ?>
            </label>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main);">
                <input type="checkbox" name="security_csp_enabled" value="1" <?= Router::getOption('security_csp_enabled', '1') === '1' ? 'checked' : '' ?>>
                <?= _e('Send a Content-Security-Policy header (recommended)') ?>
            </label>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main); margin-top: 12px;">
                <input type="checkbox" name="security_2fa_enabled" value="1" <?= Router::getOption('security_2fa_enabled', '0') === '1' ? 'checked' : '' ?>>
                <?= _e('Two-factor authentication (TOTP) — users activate it from their profile') ?>
            </label>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 16px;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="session_idle_timeout"><?= _e('Session idle timeout (minutes, 0 = off)') ?></label>
                    <input class="form-control" type="number" min="0" id="session_idle_timeout" name="session_idle_timeout" value="<?= (int)Router::getOption('session_idle_timeout', '180') ?>">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="api_token_lifetime_days"><?= _e('API token lifetime (days, 0 = never)') ?></label>
                    <input class="form-control" type="number" min="0" id="api_token_lifetime_days" name="api_token_lifetime_days" value="<?= (int)Router::getOption('api_token_lifetime_days', '0') ?>">
                </div>
            </div>
        </div>

        <!-- 8. Performance & Caching -->
        <div class="card settings-panel" data-tab="performance">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Performance & Caching') ?>
            </h3>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main);">
                <input type="checkbox" name="cache_enabled" value="1" <?= Router::getOption('cache_enabled', '0') === '1' ? 'checked' : '' ?>>
                <?= _e('Full-page cache for anonymous visitors') ?>
            </label>
            <div class="form-group" style="margin: 14px 0 0 0; max-width: 260px;">
                <label class="form-label" for="cache_ttl"><?= _e('Cache lifetime (seconds)') ?></label>
                <input class="form-control" type="number" min="1" id="cache_ttl" name="cache_ttl" value="<?= (int)Router::getOption('cache_ttl', '3600') ?>">
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 16px; margin-top: 18px;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="analytics_retention_days"><?= _e('Keep statistics (days)') ?></label>
                    <input class="form-control" type="number" min="30" id="analytics_retention_days" name="analytics_retention_days" value="<?= (int)Router::getOption('analytics_retention_days', '365') ?>">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="login_attempts_retention_days"><?= _e('Keep failed logins (days)') ?></label>
                    <input class="form-control" type="number" min="1" id="login_attempts_retention_days" name="login_attempts_retention_days" value="<?= (int)Router::getOption('login_attempts_retention_days', '30') ?>">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="audit_retention_days"><?= _e('Keep audit log (days)') ?></label>
                    <input class="form-control" type="number" min="30" id="audit_retention_days" name="audit_retention_days" value="<?= (int)Router::getOption('audit_retention_days', '365') ?>">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="trash_retention_days"><?= _e('Keep trash (days)') ?></label>
                    <input class="form-control" type="number" min="1" id="trash_retention_days" name="trash_retention_days" value="<?= (int)Router::getOption('trash_retention_days', '30') ?>">
                </div>
            </div>
        </div>

        <!-- 9. Media & Images -->
        <div class="card settings-panel" data-tab="performance">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Media & Images') ?>
            </h3>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main);">
                <input type="checkbox" name="webp_enabled" value="1" <?= Router::getOption('webp_enabled', '0') === '1' ? 'checked' : '' ?>>
                <?= _e('Automatically create a WebP copy for every uploaded JPEG / PNG') ?>
            </label>
            <div class="form-group" style="margin: 14px 0 0 0; max-width: 260px;">
                <label class="form-label" for="webp_quality"><?= _e('WebP quality (1-100)') ?></label>
                <input class="form-control" type="number" min="1" max="100" id="webp_quality" name="webp_quality" value="<?= (int)Router::getOption('webp_quality', '82') ?>">
            </div>
            <?php if (!\Core\ImageOptimizer::isSupported()): ?>
                <small style="font-size: 11px; color: var(--danger, #ef4444); display: block; margin-top: 8px;">
                    <?= _e('GD with WebP support was not detected on this server — conversion will be skipped.') ?>
                </small>
            <?php endif; ?>
        </div>

        <!-- 10. Gallery thumbnails -->
        <div class="card settings-panel" data-tab="performance">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Gallery thumbnails') ?>
            </h3>

            <?php
            $missingGalleryThumbs = \Core\MetaGallery::missingGalleryThumbnailCount();
            $thumbsWritable = MediaLibrary::thumbnailDirectoryWritable();
            ?>
            <?php if (!MediaLibrary::thumbnailSupported()): ?>
                <small style="font-size: 11px; color: var(--danger, #ef4444); display: block; margin-bottom: 10px;">
                    <?= _e('Thumbnail generation is not available: no GD, Imagick or ImageMagick backend was detected.') ?>
                </small>
            <?php elseif (!$thumbsWritable): ?>
                <small style="font-size: 11px; color: var(--danger, #ef4444); display: block; margin-bottom: 10px;">
                    <?= _e('The uploads/thumbs directory is not writable by PHP. Thumbnails cannot be generated.') ?>
                </small>
            <?php endif; ?>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main);">
                <input type="checkbox" name="gallery_thumbnails_enabled" value="1" <?= Router::getOption('gallery_thumbnails_enabled', '1') === '1' ? 'checked' : '' ?>>
                <?= _e('Generate and use thumbnails in galleries') ?>
            </label>
            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main); margin-top: 10px;">
                <input type="checkbox" name="gallery_thumbnails_auto" value="1" <?= Router::getOption('gallery_thumbnails_auto', '1') === '1' ? 'checked' : '' ?>>
                <?= _e('Generate thumbnails automatically on upload and gallery save') ?>
            </label>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin: 14px 0 0 0;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="gallery_thumbnail_widths"><?= _e('Thumbnail widths (px, comma-separated)') ?></label>
                    <input class="form-control" type="text" id="gallery_thumbnail_widths" name="gallery_thumbnail_widths" value="<?= htmlspecialchars(MediaLibrary::normalizeThumbnailWidths(Router::getOption('gallery_thumbnail_widths', '480,960')), ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="gallery_thumbnail_quality"><?= _e('Thumbnail quality (1-100)') ?></label>
                    <input class="form-control" type="number" min="1" max="100" id="gallery_thumbnail_quality" name="gallery_thumbnail_quality" value="<?= (int)Router::getOption('gallery_thumbnail_quality', '78') ?>">
                </div>
            </div>

            <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 8px;">
                <?= _e('Admin previews always use 80/160/240 px. Use the force button below to delete and regenerate every configured size for all media.') ?>
            </small>

            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 14px;">
                <button type="button" id="gallery-thumb-backfill-btn" class="btn btn-secondary" style="font-size: 12px; padding: 5px 10px;"
                        data-csrf="<?= htmlspecialchars(Security::generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <?= _e('Generate gallery thumbnails') ?>
                </button>
                <button type="button" id="gallery-thumb-force-btn" class="btn btn-secondary" style="font-size: 12px; padding: 5px 10px;"
                        data-csrf="<?= htmlspecialchars(Security::generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <?= _e('Force regenerate thumbnails and WebP copies') ?>
                </button>
                <span id="gallery-thumb-status" style="font-size: 11px; color: var(--text-muted);">
                    <?= htmlspecialchars(sprintf(__('Missing gallery thumbnails: %d'), $missingGalleryThumbs), ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>
            <div id="gallery-thumb-progress" style="display: none; margin-top: 10px; max-width: 420px;">
                <div style="height: 6px; background: var(--border-subtle); border-radius: 999px; overflow: hidden;">
                    <div id="gallery-thumb-bar" style="width: 0%; height: 100%; background: var(--primary, #3b82f6); transition: width 0.2s;"></div>
                </div>
            </div>
        </div>

        <!-- 11. SEO & Internationalization -->
        <div class="card settings-panel" data-tab="seo">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('SEO & Internationalization') ?>
            </h3>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main); margin-bottom: 12px;">
                <input type="checkbox" name="redirects_enabled" value="1" <?= Router::getOption('redirects_enabled', '1') === '1' ? 'checked' : '' ?>>
                <?= _e('Automatically create 301 redirects when a page slug or its parent changes') ?>
            </label>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main);">
                <input type="checkbox" name="hreflang_enabled" value="1" <?= Router::getOption('hreflang_enabled', '0') === '1' ? 'checked' : '' ?>>
                <?= _e('Emit hreflang alternate tags (rel="alternate") for multilingual SEO') ?>
            </label>
            <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 8px;">
                <?= _e('hreflang tags require multilingual frontend mode (Languages tab) to be enabled.') ?>
            </small>
        </div>

        <!-- 11. Browser / Page Title Format -->
        <?php
            $titleSeparator  = Router::getOption('title_separator', '|');
            $homeTitleFormat = Router::getOption('homepage_title_format', 'page_site');
            $subTitleFormat  = Router::getOption('subpage_title_format', 'page_site');
            $titleFormatOptions = [
                'site_only' => __('Site name only'),
                'page_site' => __('Page name + separator + Site name'),
                'site_page' => __('Site name + separator + Page name'),
                'page_only' => __('Page name only'),
            ];
        ?>
        <div class="card settings-panel" data-tab="seo">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Page Title Format') ?>
            </h3>

            <p style="font-size: 12px; color: var(--text-muted); line-height: 1.5; margin: 0 0 16px 0;">
                <?= _e('Controls how the browser tab title (the <title> tag) is built for the homepage and for subpages.') ?>
            </p>

            <div class="form-group" style="max-width: 320px;">
                <label class="form-label" for="title_separator"><?= _e('Title Separator') ?></label>
                <input class="form-control" type="text" id="title_separator" name="title_separator" maxlength="10" value="<?= Security::sanitize($titleSeparator) ?>" placeholder="|">
                <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 5px; line-height: 1.4;">
                    <?= _e('Character(s) placed between the page name and the site name, e.g. | • - – — ·') ?>
                </small>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 6px;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="homepage_title_format"><?= _e('Homepage Title Format') ?></label>
                    <select class="form-control" name="homepage_title_format" id="homepage_title_format">
                        <?php foreach ($titleFormatOptions as $val => $label): ?>
                            <option value="<?= $val ?>" <?= $homeTitleFormat === $val ? 'selected' : '' ?>><?= Security::sanitize($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="subpage_title_format"><?= _e('Subpage Title Format') ?></label>
                    <select class="form-control" name="subpage_title_format" id="subpage_title_format">
                        <?php foreach ($titleFormatOptions as $val => $label): ?>
                            <option value="<?= $val ?>" <?= $subTitleFormat === $val ? 'selected' : '' ?>><?= Security::sanitize($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <!-- 12. Email Delivery -->
        <?php
            $mailDriver     = Router::getOption('mail_driver', 'mail');
            $mailSmtpSecure = Router::getOption('mail_smtp_secure', 'tls');
        ?>
        <div class="card settings-panel" data-tab="email">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Email Delivery') ?>
            </h3>

            <p style="font-size: 12px; color: var(--text-muted); line-height: 1.5; margin: 0 0 16px 0;">
                <?= _e('Choose how Modo CMS sends e-mail. All plugins (e.g. Modo Form notifications) use this configuration.') ?>
            </p>

            <div class="form-group">
                <label class="form-label" for="mail_driver"><?= _e('Mail Transport') ?></label>
                <select class="form-control" name="mail_driver" id="mail_driver">
                    <option value="mail" <?= $mailDriver === 'mail' ? 'selected' : '' ?>><?= _e('PHP mail() function') ?></option>
                    <option value="smtp" <?= $mailDriver === 'smtp' ? 'selected' : '' ?>><?= _e('SMTP (PHPMailer)') ?></option>
                </select>
                <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 5px; line-height: 1.4;">
                    <?= _e('SMTP (PHPMailer) is recommended for reliable delivery and is required by most mail providers.') ?>
                </small>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 6px;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="mail_from_email"><?= _e('Sender e-mail (From)') ?></label>
                    <input class="form-control" type="email" id="mail_from_email" name="mail_from_email" value="<?= Security::sanitize(Router::getOption('mail_from_email', '')) ?>" placeholder="no-reply@example.com">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="mail_from_name"><?= _e('Sender name (From)') ?></label>
                    <input class="form-control" type="text" id="mail_from_name" name="mail_from_name" value="<?= Security::sanitize(Router::getOption('mail_from_name', '')) ?>" placeholder="<?= Security::sanitize(Router::getOption('site_title', 'Modo CMS')) ?>">
                </div>
            </div>

            <div style="border-top: 1px solid var(--border-subtle); margin: 18px 0 16px;"></div>

            <h4 style="font-size: 13px; font-weight: 700; margin: 0 0 12px; color: var(--text-main);"><?= _e('SMTP Server') ?></h4>

            <div style="display: grid; grid-template-columns: 3fr 1fr; gap: 16px;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="mail_smtp_host"><?= _e('SMTP Host') ?></label>
                    <input class="form-control" type="text" id="mail_smtp_host" name="mail_smtp_host" value="<?= Security::sanitize(Router::getOption('mail_smtp_host', '')) ?>" placeholder="smtp.example.com">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="mail_smtp_port"><?= _e('Port') ?></label>
                    <input class="form-control" type="number" min="1" max="65535" id="mail_smtp_port" name="mail_smtp_port" value="<?= (int)Router::getOption('mail_smtp_port', '587') ?>">
                </div>
            </div>

            <div class="form-group" style="margin: 14px 0 0 0; max-width: 320px;">
                <label class="form-label" for="mail_smtp_secure"><?= _e('Encryption') ?></label>
                <select class="form-control" name="mail_smtp_secure" id="mail_smtp_secure">
                    <option value="none" <?= $mailSmtpSecure === 'none' ? 'selected' : '' ?>><?= _e('None') ?></option>
                    <option value="tls" <?= $mailSmtpSecure === 'tls' ? 'selected' : '' ?>><?= _e('TLS (STARTTLS, port 587)') ?></option>
                    <option value="ssl" <?= $mailSmtpSecure === 'ssl' ? 'selected' : '' ?>><?= _e('SSL (port 465)') ?></option>
                </select>
            </div>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main); margin: 16px 0 12px;">
                <input type="checkbox" name="mail_smtp_auth" value="1" <?= Router::getOption('mail_smtp_auth', '1') === '1' ? 'checked' : '' ?>>
                <?= _e('SMTP authentication (use username & password)') ?>
            </label>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="mail_smtp_user"><?= _e('SMTP Username') ?></label>
                    <input class="form-control" type="text" id="mail_smtp_user" name="mail_smtp_user" value="<?= Security::sanitize(Router::getOption('mail_smtp_user', '')) ?>" autocomplete="off">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="mail_smtp_pass"><?= _e('SMTP Password') ?></label>
                    <input class="form-control" type="password" id="mail_smtp_pass" name="mail_smtp_pass" value="<?= Security::sanitize(Router::getOption('mail_smtp_pass', '')) ?>" autocomplete="new-password">
                </div>
            </div>

            <div class="form-group" style="margin: 14px 0 0 0; max-width: 260px;">
                <label class="form-label" for="mail_smtp_timeout"><?= _e('Connection timeout (seconds)') ?></label>
                <input class="form-control" type="number" min="1" id="mail_smtp_timeout" name="mail_smtp_timeout" value="<?= (int)Router::getOption('mail_smtp_timeout', '15') ?>">
            </div>

            <div style="border-top: 1px solid var(--border-subtle); margin: 18px 0 16px;"></div>

            <h4 style="font-size: 13px; font-weight: 700; margin: 0 0 12px; color: var(--text-main);"><?= _e('Send a test message') ?></h4>
            <p style="font-size: 12px; color: var(--text-muted); margin: 0 0 10px;"><?= _e('Save the configuration first, then send a test message to verify the transport.') ?></p>
            <div style="display: flex; gap: 10px; align-items: end; flex-wrap: wrap;">
                <div class="form-group" style="margin: 0; flex: 1 1 240px;">
                    <label class="form-label" for="test_email"><?= _e('Recipient address') ?></label>
                    <?php $settingsUser = Auth::user(); ?>
                    <input class="form-control" type="email" id="test_email" name="test_email" placeholder="<?= Security::sanitize((string)($settingsUser['email'] ?? '')) ?>">
                </div>
                <button type="submit" name="action" value="send_test_email" formnovalidate class="btn btn-secondary" style="margin-bottom: 0;"><?= _e('Send test e-mail') ?></button>
            </div>
        </div>

        <!-- 8. Internal statistics -->
        <div class="card settings-panel" data-tab="analytics">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
                <?= _e('Statistics') ?>
            </h3>
            <p style="font-size: 12px; color: var(--text-muted); line-height: 1.5; margin: -4px 0 16px 0;">
                <?= _e('Configure how internal visit statistics are counted and how the traffic chart on the Dashboard looks. All views and unique visitors are collected from the same anonymous data set.') ?>
            </p>

            <?php if (!Analytics::isEnabled()): ?>
                <div class="card" style="border-left: 4px solid var(--warning, #f59e0b); background: rgba(245, 158, 11, 0.08); padding: 12px 16px; margin-bottom: 16px; color: #fbbf24; font-size: 13px;">
                    <?= _e('Statistics collection is disabled in the configuration file (analytics_enabled). The chart keeps showing previously collected data.') ?>
                </div>
            <?php endif; ?>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group">
                    <label class="form-label" for="analytics_mode"><?= _e('Counting mode') ?></label>
                    <select class="form-control" name="analytics_mode" id="analytics_mode">
                        <option value="both" <?= Analytics::mode() === 'both' ? 'selected' : '' ?>><?= _e('Unique + all views') ?></option>
                        <option value="unique" <?= Analytics::mode() === 'unique' ? 'selected' : '' ?>><?= _e('Unique views only') ?></option>
                        <option value="all" <?= Analytics::mode() === 'all' ? 'selected' : '' ?>><?= _e('All views only') ?></option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="analytics_chart_type"><?= _e('Chart type') ?></label>
                    <select class="form-control" name="analytics_chart_type" id="analytics_chart_type">
                        <option value="bar" <?= Analytics::chartType() === 'bar' ? 'selected' : '' ?>><?= _e('Bars') ?></option>
                        <option value="line" <?= Analytics::chartType() === 'line' ? 'selected' : '' ?>><?= _e('Line') ?></option>
                        <option value="area" <?= Analytics::chartType() === 'area' ? 'selected' : '' ?>><?= _e('Area') ?></option>
                    </select>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group">
                    <label class="form-label" for="analytics_chart_palette"><?= _e('Color palette') ?></label>
                    <select class="form-control" name="analytics_chart_palette" id="analytics_chart_palette">
                        <?php foreach (Analytics::palettes() as $paletteId => $paletteLabel): ?>
                            <option value="<?= htmlspecialchars($paletteId, ENT_QUOTES, 'UTF-8') ?>" <?= Analytics::palette() === $paletteId ? 'selected' : '' ?>>
                                <?= _e($paletteLabel) ?>
                            </option>
                        <?php endforeach; ?>
                        <option value="custom" <?= Analytics::palette() === 'custom' ? 'selected' : '' ?>><?= _e('Custom') ?></option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="analytics_chart_custom_color"><?= _e('Custom color') ?></label>
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <input type="color" id="analytics_chart_custom_color_picker" value="<?= htmlspecialchars(Analytics::customColor() ?: '#6366f1', ENT_QUOTES, 'UTF-8') ?>" style="width: 44px; height: 38px; padding: 3px; border: 1px solid var(--border-subtle); border-radius: var(--radius-sm); background: var(--bg-surface); cursor: pointer;" onchange="document.getElementById('analytics_chart_custom_color').value = this.value">
                        <input class="form-control" type="text" id="analytics_chart_custom_color" name="analytics_chart_custom_color" value="<?= htmlspecialchars(Analytics::customColor() ?: '#6366f1', ENT_QUOTES, 'UTF-8') ?>" pattern="^#[0-9a-fA-F]{6}$" placeholder="#6366f1" onchange="document.getElementById('analytics_chart_custom_color_picker').value = this.value">
                    </div>
                    <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 5px;">
                        <?= _e('Used when the "Custom" palette is selected.') ?>
                    </small>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group">
                    <label class="form-label" for="analytics_chart_height"><?= _e('Chart height (px)') ?></label>
                    <input class="form-control" type="number" id="analytics_chart_height" name="analytics_chart_height" min="80" max="260" value="<?= Analytics::chartHeight() ?>">
                </div>

                <div class="form-group">
                    <label class="form-label" for="analytics_chart_period"><?= _e('Chart period') ?></label>
                    <select class="form-control" name="analytics_chart_period" id="analytics_chart_period">
                        <option value="7" <?= Analytics::period() === 7 ? 'selected' : '' ?>><?= _e('Last 7 days') ?></option>
                        <option value="14" <?= Analytics::period() === 14 ? 'selected' : '' ?>><?= _e('Last 14 days') ?></option>
                        <option value="30" <?= Analytics::period() === 30 ? 'selected' : '' ?>><?= _e('Last 30 days') ?></option>
                    </select>
                </div>
            </div>

            <div style="display: flex; gap: 22px; flex-wrap: wrap; padding: 14px 16px; background: var(--bg-surface, #1e293b); border-radius: var(--radius-sm); border: 1px solid var(--border-subtle); margin-top: 4px;">
                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 13px; color: var(--text-main);">
                    <input type="checkbox" name="analytics_chart_show_values" value="1" <?= Analytics::showValues() ? 'checked' : '' ?>>
                    <?= _e('Show values') ?>
                </label>
                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 13px; color: var(--text-main);">
                    <input type="checkbox" name="analytics_chart_show_legend" value="1" <?= Analytics::showLegend() ? 'checked' : '' ?>>
                    <?= _e('Show legend') ?>
                </label>
                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 13px; color: var(--text-main);">
                    <input type="checkbox" name="analytics_chart_show_grid" value="1" <?= Analytics::showGrid() ? 'checked' : '' ?>>
                    <?= _e('Show grid') ?>
                </label>
            </div>

            <div style="margin-top: 20px; padding: 16px; border: 1px solid var(--border-subtle); border-radius: var(--radius-sm); background: var(--bg-surface, #1e293b);">
                <strong style="display: block; font-size: 13px; color: var(--text-main); margin-bottom: 4px;"><?= _e('Reset statistics') ?></strong>
                <p style="font-size: 12px; color: var(--text-muted); line-height: 1.5; margin: 0 0 10px 0;">
                    <?= _e('Deletes every collected visit and starts counting from zero. This action cannot be undone.') ?>
                    <?php $lastReset = Analytics::lastReset(); ?>
                    <?= $lastReset !== '' ? ' ' . sprintf(__('Last reset: %s.'), date('d.m.Y H:i', strtotime($lastReset))) : '' ?>
                </p>
                <button type="submit" name="action" value="analytics_reset" formnovalidate class="btn btn-danger-ghost"
                        data-confirm
                        data-confirm-title="<?= _e('Reset statistics') ?>"
                        data-confirm-message="<?= _e('This permanently deletes all collected visit data. Continue?') ?>"
                        data-confirm-ok="<?= _e('Reset') ?>"
                        data-confirm-danger>
                    <?= _e('Reset statistics') ?>
                </button>
            </div>
        </div>

        <!-- Submit Button Card -->
        <div class="card" id="settings-submit-card" style="display: flex; justify-content: flex-end;">
            <button type="submit" class="btn btn-primary" style="padding: 10px 28px; font-size: 14px;">
                <?= _e('Save Configuration') ?>
            </button>
        </div>

    </div>

    <!-- Hidden Generic File Input for AJAX Uploads -->
    <input type="file" id="settings-file-picker" accept="image/*" style="display: none;">
</form>

    <!-- Dashboard defaults for new accounts -->
    <div class="card settings-panel" data-tab="general" style="margin-top: 24px;">
        <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
            <?= _e('New user dashboard defaults') ?>
        </h3>
        <p style="font-size: 12px; color: var(--text-muted); margin-bottom: 14px;">
            <?= _e('Choose the start layout for new accounts. Each user can change it on their dashboard and in their profile.') ?>
        </p>
        <?php
        $dashFormPrefs = Auth::defaultDashboardPrefs();
        $dashFormWidgets = Auth::dashboardWidgets();
        $dashFormId = 'settings-dashboard-defaults';
        $dashAjax = false;
        $dashFormAction = 'save_dashboard_defaults';
        $dashFormTarget = 'settings.php?tab=general';
        $dashShowReset = false;
        $dashSubmitLabel = __('Save dashboard defaults');
        $dashShowStatus = false;
        require __DIR__ . '/views/dashboard-widgets-form.php';
        ?>
    </div>

<!-- ===================== Cache & Redirects Management ===================== -->
<?php
    $cacheStats = class_exists(\Core\PageCache::class) ? \Core\PageCache::stats() : ['count' => 0, 'bytes' => 0];
    $redirectList = class_exists(\Core\Redirects::class) ? \Core\Redirects::all() : [];
    $auditRows = class_exists(\Core\Audit::class) ? \Core\Audit::recent(15) : [];
    $cronLastRun = Router::getOption('scheduler_last_run', '');
    $cronToken = class_exists(\Core\Scheduler::class) ? \Core\Scheduler::token() : '';
    $cronHttpUrl = Router::getSiteUrl() . '/cron.php?token=' . urlencode($cronToken);
?>
<div class="settings-panel" data-tab="tools" style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 24px;">
    <div class="card">
        <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 12px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
            <?= _e('Page Cache') ?>
        </h3>
        <p style="font-size: 13px; color: var(--text-muted); margin: 0 0 14px 0;">
            <?= sprintf(__('%d cached page(s), %s on disk.'), $cacheStats['count'], number_format($cacheStats['bytes'] / 1024, 1) . ' KB') ?>
        </p>
        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
            <input type="hidden" name="action" value="purge_cache">
            <button type="submit" class="btn btn-secondary"><?= _e('Purge Page Cache') ?></button>
        </form>
    </div>

    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
            <h3 style="font-size: 15px; font-weight: 700; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; margin: 0; color: var(--text-main);">
                <?= _e('Automatic Redirects') ?>
            </h3>
            <?php if (!empty($redirectList)): ?>
                <form method="POST" action="" style="margin: 0;"
                      data-confirm
                      data-confirm-title="<?= _e('Clear All Redirects') ?>"
                      data-confirm-message="<?= _e('Remove all redirects?') ?>"
                      data-confirm-ok="<?= _e('Clear All') ?>"
                      data-confirm-danger>
                    <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                    <input type="hidden" name="action" value="clear_redirects">
                    <button type="submit" class="btn btn-danger-ghost" style="font-size: 12px;"><?= _e('Clear All') ?></button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (empty($redirectList)): ?>
            <p style="font-size: 13px; color: var(--text-muted); margin: 0;">
                <?= _e('No redirects recorded yet. They are created automatically when a page slug or parent changes.') ?>
            </p>
        <?php else: ?>
            <div style="max-height: 320px; overflow: auto;">
                <?php foreach ($redirectList as $redirect): ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--border-subtle); font-size: 12px;">
                        <div style="font-family: monospace; word-break: break-all;">
                            <?= htmlspecialchars($redirect['from_path'], ENT_QUOTES, 'UTF-8') ?>
                            <span style="color: var(--text-muted);">&rarr;</span>
                            <?= htmlspecialchars($redirect['to_path'], ENT_QUOTES, 'UTF-8') ?>
                            <span style="color: var(--text-muted);">(<?= (int)$redirect['hits'] ?>)</span>
                        </div>
                        <form method="POST" action="" style="margin: 0;">
                            <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                            <input type="hidden" name="action" value="delete_redirect">
                            <input type="hidden" name="redirect_id" value="<?= (int)$redirect['id'] ?>">
                            <button type="submit" class="btn btn-danger-ghost" style="padding: 2px 8px; font-size: 11px;">&times;</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="card" style="grid-column: 1 / -1;">
        <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 12px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
            <?= _e('Scheduled tasks (cron)') ?>
        </h3>
        <p style="font-size: 13px; color: var(--text-muted); margin: 0 0 12px 0;">
            <?= _e('Runs scheduled publishing cache refresh, trash cleanup, statistics retention and sitemap regeneration.') ?>
        </p>
        <p style="font-size: 12px; color: var(--text-muted); margin: 0 0 10px 0;">
            <?= _e('Last run') ?>: <strong><?= $cronLastRun !== '' ? Security::sanitize($cronLastRun) : _e('never') ?></strong>
        </p>
        <div style="display: grid; gap: 12px; margin-bottom: 14px;">
            <div>
                <div style="font-size: 12px; font-weight: 600; margin-bottom: 4px;"><?= _e('Command line (recommended)') ?></div>
                <code style="display:block; background: var(--bg-surface, #1e293b); padding: 8px 10px; border-radius: 6px; font-size: 12px; word-break: break-all;">php <?= Security::sanitize(dirname(__DIR__)) ?>/tools/cron.php</code>
            </div>
            <div>
                <div style="font-size: 12px; font-weight: 600; margin-bottom: 4px;"><?= _e('HTTP URL (shared hosting)') ?></div>
                <code style="display:block; background: var(--bg-surface, #1e293b); padding: 8px 10px; border-radius: 6px; font-size: 12px; word-break: break-all;"><?= Security::sanitize($cronHttpUrl) ?></code>
            </div>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
            <input type="hidden" name="action" value="run_cron">
            <button type="submit" class="btn btn-secondary"><?= _e('Run now') ?></button>
        </form>
    </div>

    <div class="card" style="grid-column: 1 / -1;">
        <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 12px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
            <?= _e('Activity Log') ?>
        </h3>
        <?php if (empty($auditRows)): ?>
            <p style="font-size: 13px; color: var(--text-muted); margin: 0;"><?= _e('No security-relevant activity recorded yet.') ?></p>
        <?php else: ?>
            <div style="max-height: 340px; overflow: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
                    <thead>
                        <tr style="text-align: left; color: var(--text-muted);">
                            <th style="padding: 6px 8px;"><?= _e('When') ?></th>
                            <th style="padding: 6px 8px;"><?= _e('User') ?></th>
                            <th style="padding: 6px 8px;"><?= _e('Action') ?></th>
                            <th style="padding: 6px 8px;"><?= _e('Target') ?></th>
                            <th style="padding: 6px 8px;"><?= _e('IP') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($auditRows as $row): ?>
                            <tr style="border-top: 1px solid var(--border-subtle);">
                                <td style="padding: 6px 8px; white-space: nowrap; color: var(--text-muted);"><?= Security::sanitize((string)$row['created_at']) ?></td>
                                <td style="padding: 6px 8px;"><?= Security::sanitize((string)($row['username'] ?? 'system')) ?></td>
                                <td style="padding: 6px 8px; font-family: monospace;"><?= Security::sanitize((string)$row['action']) ?></td>
                                <td style="padding: 6px 8px; font-family: monospace; word-break: break-all;"><?= Security::sanitize((string)($row['target'] ?? '')) ?></td>
                                <td style="padding: 6px 8px; font-family: monospace;"><?= Security::sanitize((string)($row['ip_address'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ===================== Domain Migration Tool ===================== -->
<div class="card settings-panel" data-tab="tools" style="margin-top: 24px;">
    <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 10px; color: var(--text-main);">
        <?= _e('Domain Migration') ?>
    </h3>
    <p style="font-size: 12px; color: var(--text-muted); line-height: 1.5; margin-bottom: 16px;">
        <?= _e('Replace every occurrence of an old domain with a new one inside pages, posts, menus, custom fields, settings and theme options. Ideal after moving the site, e.g. from localhost to a live domain. The subfolder may be included, e.g. old localhost/modocms to new example.com.') ?>
    </p>

    <?php if ($migrationError !== ''): ?>
        <div class="card" style="border-left: 4px solid var(--danger, #ef4444); background: rgba(239, 68, 68, 0.08); padding: 12px 16px; margin-bottom: 16px; color: #f87171; font-weight: 500;">
            <?= htmlspecialchars($migrationError, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <?php if ($migrationReport !== null): ?>
        <?php
            $totalAffected = array_sum($migrationReport['stats']);
            $tableLabels = [
                'pages'          => __('Pages & Posts'),
                'page_revisions' => __('Revisions'),
                'page_meta'      => __('Custom Fields'),
                'snippets'   => __('Snippets'),
                'menu_items' => __('Menus'),
                'settings'   => __('Settings'),
                'theme_mods' => __('Theme Options'),
            ];
        ?>
        <div class="card" style="border-left: 4px solid <?= $migrationReport['mode'] === 'run' ? 'var(--success, #10b981)' : 'var(--primary, #6366f1)' ?>; background: rgba(99, 102, 241, 0.06); padding: 14px 16px; margin-bottom: 16px;">
            <strong><?= $migrationReport['mode'] === 'run' ? _e('Domain migration completed.') : _e('Preview result (nothing was changed yet):') ?></strong>
            <?php if ($totalAffected === 0): ?>
                <p style="margin-top: 8px; font-size: 13px;"><?= _e('No occurrences found.') ?></p>
            <?php else: ?>
                <ul style="margin: 10px 0 0 0; padding-left: 18px; font-size: 13px; line-height: 1.7;">
                    <?php foreach ($migrationReport['stats'] as $table => $count): ?>
                        <li><?= htmlspecialchars($tableLabels[$table] ?? $table, ENT_QUOTES, 'UTF-8') ?>: <strong><?= (int)$count ?></strong></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($migrationReport['mode'] === 'preview'): ?>
                    <p style="margin-top: 10px; font-size: 12px; color: var(--text-muted);"><?= _e('Use the "Run Migration" button below to apply these changes.') ?></p>
                <?php elseif (($backupFile = \Core\DomainMigration::lastBackup()) !== null): ?>
                    <p style="margin-top: 10px; font-size: 12px; color: var(--text-muted);">
                        <?= htmlspecialchars(sprintf(__('Database snapshot before migration: %s'), $backupFile), ENT_QUOTES, 'UTF-8') ?>
                    </p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
        <input type="hidden" name="action" value="domain_migration">

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
            <div class="form-group">
                <label class="form-label" for="old_domain"><?= _e('Old Domain') ?></label>
                <input class="form-control" type="text" id="old_domain" name="old_domain" placeholder="localhost:8000" value="<?= Security::sanitize($_POST['old_domain'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="new_domain"><?= _e('New Domain') ?></label>
                <input class="form-control" type="text" id="new_domain" name="new_domain" placeholder="example.com" value="<?= Security::sanitize($_POST['new_domain'] ?? '') ?>" required>
            </div>
        </div>

        <div class="form-group" style="padding: 12px 14px; background: var(--bg-surface, #1e293b); border-radius: var(--radius-sm); border: 1px solid var(--border-subtle);">
            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text-main);">
                <input type="checkbox" name="include_www" value="1" <?= isset($_POST['include_www']) ? 'checked' : '' ?>>
                <?= _e('Also migrate www / non-www variants') ?>
            </label>
            <p style="font-size: 11px; color: var(--text-muted); margin-top: 6px; margin-left: 24px; line-height: 1.4;">
                <?= _e('Enable this to also rewrite links that use the opposite www. prefix.') ?>
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button type="submit" name="mode" value="preview" class="btn btn-secondary"><?= _e('Preview Changes') ?></button>
            <button type="submit" name="mode" value="run" class="btn btn-primary"
                    data-confirm
                    data-confirm-title="<?= _e('Run Migration') ?>"
                    data-confirm-message="<?= _e('This will permanently rewrite the selected content. Continue?') ?>"
                    data-confirm-ok="<?= _e('Run Migration') ?>"
                    data-confirm-danger>
                <?= _e('Run Migration') ?>
            </button>
        </div>
    </form>
</div>



<?php require __DIR__ . '/views/update-panel.php'; ?>
<?php require __DIR__ . '/views/system-panel.php'; ?>
<?php require __DIR__ . '/views/hardening-panel.php'; ?>

<script>
function toggleHomepageDropdowns() {
    const isPage = document.querySelector('input[name="homepage_type"]:checked')?.value === 'page';
    const box = document.getElementById('static-pages-selection');
    if (box) {
        box.style.display = isPage ? 'grid' : 'none';
    }
}

let currentTargetField = null;
let currentPreviewImg = null;
let currentPlaceholder = null;

const filePicker = document.getElementById('settings-file-picker');
const presetSelect = document.getElementById('tinymce_preset');
const customToolbarGroup = document.getElementById('custom-toolbar-group');

if (presetSelect && customToolbarGroup) {
    presetSelect.addEventListener('change', () => {
        if (presetSelect.value === 'custom') {
            customToolbarGroup.style.display = 'block';
        } else {
            customToolbarGroup.style.display = 'none';
        }
    });
}

const quillPresetSelect = document.getElementById('quill_preset');
const quillCustomToolbarGroup = document.getElementById('quill-custom-toolbar-group');
if (quillPresetSelect && quillCustomToolbarGroup) {
    const syncQuillToolbar = () => {
        quillCustomToolbarGroup.style.display = quillPresetSelect.value === 'custom' ? 'block' : 'none';
    };
    quillPresetSelect.addEventListener('change', syncQuillToolbar);
    syncQuillToolbar();
}

const engineSelect = document.getElementById('editor_engine');
if (engineSelect) {
    const enginePanels = {
        tinymce: document.getElementById('tinymce-settings'),
        tiptap: document.getElementById('tiptap-settings'),
        quill: document.getElementById('quill-settings'),
        html: document.getElementById('html-editor-settings')
    };
    const syncEnginePanels = () => {
        Object.keys(enginePanels).forEach((key) => {
            if (enginePanels[key]) {
                enginePanels[key].style.display = engineSelect.value === key ? '' : 'none';
            }
        });
    };
    engineSelect.addEventListener('change', syncEnginePanels);
    syncEnginePanels();
}

function triggerUpload(fieldId, previewImgId, placeholderId) {
    currentTargetField = document.getElementById(fieldId);
    currentPreviewImg = document.getElementById(previewImgId);
    currentPlaceholder = document.getElementById(placeholderId);
    filePicker.value = '';
    filePicker.click();
}

function clearAsset(fieldId, previewImgId, placeholderId) {
    document.getElementById(fieldId).value = '';
    const img = document.getElementById(previewImgId);
    const placeholder = document.getElementById(placeholderId);
    img.src = '';
    img.style.display = 'none';
    placeholder.style.display = 'block';
}

filePicker.addEventListener('change', () => {
    if (!filePicker.files.length || !currentTargetField) return;

    const formData = new FormData();
    formData.append('file', filePicker.files[0]);
    formData.append('csrf', window.MODO_CSRF || '');

    fetch('upload.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.location) {
            currentTargetField.value = data.location;
            currentPreviewImg.src = data.location;
            currentPreviewImg.style.display = 'block';
            currentPlaceholder.style.display = 'none';
        } else {
            UI.alert({ title: '<?= _e('Upload Error') ?>', message: data.error || '<?= _e('File upload failed.') ?>', danger: true });
        }
    })
    .catch(() => {
        UI.alert({ title: '<?= _e('Upload Error') ?>', message: '<?= _e('Network error occurred while uploading.') ?>', danger: true });
    });
});
</script>

<script>
(function () {
    var backfillBtn = document.getElementById('gallery-thumb-backfill-btn');
    var forceBtn = document.getElementById('gallery-thumb-force-btn');
    if (!backfillBtn && !forceBtn) return;

    var status = document.getElementById('gallery-thumb-status');
    var progress = document.getElementById('gallery-thumb-progress');
    var bar = document.getElementById('gallery-thumb-bar');

    async function runBackfill(btn, scope, force) {
        var csrf = btn.getAttribute('data-csrf') || '';
        var originalLabel = btn.textContent;
        btn.disabled = true;
        if (backfillBtn) backfillBtn.disabled = true;
        if (forceBtn) forceBtn.disabled = true;
        btn.textContent = <?= json_encode(__('Generating thumbnails...')) ?>;
        if (progress) progress.style.display = 'block';

        var offset = 0;
        var done = false;
        var generated = 0;
        var failed = 0;

        while (!done) {
            var body = new URLSearchParams();
            body.set('csrf', csrf);
            body.set('scope', scope);
            body.set('force', force ? '1' : '0');
            body.set('offset', String(offset));
            body.set('limit', '5');

            try {
                var response = await fetch('thumbs-backfill.php', { method: 'POST', body: body });
                var data = await response.json();
                if (!data.ok) throw new Error(data.error || 'failed');

                offset = Number(data.next) || 0;
                done = !!data.done;
                generated += Number(data.generated) || 0;
                failed += Number(data.failed) || 0;

                if (bar) {
                    var percent = data.total > 0 ? Math.min(100, Math.round((offset / data.total) * 100)) : 100;
                    bar.style.width = percent + '%';
                }
                if (status) {
                    status.textContent = offset + ' / ' + data.total + (failed > 0 ? ' · errors: ' + failed : '');
                }
            } catch (error) {
                btn.textContent = originalLabel;
                btn.disabled = false;
                if (backfillBtn) backfillBtn.disabled = false;
                if (forceBtn) forceBtn.disabled = false;
                if (status) status.textContent = <?= json_encode(__('Thumbnail generation failed.')) ?>;
                return;
            }
        }

        btn.textContent = originalLabel;
        btn.disabled = false;
        if (backfillBtn) backfillBtn.disabled = false;
        if (forceBtn) forceBtn.disabled = false;
        if (status) {
            status.textContent = <?= json_encode(__('Thumbnails generated.')) ?> + ' (' + generated + (failed > 0 ? ', errors: ' + failed : '') + ')';
        }
        window.setTimeout(function () { window.location.reload(); }, 900);
    }

    if (backfillBtn) {
        backfillBtn.addEventListener('click', function () {
            runBackfill(backfillBtn, 'gallery', false);
        });
    }

    if (forceBtn) {
        forceBtn.addEventListener('click', function () {
            var ok = window.confirm(<?= json_encode(__('This will delete and regenerate every configured thumbnail and WebP copy for all media. Continue?')) ?>);
            if (!ok) return;
            runBackfill(forceBtn, 'all', true);
        });
    }
})();
</script>

<script>
(function () {
    var tabs = document.querySelectorAll('.settings-tab');
    var panels = document.querySelectorAll('.settings-panel');
    function activate(name) {
        tabs.forEach(function (t) { t.classList.toggle('active', t.getAttribute('data-tab') === name); });
        panels.forEach(function (p) { p.classList.toggle('active', p.getAttribute('data-tab') === name); });
        var submitCard = document.getElementById('settings-submit-card');
        if (submitCard) submitCard.style.display = (name === 'tools' || name === 'system') ? 'none' : 'flex';
        try { localStorage.setItem('modo_settings_tab', name); } catch (e) {}
        try {
            var url = new URL(window.location.href);
            url.searchParams.set('tab', name);
            window.history.replaceState(null, '', url.toString());
        } catch (e) {}
    }
    tabs.forEach(function (t) {
        t.addEventListener('click', function () { activate(t.getAttribute('data-tab')); });
    });
    var initial = 'general';
    var requested = <?= json_encode($requestedTab) ?>;
    if (requested) {
        initial = requested;
    } else {
        try { var saved = localStorage.getItem('modo_settings_tab'); if (saved) initial = saved; } catch (e) {}
    }
    if (!document.querySelector('.settings-tab[data-tab="' + initial + '"]')) initial = 'general';
    activate(initial);
})();
</script>
</div><!-- /settings-wrap -->

<script src="assets/js/dashboard-layout.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/dashboard-layout.js') ?>"></script>
<?php require_once __DIR__ . '/views/footer.php'; ?>