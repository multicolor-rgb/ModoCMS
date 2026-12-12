<?php
declare(strict_types=1);

namespace Core;

/**
 * Installs and removes plugins from the ModoCMS-Plugins catalog.
 *
 * Installation downloads a GitHub archive, validates and extracts it into a
 * temporary directory, backs up the previous version and then swaps the plugin
 * folder into place. Removal deletes the plugin files only; settings and
 * custom database tables are intentionally left untouched.
 */
final class PluginInstaller
{
    /** Plugins shipped with ModoCMS (they return after a CMS update). */
    public const BUNDLED = [
        'modo-form',
        'modo-gallery',
        'modo-carousel',
        'cookie-consent',
        'hello-world',
    ];

    private const MAX_ZIP_BYTES = 20971520;      // 20 MB
    private const MAX_UNPACKED_BYTES = 104857600; // 100 MB
    private const MAX_FILES = 5000;
    private const USER_AGENT = 'ModoCMS-PluginInstaller/1.0';

    // ---------------------------------------------------------------------
    // Public API
    // ---------------------------------------------------------------------

    /** @return array<string,bool> */
    public static function requirements(): array
    {
        $root = dirname(__DIR__);
        $plugins = $root . '/plugins';
        $data = $root . '/data';

        return [
            'zip'     => class_exists('\ZipArchive'),
            'network' => function_exists('curl_init') || self::urlFopenEnabled(),
            'plugins' => is_dir($plugins) && is_writable($plugins),
            'data'    => is_dir($data) && is_writable($data),
        ];
    }

    public static function canInstall(): bool
    {
        foreach (self::requirements() as $available) {
            if (!$available) {
                return false;
            }
        }

        return true;
    }

    public static function canRemove(): bool
    {
        $requirements = self::requirements();

        return $requirements['plugins'] && $requirements['data'];
    }

    public static function isBundled(string $id): bool
    {
        $id = strtolower(preg_replace('/\.php$/i', '', trim($id)) ?? trim($id));

        return in_array($id, self::BUNDLED, true);
    }

