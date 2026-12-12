<?php
declare(strict_types=1);

namespace Core;

use PDO;
use Throwable;

/**
 * Class DomainMigration
 *
 * Rewrites every occurrence of an old host/domain into a new one across all
 * content-bearing tables and settings. This enables safe site moves such as
 * moving from "localhost" to a production domain or renaming a live domain.
 */
final class DomainMigration
{
    /**
     * Table => metadata describing its primary key and the columns that may
     * contain absolute URLs / references to the site host.
     */
    private const TARGETS = [
        'pages'          => ['pk' => ['id'],               'columns' => ['content', 'meta_title', 'meta_description', 'featured_image']],
        'page_revisions' => ['pk' => ['id'],               'columns' => ['content', 'meta_json', 'featured_image', 'meta_title', 'meta_description']],
        'page_meta'      => ['pk' => ['id'],               'columns' => ['meta_value']],
        'snippets'       => ['pk' => ['id'],               'columns' => ['content']],
        'menu_items'     => ['pk' => ['id'],               'columns' => ['url']],
        'settings'       => ['pk' => ['key'],              'columns' => ['value']],
        'theme_mods'     => ['pk' => ['theme', 'mod_key'], 'columns' => ['mod_value']],
    ];

    /** Last database snapshot created by migrate(), if any. */
    private static ?string $lastBackup = null;

    public static function lastBackup(): ?string
    {
        return self::$lastBackup;
    }

    /**
     * Adds plugin-owned tables that contain URLs or serialized configuration.
     *
     * @return array<string,array{pk:array<int,string>,columns:array<int,string>}>
     */
    private static function targets(PDO $db): array
    {
        $targets = self::TARGETS;

        try {
            $tables = $db->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                $table = (string) $table;
                if (isset($targets[$table]) || !preg_match('/plugin|modo_|consent|form/i', $table)) {
                    continue;
                }

                $columns = [];
                foreach ($db->query('PRAGMA table_info(' . self::quote($table) . ')')->fetchAll(PDO::FETCH_ASSOC) as $column) {
                    $columns[] = (string) ($column['name'] ?? '');
                }
                if (!in_array('id', $columns, true)) {
                    continue;
                }

                $wanted = array_values(array_intersect($columns, [
                    'content', 'value', 'data', 'html', 'json', 'url', 'settings',
                    'meta_value', 'meta_json', 'description', 'options', 'config',
                    'body', 'excerpt', 'page_url', 'referer',
                ]));
                if ($wanted !== []) {
                    $targets[$table] = ['pk' => ['id'], 'columns' => $wanted];
                }
            }
        } catch (Throwable $e) {
            Logger::exception($e, 'Could not discover plugin tables for the domain migration');
        }

