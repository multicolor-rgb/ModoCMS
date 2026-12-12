<?php
declare(strict_types=1);

namespace Core;

/**
 * Reads the public ModoCMS-Plugins catalog and discovers new plugin
 * repositories in the GitHub organisation.
 *
 * The catalog (plugins.json) provides curated metadata and the download URL.
 * Repositories named plugin-<id> are merged in automatically, so a plugin that
 * was just published appears in the admin without editing the catalog first.
 */
final class PluginCatalog
{
    public const ORG = 'ModoCMS-Plugins';
    public const REPO = 'plugins';
    public const CATALOG_URL = 'https://raw.githubusercontent.com/ModoCMS-Plugins/plugins/main/plugins.json';

    private const API_REPOS_URL = 'https://api.github.com/orgs/ModoCMS-Plugins/repos?per_page=100&type=public&sort=pushed';
    private const CACHE_TTL = 21600;             // 6 hours
    private const MAX_JSON_BYTES = 4194304;      // 4 MB
    private const USER_AGENT = 'ModoCMS-PluginCatalog/1.0';

    /** Hosts that may serve the catalog or a plugin archive. */
    private const ALLOWED_HOSTS = [
        'raw.githubusercontent.com',
        'api.github.com',
        'github.com',
        'codeload.github.com',
        'objects.githubusercontent.com',
        'release-assets.githubusercontent.com',
    ];

    /**
     * Cached catalog state. Never performs a network request.
     *
     * @return array<string,mixed>
     */
    public static function state(): array
    {
        $cache = self::readCache();
        if ($cache === null) {
            return self::emptyState();
        }

        return [
            'ok'         => true,
            'checked'    => true,
            'plugins'    => $cache['plugins'],
            'updated'    => $cache['updated'],
            'fetched_at' => $cache['fetched_at'],
            'cached'     => true,
            'stale'      => (time() - (int)$cache['fetched_at']) > self::CACHE_TTL,
            'error'      => '',
            'source'     => $cache['source'],
        ];
    }

    /**
     * Downloads the catalog and merges repositories discovered through the
     * GitHub API. Failures are reported in the result instead of throwing.
     *
     * @return array<string,mixed>
     */
    public static function refresh(): array
    {
        $previous = self::readCache();
        $plugins = [];
        $errors = [];
        $warnings = [];
        $source = [];

        try {
            $catalog = self::fetchCatalog();
            $source[] = 'catalog';
            foreach ($catalog['plugins'] as $entry) {
                $plugins[$entry['id']] = $entry;
            }
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
            // Keep the previous catalog as a base when only the API discovery
            // succeeds, so a transient raw.githubusercontent failure does not
            // drop entries from the cache.
            if ($previous !== null) {
                foreach ($previous['plugins'] as $entry) {
                    if (is_array($entry) && isset($entry['id'])) {
                        $plugins[(string)$entry['id']] = $entry;
                    }
                }
            }
        }

        try {
            $discovered = self::discoverRepositories();
            if ($discovered !== []) {
                $source[] = 'github';
            }
            foreach ($discovered as $entry) {
                if (!isset($plugins[$entry['id']])) {
                    $plugins[$entry['id']] = $entry;
                    continue;
                }
                $plugins[$entry['id']] = self::mergeEntries($plugins[$entry['id']], $entry);
            }
        } catch (\Throwable $e) {
            // Repository discovery is an addition, not a hard requirement.
            $warnings[] = $e->getMessage();
        }

        if ($plugins === []) {
            if ($previous !== null) {
                return [
                    'ok'         => true,
                    'checked'    => true,
                    'plugins'    => $previous['plugins'],
                    'updated'    => $previous['updated'],
                    'fetched_at' => $previous['fetched_at'],
                    'cached'     => true,
                    'stale'      => true,
                    'error'      => implode(' ', $errors),
                    'source'     => $previous['source'],
                ];
            }

            return [
                'ok'         => false,
                'checked'    => true,
                'plugins'    => [],
                'updated'    => '',
                'fetched_at' => 0,
                'cached'     => false,
                'stale'      => false,
                'error'      => $errors !== [] ? implode(' ', $errors) : 'The plugin catalog could not be loaded.',
                'source'     => '',
            ];
        }

        $plugins = array_values($plugins);
        usort($plugins, static function (array $a, array $b): int {
            return strcasecmp($a['name'], $b['name']);
        });

        $updated = '';
        foreach ($plugins as $plugin) {
            if (($plugin['updated'] ?? '') > $updated) {
                $updated = (string)$plugin['updated'];
            }
        }

        $fetchedAt = time();
        $cacheWarning = '';
        try {
            self::writeCache($plugins, $updated, $fetchedAt, implode('+', $source));
        } catch (\Throwable $e) {
            $cacheWarning = 'The catalog could not be cached: ' . $e->getMessage();
        }

        $error = implode(' ', array_filter([implode(' ', $errors), $cacheWarning]));

        return [
            'ok'         => true,
            'checked'    => true,
            'plugins'    => $plugins,
            'updated'    => $updated,
            'fetched_at' => $fetchedAt,
            'cached'     => false,
            'stale'      => false,
            'error'      => $error,
            'warning'    => implode(' ', $warnings),
            'source'     => implode('+', $source),
        ];
    }

