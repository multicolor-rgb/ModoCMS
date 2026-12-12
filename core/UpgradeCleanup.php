<?php
declare(strict_types=1);

namespace Core;

/**
 * One-time cleanup after updating from a 3.x release.
 *
 * Older updaters skipped install.php and never deleted files removed from the
 * package, so an upgraded site kept the old installer and tests/ reachable over
 * HTTP. The files are renamed instead of deleted: a site owner can restore
 * install.php.disabled manually if a reinstall is ever needed.
 */
final class UpgradeCleanup
{
    private const FLAG = 'upgrade_cleanup_v401';

    public static function maybeRun(): void
    {
        try {
            $db = Database::getConnection();
            $done = $db->query("SELECT value FROM settings WHERE key = 'upgrade_cleanup_v401' LIMIT 1")->fetchColumn();
            if ($done !== false && $done !== '') {
                return;
            }

            if (!Setup::isApplicationInstalled() || !Setup::hasInstallationLock()) {
                return;
            }

            $root = dirname(__DIR__);
            $ok = true;

            // Do not remove a developer's working files in a git checkout.
            if (!is_dir($root . '/.git')) {
                $installer = $root . '/install.php';
                if (is_file($installer) && !is_file($installer . '.disabled')) {
                    if (!@rename($installer, $installer . '.disabled')) {
                        $ok = false;
                        Logger::warning('Could not disable the legacy installer');
                    } else {
                        Logger::info('Legacy installer renamed to install.php.disabled');
                    }
                }

                $tests = $root . '/tests';
                if (is_dir($tests) && !file_exists($tests . '.disabled')) {
                    if (!@rename($tests, $tests . '.disabled')) {
                        $ok = false;
                        Logger::warning('Could not disable the legacy tests directory');
                    } else {
                        Logger::info('Legacy tests directory renamed to tests.disabled');
                    }
                }
            }

            if ($ok) {
                $db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('upgrade_cleanup_v401', '1')")
                    ->execute();
            }
        } catch (\Throwable $e) {
            Logger::exception($e, 'Post-update cleanup failed');
        }
    }
}
