<?php
define('IN_ADMIN', true);
require_once __DIR__ . '/../core/bootstrap.php';

use Core\Auth;
use Core\Audit;
use Core\Database;
use Core\I18n;
use Core\PluginCatalog;
use Core\PluginInstaller;
use Core\Security;
use Core\Version;

Auth::requireCapability('manage_plugins');
Auth::requireSection('plugins');

$db = Database::getConnection();
$csrf = Security::generateCsrfToken();

$report = $_SESSION['plugin_report'] ?? null;
unset($_SESSION['plugin_report']);
$catalogReport = $_SESSION['plugin_catalog_report'] ?? null;
unset($_SESSION['plugin_catalog_report']);

// --- 1. HANDLE ACTIONS BEFORE ANY HTML OUTPUT ---

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrfToken(isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '')) {
        die('Invalid CSRF token');
    }

    $action = (string)($_POST['action'] ?? '');
    $pluginId = trim((string)($_POST['plugin_id'] ?? ''));

    if ($action === 'plugin_toggle') {
        $installed = PluginInstaller::installed();
        $item = $installed[$pluginId] ?? null;
        if ($item === null && str_ends_with(strtolower($pluginId), '.php')) {
            $item = $installed[(string)pathinfo($pluginId, PATHINFO_FILENAME)] ?? null;
        }

        $ok = false;
        $error = '';
        if (is_array($item)) {
            try {
                $db->exec("CREATE TABLE IF NOT EXISTS plugins (folder TEXT PRIMARY KEY, is_active INTEGER DEFAULT 0)");

                $dbIds = array_values(array_unique(array_map('strval', (array)$item['db_ids'])));
                $placeholders = implode(',', array_fill(0, count($dbIds), '?'));
                $stmt = $db->prepare("SELECT is_active FROM plugins WHERE folder IN ($placeholders) ORDER BY is_active DESC LIMIT 1");
                $stmt->execute($dbIds);
                $status = $stmt->fetchColumn();

                $newStatus = $status === false || (int)$status !== 1 ? 1 : 0;
                $upd = $db->prepare("UPDATE plugins SET is_active = ? WHERE folder IN ($placeholders)");
                $upd->execute(array_merge([$newStatus], $dbIds));

                if ($upd->rowCount() === 0) {
                    $ins = $db->prepare("INSERT INTO plugins (folder, is_active) VALUES (?, ?)");
                    $ins->execute([(string)$item['id'], $newStatus]);
                }

                $ok = true;
                Audit::log('plugin.toggle', 'plugin:' . $item['id'], ['active' => $newStatus]);
                PluginInstaller::purgeCaches();
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        } else {
            $error = 'The plugin files could not be found.';
        }

        $_SESSION['plugin_report'] = [
            'mode'  => 'toggle',
            'ok'    => $ok,
            'id'    => $pluginId,
            'error' => $error,
        ];
        header('Location: plugins.php');
        exit;
    }

    if ($action === 'plugin_install') {
        $result = PluginInstaller::install($pluginId);
        $_SESSION['plugin_report'] = ['mode' => 'install', 'result' => $result];
        header('Location: plugins.php' . (!empty($result['ok']) ? '' : '?view=browse'));
        exit;
    }

    if ($action === 'plugin_delete') {
        $result = PluginInstaller::remove($pluginId);
        $_SESSION['plugin_report'] = ['mode' => 'delete', 'result' => $result];
        header('Location: plugins.php');
        exit;
    }

    if ($action === 'plugin_catalog_refresh') {
        $_SESSION['plugin_catalog_report'] = PluginCatalog::refresh();
        header('Location: plugins.php?view=browse');
        exit;
    }

    header('Location: plugins.php');
    exit;
}

// --- 2. GATHER DATA ---

$view = (($_GET['view'] ?? '') === 'browse') ? 'browse' : 'installed';
$catalog = PluginCatalog::state();
if ($view === 'browse' && empty($catalog['checked']) && empty($catalog['plugins'])) {
    $catalog = PluginCatalog::refresh();
}

$catalogById = [];
foreach ((array)($catalog['plugins'] ?? []) as $entry) {
    if (is_array($entry) && isset($entry['id'])) {
        $catalogById[(string)$entry['id']] = $entry;
    }
}

$installed = PluginInstaller::installed();

$activeRows = [];
try {
    foreach ($db->query("SELECT folder, is_active FROM plugins")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
        $activeRows[(string)$row['folder']] = ((int)$row['is_active']) === 1;
    }
} catch (\Throwable $e) {
    // A fresh installation may not have the table yet.
}