        return $targets;
    }

    /**
     * Normalizes a user supplied domain or URL into a bare, lowercase host.
     * Examples: "https://Old.Example.com/path/" -> "old.example.com",
     *           "http://localhost:8000/"        -> "localhost:8000".
     */
    public static function normalizeHost(string $input): string
    {
        $input = trim($input);
        if ($input === '') {
            return '';
        }

        // Strip scheme (http://, https://, ftp://, ...) and protocol-relative "//"
        $input = (string)preg_replace('#^[a-z][a-z0-9+.\-]*://#i', '', $input);
        $input = (string)preg_replace('#^//#', '', $input);

        // Keep only the authority component (drop path, query, fragment)
        $authority = preg_split('~[/?#]~', $input);
        $input = $authority[0] ?? $input;

        return strtolower(rtrim($input, '/'));
    }

    /**
     * Normalizes a user supplied domain/URL into a full base: "host" or
     * "host/subfolder" (no scheme, no trailing slash). The host part is
     * lowercased while the subfolder path is preserved. Examples:
     *   "https://Example.com/modocms/" -> "example.com/modocms"
     *   "http://localhost:8000/"       -> "localhost:8000"
     */
    public static function normalizeBase(string $input): string
    {
        $input = trim($input);
        if ($input === '') {
            return '';
        }

        // Strip scheme (http://, https://, ...) and protocol-relative "//"
        $input = (string)preg_replace('#^[a-z][a-z0-9+.\-]*://#i', '', $input);
        $input = (string)preg_replace('#^//#', '', $input);

        // Drop query string and fragment, keep the path
        $parts = preg_split('~[?#]~', $input);
        $input = rtrim($parts[0] ?? $input, '/');

        if ($input === '') {
            return '';
        }

        // Lowercase the host (authority) only, preserve path casing
        $slashPos = strpos($input, '/');
        if ($slashPos === false) {
            return strtolower($input);
        }

        $host = strtolower(substr($input, 0, $slashPos));
        $path = substr($input, $slashPos);

        return $host . $path;
    }

    /**
     * Returns the alternate www / non-www representation of a host, or '' when
     * a sensible counterpart cannot be derived (IPs, ports, "localhost").
     */
    public static function wwwVariant(string $host): string
    {
        if ($host === '' || str_contains($host, ':') || filter_var($host, FILTER_VALIDATE_IP)) {
            return '';
        }

        if (str_starts_with($host, 'www.')) {
            $bare = substr($host, 4);
            return $bare !== '' ? $bare : '';
        }

        return str_contains($host, '.') ? 'www.' . $host : '';
    }

    /**
     * Returns the alternate www / non-www form of a full base ("host" or
     * "host/subfolder"), preserving the subfolder path.
     */
    public static function wwwVariantBase(string $base): string
    {
        if ($base === '') {
            return '';
        }

        $slashPos = strpos($base, '/');
        $host = $slashPos === false ? $base : substr($base, 0, $slashPos);
        $path = $slashPos === false ? '' : substr($base, $slashPos);

        $variantHost = self::wwwVariant($host);
        if ($variantHost === '') {
            return '';
        }

        return $variantHost . $path;
    }

    /**
     * Builds the ordered [search => replace] map used for the replacement.
     * Accepts full bases ("host" or "host/subfolder").
     *
     * @return array<string,string>
     */
    public static function buildPairs(string $oldBase, string $newBase, bool $includeWww): array
    {
        $pairs = [];

        if ($oldBase !== '' && $newBase !== '' && $oldBase !== $newBase) {
            $pairs[$oldBase] = $newBase;
        }

        if ($includeWww) {
            $oldWww = self::wwwVariantBase($oldBase);
            $newWww = self::wwwVariantBase($newBase);
            if ($oldWww !== '' && $newWww !== '' && $oldWww !== $newWww && !isset($pairs[$oldWww])) {
                $pairs[$oldWww] = $newWww;
            }
        }

        return $pairs;
    }

    /**
     * Dry run: counts how many rows would be rewritten by the migration.
     *
     * @return array<string,int> keyed by table name.
     */
    public static function preview(string $oldDomain, ?string $newDomain = null, bool $includeWww = false): array
    {
        $oldBase = self::normalizeBase($oldDomain);
        if ($oldBase === '') {
            return [];
        }

        $newBase = $newDomain !== null ? self::normalizeBase($newDomain) : '';

        if ($newBase !== '' && $newBase !== $oldBase) {
            $pairs = self::buildPairs($oldBase, $newBase, $includeWww);
        } else {
            // No target provided: count every occurrence of the old base.
            $pairs = [$oldBase => ''];
            if ($includeWww) {
                $variant = self::wwwVariantBase($oldBase);
                if ($variant !== '') {
                    $pairs[$variant] = '';
                }
            }
        }

        return self::process(array_keys($pairs), array_values($pairs), true);
    }

    /**
     * Runs the migration and refreshes generated SEO artifacts.
     *
     * @return array<string,int> number of rewritten rows per table.
     */
    public static function migrate(string $oldDomain, string $newDomain, bool $includeWww = false): array
    {
        $oldBase = self::normalizeBase($oldDomain);
        $newBase = self::normalizeBase($newDomain);

        if ($oldBase === '' || $newBase === '') {
            throw new \InvalidArgumentException('Both the old and the new domain are required.');
        }
        if ($oldBase === $newBase) {
            throw new \InvalidArgumentException('The old and the new domain are identical.');
        }

        $pairs = self::buildPairs($oldBase, $newBase, $includeWww);
        if (empty($pairs)) {
            return [];
        }

        // Search-and-replace across content is irreversible: always snapshot
        // the database first and abort if the snapshot cannot be created.
        self::$lastBackup = null;
        if (!class_exists(Backup::class)) {
            throw new \RuntimeException('The backup component is unavailable, so the migration was not started.');
        }
        $snapshot = Backup::createDatabaseSnapshot();
        self::$lastBackup = $snapshot;
        Logger::info('Domain migration snapshot created', ['file' => $snapshot]);

        $stats = self::process(array_keys($pairs), array_values($pairs), false);

        // Refresh static SEO artifacts so they point at the new domain.
        try {
            if (class_exists('Core\\Sitemap')) {
                Sitemap::generate();
                Sitemap::generateRobotsTxt();
            }
        } catch (Throwable $e) {
            // Non-fatal: sitemap/robots regeneration should never block the migration.
        }

        return $stats;
    }

    /**
     * Core replacement routine shared by preview() and migrate().
     *
     * @param string[] $search
     * @param string[] $replace
     * @return array<string,int>
     */
    private static function process(array $search, array $replace, bool $dryRun): array
    {
        $pairs = [];
        foreach ($search as $index => $old) {
            if ($old !== '' && isset($replace[$index]) && $replace[$index] !== '') {
                $pairs[$old] = (string) $replace[$index];
            }
        }
        if ($pairs === []) {
            return [];
        }
        // Longest host first, so www.example.com is not partially matched by example.com.
        uksort($pairs, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        $db = Database::getConnection();
        $stats = [];

        if (!$dryRun) {
            $db->beginTransaction();
        }

        try {
            foreach (self::targets($db) as $table => $meta) {
                $pkColumns = $meta['pk'];
                $columns = $meta['columns'];
                $selectColumns = array_values(array_unique(array_merge($pkColumns, $columns)));

                $selectSql = 'SELECT ' . implode(', ', array_map([self::class, 'quote'], $selectColumns))
                           . ' FROM ' . self::quote($table);

                $rows = $db->query($selectSql)->fetchAll(PDO::FETCH_ASSOC);
                $affected = 0;

                foreach ($rows as $row) {
                    // SMTP/mail settings must never follow the public domain.
                    if ($table === 'settings' && str_starts_with((string) ($row['key'] ?? ''), 'mail_')) {
                        continue;
                    }

                    $updates = [];
                    foreach ($columns as $column) {
                        $original = (string)($row[$column] ?? '');
                        if ($original === '') {
                            continue;
                        }

                        $replaced = self::rewrite($original, $pairs);
                        if ($replaced !== $original) {
                            $updates[$column] = $replaced;
                        }
                    }

                    if (empty($updates)) {
                        continue;
                    }

                    $affected++;

                    if ($dryRun) {
                        continue;
                    }

                    $setParts = [];
                    $params = [];
                    foreach ($updates as $column => $value) {
                        $placeholder = ':set_' . $column;
                        $setParts[] = self::quote($column) . ' = ' . $placeholder;
                        $params[$placeholder] = $value;
                    }

                    $whereParts = [];
                    foreach ($pkColumns as $keyColumn) {
                        $placeholder = ':pk_' . $keyColumn;
                        $whereParts[] = self::quote($keyColumn) . ' = ' . $placeholder;
                        $params[$placeholder] = $row[$keyColumn] ?? null;
                    }

                    $updateSql = 'UPDATE ' . self::quote($table)
                               . ' SET ' . implode(', ', $setParts)
                               . ' WHERE ' . implode(' AND ', $whereParts);

                    $db->prepare($updateSql)->execute($params);
                }

                $stats[$table] = $affected;
            }

            if (!$dryRun) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if (!$dryRun && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return $stats;
    }

    /**
     * Replaces whole host occurrences only. The surrounding guards stop
     * nowafirma.pl, sub.firma.pl, firma.pl.evil and admin@firma.pl from being
     * treated as the old domain.
     *
     * @param array<string,string> $pairs
     */
    private static function rewrite(string $value, array $pairs): string
    {
        foreach ($pairs as $old => $new) {
            $pattern = '~(?<![A-Za-z0-9@.\-])' . preg_quote($old, '~') . '(?![A-Za-z0-9.\-])~i';
            $replacement = str_replace(['\\', '$'], ['\\\\', '\\$'], $new);
            $result = preg_replace($pattern, $replacement, $value);
            if (is_string($result)) {
                $value = $result;
            }
        }

        return $value;
    }

    /**
     * Quotes a SQLite identifier (table or column name).
     */
    private static function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }
}
