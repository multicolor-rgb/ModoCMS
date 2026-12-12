<?php
declare(strict_types=1);

namespace Core;

/**
 * Class PageCache
 *
 * Lightweight full-page cache for anonymous frontend traffic. Rendered HTML is
 * stored under data/cache/ and served directly on subsequent requests, honouring
 * the configured TTL. Logged-in users, the admin area and the live Customizer
 * preview are never cached.
 */
final class PageCache
{
    private static bool $capturing = false;
    private static string $cacheKey = '';

    public static function isEnabled(): bool
    {
        return Router::getOption('cache_enabled', '0') === '1';
    }

    private static function ttl(): int
    {
        $ttl = (int)Router::getOption('cache_ttl', '3600');
        return $ttl > 0 ? $ttl : 3600;
    }

    public static function dir(): string
    {
        $dir = dirname(__DIR__) . '/data/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    /**
     * Whether the current request is eligible for caching (anonymous, GET,
     * frontend, not a preview).
     */
    public static function canCacheRequest(): bool
    {
        if (!self::isEnabled()) {
            return false;
        }
        if (defined('IN_ADMIN') && IN_ADMIN === true) {
            return false;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return false;
        }
        if (class_exists(Auth::class) && Auth::check()) {
            return false;
        }
        if (class_exists(Customizer::class) && Customizer::isPreviewActive()) {
            return false;
        }

        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        if (str_contains($path, '/admin') || $path === '/preview' || str_ends_with($path, 'sitemap.xml') || str_ends_with($path, 'robots.txt') || str_ends_with($path, 'feed.xml')) {
            return false;
        }

        return true;
    }

    private static function key(): string
    {
        // The Host header must not be able to create unlimited cache buckets.
        $host = strtolower(trim((string)($_SERVER['SERVER_NAME'] ?? 'localhost')));
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $query = [];
        parse_str((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_QUERY), $query);

        // Only parameters that actually change the rendered document take part
        // in the key. A random ?x=... cannot create thousands of cache files.
        $known = ['p', 'page', 's', 'q', 'lang', 'category', 'tag', 'author', 'month', 'year'];
        $canonical = [];
        foreach ($known as $name) {
            if (isset($query[$name]) && is_scalar($query[$name])) {
                $canonical[$name] = (string) $query[$name];
            }
        }
        ksort($canonical);
        $locale = class_exists(I18n::class) ? I18n::getLocale() : '';

        return hash('sha256', $host . '|' . $uri . '|' . http_build_query($canonical) . '|' . $locale);
    }

    /**
     * Serves a fresh cached copy when available, otherwise starts buffering the
     * response so it can be stored at shutdown.
     */
    public static function maybeServe(): void
    {
        if (!self::canCacheRequest()) {
            return;
        }

        self::$cacheKey = self::key();
        $file = self::dir() . '/' . self::$cacheKey . '.html';

        if (is_file($file) && (time() - (int)filemtime($file)) < self::ttl()) {
            if (!headers_sent()) {
                header('X-Modo-Cache: HIT');
                header('Cache-Control: public, max-age=' . self::ttl());
            }
            readfile($file);
            exit;
        }

        self::$capturing = true;
        ob_start();
        register_shutdown_function([self::class, 'store']);
    }

    /**
     * Shutdown handler: stores the buffered response when it is a cacheable 200.
     */
    public static function store(): void
    {
        if (!self::$capturing) {
            return;
        }
        self::$capturing = false;

        $buffer = ob_get_contents();
        if (ob_get_level() > 0) {
            @ob_end_flush();
        }

        if ($buffer === false || $buffer === '' || !self::isEnabled()) {
            return;
        }
        if ((int)http_response_code() !== 200) {
            return;
        }
        if (!self::canCacheRequest()) {
            return;
        }

        // Never cache pages containing a form: the CSRF token and the signed
        // time-trap token are bound to a single session and would go stale.
        if (str_contains($buffer, 'name="mf_csrf"') || str_contains($buffer, "name='mf_csrf'")) {
            return;
        }

        // A lazily started session means the response is not public.
        foreach (headers_list() as $header) {
            if (stripos($header, 'Set-Cookie:') === 0) {
                return;
            }
        }

        self::enforceLimit();

        // Write to a temporary file and rename it into place, so a concurrent
        // request never reads a half-written HTML document.
        $target = self::dir() . '/' . self::$cacheKey . '.html';
        $temporary = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($temporary, $buffer, LOCK_EX) !== false && @rename($temporary, $target)) {
            return;
        }

        Logger::warning('Could not write the page cache', ['target' => $target]);
        @unlink($temporary);
    }

    /** Keeps the cache directory bounded even under hostile query strings. */
    private static function enforceLimit(): void
    {
        $files = glob(self::dir() . '/*.html') ?: [];
        if (count($files) < 2000) {
            return;
        }

        usort($files, static fn (string $a, string $b): int => (int) @filemtime($a) <=> (int) @filemtime($b));
        foreach (array_slice($files, 0, 500) as $file) {
            @unlink($file);
        }
    }

    /** Removes every cached page. */
    public static function purge(): int
    {
        $removed = 0;
        foreach (array_merge(glob(self::dir() . '/*.html') ?: [], glob(self::dir() . '/*.tmp') ?: []) as $file) {
            if (@unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }

    /** Returns cache statistics (number of entries and total size in bytes). */
    public static function stats(): array
    {
        $files = glob(self::dir() . '/*.html') ?: [];
        $bytes = 0;
        foreach ($files as $file) {
            $bytes += (int)@filesize($file);
        }
        return ['count' => count($files), 'bytes' => $bytes];
    }
}