    public static function isSafeIdentifier(string $identifier): bool
    {
        $identifier = trim($identifier);

        return $identifier !== ''
            && $identifier !== '.'
            && $identifier !== '..'
            && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,80}$/', $identifier) === 1;
    }

    /**
     * Discovers plugins already present in plugins/.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function installed(): array
    {
        $dir = self::pluginsDir();
        $items = [];

        foreach (glob($dir . '*.php') ?: [] as $file) {
            $fileId = basename($file);
            $id = (string)pathinfo($fileId, PATHINFO_FILENAME);
            if ($id === '' || !self::isSafeIdentifier($id)) {
                continue;
            }

            $meta = self::installedMetadata($file, '');
            $items[$id] = [
                'id'             => $id,
                'identifier'     => $id,
                'type'           => 'file',
                'path'           => $file,
                'db_ids'         => [$fileId, $id],
                'name'           => $meta['name'],
                'version'        => $meta['version'],
                'author'         => $meta['author'],
                'author_url'     => $meta['author_url'],
                'homepage'       => $meta['homepage'],
                'description'    => $meta['description'],
                'description_en' => $meta['description_en'],
                'requires'       => $meta['requires'],
                'bundled'        => self::isBundled($id),
            ];
        }

        foreach (glob($dir . '*', GLOB_ONLYDIR) ?: [] as $pluginDir) {
            $id = basename($pluginDir);
            if (!self::isSafeIdentifier($id)) {
                continue;
            }

            $entry = '';
            foreach ([$id . '.php', 'plugin.php', 'index.php'] as $candidate) {
                if (is_file($pluginDir . '/' . $candidate)) {
                    $entry = $pluginDir . '/' . $candidate;
                    break;
                }
            }
            if ($entry === '') {
                continue;
            }

            $meta = self::installedMetadata($entry, $pluginDir);
            $items[$id] = [
                'id'             => $id,
                'identifier'     => $id,
                'type'           => 'dir',
                'path'           => $entry,
                'db_ids'         => [$id],
                'name'           => $meta['name'],
                'version'        => $meta['version'],
                'author'         => $meta['author'],
                'author_url'     => $meta['author_url'],
                'homepage'       => $meta['homepage'],
                'description'    => $meta['description'],
                'description_en' => $meta['description_en'],
                'requires'       => $meta['requires'],
                'bundled'        => self::isBundled($id),
            ];
        }

        uasort($items, static function (array $a, array $b): int {
            return strcasecmp((string)$a['name'], (string)$b['name']);
        });

        return $items;
    }

    /**
     * Downloads and installs (or updates) a plugin from the catalog.
     *
     * @return array<string,mixed>
     */
    public static function install(string $id): array
    {
        $id = strtolower(trim($id));
        if (!self::isSafeIdentifier($id)) {
            return self::failure('Invalid plugin identifier.');
        }

        $catalog = PluginCatalog::state();
        $entry = self::findCatalogEntry($catalog['plugins'], $id);
        if ($entry === null) {
            $catalog = PluginCatalog::refresh();
            $entry = self::findCatalogEntry($catalog['plugins'], $id);
        }
        if ($entry === null) {
            return self::failure('The plugin is not available in the catalog.');
        }

        $compatibility = PluginCatalog::compatibility($entry);
        if (!$compatibility['ok']) {
            return self::failure(self::compatibilityError($compatibility));
        }

        $requirements = self::requirements();
        if (!$requirements['zip']) {
            return self::failure('The PHP ZipArchive extension is required to install plugins.');
        }
        if (!$requirements['network']) {
            return self::failure('Outgoing HTTP requests are unavailable. Enable cURL or allow_url_fopen.');
        }
        if (!$requirements['plugins'] || !$requirements['data']) {
            return self::failure('The plugins or data directory is not writable. Check the file permissions.');
        }

        $pluginsDir = self::pluginsDir();
        $target = $pluginsDir . $id;
        if (!is_dir($target) && is_file($pluginsDir . $id . '.php')) {
            return self::failure('A single-file plugin with the same identifier already exists.');
        }

        $previous = self::installed()[$id] ?? null;
        $previousVersion = is_array($previous) ? (string)($previous['version'] ?? '') : '';
        $updated = is_dir($target);

        $temp = self::tempDir($id);
        $zipPath = $temp . '/package.zip';
        $extractDir = $temp . '/extract';
        $backupPath = '';
        $oldPath = '';
        $version = (string)($entry['version'] ?? '');
        $name = (string)($entry['name'] ?? $id);
        $warning = '';

        try {
            self::downloadToFile((string)$entry['download']['url'], $zipPath);
            $size = @filesize($zipPath) ?: 0;
            if ($size <= 0 || $size > self::MAX_ZIP_BYTES) {
                throw new \RuntimeException('The downloaded plugin package has an invalid size.');
            }

            // Fail closed: a plugin package replaces executable PHP code.
            $expectedHash = strtolower((string) ($entry['download']['sha256'] ?? ''));
            if (!preg_match('/^[a-f0-9]{64}$/', $expectedHash)) {
                throw new \RuntimeException('The plugin catalog entry has no SHA-256 checksum, so the package was not installed.');
            }
            $actualHash = @hash_file('sha256', $zipPath);
            if (!is_string($actualHash) || !hash_equals($expectedHash, $actualHash)) {
                throw new \RuntimeException('The downloaded plugin package checksum is invalid.');
            }

            self::ensureDir($extractDir);
            $packageRoot = self::extractZip($zipPath, $extractDir);
            $package = self::validatePackage($packageRoot, $entry);
            $version = $package['version'] !== '' ? $package['version'] : $version;
            $name = $package['name'] !== '' ? $package['name'] : $name;

            if (is_dir($target)) {
                $backupPath = self::createBackup($target, $id, $previousVersion);
                $oldPath = $pluginsDir . '.modo-old-' . $id . '-' . bin2hex(random_bytes(4));
                if (!@rename($target, $oldPath)) {
                    throw new \RuntimeException('Could not move the previous plugin version out of the way.');
                }
            }

            try {
                self::movePath($packageRoot, $target);
            } catch (\Throwable $e) {
                if (is_dir($target)) {
                    self::removePath($target);
                }
                if ($oldPath !== '' && !file_exists($target)) {
                    @rename($oldPath, $target);
                }
                throw $e;
            }

            if ($oldPath !== '') {
                try {
                    self::removePath($oldPath);
                } catch (\Throwable $e) {
                    self::log('Could not clean up the previous plugin directory ' . $oldPath . ': ' . $e->getMessage());
                }
            }

            try {
                $db = Database::getConnection();
                $db->exec("CREATE TABLE IF NOT EXISTS plugins (folder TEXT PRIMARY KEY, is_active INTEGER DEFAULT 0)");
                $stmt = $db->prepare("INSERT INTO plugins (folder, is_active) VALUES (:f, 0) ON CONFLICT(folder) DO NOTHING");
                $stmt->execute([':f' => $id]);
            } catch (\Throwable $e) {
                $warning = 'The plugin was installed, but the plugin list could not be updated: ' . $e->getMessage();
            }

            self::purgeCaches();
            Audit::log($updated ? 'plugin.update' : 'plugin.install', 'plugin:' . $id, [
                'version'  => $version,
                'previous' => $previousVersion,
                'backup'   => $backupPath,
            ]);
            self::log(($updated ? 'Updated' : 'Installed') . ' plugin ' . $id . ' to version ' . $version
                . ($backupPath !== '' ? ' (backup: ' . $backupPath . ')' : ''));

            return [
                'ok'               => true,
                'id'               => $id,
                'name'             => $name,
                'version'          => $version,
                'previous_version' => $previousVersion,
                'updated'          => $updated,
                'backup'           => $backupPath,
                'error'            => '',
                'warning'          => $warning,
            ];
        } catch (\Throwable $e) {
            self::log(($updated ? 'Update' : 'Install') . ' of plugin ' . $id . ' failed: ' . $e->getMessage());

            return [
                'ok'               => false,
                'id'               => $id,
                'name'             => $name,
                'version'          => $version,
                'previous_version' => $previousVersion,
                'updated'          => $updated,
                'backup'           => $backupPath,
                'error'            => $e->getMessage(),
                'warning'          => '',
            ];
        } finally {
            if (is_dir($temp)) {
                self::removePath($temp);
            }
        }
    }

    /**
     * Deletes the plugin files and its row in the plugins table. Settings and
     * plugin-created tables are intentionally left in the database.
     *
     * @return array<string,mixed>
     */
    public static function remove(string $identifier): array
    {
        $identifier = trim($identifier);
        if (!self::isSafeIdentifier($identifier)) {
            return self::failure('Invalid plugin identifier.');
        }

        $pluginsDir = self::pluginsDir();
        $candidates = [$identifier];
        if (!str_ends_with(strtolower($identifier), '.php')) {
            $candidates[] = $identifier . '.php';
        }

        $target = '';
        $type = '';
        foreach ($candidates as $candidate) {
            $path = $pluginsDir . $candidate;
            if (is_link($path)) {
                $target = $path;
                $type = 'link';
                break;
            }
            if (is_file($path)) {
                $target = $path;
                $type = 'file';
                break;
            }
            if (is_dir($path)) {
                $target = $path;
                $type = 'dir';
                break;
            }
        }

        if ($target === '') {
            return self::failure('The plugin files could not be found.');
        }

        if ($type === 'dir') {
            $base = realpath($pluginsDir);
            $real = realpath($target);
            if ($base === false || $real === false
                || !str_starts_with(str_replace('\\', '/', $real) . '/', rtrim(str_replace('\\', '/', $base), '/') . '/')) {
                return self::failure('The plugin path is outside the plugins directory.');
            }
        }

        $requirements = self::requirements();
        if (!$requirements['plugins'] || !$requirements['data']) {
            return self::failure('The plugins or data directory is not writable. Check the file permissions.');
        }

        $id = $type === 'dir' ? basename($target) : (string)pathinfo(basename($target), PATHINFO_FILENAME);
        $version = '';
        $installed = self::installed()[$id] ?? null;
        if (is_array($installed)) {
            $version = (string)($installed['version'] ?? '');
        }

        $backupPath = '';
        try {
            $backupPath = self::createBackup($target, $id, $version);
        } catch (\Throwable $e) {
            return self::failure('Could not create a backup before removing the plugin: ' . $e->getMessage());
        }

        try {
            self::removePath($target);

            try {
                $db = Database::getConnection();
                $stmt = $db->prepare("DELETE FROM plugins WHERE folder = :f");
                $ids = $type === 'dir' ? [$id] : [basename($target), $id];
                foreach (array_unique($ids) as $dbId) {
                    $stmt->execute([':f' => $dbId]);
                }
            } catch (\Throwable $e) {
                // The files are gone; a missing table must not undo the removal.
            }

            self::purgeCaches();
            Audit::log('plugin.delete', 'plugin:' . $id, ['version' => $version, 'backup' => $backupPath]);
            self::log('Removed plugin ' . $id . ($backupPath !== '' ? ' (backup: ' . $backupPath . ')' : ''));

            return [
                'ok'      => true,
                'id'      => $id,
                'name'    => is_array($installed) ? (string)$installed['name'] : $id,
                'version' => $version,
                'type'    => $type,
                'backup'  => $backupPath,
                'error'   => '',
            ];
        } catch (\Throwable $e) {
            self::log('Removal of plugin ' . $id . ' failed: ' . $e->getMessage());

            return [
                'ok'      => false,
                'id'      => $id,
                'name'    => is_array($installed) ? (string)$installed['name'] : $id,
                'version' => $version,
                'type'    => $type,
                'backup'  => $backupPath,
                'error'   => $e->getMessage(),
            ];
        }
    }

    // ---------------------------------------------------------------------
    // Package validation
    // ---------------------------------------------------------------------

    /**
     * @param array<string,mixed> $entry
     * @return array{version: string, name: string, entry: string}
     */
    private static function validatePackage(string $root, array $entry): array
    {
        $id = (string)$entry['id'];
        $meta = self::readJsonFile($root . '/plugin.json');

        if (!empty($meta['id']) && strtolower((string)$meta['id']) !== $id) {
            throw new \RuntimeException('The plugin package identifier does not match the catalog.');
        }

        $candidates = [$id . '.php', 'plugin.php', 'index.php'];
        $entryFile = basename(str_replace('\\', '/', (string)($meta['entry'] ?? ($entry['download']['entry'] ?? ''))));
        if ($entryFile === '') {
            foreach ($candidates as $candidate) {
                if (is_file($root . '/' . $candidate)) {
                    $entryFile = $candidate;
                    break;
                }
            }
        }

        if ($entryFile === '') {
            throw new \RuntimeException('The plugin package does not contain an entry file.');
        }
        if (!in_array($entryFile, $candidates, true)) {
            throw new \RuntimeException('The plugin entry file ' . $entryFile . ' is not supported by the plugin loader.');
        }
        if (!is_file($root . '/' . $entryFile)) {
            throw new \RuntimeException('The plugin entry file ' . $entryFile . ' is missing from the package.');
        }

        $requires = is_array($meta['requires'] ?? null)
            ? $meta['requires']
            : (is_array($entry['requires'] ?? null) ? $entry['requires'] : []);
        $compatibility = PluginCatalog::compatibility(['requires' => $requires]);
        if (!$compatibility['ok']) {
            throw new \RuntimeException(self::compatibilityError($compatibility));
        }

        $header = PluginLoader::readMetadata($root . '/' . $entryFile);
        $version = trim((string)($meta['version'] ?? ($header['version'] ?? '')));
        if ($version === '') {
            $version = (string)($entry['version'] ?? '');
        }
        $name = trim((string)($meta['name'] ?? ($header['name'] ?? '')));
        if ($name === '') {
            $name = (string)($entry['name'] ?? $id);
        }

        return ['version' => $version, 'name' => $name, 'entry' => $entryFile];
    }

    // ---------------------------------------------------------------------
    // Download and extraction
    // ---------------------------------------------------------------------

    private static function downloadToFile(string $url, string $path): void
    {
        if (!PluginCatalog::isAllowedDownloadUrl($url)) {
            throw new \RuntimeException('The plugin download URL is not allowed.');
        }

        self::ensureDir(dirname($path));

        if (function_exists('curl_init')) {
            $handle = @fopen($path, 'wb');
            if ($handle === false) {
                throw new \RuntimeException('Could not create the plugin package file.');
            }

            $ch = curl_init($url);
            if ($ch === false) {
                fclose($handle);
                @unlink($path);
                throw new \RuntimeException('Could not initialise the HTTP client.');
            }

            curl_setopt_array($ch, [
                CURLOPT_FILE             => $handle,
                CURLOPT_FOLLOWLOCATION   => true,
                CURLOPT_MAXREDIRS        => 5,
                CURLOPT_CONNECTTIMEOUT   => 15,
                CURLOPT_TIMEOUT          => 180,
                CURLOPT_USERAGENT        => self::USER_AGENT,
                CURLOPT_SSL_VERIFYPEER   => true,
                CURLOPT_SSL_VERIFYHOST   => 2,
                CURLOPT_PROTOCOLS        => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS  => CURLPROTO_HTTPS,
                CURLOPT_MAXFILESIZE      => self::MAX_ZIP_BYTES,
            ]);

            $ok = curl_exec($ch);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $effectiveUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
            if (PHP_VERSION_ID < 80500) {
                curl_close($ch);
            }
            fclose($handle);

            if (!$ok || $errno !== 0) {
                @unlink($path);
                throw new \RuntimeException('Could not download the plugin package: ' . ($error !== '' ? $error : 'unknown error'));
            }
            if ($effectiveUrl !== '' && !PluginCatalog::isAllowedRedirectUrl($effectiveUrl)) {
                @unlink($path);
                throw new \RuntimeException('GitHub redirected the plugin download to an unexpected host.');
            }
            if ($status < 200 || $status >= 300) {
                @unlink($path);
                throw new \RuntimeException('GitHub returned HTTP ' . $status . ' while downloading the plugin package.');
            }
        } else {
            if (!self::urlFopenEnabled()) {
                throw new \RuntimeException('Neither cURL nor allow_url_fopen is available.');
            }

            $context = stream_context_create([
                'http' => [
                    'method'          => 'GET',
                    'header'          => "Accept: application/octet-stream\r\nUser-Agent: " . self::USER_AGENT . "\r\n",
                    'timeout'         => 180,
                    'follow_location' => 1,
                    'max_redirects'   => 5,
                    'ignore_errors'   => true,
                ],
                'ssl' => [
                    'verify_peer'      => true,
                    'verify_peer_name' => true,
                ],
            ]);

            $body = @file_get_contents($url, false, $context, 0, self::MAX_ZIP_BYTES + 1);
            if (!is_string($body) || $body === '') {
                throw new \RuntimeException('Could not download the plugin package.');
            }
            if (strlen($body) > self::MAX_ZIP_BYTES) {
                throw new \RuntimeException('The plugin package is too large.');
            }

            $status = self::responseStatus($http_response_header ?? []);
            if ($status < 200 || $status >= 300) {
                throw new \RuntimeException('GitHub returned HTTP ' . $status . ' while downloading the plugin package.');
            }
            if (@file_put_contents($path, $body) === false) {
                throw new \RuntimeException('Could not write the plugin package.');
            }
        }

        $size = @filesize($path) ?: 0;
        if ($size <= 0) {
            @unlink($path);
            throw new \RuntimeException('The downloaded plugin package is empty.');
        }
        if ($size > self::MAX_ZIP_BYTES) {
            @unlink($path);
            throw new \RuntimeException('The plugin package is too large.');
        }
    }

    /** @return string Detected package root. */
    private static function extractZip(string $zipPath, string $targetDir): string
    {
        if (!class_exists('\ZipArchive')) {
            throw new \RuntimeException('The PHP ZipArchive extension is required.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('Could not open the downloaded plugin package.');
        }

        if ($zip->numFiles > self::MAX_FILES) {
            $zip->close();
            throw new \RuntimeException('The plugin package contains too many files.');
        }

        $targetDir = rtrim($targetDir, '/');
        $totalBytes = 0;

        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                if (!is_array($stat)) {
                    continue;
                }

                $name = str_replace('\\', '/', (string)($stat['name'] ?? ''));
                if ($name === '' || strpos($name, "\0") !== false) {
                    continue;
                }

                $clean = ltrim($name, '/');
                if ($clean === '' || $clean === '.' || str_starts_with($clean, '__MACOSX/')) {
                    continue;
                }

                $parts = explode('/', $clean);
                foreach ($parts as $part) {
                    if ($part === '..') {
                        throw new \RuntimeException('The plugin package contains an unsafe path.');
                    }
                }

                if (str_ends_with($name, '/')) {
                    self::ensureDir($targetDir . '/' . $clean);
                    continue;
                }

                $totalBytes += (int)($stat['size'] ?? 0);
                if ($totalBytes > self::MAX_UNPACKED_BYTES) {
                    throw new \RuntimeException('The plugin package is too large after unpacking.');
                }

                $target = $targetDir . '/' . $clean;
                if (!self::isPathInside($targetDir, $target)) {
                    throw new \RuntimeException('The plugin package contains an unsafe path.');
                }

                $attributes = 0;
                $operatingSystem = 0;
                if (method_exists($zip, 'getExternalAttributesIndex')
                    && $zip->getExternalAttributesIndex($index, $operatingSystem, $attributes)
                    && (($attributes >> 16) & 0170000) === 0120000) {
                    throw new \RuntimeException('The plugin package contains a symbolic link.');
                }

                self::ensureDir(dirname($target));

                $input = $zip->getStream($name);
                if ($input === false) {
                    $contents = $zip->getFromIndex($index);
                    if (!is_string($contents) || @file_put_contents($target, $contents) === false) {
                        throw new \RuntimeException('Could not extract the plugin package.');
                    }
                } else {
                    $output = @fopen($target, 'wb');
                    if ($output === false) {
                        fclose($input);
                        throw new \RuntimeException('Could not extract the plugin package.');
                    }
                    $copied = stream_copy_to_stream($input, $output);
                    fclose($input);
                    fclose($output);
                    if ($copied === false) {
                        throw new \RuntimeException('Could not extract the plugin package.');
                    }
                }
                @chmod($target, 0644);
            }
        } finally {
            $zip->close();
        }

        return self::findPackageRoot($targetDir);
    }

    private static function findPackageRoot(string $dir): string
    {
        $current = $dir;

        for ($level = 0; $level < 3; $level++) {
            $entries = @scandir($current);
            if (!is_array($entries)) {
                break;
            }

            $entries = array_values(array_filter($entries, static function (string $entry): bool {
                return $entry !== '.' && $entry !== '..' && $entry !== '__MACOSX' && $entry !== '.DS_Store';
            }));

            if (count($entries) !== 1 || !is_dir($current . '/' . $entries[0])) {
                break;
            }

            $current .= '/' . $entries[0];
        }

        return $current;
    }

    // ---------------------------------------------------------------------
    // Backups, filesystem and database
    // ---------------------------------------------------------------------

    private static function createBackup(string $target, string $id, string $version): string
    {
        $backupDir = dirname(__DIR__) . '/data/backups/plugins';
        self::ensureDir($backupDir);

        $safeId = preg_replace('/[^a-zA-Z0-9._-]/', '-', $id) ?: 'plugin';
        $safeVersion = $version !== '' ? '-' . preg_replace('/[^a-zA-Z0-9._-]/', '-', $version) : '';
        $stamp = date('Ymd-His') . '-' . bin2hex(random_bytes(2));

        if (class_exists('\ZipArchive')) {
            $path = $backupDir . '/' . $safeId . $safeVersion . '-' . $stamp . '.zip';
            $zip = new \ZipArchive();
            if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Could not create the backup archive.');
            }

            try {
                if (is_dir($target) && !is_link($target)) {
                    $base = basename($target);
                    $iterator = new \RecursiveIteratorIterator(
                        new \RecursiveDirectoryIterator($target, \FilesystemIterator::SKIP_DOTS),
                        \RecursiveIteratorIterator::LEAVES_ONLY
                    );
                    foreach ($iterator as $file) {
                        if (!$file->isFile() || $file->isLink()) {
                            continue;
                        }
                        $absolute = str_replace('\\', '/', $file->getPathname());
                        $relative = substr($absolute, strlen(rtrim(str_replace('\\', '/', $target), '/')) + 1);
                        $zip->addFile($absolute, $base . '/' . $relative);
                    }
                } else {
                    $zip->addFile($target, basename($target));
                }

                if (!$zip->close()) {
                    throw new \RuntimeException('Could not finish the backup archive.');
                }
            } catch (\Throwable $e) {
                @$zip->close();
                @unlink($path);
                throw $e;
            }

            return $path;
        }

        $path = $backupDir . '/' . $safeId . $safeVersion . '-' . $stamp;
        if (is_dir($target) && !is_link($target)) {
            self::copyDirectory($target, $path);
        } else {
            self::ensureDir($backupDir);
            if (!@copy($target, $path . '-' . basename($target))) {
                throw new \RuntimeException('Could not copy the plugin files to the backup directory.');
            }
            $path .= '-' . basename($target);
        }

        return $path;
    }

    private static function movePath(string $source, string $target): void
    {
        if (@rename($source, $target)) {
            return;
        }

        if (is_dir($source)) {
            self::copyDirectory($source, $target);
            self::removePath($source);
            return;
        }

        if (!@copy($source, $target)) {
            throw new \RuntimeException('Could not move the plugin files into place.');
        }
        @unlink($source);
    }

    private static function copyDirectory(string $source, string $target): void
    {
        self::ensureDir($target);
        $items = @scandir($source);
        if (!is_array($items)) {
            throw new \RuntimeException('Could not read the plugin directory.');
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $src = $source . '/' . $item;
            $dst = $target . '/' . $item;
            if (is_link($src)) {
                continue;
            }
            if (is_dir($src)) {
                self::copyDirectory($src, $dst);
            } elseif (!@copy($src, $dst)) {
                throw new \RuntimeException('Could not copy the plugin files.');
            }
        }
    }

    private static function removePath(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            if (!@unlink($path)) {
                throw new \RuntimeException('Could not delete a plugin file.');
            }
            return;
        }
        if (!is_dir($path)) {
            return;
        }

        $items = @scandir($path);
        if (!is_array($items)) {
            throw new \RuntimeException('Could not read the plugin directory.');
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            self::removePath($path . '/' . $item);
        }
        if (!@rmdir($path)) {
            throw new \RuntimeException('Could not delete the plugin directory.');
        }
    }

    private static function pluginsDir(): string
    {
        $dir = dirname(__DIR__) . '/plugins';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return rtrim(str_replace('\\', '/', $dir), '/') . '/';
    }

    private static function tempDir(string $id): string
    {
        $dir = dirname(__DIR__) . '/data/updates/plugin-' . preg_replace('/[^a-zA-Z0-9._-]/', '-', $id)
            . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4));

        self::ensureDir($dir);

        return $dir;
    }

    private static function ensureDir(string $dir): void
    {
        if (is_dir($dir)) {
            return;
        }
        if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Could not create directory: ' . $dir);
        }
    }

    private static function isPathInside(string $base, string $path): bool
    {
        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
        $path = str_replace('\\', '/', $path);

        return str_starts_with($path, $base);
    }

    /** @param array<int,string> $headers */
    private static function responseStatus(array $headers): int
    {
        $status = 0;
        foreach ($headers as $line) {
            if (preg_match('#^HTTP/\S+\s+([0-9]{3})#i', (string)$line, $match)) {
                $status = (int)$match[1];
            }
        }

        return $status;
    }

    private static function urlFopenEnabled(): bool
    {
        $value = strtolower(trim((string)ini_get('allow_url_fopen')));

        return in_array($value, ['1', 'on', 'yes', 'true'], true);
    }

    /**
     * @param array<string,mixed> $compatibility
     */
    private static function compatibilityError(array $compatibility): string
    {
        $type = (string)($compatibility['type'] ?? '');
        if ($type === 'php') {
            return 'This plugin requires PHP ' . ($compatibility['required'] ?? '') . ' (running ' . ($compatibility['current'] ?? '') . ').';
        }
        if ($type === 'modo') {
            return 'This plugin requires Modo CMS ' . ($compatibility['required'] ?? '') . ' (running ' . ($compatibility['current'] ?? '') . ').';
        }

        return 'The plugin is not compatible with this installation.';
    }

    public static function purgeCaches(): void
    {
        if (class_exists(PageCache::class)) {
            try {
                PageCache::purge();
            } catch (\Throwable $e) {
                // Cache invalidation is best effort.
            }
        }

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        clearstatcache(true);
    }

    private static function log(string $message): void
    {
        $dir = dirname(__DIR__) . '/data/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents(
            $dir . '/plugins.log',
            '[' . date('c') . '] ' . $message . "\n",
            FILE_APPEND | LOCK_EX
        );
    }

    // ---------------------------------------------------------------------
    // Metadata
    // ---------------------------------------------------------------------

    /** @return array<string,mixed> */
    private static function installedMetadata(string $entry, string $pluginDir): array
    {
        $meta = $pluginDir !== '' ? self::readJsonFile($pluginDir . '/plugin.json') : [];
        $header = PluginLoader::readMetadata($entry);

        $name = trim((string)($meta['name'] ?? ($header['name'] ?? '')));
        if ($name === '') {
            $name = $pluginDir !== '' ? basename($pluginDir) : (string)pathinfo($entry, PATHINFO_FILENAME);
        }

        $description = trim((string)($meta['description'] ?? ($header['desc'] ?? '')));
        $descriptionEn = trim((string)($meta['description_en'] ?? ''));

        return [
            'name'           => $name,
            'version'        => trim((string)($meta['version'] ?? ($header['version'] ?? ''))),
            'author'         => trim((string)($meta['author'] ?? ($header['author'] ?? ''))),
            'author_url'     => trim((string)($meta['author_url'] ?? ($header['url'] ?? ''))),
            'homepage'       => trim((string)($meta['plugin_url'] ?? '')),
            'description'    => $description,
            'description_en' => $descriptionEn,
            'requires'       => is_array($meta['requires'] ?? null) ? $meta['requires'] : [],
        ];
    }

    /** @return array<string,mixed> */
    private static function readJsonFile(string $file): array
    {
        if (!is_file($file) || !is_readable($file)) {
            return [];
        }
        $raw = @file_get_contents($file);
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $data = json_decode($raw, true);

        return is_array($data) ? $data : [];
    }

    /**
     * @param array<int,array<string,mixed>> $plugins
     * @return array<string,mixed>|null
     */
    private static function findCatalogEntry(array $plugins, string $id): ?array
    {
        foreach ($plugins as $plugin) {
            if ((string)($plugin['id'] ?? '') === $id) {
                return $plugin;
            }
        }

        return null;
    }

    /** @return array<string,mixed> */
    private static function failure(string $error): array
    {
        return [
            'ok'               => false,
            'id'               => '',
            'name'             => '',
            'version'          => '',
            'previous_version' => '',
            'updated'          => false,
            'backup'           => '',
            'error'            => $error,
            'warning'          => '',
        ];
    }
}
