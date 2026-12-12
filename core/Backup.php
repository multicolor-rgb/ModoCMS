<?php
declare(strict_types=1);

namespace Core;

/**
 * Class Backup
 * Handles 1-Click database snapshots and full media ZIP archives.
 */
final class Backup {
    private static function getBackupDir(): string {
        $dir = __DIR__ . '/../data/backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return realpath($dir) ?: $dir;
    }

    /**
     * Creates a consistent SQLite database snapshot.
     * Flushes WAL pages to disk before snapshot.
     */
    public static function createDatabaseSnapshot(): string {
        $db = Database::getConnection();
        
        // Ensure all WAL changes are flushed into the main database file
        try {
            $db->exec('PRAGMA wal_checkpoint(TRUNCATE);');
        } catch (\Throwable $e) {}

        $backupDir = self::getBackupDir();
        $filename = 'modocms-db-' . date('Y-m-d-His') . '.sqlite';
        $destPath = $backupDir . '/' . $filename;

        // Use native VACUUM INTO if supported (SQLite 3.27+), fallback to clean copy
        try {
            $stmt = $db->prepare("VACUUM INTO :dest");
            $stmt->execute([':dest' => $destPath]);
        } catch (\Throwable $e) {
            $sourceFile = __DIR__ . '/../data/cms.sqlite';
            if (!@copy($sourceFile, $destPath)) {
                throw new \RuntimeException('Failed to copy SQLite database.');
            }
        }

        return $filename;
    }

    /**
     * Creates a full ZIP archive containing cms.sqlite and /uploads/ directory.
     */
    public static function createFullArchive(): string {
        if (!class_exists('\ZipArchive')) {
            throw new \RuntimeException('PHP ZipArchive extension is required for full ZIP backups.');
        }

        $backupDir = self::getBackupDir();
        $zipFilename = 'modocms-full-backup-' . date('Y-m-d-His') . '.zip';
        $zipPath = $backupDir . '/' . $zipFilename;

        // Create temporary DB snapshot first to prevent locking/WAL discrepancies
        $dbTempSnapshot = self::createDatabaseSnapshot();
        $dbTempPath = $backupDir . '/' . $dbTempSnapshot;

        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            @unlink($dbTempPath);
            throw new \RuntimeException('Cannot create ZIP archive.');
        }

        try {
            // Add SQLite database into the root of ZIP.
            if (!$zip->addFile($dbTempPath, 'cms.sqlite')) {
                throw new \RuntimeException('Could not add the database snapshot to the archive.');
            }

            // User content and the customisations without which a restore is
            // incomplete.
            foreach (['uploads', 'themes', 'plugins'] as $directory) {
                $absolute = realpath(__DIR__ . '/../' . $directory);
                if ($absolute !== false && is_dir($absolute)) {
                    self::addTree($zip, $absolute, $directory);
                }
            }

            foreach (['modoconfig.php'] as $file) {
                $absolute = __DIR__ . '/../' . $file;
                if (is_file($absolute)) {
                    $zip->addFile($absolute, $file);
                }
            }

            // Small secrets and markers from data/ (cron token, privacy salt,
            // installed.lock). Never add the database backups themselves.
            foreach (glob(__DIR__ . '/../data/*.key') ?: [] as $keyFile) {
                $zip->addFile($keyFile, 'data/' . basename($keyFile));
            }
            foreach (glob(__DIR__ . '/../data/privacy-salt*') ?: [] as $saltFile) {
                $zip->addFile($saltFile, 'data/' . basename($saltFile));
            }
            if (is_file(__DIR__ . '/../data/installed.lock')) {
                $zip->addFile(__DIR__ . '/../data/installed.lock', 'data/installed.lock');
            }

            if (!$zip->close()) {
                throw new \RuntimeException('Could not finalize the backup archive.');
            }
        } catch (\Throwable $e) {
            $zip->close();
            @unlink($zipPath);
            throw $e;
        } finally {
            @unlink($dbTempPath);
        }