$isActive = static function (array $item) use ($activeRows): bool {
    foreach ((array)($item['db_ids'] ?? []) as $dbId) {
        if (!empty($activeRows[(string)$dbId])) {
            return true;
        }
    }

    return false;
};

$requirements = PluginInstaller::requirements();
$canInstall = PluginInstaller::canInstall();
$canRemove = PluginInstaller::canRemove();
$adminLang = I18n::getAdminLocale();

$requirementIssues = [];
if (!$requirements['zip']) {
    $requirementIssues[] = __('The PHP ZipArchive extension is required to install plugins.');
}
if (!$requirements['network']) {
    $requirementIssues[] = __('Outgoing HTTP requests are unavailable - enable cURL or allow_url_fopen.');
}
if (!$requirements['plugins'] || !$requirements['data']) {
    $requirementIssues[] = __('The plugins or data directory is not writable. Check the file permissions.');
}

$summaryFor = static function (array $entry) use ($adminLang): string {
    $summary = is_array($entry['summary'] ?? null) ? $entry['summary'] : [];
    foreach ([$adminLang, 'en', 'pl'] as $language) {
        if (!empty($summary[$language])) {
            return (string)$summary[$language];
        }
    }

    return (string)($entry['description'] ?? '');
};

$descriptionFor = static function (array $item) use ($adminLang): string {
    if ($adminLang === 'en' && !empty($item['description_en'])) {
        return (string)$item['description_en'];
    }

    $description = (string)($item['description'] ?? '');
    if ($description !== '') {
        return $description;
    }

    return (string)($item['description_en'] ?? '');
};

$pluginId = $_GET['id'] ?? '';

// --- 3. RENDER HTML HEADER AFTER REQUEST PROCESSING ---
require_once __DIR__ . '/views/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title"><?= _e('Plugin Management') ?></h1>
        <p style="color: var(--text-muted); font-size: 13px;"><?= _e('Extend Modo CMS with plugins from the ModoCMS-Plugins catalog or with local files.') ?></p>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <a href="plugins.php" class="btn <?= $view === 'installed' ? 'btn-primary' : 'btn-secondary' ?>" style="font-size: 12px;">
            <?= _e('Installed plugins') ?>
        </a>
        <a href="plugins.php?view=browse" class="btn <?= $view === 'browse' ? 'btn-primary' : 'btn-secondary' ?>" style="font-size: 12px;">
            <?= _e('Plugin catalog') ?>
        </a>
    </div>
</div>