    /** @return array<string,mixed>|null */
    public static function find(string $id): ?array
    {
        foreach (self::state()['plugins'] as $plugin) {
            if (($plugin['id'] ?? '') === $id) {
                return $plugin;
            }
        }

        return null;
    }

    /**
     * Normalises one catalog entry. Returns null when the entry is unusable.
     *
     * @param array<string,mixed> $entry
     * @return array<string,mixed>|null
     */
    public static function normalizeEntry(array $entry): ?array
    {
        $id = strtolower(trim((string)($entry['id'] ?? '')));
        if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $id)) {
            return null;
        }

        $download = is_array($entry['download'] ?? null) ? $entry['download'] : [];
        $url = trim((string)($download['url'] ?? ''));
        if ($url === '' || !self::isAllowedDownloadUrl($url)) {
            return null;
        }

        $name = self::plainText((string)($entry['name'] ?? $id));
        if ($name === '') {
            $name = $id;
        }

        $summary = [];
        if (is_array($entry['summary'] ?? null)) {
            foreach (['pl', 'en', 'de', 'es'] as $lang) {
                $value = self::plainText((string)($entry['summary'][$lang] ?? ''));
                if ($value !== '') {
                    $summary[$lang] = $value;
                }
            }
        }

        $description = self::plainText((string)($entry['description'] ?? ''));
        if ($description === '') {
            $description = $summary['en'] ?? $summary['pl'] ?? '';
        }

        $requires = [];
        if (is_array($entry['requires'] ?? null)) {
            foreach (['php', 'modo'] as $key) {
                $value = trim((string)($entry['requires'][$key] ?? ''));
                if ($value !== '') {
                    $requires[$key] = self::limit($value, 40);
                }
            }
        }

        $version = trim((string)($entry['version'] ?? ''));
        if ($version === '' || !preg_match('/^[0-9]+(?:\.[0-9A-Za-z]+)*(?:[-+][0-9A-Za-z.-]+)?$/', $version)) {
            $version = '0.0.0';
        }

        $tags = [];
        if (is_array($entry['tags'] ?? null)) {
            foreach (array_slice($entry['tags'], 0, 12) as $tag) {
                $tag = self::plainText((string)$tag);
                if ($tag !== '') {
                    $tags[] = self::limit($tag, 40);
                }
            }
        }

        $languages = [];
        if (is_array($entry['languages'] ?? null)) {
            foreach (array_slice($entry['languages'], 0, 12) as $language) {
                $language = strtolower(self::plainText((string)$language));
                if (preg_match('/^[a-z0-9_-]{2,12}$/', $language)) {
                    $languages[] = $language;
                }
            }
        }

        $entryFile = basename(str_replace('\\', '/', trim((string)($download['entry'] ?? ''))));
        if ($entryFile === '.' || $entryFile === '..') {
            $entryFile = '';
        }

        $sha256 = strtolower(trim((string)($download['sha256'] ?? '')));
        if (!preg_match('/^[a-f0-9]{64}$/', $sha256)) {
            $sha256 = '';
        }

        return [
            'id'           => $id,
            'name'         => self::limit($name, 120),
            'version'      => $version,
            'summary'      => $summary,
            'description'  => self::limit($description, 500),
            'author'       => self::limit(self::plainText((string)($entry['author'] ?? '')), 120),
            'author_url'   => self::safeUrl((string)($entry['author_url'] ?? '')),
            'homepage'     => self::safeUrl((string)($entry['homepage'] ?? '')),
            'license'      => self::limit(self::plainText((string)($entry['license'] ?? '')), 40),
            'languages'    => $languages,
            'tags'         => $tags,
            'requires'     => $requires,
            'download'     => [
                'url'    => $url,
                'type'   => 'zip',
                'root'   => basename(str_replace('\\', '/', trim((string)($download['root'] ?? '')))),
                'target' => 'plugins/' . $id,
                'entry'  => $entryFile,
                'size'   => max(0, (int)($download['size'] ?? 0)),
                'sha256' => $sha256,
            ],
            'updated'      => self::date((string)($entry['updated'] ?? '')),
        ];
    }

    /**
     * Checks the PHP / Modo requirements of a catalog entry.
     *
     * @param array<string,mixed> $entry
     * @return array{ok: bool, type: string, required: string, current: string}
     */
    public static function compatibility(array $entry): array
    {
        $requires = is_array($entry['requires'] ?? null) ? $entry['requires'] : [];
        $php = trim((string)($requires['php'] ?? ''));
        if ($php !== '' && !self::requirementSatisfied($php, PHP_VERSION)) {
            return ['ok' => false, 'type' => 'php', 'required' => $php, 'current' => PHP_VERSION];
        }

        $modo = trim((string)($requires['modo'] ?? ''));
        $current = class_exists(Version::class) ? Version::current() : '';
        if ($modo !== '' && $current !== '' && !self::requirementSatisfied($modo, $current)) {
            return ['ok' => false, 'type' => 'modo', 'required' => $modo, 'current' => $current];
        }

        return ['ok' => true, 'type' => '', 'required' => '', 'current' => ''];
    }

    /**
     * Supports the simple constraints used by plugins.json: ">=8.0",
     * ">=3.0 <4.0", "8.2" (treated as ">="), "^8.0" and "~8.0".
     */
    public static function requirementSatisfied(string $constraint, string $current): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '' || trim($current) === '') {
            return true;
        }

        $parts = preg_split('/\s*,\s*|\s+/', $constraint) ?: [];
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if (!preg_match('/^(>=|<=|>|<|==|=|\^|~)?v?([0-9][0-9A-Za-z.\-+]*)$/', $part, $match)) {
                return true;
            }
            $operator = $match[1] !== '' ? $match[1] : '>=';
            if ($operator === '=') {
                $operator = '==';
            }
            if ($operator === '^' || $operator === '~') {
                $operator = '>=';
            }
            if (!version_compare($current, $match[2], $operator)) {
                return false;
            }
        }

        return true;
    }

    /** Only GitHub archives owned by the ModoCMS-Plugins organisation. */
    public static function isAllowedDownloadUrl(string $url): bool
    {
        if (!self::isHttps($url)) {
            return false;
        }

        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        $path = (string)parse_url($url, PHP_URL_PATH);

        if ($host === 'github.com') {
            return preg_match('#^/' . preg_quote(self::ORG, '#') . '/[A-Za-z0-9._-]+/(?:archive/|releases/download/)#', $path) === 1;
        }
        if ($host === 'codeload.github.com') {
            return preg_match('#^/' . preg_quote(self::ORG, '#') . '/[A-Za-z0-9._-]+/#', $path) === 1;
        }
        if ($host === 'api.github.com') {
            return preg_match('#^/repos/' . preg_quote(self::ORG, '#') . '/[A-Za-z0-9._-]+/(?:zipball|tarball)(?:/|$)#', $path) === 1;
        }

        return false;
    }

    /** Redirect targets used by GitHub's archive download. */
    public static function isAllowedRedirectUrl(string $url): bool
    {
        if (!self::isHttps($url)) {
            return false;
        }

        $host = strtolower((string)parse_url($url, PHP_URL_HOST));

        return in_array($host, [
            'github.com',
            'codeload.github.com',
            'objects.githubusercontent.com',
            'release-assets.githubusercontent.com',
        ], true);
    }

    // ---------------------------------------------------------------------
    // Remote sources
    // ---------------------------------------------------------------------

    /**
     * @return array{plugins: array<int,array<string,mixed>>, updated: string}
     */
    private static function fetchCatalog(): array
    {
        $body = self::httpGet(self::CATALOG_URL, self::MAX_JSON_BYTES, ['Accept: application/json']);
        $data = json_decode($body, true);
        if (!is_array($data) || !is_array($data['plugins'] ?? null)) {
            throw new \RuntimeException('The plugin catalog returned an invalid response.');
        }

        $plugins = [];
        foreach ($data['plugins'] as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $entry = self::normalizeEntry($raw);
            if ($entry !== null) {
                $plugins[$entry['id']] = $entry;
            }
        }

        if ($plugins === [] && $data['plugins'] !== []) {
            throw new \RuntimeException('The plugin catalog does not contain any valid entry.');
        }

        return [
            'plugins' => array_values($plugins),
            'updated' => self::date((string)($data['updated'] ?? '')),
        ];
    }

    /**
     * Lists plugin-* repositories in the organisation and reads their
     * plugin.json. One API request per refresh; raw files do not count towards
     * the API limit.
     *
     * @return array<int,array<string,mixed>>
     */
    private static function discoverRepositories(): array
    {
        $headers = [
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
        ];
        $token = self::githubToken();
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $body = self::httpGet(self::API_REPOS_URL, self::MAX_JSON_BYTES, $headers);
        $repos = json_decode($body, true);
        if (!is_array($repos)) {
            throw new \RuntimeException('GitHub returned an invalid repository list.');
        }
        if (isset($repos['message'])) {
            throw new \RuntimeException('GitHub API: ' . (string)$repos['message']);
        }

        $plugins = [];
        foreach (array_slice($repos, 0, 100) as $repo) {
            if (!is_array($repo)) {
                continue;
            }
            $repoName = (string)($repo['name'] ?? '');
            if (!preg_match('/^plugin-([a-z0-9][a-z0-9-]*)$/', $repoName, $match)) {
                continue;
            }
            if (!empty($repo['fork']) || !empty($repo['archived']) || !empty($repo['disabled'])) {
                continue;
            }

            $id = $match[1];
            $branch = (string)($repo['default_branch'] ?? 'main');
            $meta = self::fetchPluginJson($repoName, $branch);
            $entry = self::entryFromRepository($id, $repoName, $branch, $repo, $meta);
            if ($entry !== null) {
                $plugins[$id] = $entry;
            }
        }

        return array_values($plugins);
    }

    /** @return array<string,mixed> */
    private static function fetchPluginJson(string $repoName, string $branch): array
    {
        $branch = trim($branch) !== '' ? trim($branch) : 'main';
        $url = 'https://raw.githubusercontent.com/' . self::ORG . '/' . rawurlencode($repoName)
            . '/' . implode('/', array_map('rawurlencode', explode('/', $branch))) . '/plugin.json';

        try {
            $body = self::httpGet($url, 262144, ['Accept: application/json']);
        } catch (\Throwable $e) {
            return [];
        }

        $data = json_decode($body, true);

        return is_array($data) ? $data : [];
    }

    /**
     * The catalog provides curated summaries; the repository's plugin.json is
     * the source of truth for the version. Merge newer repository metadata so
     * a plugin update does not require editing plugins.json first.
     *
     * @param array<string,mixed> $catalog
     * @param array<string,mixed> $repo
     * @return array<string,mixed>
     */
    private static function mergeEntries(array $catalog, array $repo): array
    {
        $catalogVersion = (string)($catalog['version'] ?? '0.0.0');
        $repoVersion = (string)($repo['version'] ?? '0.0.0');
        $newer = version_compare($repoVersion, $catalogVersion, '>');

        if ($newer) {
            $catalog['version'] = $repoVersion;
            $catalog['updated'] = max((string)($catalog['updated'] ?? ''), (string)($repo['updated'] ?? ''));
        }

        if (empty($catalog['homepage'])) {
            $catalog['homepage'] = (string)($repo['homepage'] ?? '');
        }
        if (empty($catalog['author'])) {
            $catalog['author'] = (string)($repo['author'] ?? '');
        }
        if (empty($catalog['author_url'])) {
            $catalog['author_url'] = (string)($repo['author_url'] ?? '');
        }
        if (empty($catalog['license'])) {
            $catalog['license'] = (string)($repo['license'] ?? '');
        }

        $summary = is_array($catalog['summary'] ?? null) ? $catalog['summary'] : [];
        foreach (['pl', 'en', 'de', 'es'] as $language) {
            if (empty($summary[$language]) && !empty($repo['summary'][$language])) {
                $summary[$language] = (string)$repo['summary'][$language];
            }
        }
        $catalog['summary'] = $summary;

        if (empty($catalog['requires'])) {
            $catalog['requires'] = is_array($repo['requires'] ?? null) ? $repo['requires'] : [];
        }

        if ($newer) {
            // The old checksum belongs to the previous version, so replace the
            // whole download block with the repository's current archive.
            $catalog['requires'] = is_array($repo['requires'] ?? null) ? $repo['requires'] : $catalog['requires'];
            $catalog['download'] = array_merge(
                is_array($catalog['download'] ?? null) ? $catalog['download'] : [],
                is_array($repo['download'] ?? null) ? $repo['download'] : []
            );
        } else {
            if (empty($catalog['download']['entry'])) {
                $catalog['download']['entry'] = (string)($repo['download']['entry'] ?? '');
            }
            if (empty($catalog['download']['url'])) {
                $catalog['download']['url'] = (string)($repo['download']['url'] ?? '');
            }
        }

        return $catalog;
    }

    /**
     * @param array<string,mixed> $repo
     * @param array<string,mixed> $meta
     * @return array<string,mixed>|null
     */
    private static function entryFromRepository(string $id, string $repoName, string $branch, array $repo, array $meta): ?array
    {
        $summary = [];
        $descriptionPl = self::plainText((string)($meta['description'] ?? ''));
        $descriptionEn = self::plainText((string)($meta['description_en'] ?? ''));
        if ($descriptionPl !== '') {
            $summary['pl'] = $descriptionPl;
        }
        if ($descriptionEn !== '') {
            $summary['en'] = $descriptionEn;
        }
        if ($summary === []) {
            $repoDescription = self::plainText((string)($repo['description'] ?? ''));
            if ($repoDescription !== '') {
                $summary['en'] = $repoDescription;
            }
        }

        $entryFile = basename(str_replace('\\', '/', trim((string)($meta['entry'] ?? ''))));
        if ($entryFile === '') {
            $entryFile = $id . '.php';
        }

        $branchPath = implode('/', array_map('rawurlencode', explode('/', $branch !== '' ? $branch : 'main')));
        $declaredHash = strtolower(trim((string) ($meta['sha256'] ?? '')));
        if (!preg_match('/^[a-f0-9]{64}$/', $declaredHash)) {
            $declaredHash = '';
        }

        return self::normalizeEntry([
            'id'           => $id,
            'name'         => (string)($meta['name'] ?? $repoName),
            'version'      => (string)($meta['version'] ?? '0.0.0'),
            'summary'      => $summary,
            'description'  => $descriptionEn !== '' ? $descriptionEn : $descriptionPl,
            'author'       => (string)($meta['author'] ?? ''),
            'author_url'   => (string)($meta['author_url'] ?? ''),
            'homepage'     => (string)($meta['plugin_url'] ?? ($repo['html_url'] ?? '')),
            'license'      => (string)($meta['license'] ?? ''),
            'languages'    => is_array($meta['languages'] ?? null) ? $meta['languages'] : [],
            'tags'         => is_array($meta['tags'] ?? null) ? $meta['tags'] : [],
            'requires'     => is_array($meta['requires'] ?? null) ? $meta['requires'] : [],
            'download'     => [
                'url'    => 'https://github.com/' . self::ORG . '/' . $repoName . '/archive/refs/heads/' . $branchPath . '.zip',
                'type'   => 'zip',
                'root'   => $repoName . '-' . str_replace('/', '-', $branch),
                'target' => 'plugins/' . $id,
                'entry'  => $entryFile,
                'size'   => 0,
                'sha256' => $declaredHash,
            ],
            'updated'      => self::date((string)($repo['pushed_at'] ?? '')),
        ]);
    }

    // ---------------------------------------------------------------------
    // Cache
    // ---------------------------------------------------------------------

    private static function cachePath(): string
    {
        return dirname(__DIR__) . '/data/cache/plugins-catalog.json';
    }

    /** @return array{plugins: array<int,array<string,mixed>>, updated: string, fetched_at: int, source: string}|null */
    private static function readCache(): ?array
    {
        $file = self::cachePath();
        if (!is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || !is_array($data['plugins'] ?? null)) {
            return null;
        }

        $plugins = [];
        foreach ($data['plugins'] as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $normalized = self::normalizeEntry($entry);
            if ($normalized !== null) {
                $plugins[$normalized['id']] = $normalized;
            }
        }

        if ($plugins === [] && $data['plugins'] !== []) {
            return null;
        }

        return [
            'plugins'    => array_values($plugins),
            'updated'    => (string)($data['updated'] ?? ''),
            'fetched_at' => max(0, (int)($data['fetched_at'] ?? 0)),
            'source'     => (string)($data['source'] ?? 'catalog'),
        ];
    }

    /** @param array<int,array<string,mixed>> $plugins */
    private static function writeCache(array $plugins, string $updated, int $fetchedAt, string $source): void
    {
        $file = self::cachePath();
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Could not create the cache directory.');
        }

        $payload = json_encode([
            'fetched_at' => $fetchedAt,
            'updated'    => $updated,
            'source'     => $source,
            'plugins'    => $plugins,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        if (!is_string($payload) || @file_put_contents($file, $payload, LOCK_EX) === false) {
            throw new \RuntimeException('Could not write the catalog cache.');
        }
    }

    /** @return array<string,mixed> */
    private static function emptyState(): array
    {
        return [
            'ok'         => true,
            'checked'    => false,
            'plugins'    => [],
            'updated'    => '',
            'fetched_at' => 0,
            'cached'     => false,
            'stale'      => false,
            'error'      => '',
            'source'     => '',
        ];
    }

    // ---------------------------------------------------------------------
    // HTTP and small helpers
    // ---------------------------------------------------------------------

    /** @param array<int,string> $headers */
    private static function httpGet(string $url, int $maxBytes, array $headers = []): string
    {
        if (!self::isAllowedRemoteUrl($url)) {
            throw new \RuntimeException('The plugin catalog URL is not allowed.');
        }

        $requestHeaders = $headers !== [] ? $headers : ['Accept: application/json'];
        $requestHeaders[] = 'User-Agent: ' . self::USER_AGENT;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new \RuntimeException('Could not initialise the HTTP client.');
            }

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER  => true,
                CURLOPT_FOLLOWLOCATION  => true,
                CURLOPT_MAXREDIRS       => 5,
                CURLOPT_CONNECTTIMEOUT  => 15,
                CURLOPT_TIMEOUT         => 30,
                CURLOPT_USERAGENT       => self::USER_AGENT,
                CURLOPT_HTTPHEADER      => $requestHeaders,
                CURLOPT_SSL_VERIFYPEER  => true,
                CURLOPT_SSL_VERIFYHOST  => 2,
                CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_MAXFILESIZE     => $maxBytes,
            ]);

            $body = curl_exec($ch);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $effectiveUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
            if (PHP_VERSION_ID < 80500) {
                curl_close($ch);
            }

            if ($body === false || $errno !== 0) {
                throw new \RuntimeException('Could not contact GitHub: ' . ($error !== '' ? $error : 'unknown error'));
            }
            if ($effectiveUrl !== '' && !self::isAllowedRemoteUrl($effectiveUrl)) {
                throw new \RuntimeException('GitHub redirected the request to an unexpected host.');
            }
            if ($status < 200 || $status >= 300) {
                throw new \RuntimeException(self::httpError($status, (string)$body));
            }
            if (strlen((string)$body) > $maxBytes) {
                throw new \RuntimeException('The GitHub response is too large.');
            }

            return (string)$body;
        }

        if (!self::urlFopenEnabled()) {
            throw new \RuntimeException('Neither cURL nor allow_url_fopen is available.');
        }

        $context = stream_context_create([
            'http' => [
                'method'          => 'GET',
                'header'          => implode("\r\n", $requestHeaders) . "\r\n",
                'timeout'         => 30,
                'follow_location' => 1,
                'max_redirects'   => 5,
                'ignore_errors'   => true,
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);

        $body = @file_get_contents($url, false, $context, 0, $maxBytes + 1);
        if (!is_string($body) || $body === '') {
            throw new \RuntimeException('Could not contact GitHub. Check the server network connection.');
        }
        if (strlen($body) > $maxBytes) {
            throw new \RuntimeException('The GitHub response is too large.');
        }

        $status = self::responseStatus($http_response_header ?? []);
        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException(self::httpError($status, $body));
        }

        return $body;
    }

    private static function isAllowedRemoteUrl(string $url): bool
    {
        if (!self::isHttps($url)) {
            return false;
        }

        $host = strtolower((string)parse_url($url, PHP_URL_HOST));

        return in_array($host, self::ALLOWED_HOSTS, true);
    }

    private static function isHttps(string $url): bool
    {
        return strtolower((string)parse_url($url, PHP_URL_SCHEME)) === 'https';
    }

    private static function httpError(int $status, string $body): string
    {
        $message = '';
        $data = json_decode($body, true);
        if (is_array($data) && isset($data['message'])) {
            $message = trim((string)$data['message']);
        }

        if (($status === 403 || $status === 429)
            && ($message === '' || stripos($message, 'rate limit') !== false)) {
            return 'GitHub API rate limit exceeded.';
        }

        return 'GitHub returned HTTP ' . $status . ($message !== '' ? ': ' . $message : '');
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

    private static function githubToken(): string
    {
        foreach (['MODOCMS_GITHUB_TOKEN', 'MODO_GITHUB_TOKEN'] as $name) {
            $value = getenv($name);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        if (class_exists(Config::class)) {
            try {
                $value = Config::getString('update_github_token', '');
                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }
            } catch (\Throwable $e) {
                // A broken configuration file must not hide the catalog.
            }
        }

        return '';
    }

    private static function plainText(string $value): string
    {
        $value = strip_tags($value);
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    private static function limit(string $value, int $length): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $length);
        }

        return substr($value, 0, $length);
    }

    private static function safeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        $host = (string)parse_url($url, PHP_URL_HOST);
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return '';
        }

        return $url;
    }

    private static function date(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2})/', $value, $match)) {
            return $match[1];
        }

        return '';
    }
}