        return $zipFilename;
    }

    /** Adds a directory tree with forward-slash entry names. */
    private static function addTree(\ZipArchive $zip, string $absoluteDir, string $prefix): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($absoluteDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->isLink()) {
                continue;
            }
            $name = $file->getFilename();
            if (in_array($name, ['.DS_Store', 'Thumbs.db'], true)) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($absoluteDir) + 1));
            if (str_starts_with($relative, 'cache/') || str_contains($relative, '/cache/')) {
                continue;
            }
            $zip->addFile($file->getPathname(), $prefix . '/' . $relative);
        }
    }

    /** Recursively removes a directory tree. */
    private static function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isDir() && !$file->isLink()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }
        @rmdir($path);
    }

    /**
     * Copies files from an extracted backup root into the application.
     *
     * @return array{files:int, database:bool}
     */
    private static function copyRestoreRoot(string $sourceRoot): array
    {
        $appRoot = dirname(__DIR__);
        $files = 0;

        $database = $sourceRoot . '/cms.sqlite';
        if (!is_file($database)) {
            throw new \RuntimeException('The backup does not contain cms.sqlite.');
        }

        // Keep the current database as a safety copy before replacing it.
        self::createDatabaseSnapshot();
        Database::close();

        $dbTarget = $appRoot . '/data/cms.sqlite';
        $dbTemporary = $dbTarget . '.restore-' . bin2hex(random_bytes(4));
        if (!@copy($database, $dbTemporary) || !@rename($dbTemporary, $dbTarget)) {
            @unlink($dbTemporary);
            throw new \RuntimeException('Could not replace the SQLite database.');
        }
        @unlink($dbTarget . '-wal');
        @unlink($dbTarget . '-shm');

        // Replace the user content directories as a whole, keeping the old
        // copies until the new one is in place.
        $moved = [];
        try {
            foreach (['uploads', 'themes', 'plugins'] as $directory) {
                $source = $sourceRoot . '/' . $directory;
                if (!is_dir($source)) {
                    continue;
                }
                $target = $appRoot . '/' . $directory;
                $old = $target . '.restore-old-' . bin2hex(random_bytes(4));
                if (is_dir($target) && !@rename($target, $old)) {
                    throw new \RuntimeException('Could not move the current ' . $directory . ' directory aside.');
                }
                if (!@rename($source, $target)) {
                    if (is_dir($old)) {
                        @rename($old, $target);
                    }
                    throw new \RuntimeException('Could not restore the ' . $directory . ' directory.');
                }
                $moved[] = [$old, $target];
            }
        } catch (\Throwable $e) {
            foreach (array_reverse($moved) as [$old, $target]) {
                self::removeTree($target);
                if (is_dir($old)) {
                    @rename($old, $target);
                }
            }
            throw $e;
        }

        foreach ($moved as [$old]) {
            self::removeTree($old);
        }

        foreach (['modoconfig.php', 'data/installed.lock'] as $file) {
            $source = $sourceRoot . '/' . $file;
            if (is_file($source)) {
                @copy($source, $appRoot . '/' . $file);
                $files++;
            }
        }
        foreach (glob($sourceRoot . '/data/*.key') ?: [] as $source) {
            if (@copy($source, $appRoot . '/data/' . basename($source))) {
                $files++;
            }
        }
        foreach (glob($sourceRoot . '/data/privacy-salt*') ?: [] as $source) {
            if (@copy($source, $appRoot . '/data/' . basename($source))) {
                $files++;
            }
        }

        return ['files' => $files, 'database' => true];
    }

    /**
     * Restores a full backup ZIP produced by createFullArchive().
     *
     * @return array{files:int, database:bool}
     */
    public static function restoreFullArchive(string $filename): array
    {
        if (!class_exists('\ZipArchive')) {
            throw new \RuntimeException('The PHP ZipArchive extension is required to restore a backup.');
        }

        $archive = self::getBackupDir() . '/' . basename($filename);
        if (!is_file($archive)) {
            throw new \RuntimeException('Backup file not found.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($archive) !== true) {
            throw new \RuntimeException('Could not open the backup archive.');
        }

        $hasDatabase = false;
        $totalSize = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = str_replace('\\', '/', (string) ($stat['name'] ?? ''));
            if ($name === '' || str_starts_with($name, '/') || preg_match('#(^|/)\.\.(/|$)#', $name)) {
                $zip->close();
                throw new \RuntimeException('The backup contains an unsafe path.');
            }
            if (basename($name) === 'cms.sqlite') {
                $hasDatabase = true;
            }
            $totalSize += (int) ($stat['size'] ?? 0);
            if ($totalSize > 4 * 1024 * 1024 * 1024) {
                $zip->close();
                throw new \RuntimeException('The backup is too large to restore.');
            }
        }

        if (!$hasDatabase) {
            $zip->close();
            throw new \RuntimeException('The backup does not contain cms.sqlite.');
        }

        $temp = dirname(__DIR__) . '/data/restore-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4));
        if (!is_dir($temp) && !@mkdir($temp, 0775, true)) {
            $zip->close();
            throw new \RuntimeException('Could not create a temporary restore directory.');
        }

        if (!$zip->extractTo($temp)) {
            $zip->close();
            self::removeTree($temp);
            throw new \RuntimeException('Could not extract the backup archive.');
        }
        $zip->close();

        try {
            $root = $temp;
            if (!is_file($root . '/cms.sqlite')) {
                $candidates = glob($temp . '/*/cms.sqlite') ?: [];
                if ($candidates === []) {
                    throw new \RuntimeException('The backup does not contain cms.sqlite.');
                }
                $root = dirname($candidates[0]);
            }

            $result = self::copyRestoreRoot($root);
            Logger::info('Full backup restored', ['file' => basename($archive)]);
            return $result;
        } finally {
            self::removeTree($temp);
        }
    }

    /** Removes backups older than the configured retention period. */
    public static function prune(?int $days = null): int
    {
        $days = $days ?? (int) Router::getOption('backup_retention_days', '30');
        if ($days <= 0) {
            return 0;
        }

        $cutoff = time() - ($days * 86400);
        $removed = 0;
        foreach (self::listBackups() as $backup) {
            if ((int) $backup['date'] < $cutoff && @unlink($backup['path'])) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Lists existing backups.
     */
    public static function listBackups(): array {
        $backupDir = self::getBackupDir();
        $files = glob($backupDir . '/*.*');
        $backups = [];

        if (!$files) {
            return [];
        }

        foreach ($files as $file) {
            $filename = basename($file);
            if ($filename === '.gitkeep' || $filename === 'index.html') {
                continue;
            }

            $backups[] = [
                'filename' => $filename,
                'path'     => $file,
                'size'     => filesize($file),
                'date'     => filemtime($file),
                'type'     => str_ends_with($filename, '.zip') ? 'full' : 'db'
            ];
        }

        // Sort latest first
        usort($backups, fn($a, $b) => $b['date'] <=> $a['date']);

        return $backups;
    }

    /**
     * Safely deletes a backup file.
     */
    public static function deleteBackup(string $filename): bool {
        $safeName = basename($filename);
        $filePath = self::getBackupDir() . '/' . $safeName;

        if (file_exists($filePath)) {
            return @unlink($filePath);
        }
        return false;
    }

    /**
     * Streams backup file directly to browser for download.
     */
    public static function downloadBackup(string $filename): void {
        $safeName = basename($filename);
        $filePath = self::getBackupDir() . '/' . $safeName;

        if (!file_exists($filePath)) {
            http_response_code(404);
            die('Backup file not found.');
        }

        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($filePath));
        readfile($filePath);
        exit;
    }

    public static function formatBytes(int $bytes, int $precision = 2): string {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}