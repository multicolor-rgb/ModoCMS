<?php
declare(strict_types=1);

namespace Core;

/**
 * Class Security
 * Handles anti-CSRF token generation and validation, input sanitization, and output encoding.
 */
final class Security {
    /** Starts the session on first use (anonymous frontend requests are lazy). */
    private static function ensureSession(): void {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
    }

    /**
     * Generates or retrieves existing session CSRF token.
     */
    public static function generateCsrfToken(): string {
        self::ensureSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['csrf_token'];
    }

    /**
     * Validates incoming token against stored session token using constant-time comparison.
     */
    public static function verifyCsrfToken(?string $token): bool {
        self::ensureSession();
        if (empty($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], (string) $token);
    }

    /**
     * Sanitizes string data for secure HTML output to prevent XSS attacks.
     */
    public static function sanitize(string $data): string {
        return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Emits hardening HTTP security headers when the feature is enabled in
     * Settings. Complements (and mirrors) the static rules in .htaccess so the
     * protection also applies on servers without mod_headers.
     */
    public static function sendHeaders(): void {
        if (headers_sent()) {
            return;
        }
        if (Router::getOption('security_headers_enabled', '1') !== '1') {
            return;
        }

        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Permitted-Cross-Domain-Policies: none');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

        if (Router::getOption('security_csp_enabled', '1') === '1') {
            // Inline handlers are still allowed because the bundled editor and
            // several plugins rely on them. The policy still blocks plugin
            // objects, <base> injection, cross-origin framing and form posts.
            $csp = "default-src 'self' https: data: blob:; "
                . "script-src 'self' 'unsafe-inline' 'unsafe-eval' blob: https:; "
                . "style-src 'self' 'unsafe-inline' https:; "
                . "img-src 'self' data: blob: https:; "
                . "font-src 'self' data: https:; "
                . "connect-src 'self' https:; worker-src 'self' blob:; "
                . "media-src 'self' data: blob: https:; "
                . "frame-src 'self' https:; "
                . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'";
            header('Content-Security-Policy: ' . $csp);
        }

        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    /**
     * Resolves the connecting client IP address. When the direct peer is a
     * configured trusted proxy (modoconfig.php: trusted_proxies), the first
     * non-proxy address from X-Forwarded-For / X-Real-IP is returned instead.
     */
    public static function clientIp(): string {
        $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        $trusted = class_exists(Config::class) ? Config::getList('trusted_proxies') : [];
        if ($remote === '' || $trusted === [] || !self::addressMatchesAny($remote, $trusted)) {
            return $remote !== '' ? $remote : '0.0.0.0';
        }

        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['HTTP_X_REAL_IP'] ?? '');
        if (!is_string($forwarded) || trim($forwarded) === '') {
            return $remote;
        }

        // Walk right-to-left: the right-most entries are added by the closest
        // proxies. The first address that is not itself a trusted proxy is the
        // closest verifiable client.
        $parts = array_map('trim', explode(',', $forwarded));
        for ($i = count($parts) - 1; $i >= 0; $i--) {
            $candidate = $parts[$i];
            if (filter_var($candidate, FILTER_VALIDATE_IP) === false) {
                continue;
            }
            if (self::addressMatchesAny($candidate, $trusted)) {
                continue;
            }
            return $candidate;
        }

        return $remote;
    }

    /** @param array<int,string> $entries */
    private static function addressMatchesAny(string $address, array $entries): bool {
        foreach ($entries as $entry) {
            if (Router::addressMatches($address, $entry)) {
                return true;
            }
        }
        return false;
    }

    /** Whether brute-force protection is switched on in Settings. */
    public static function bruteForceEnabled(): bool {
        return Router::getOption('security_brute_force_enabled', '1') === '1';
    }

    /** Failed attempts allowed for a single account from one IP. */
    public static function bruteForceMax(): int {
        return max(1, (int)Router::getOption('security_brute_force_max', '5'));
    }

    /** Failed attempts allowed from one IP across every account. */
    public static function bruteForceIpMax(): int {
        return max(1, (int)Router::getOption('security_brute_force_ip_max', '30'));
    }

    /** Detection window in minutes. */
    public static function bruteForceWindow(): int {
        return max(1, (int)Router::getOption('security_brute_force_window', '15'));
    }

    /**
     * Trusted IP entries that bypass brute-force protection. Entries may be a
     * single address, an address prefix (203.0.113.) or a CIDR range.
     *
     * @return array<int,string>
     */
    public static function ipExceptions(): array {
        $raw = Router::getOption('security_brute_force_exceptions', '');
        if (trim($raw) === '') {
            return [];
        }

        $tokens = preg_split('/[\s,;]+/', $raw) ?: [];
        $entries = [];
        foreach ($tokens as $token) {
            $entry = self::normalizeIpEntry($token);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return array_values(array_unique($entries));
    }

    /** Whether the IP is covered by the brute-force exception list. */
    public static function ipIsExempt(string $ip): bool {
        return self::addressMatchesAny($ip, self::ipExceptions());
    }

    /**
     * Validates a single exception entry: IP, CIDR range or address prefix.
     */
    public static function normalizeIpEntry(string $entry): ?string {
        $entry = trim($entry);
        if ($entry === '') {
            return null;
        }

        if (filter_var($entry, FILTER_VALIDATE_IP) !== false) {
            return $entry;
        }

        if (preg_match('#^([^/]+)/([0-9]{1,3})$#', $entry, $matches) === 1) {
            $bits = (int)$matches[2];
            $address = $matches[1];
            $packed = @inet_pton($address);
            if ($packed === false || $bits < 0 || $bits > strlen($packed) * 8) {
                return null;
            }
            return $address . '/' . $bits;
        }

        // An IPv4 address prefix must end with a dot (203., 203.0. or 203.0.113.).
        if (str_ends_with($entry, '.')) {
            $octets = explode('.', rtrim($entry, '.'));
            if (count($octets) >= 1 && count($octets) <= 3) {
                foreach ($octets as $octet) {
                    if ($octet === '' || !ctype_digit($octet) || (int)$octet > 255) {
                        return null;
                    }
                }
                return $entry;
            }
        }

        return null;
    }

    /** Normalises a free-form list of exception entries for storage. */
    public static function normalizeIpList(string $raw): string {
        $tokens = preg_split('/[\s,;]+/', $raw) ?: [];
        $entries = [];
        foreach ($tokens as $token) {
            $entry = self::normalizeIpEntry($token);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }
        return implode(', ', array_values(array_unique($entries)));
    }

    /** Adds an IP entry to the exception list (idempotent). */
    public static function addIpException(string $entry): bool {
        $entry = self::normalizeIpEntry($entry);
        if ($entry === null) {
            return false;
        }

        $entries = self::ipExceptions();
        if (in_array($entry, $entries, true)) {
            return true;
        }
        // An exact IP already covered by a configured range needs no new entry.
        if (filter_var($entry, FILTER_VALIDATE_IP) !== false && self::addressMatchesAny($entry, $entries)) {
            return true;
        }
        $entries[] = $entry;
        return self::saveOption('security_brute_force_exceptions', implode(', ', array_unique($entries)));
    }

    /** Removes an IP entry from the exception list. */
    public static function removeIpException(string $entry): bool {
        $entry = self::normalizeIpEntry($entry);
        if ($entry === null) {
            return false;
        }

        $entries = array_values(array_filter(
            self::ipExceptions(),
            static fn(string $existing): bool => $existing !== $entry
        ));

        return self::saveOption('security_brute_force_exceptions', implode(', ', $entries));
    }

    /**
     * Whether the IP has exceeded the allowed number of failed logins.
     *
     * The per-account limit only affects the given subject (username), so
     * several typos by one user no longer lock every other account behind the
     * same NAT/proxy. The global per-IP limit stays as a safety net for
     * password spraying across many accounts.
     */
    public static function tooManyAttempts(string $ip, string $subject = ''): bool {
        if (!self::bruteForceEnabled() || self::ipIsExempt($ip)) {
            return false;
        }

        $window = self::bruteForceWindow();
        $windowSql = '-' . $window . ' minutes';

        try {
            $db = Database::getConnection();

            $stmt = $db->prepare("
                SELECT COUNT(*) FROM login_attempts
                WHERE ip_address = :ip
                  AND outcome = 'failed'
                  AND resolved_at IS NULL
                  AND attempted_at >= datetime('now', :win)
            ");
            $stmt->execute([':ip' => $ip, ':win' => $windowSql]);
            if ((int)$stmt->fetchColumn() >= self::bruteForceIpMax()) {
                return true;
            }

            if ($subject !== '') {
                $stmt = $db->prepare("
                    SELECT COUNT(*) FROM login_attempts
                    WHERE ip_address = :ip
                      AND username = :subject
                      AND outcome = 'failed'
                      AND resolved_at IS NULL
                      AND attempted_at >= datetime('now', :win)
                ");
                $stmt->execute([':ip' => $ip, ':subject' => $subject, ':win' => $windowSql]);
                if ((int)$stmt->fetchColumn() >= self::bruteForceMax()) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            // Never lock the site out because of a transient database error.
            return false;
        }

        return false;
    }

    /** Seconds until the current throttle window is expected to expire. */
    public static function retryAfter(string $ip): int {
        return self::bruteForceWindow() * 60;
    }

    /**
     * Records a failed login attempt for the given IP and account.
     */
    public static function recordFailedAttempt(string $ip, string $subject = '', string $userAgent = ''): void {
        try {
            Database::getConnection()
                ->prepare("
                    INSERT INTO login_attempts (ip_address, username, user_agent, outcome)
                    VALUES (:ip, :username, :user_agent, 'failed')
                ")
                ->execute([
                    ':ip'         => $ip,
                    ':username'   => $subject !== '' ? substr($subject, 0, 190) : null,
                    ':user_agent' => $userAgent !== '' ? substr($userAgent, 0, 255) : null,
                ]);
        } catch (\Throwable $e) {
            // Never block authentication on audit-log failure.
        }
    }

    /**
     * Marks failed attempts as resolved so they stop counting towards the
     * limit, while keeping the history visible in the security log. When
     * $subject is null every active attempt for the IP is cleared.
     *
     * @return int Number of resolved rows.
     */
    public static function clearAttempts(string $ip, ?string $subject = null): int {
        try {
            $sql = "UPDATE login_attempts
                    SET resolved_at = CURRENT_TIMESTAMP
                    WHERE ip_address = :ip
                      AND outcome = 'failed'
                      AND resolved_at IS NULL";
            $params = [':ip' => $ip];

            if ($subject !== null) {
                $sql .= " AND username = :subject";
                $params[':subject'] = $subject;
            }

            $stmt = Database::getConnection()->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Recent sign-in attempts for the security log, newest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function recentAttempts(int $limit = 100, ?string $ipFilter = null): array {
        try {
            $limit = max(1, min(500, $limit));
            $sql = "
                SELECT la.*,
                       CASE
                           WHEN la.resolved_at IS NOT NULL THEN 'resolved'
                           WHEN la.outcome = 'failed' AND la.attempted_at >= datetime('now', :win) THEN 'active'
                           ELSE 'expired'
                       END AS status
                FROM login_attempts la
            ";
            $params = [':win' => '-' . self::bruteForceWindow() . ' minutes'];

            if ($ipFilter !== null && trim($ipFilter) !== '') {
                $sql .= " WHERE la.ip_address = :ip";
                $params[':ip'] = trim($ipFilter);
            }

            $sql .= " ORDER BY la.attempted_at DESC, la.id DESC LIMIT :limit";
            $stmt = Database::getConnection()->prepare($sql);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value, \PDO::PARAM_STR);
            }
            $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
            $stmt->execute();

            return $stmt->fetchAll() ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Number of failed sign-ins recorded in the last N hours. */
    public static function countFailedAttempts(int $hours = 24): int {
        try {
            $hours = max(1, $hours);
            $stmt = Database::getConnection()->prepare("
                SELECT COUNT(*) FROM login_attempts
                WHERE outcome = 'failed'
                  AND attempted_at >= datetime('now', :win)
            ");
            $stmt->execute([':win' => '-' . $hours . ' hours']);
            return (int)$stmt->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * IP addresses that are currently throttled, with the accounts involved.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function activeBlocks(int $limit = 50): array {
        if (!self::bruteForceEnabled()) {
            return [];
        }

        try {
            $db = Database::getConnection();
            $windowSql = '-' . self::bruteForceWindow() . ' minutes';
            $stmt = $db->prepare("
                SELECT ip_address,
                       COALESCE(username, '') AS username,
                       COUNT(*) AS attempts,
                       MIN(attempted_at) AS first_attempt,
                       MAX(attempted_at) AS last_attempt
                FROM login_attempts
                WHERE outcome = 'failed'
                  AND resolved_at IS NULL
                  AND attempted_at >= datetime('now', :win)
                GROUP BY ip_address, COALESCE(username, '')
                ORDER BY last_attempt DESC
            ");
            $stmt->execute([':win' => $windowSql]);
            $rows = $stmt->fetchAll() ?: [];
        } catch (\Throwable $e) {
            return [];
        }

        $max = self::bruteForceMax();
        $ipMax = self::bruteForceIpMax();
        $exempt = self::ipExceptions();
        $blocks = [];

        foreach ($rows as $row) {
            $ip = (string)$row['ip_address'];
            if (!isset($blocks[$ip])) {
                $blocks[$ip] = [
                    'ip_address'     => $ip,
                    'attempts'       => 0,
                    'first_attempt'  => (string)$row['first_attempt'],
                    'last_attempt'   => (string)$row['last_attempt'],
                    'subjects'       => [],
                    'global_blocked' => false,
                ];
            }

            $attempts = (int)$row['attempts'];
            $subject = (string)$row['username'];
            $blocks[$ip]['attempts'] += $attempts;
            if (strtotime((string)$row['first_attempt']) < strtotime($blocks[$ip]['first_attempt'])) {
                $blocks[$ip]['first_attempt'] = (string)$row['first_attempt'];
            }
            if (strtotime((string)$row['last_attempt']) > strtotime($blocks[$ip]['last_attempt'])) {
                $blocks[$ip]['last_attempt'] = (string)$row['last_attempt'];
            }
            if ($subject !== '') {
                $blocks[$ip]['subjects'][] = [
                    'username' => $subject,
                    'attempts' => $attempts,
                    'blocked'  => $attempts >= $max,
                ];
            }
        }

        $result = [];
        foreach ($blocks as $block) {
            // Trusted addresses are never actually throttled.
            if ($exempt !== [] && self::addressMatchesAny((string)$block['ip_address'], $exempt)) {
                continue;
            }

            $block['global_blocked'] = $block['attempts'] >= $ipMax;
            $hasLockedSubject = false;
            foreach ($block['subjects'] as $subject) {
                if ($subject['blocked']) {
                    $hasLockedSubject = true;
                    break;
                }
            }
            if (!$block['global_blocked'] && !$hasLockedSubject) {
                continue;
            }

            usort($block['subjects'], static fn(array $a, array $b): int => $b['attempts'] <=> $a['attempts']);
            $result[] = $block;
            if (count($result) >= max(1, $limit)) {
                break;
            }
        }

        return $result;
    }

    /** Resolves every active failed attempt for the IP. */
    public static function unblockIp(string $ip): int {
        return self::clearAttempts($ip, null);
    }

    /** Resolves the active failed attempts for one account at the IP. */
    public static function unblockSubject(string $ip, string $subject): int {
        return self::clearAttempts($ip, $subject);
    }

    /**
     * Fixed-window rate limiter backed by SQLite.
     *
     * @return bool True when the request is still within the limit.
     */
    public static function rateLimit(string $bucket, int $max, int $windowSeconds): bool {
        if ($max < 1 || $windowSeconds < 1) {
            return true;
        }

        try {
            $db = Database::getConnection();
            $key = hash('sha256', $bucket);
            $now = time();
            $reset = $now + $windowSeconds;

            $stmt = $db->prepare("
                INSERT INTO rate_limits (bucket, hits, reset_at) VALUES (:bucket, 1, :reset)
                ON CONFLICT(bucket) DO UPDATE SET
                    hits = CASE WHEN rate_limits.reset_at <= :now THEN 1 ELSE rate_limits.hits + 1 END,
                    reset_at = CASE WHEN rate_limits.reset_at <= :now THEN :reset2 ELSE rate_limits.reset_at END
            ");
            $stmt->execute([
                ':bucket' => $key,
                ':reset'  => $reset,
                ':now'    => $now,
                ':reset2' => $reset,
            ]);

            $check = $db->prepare("SELECT hits FROM rate_limits WHERE bucket = :bucket LIMIT 1");
            $check->execute([':bucket' => $key]);

            return (int)$check->fetchColumn() <= $max;
        } catch (\Throwable $e) {
            // Never make the site unavailable because of the limiter.
            return true;
        }
    }

    /** Removes expired rate-limit rows and old authentication audit entries. */
    public static function prune(): void {
        try {
            $db = Database::getConnection();

            $loginDays = max(1, (int)Router::getOption('login_attempts_retention_days', '30'));
            $db->prepare("DELETE FROM login_attempts WHERE attempted_at < datetime('now', :window)")
                ->execute([':window' => '-' . $loginDays . ' days']);

            $db->prepare("DELETE FROM rate_limits WHERE reset_at < :cutoff")
                ->execute([':cutoff' => time() - 86400]);
        } catch (\Throwable $e) {
            // Housekeeping is best-effort.
        }

        if (class_exists(Audit::class)) {
            Audit::prune((int)Router::getOption('audit_retention_days', '365'));
        }
    }

    /** Persists a single settings row (used by the exception list actions). */
    private static function saveOption(string $key, string $value): bool {
        try {
            Database::getConnection()
                ->prepare("
                    INSERT INTO settings (key, value) VALUES (:k, :v)
                    ON CONFLICT(key) DO UPDATE SET value = :v
                ")
                ->execute([':k' => $key, ':v' => $value]);
            Router::clearOptionCache();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