<?php if (is_array($report)): ?>
    <?php
    $reportMode = (string)($report['mode'] ?? '');
    $reportResult = is_array($report['result'] ?? null) ? $report['result'] : null;
    $reportOk = $reportResult !== null ? !empty($reportResult['ok']) : !empty($report['ok']);
    ?>
    <div class="card" style="padding: 14px 18px; margin-bottom: 16px; border-left: 4px solid <?= $reportOk ? '#10b981' : '#ef4444' ?>; background: <?= $reportOk ? 'rgba(16, 185, 129, 0.08)' : 'rgba(239, 68, 68, 0.08)' ?>;">
        <?php if ($reportMode === 'install'): ?>
            <?php if ($reportResult !== null && $reportOk): ?>
                <strong><?= !empty($reportResult['updated']) ? _e('The plugin was updated successfully.') : _e('The plugin was installed successfully.') ?></strong>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;">
                    <?= sprintf(__('Version: %s'), htmlspecialchars((string)($reportResult['version'] ?? ''), ENT_QUOTES, 'UTF-8')) ?>
                    <?php if (!empty($reportResult['previous_version'])): ?>
                        &middot; <?= sprintf(__('Previous version: %s'), htmlspecialchars((string)$reportResult['previous_version'], ENT_QUOTES, 'UTF-8')) ?>
                    <?php endif; ?>
                </div>
                <?php if (empty($reportResult['updated'])): ?>
                    <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;"><?= _e('The plugin is inactive by default. Activate it in the list below.') ?></div>
                <?php endif; ?>
                <?php if (!empty($reportResult['backup'])): ?>
                    <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;">
                        <?= sprintf(__('Backup: %s'), '<code style="font-size:11px;">' . Security::sanitize((string)$reportResult['backup']) . '</code>') ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($reportResult['warning'])): ?>
                    <div style="font-size: 12px; color: #f59e0b; margin-top: 4px;"><?= Security::sanitize((string)$reportResult['warning']) ?></div>
                <?php endif; ?>
            <?php else: ?>
                <strong><?= _e('The plugin could not be installed.') ?></strong>
                <div style="font-size: 12px; margin-top: 4px;"><?= Security::sanitize((string)($reportResult['error'] ?? 'Unknown error.')) ?></div>
            <?php endif; ?>
        <?php elseif ($reportMode === 'delete'): ?>
            <?php if ($reportResult !== null && $reportOk): ?>
                <strong><?= _e('The plugin was removed successfully.') ?></strong>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;"><?= _e('Its settings and database tables were left untouched.') ?></div>
                <?php if (!empty($reportResult['backup'])): ?>
                    <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;">
                        <?= sprintf(__('Backup: %s'), '<code style="font-size:11px;">' . Security::sanitize((string)$reportResult['backup']) . '</code>') ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <strong><?= _e('The plugin could not be removed.') ?></strong>
                <div style="font-size: 12px; margin-top: 4px;"><?= Security::sanitize((string)($reportResult['error'] ?? 'Unknown error.')) ?></div>
            <?php endif; ?>
        <?php elseif ($reportMode === 'toggle'): ?>
            <?php if ($reportOk): ?>
                <strong><?= _e('The plugin status was updated.') ?></strong>
            <?php else: ?>
                <strong><?= _e('The plugin status could not be changed.') ?></strong>
                <div style="font-size: 12px; margin-top: 4px;"><?= Security::sanitize((string)($report['error'] ?? 'Unknown error.')) ?></div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($view === 'browse' && is_array($catalogReport)): ?>
    <div class="card" style="padding: 14px 18px; margin-bottom: 16px; border-left: 4px solid <?= !empty($catalogReport['ok']) ? '#10b981' : '#ef4444' ?>; background: <?= !empty($catalogReport['ok']) ? 'rgba(16, 185, 129, 0.08)' : 'rgba(239, 68, 68, 0.08)' ?>;">
        <strong><?= !empty($catalogReport['ok']) ? _e('The plugin catalog was refreshed.') : _e('The plugin catalog could not be refreshed.') ?></strong>
        <?php if (!empty($catalogReport['error'])): ?>
            <div style="font-size: 12px; margin-top: 4px;"><?= Security::sanitize((string)$catalogReport['error']) ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if (!empty($pluginId) && isset(\Core\GSRegistry::$registeredPlugins[$pluginId])): ?>
    <!-- Plugin Settings Custom Subpage View -->
    <div class="card">
        <div style="margin-bottom: 16px;">
            <a href="plugins.php" class="btn btn-secondary" style="font-size: 12px;">&larr; <?= _e('Back to plugins') ?></a>
        </div>
        <?php \Core\Hooks::doAction('admin_plugin_view_' . $pluginId); ?>
    </div>
<?php elseif ($view === 'browse'): ?>
    <!-- Plugin catalog -->
    <div class="card" style="padding: 16px 18px; margin-bottom: 16px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
            <div>
                <h3 style="font-size: 15px; font-weight: 700; margin: 0 0 4px;"><?= _e('Available plugins') ?></h3>
                <p style="margin: 0; color: var(--text-muted); font-size: 12px; line-height: 1.5;">
                    <?= _e('Downloads are served directly from the ModoCMS-Plugins organisation on GitHub. New repositories appear after refreshing the catalog.') ?>
                </p>
                <?php if (!empty($catalog['fetched_at'])): ?>
                    <p style="margin: 6px 0 0; color: var(--text-muted); font-size: 11px;">
                        <?= sprintf(__('Last refreshed: %s'), htmlspecialchars(date('Y-m-d H:i', (int)$catalog['fetched_at']), ENT_QUOTES, 'UTF-8')) ?>
                        <?php if (!empty($catalog['updated'])): ?>
                            &middot; <?= sprintf(__('Catalog date: %s'), htmlspecialchars((string)$catalog['updated'], ENT_QUOTES, 'UTF-8')) ?>
                        <?php endif; ?>
                        <?php if (!empty($catalog['stale'])): ?>
                            &middot; <span style="color: #f59e0b;"><?= _e('The catalog may be out of date.') ?></span>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </div>
            <form method="POST" action="plugins.php" style="margin: 0;">
                <input type="hidden" name="csrf_token" value="<?= Security::sanitize($csrf) ?>">
                <input type="hidden" name="action" value="plugin_catalog_refresh">
                <button type="submit" class="btn btn-secondary" style="font-size: 12px;"><?= _e('Refresh catalog') ?></button>
            </form>
        </div>

        <?php if (!empty($catalog['error'])): ?>
            <div style="margin-top: 14px; border-left: 4px solid #f59e0b; background: rgba(245, 158, 11, 0.08); padding: 10px 14px; border-radius: var(--radius-sm); color: #fbbf24; font-size: 12px;">
                <?= Security::sanitize((string)$catalog['error']) ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($catalog['warning'])): ?>
            <div style="margin-top: 10px; border-left: 4px solid #6366f1; background: rgba(99, 102, 241, 0.08); padding: 10px 14px; border-radius: var(--radius-sm); color: #a5b4fc; font-size: 12px;">
                <?= Security::sanitize((string)$catalog['warning']) ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$canInstall): ?>
        <div class="card" style="padding: 14px 18px; margin-bottom: 16px; border-left: 4px solid #ef4444; background: rgba(239, 68, 68, 0.08); color: #f87171; font-size: 12px; line-height: 1.6;">
            <strong><?= _e('Plugin installation is not available on this server.') ?></strong>
            <ul style="margin: 6px 0 0 18px; padding: 0;">
                <?php foreach ($requirementIssues as $reason): ?>
                    <li><?= Security::sanitize($reason) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="table-container">
        <table class="pro-table">
            <thead>
                <tr>
                    <th style="width: 22%;"><?= _e('Plugin') ?></th>
                    <th style="width: 38%;"><?= _e('Description') ?></th>
                    <th style="width: 10%;"><?= _e('Version') ?></th>
                    <th style="width: 15%;"><?= _e('Requirements') ?></th>
                    <th style="text-align: right; width: 15%;"><?= _e('Status / Actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($catalog['plugins'])): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 30px; color: var(--text-muted);">
                            <?= _e('No plugins are available in the catalog yet.') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($catalog['plugins'] as $entry): ?>
                        <?php
                        $entryId = (string)$entry['id'];
                        $instItem = $installed[$entryId] ?? null;
                        $installedVersion = is_array($instItem) ? (string)$instItem['version'] : '';
                        $hasUpdate = is_array($instItem) && version_compare(
                            Version::comparable((string)$entry['version']),
                            Version::comparable($installedVersion !== '' ? $installedVersion : '0.0.0'),
                            '>'
                        );
                        $compat = PluginCatalog::compatibility($entry);
                        $summary = $summaryFor($entry);
                        $requirementsText = [];
                        if (!empty($entry['requires']['php'])) {
                            $requirementsText[] = 'PHP ' . $entry['requires']['php'];
                        }
                        if (!empty($entry['requires']['modo'])) {
                            $requirementsText[] = 'Modo ' . $entry['requires']['modo'];
                        }
                        ?>
                        <tr>
                            <td>
                                <strong><?= Security::sanitize((string)$entry['name']) ?></strong>
                                <div style="font-size: 11px; color: var(--text-muted); font-family: monospace;"><?= Security::sanitize($entryId) ?></div>
                                <?php if (!empty($entry['homepage'])): ?>
                                    <a href="<?= Security::sanitize((string)$entry['homepage']) ?>" target="_blank" rel="noopener" style="font-size: 11px;">
                                        <?= _e('Project page') ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td style="color: var(--text-muted); font-size: 13px;"><?= Security::sanitize($summary) ?></td>
                            <td><?= Security::sanitize((string)$entry['version']) ?></td>
                            <td style="font-size: 12px; color: var(--text-muted);">
                                <?= $requirementsText !== [] ? Security::sanitize(implode(' · ', $requirementsText)) : '&mdash;' ?>
                                <?php if (!$compat['ok']): ?>
                                    <div style="color: #f87171; margin-top: 4px; font-size: 11px;">
                                        <?= Security::sanitize($compat['type'] === 'php'
                                            ? sprintf(__('Requires PHP %s (running %s).'), (string)$compat['required'], (string)$compat['current'])
                                            : sprintf(__('Requires Modo CMS %s (running %s).'), (string)$compat['required'], (string)$compat['current'])) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right;">
                                <?php if (!$compat['ok']): ?>
                                    <span style="display:inline-block;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;color:#f87171;background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.35);"><?= _e('Incompatible') ?></span>
                                <?php elseif (is_array($instItem) && !$hasUpdate): ?>
                                    <span style="display:inline-block;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;color:#34d399;background:rgba(16,185,129,.1);border:1px solid rgba(16,185,129,.35);"><?= _e('Installed') ?></span>
                                <?php else: ?>
                                    <form method="POST" action="plugins.php" style="margin: 0; display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?= Security::sanitize($csrf) ?>">
                                        <input type="hidden" name="action" value="plugin_install">
                                        <input type="hidden" name="plugin_id" value="<?= Security::sanitize($entryId) ?>">
                                        <button type="submit" class="btn btn-primary" style="padding: 4px 10px; font-size: 12px;"
                                            <?= $canInstall ? '' : 'disabled' ?>
                                            <?php if ($canInstall): ?>
                                                data-confirm
                                                data-confirm-title="<?= $hasUpdate ? _e('Update plugin') : _e('Install plugin') ?>"
                                                data-confirm-message="<?= Security::sanitize($hasUpdate
                                                    ? sprintf(__('Download version %s and replace the installed version? A backup is created automatically.'), (string)$entry['version'])
                                                    : sprintf(__('Download and install %s? A backup is created automatically if the plugin is already present.'), (string)$entry['name'])) ?>"
                                                data-confirm-ok="<?= $hasUpdate ? _e('Update now') : _e('Install now') ?>"
                                            <?php endif; ?>>
                                            <?= $hasUpdate
                                                ? sprintf(__('Update to %s'), Security::sanitize((string)$entry['version']))
                                                : _e('Download and install') ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <!-- Installed plugins -->
    <?php if (!$canInstall): ?>
        <div class="card" style="padding: 14px 18px; margin-bottom: 16px; border-left: 4px solid #ef4444; background: rgba(239, 68, 68, 0.08); color: #f87171; font-size: 12px; line-height: 1.6;">
            <strong><?= _e('Plugin installation is not available on this server.') ?></strong>
            <ul style="margin: 6px 0 0 18px; padding: 0;">
                <?php foreach ($requirementIssues as $reason): ?>
                    <li><?= Security::sanitize($reason) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="table-container">
        <table class="pro-table">
            <thead>
                <tr>
                    <th style="width: 25%;"><?= _e('Plugin') ?></th>
                    <th style="width: 10%;"><?= _e('Version') ?></th>
                    <th style="width: 15%;"><?= _e('Author') ?></th>
                    <th style="width: 32%;"><?= _e('Description') ?></th>
                    <th style="text-align: right; width: 18%;"><?= _e('Status / Actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($installed)): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 30px; color: var(--text-muted);">
                            <?= _e('No plugins found in plugins directory.') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($installed as $identifier => $item): ?>
                        <?php
                        $active = $isActive($item);
                        $reg = \Core\GSRegistry::$registeredPlugins[$identifier]
                            ?? \Core\GSRegistry::$registeredPlugins[(string)($item['identifier'] ?? $identifier)]
                            ?? null;

                        $title = (string)($reg['name'] ?? $item['name'] ?? $identifier);
                        $version = (string)($reg['version'] ?? $item['version'] ?? '');
                        $author = (string)($reg['author'] ?? $item['author'] ?? '');
                        $authorUrl = (string)($reg['url'] ?? $item['author_url'] ?? '');
                        $description = (string)($reg['desc'] ?? $descriptionFor($item));

                        $catalogEntry = $catalogById[$identifier] ?? null;
                        $hasUpdate = false;
                        $compatible = true;
                        if (is_array($catalogEntry)) {
                            $hasUpdate = version_compare(
                                Version::comparable((string)$catalogEntry['version']),
                                Version::comparable($version !== '' ? $version : '0.0.0'),
                                '>'
                            );
                            $compatible = PluginCatalog::compatibility($catalogEntry)['ok'];
                        }

                        $deleteMessage = __('Delete the plugin files? Its settings and database tables will stay in the database.');
                        if (!empty($item['bundled'])) {
                            $deleteMessage .= ' ' . __('This plugin ships with ModoCMS and will be restored by the next CMS update.');
                        }
                        ?>
                        <tr>
                            <td>
                                <strong><?= Security::sanitize($title) ?></strong>
                                <div style="font-size: 11px; color: var(--text-muted); font-family: monospace;"><?= Security::sanitize($identifier) ?></div>
                                <div style="margin-top: 5px; display: flex; flex-wrap: wrap; gap: 5px;">
                                    <?php if ($active): ?>
                                        <span style="display:inline-block;padding:1px 8px;border-radius:999px;font-size:10px;font-weight:700;color:#34d399;background:rgba(16,185,129,.1);border:1px solid rgba(16,185,129,.35);"><?= _e('Active') ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($item['bundled'])): ?>
                                        <span style="display:inline-block;padding:1px 8px;border-radius:999px;font-size:10px;font-weight:700;color:#94a3b8;background:rgba(148,163,184,.1);border:1px solid rgba(148,163,184,.35);"><?= _e('Bundled') ?></span>
                                    <?php endif; ?>
                                    <?php if ($hasUpdate): ?>
                                        <span style="display:inline-block;padding:1px 8px;border-radius:999px;font-size:10px;font-weight:700;color:#fbbf24;background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.35);"><?= sprintf(__('Update: %s'), Security::sanitize((string)$catalogEntry['version'])) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($active && !empty($reg['load_func'])): ?>
                                    <a href="plugins.php?id=<?= urlencode((string)$reg['id']) ?>" style="font-size: 12px; color: var(--primary); font-weight: 600; display: inline-block; margin-top: 5px;">
                                        <?= _e('Settings') ?> &rarr;
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td><?= $version !== '' ? Security::sanitize($version) : '&mdash;' ?></td>
                            <td>
                                <?php if ($authorUrl !== '' && $authorUrl !== '#'): ?>
                                    <a href="<?= Security::sanitize($authorUrl) ?>" target="_blank" rel="noopener"><?= Security::sanitize($author) ?></a>
                                <?php else: ?>
                                    <?= Security::sanitize($author) ?>
                                <?php endif; ?>
                            </td>
                            <td style="color: var(--text-muted); font-size: 13px;"><?= Security::sanitize($description) ?></td>
                            <td style="text-align: right;">
                                <div style="display: flex; flex-wrap: wrap; gap: 6px; justify-content: flex-end;">
                                    <?php if ($hasUpdate && $compatible): ?>
                                        <form method="POST" action="plugins.php" style="margin: 0;">
                                            <input type="hidden" name="csrf_token" value="<?= Security::sanitize($csrf) ?>">
                                            <input type="hidden" name="action" value="plugin_install">
                                            <input type="hidden" name="plugin_id" value="<?= Security::sanitize($identifier) ?>">
                                            <button type="submit" class="btn btn-secondary" style="padding: 4px 10px; font-size: 12px;"
                                                <?= $canInstall ? '' : 'disabled' ?>
                                                <?php if ($canInstall): ?>
                                                    data-confirm
                                                    data-confirm-title="<?= _e('Update plugin') ?>"
                                                    data-confirm-message="<?= Security::sanitize(sprintf(__('Download version %s and replace the installed version? A backup is created automatically.'), (string)$catalogEntry['version'])) ?>"
                                                    data-confirm-ok="<?= _e('Update now') ?>"
                                                <?php endif; ?>>
                                                <?= sprintf(__('Update to %s'), Security::sanitize((string)$catalogEntry['version'])) ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="POST" action="plugins.php" style="margin: 0;">
                                        <input type="hidden" name="csrf_token" value="<?= Security::sanitize($csrf) ?>">
                                        <input type="hidden" name="action" value="plugin_toggle">
                                        <input type="hidden" name="plugin_id" value="<?= Security::sanitize($identifier) ?>">
                                        <button type="submit" class="btn <?= $active ? 'btn-danger-ghost' : 'btn-primary' ?>" style="padding: 4px 10px; font-size: 12px;">
                                            <?= $active ? _e('Deactivate') : _e('Activate') ?>
                                        </button>
                                    </form>

                                    <form method="POST" action="plugins.php" style="margin: 0;">
                                        <input type="hidden" name="csrf_token" value="<?= Security::sanitize($csrf) ?>">
                                        <input type="hidden" name="action" value="plugin_delete">
                                        <input type="hidden" name="plugin_id" value="<?= Security::sanitize($identifier) ?>">
                                        <button type="submit" class="btn btn-danger-ghost" style="padding: 4px 10px; font-size: 12px;"
                                            <?= $canRemove ? '' : 'disabled' ?>
                                            <?php if ($canRemove): ?>
                                                data-confirm
                                                data-confirm-title="<?= _e('Delete plugin') ?>"
                                                data-confirm-message="<?= Security::sanitize($deleteMessage) ?>"
                                                data-confirm-ok="<?= _e('Delete') ?>"
                                                data-confirm-danger
                                            <?php endif; ?>>
                                            <?= _e('Delete') ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/views/footer.php'; ?>
