<?php
declare(strict_types=1);

namespace Core;

/**
 * Class Auth
 * Manages user authentication, session security, and Role-Based Access Control (RBAC).
 */
final class Auth {
    /**
     * Admin panel sections that can be hidden for a single user.
     * Key => sidebar label key and the page/endpoint files guarded by it.
     * The dashboard is always visible because it is the login landing page.
     */
    private const HIDEABLE_SECTIONS = [
        'content' => ['label' => 'Content', 'pages' => ['pages.php', 'page-edit.php', 'reorder.php', 'revisions.php']],
        'categories' => ['label' => 'Categories', 'pages' => ['categories.php']],
        'page_types' => ['label' => 'Page Types', 'pages' => ['page-types.php']],
        'media' => ['label' => 'Media', 'pages' => ['media.php', 'media-save.php', 'media-transform.php']],
        'navigation' => ['label' => 'Navigation', 'pages' => ['menus.php']],
        'snippets' => ['label' => 'Snippets', 'pages' => ['snippets.php']],
        'theme_editor' => ['label' => 'Theme Editor', 'pages' => ['theme-edit.php']],
        'customizer' => ['label' => 'Customizer', 'pages' => ['customize.php', 'customize-api.php']],
        'plugins' => ['label' => 'Plugins', 'pages' => ['plugins.php']],
        'users' => ['label' => 'Users', 'pages' => ['users.php']],
        'security' => ['label' => 'Security', 'pages' => ['security.php']],
        'languages' => ['label' => 'Languages', 'pages' => ['languages.php']],
        'backups' => ['label' => 'Backups', 'pages' => ['backup.php']],
        'settings' => ['label' => 'Settings', 'pages' => ['settings.php']],
    ];

    /**
     * Dashboard widgets that each user can show, hide and reorder.
     * Key => label translation key.
     */
    private const DASHBOARD_WIDGETS = [
        'site_health' => 'Site Health',
        'metrics' => 'Statistics',
        'traffic' => 'Traffic Analytics',
        'recent' => 'Recently Updated',
        'quick_draft' => 'Quick Draft',
        'environment' => 'Environment',
    ];

    /**
     * Admin navigation items that each user can regroup or hide.
     * Dashboard stays outside this list: it is always visible.
     */
    private const NAV_ITEMS = [
        'content' => ['label' => 'Content', 'group' => 'content'],
        'categories' => ['label' => 'Categories', 'group' => 'content'],
        'page_types' => ['label' => 'Page Types', 'group' => 'content'],
        'media' => ['label' => 'Media', 'group' => 'content'],
        'navigation' => ['label' => 'Navigation', 'group' => 'design'],
        'snippets' => ['label' => 'Snippets', 'group' => 'design'],
        'theme_editor' => ['label' => 'Theme Editor', 'group' => 'design'],
        'customizer' => ['label' => 'Customizer', 'group' => 'design'],
        'plugins' => ['label' => 'Plugins', 'group' => 'system'],
        'users' => ['label' => 'Users', 'group' => 'system'],
        'security' => ['label' => 'Security', 'group' => 'system'],
        'languages' => ['label' => 'Languages', 'group' => 'system'],
        'backups' => ['label' => 'Backups', 'group' => 'system'],
        'settings' => ['label' => 'Settings', 'group' => 'system'],
    ];

    private const NAV_GROUPS = ['top', 'content', 'design', 'system', 'more'];

    private const NAV_PRESETS = ['grouped', 'flat', 'compact', 'minimal'];

    /**
     * Capability matrix mapping roles to authorized operations.
     */
    private static array $roleCapabilities = [
        'admin' => [
            'manage_settings',
            'manage_plugins',
            'manage_users',
            'manage_pages',
            'manage_media',
            'manage_taxonomies',
            'view_revisions',
            'create_pages',
            'edit_own_pages',
            'delete_pages',
            'edit_others_pages',
            'publish_pages',
            'unfiltered_html'
        ],
        'editor' => [
            'manage_pages',
            'manage_media',
            'manage_taxonomies',
            'view_revisions',
            'create_pages',
            'edit_own_pages',
            'delete_pages',
            'edit_others_pages',
            'publish_pages',
            'unfiltered_html'
        ],
        'author' => [
            'manage_pages',
            'manage_media',
            'view_revisions',
            'create_pages',
            'edit_own_pages'
        ]
    ];

    /**
     * Verifies login credentials (username or email) and regenerates session ID to prevent Session Fixation.
     *
     * @return string 'ok' on full success, 'totp' when a second factor is required,
     *                'locked' when the IP is temporarily throttled, 'fail' otherwise.
     */
    public static function login(string $identifier, string $password): string {
        $ip = Security::clientIp();
        $identifier = trim($identifier);

        $db = Database::getConnection();

        $stmt = $db->prepare("
            SELECT id, username, password_hash, email, role, admin_lang, admin_theme, admin_color_scheme, admin_nav_layout, admin_editor, admin_editor_layout, dashboard_prefs, admin_nav_prefs, totp_secret, totp_enabled, hidden_sections
            FROM users
            WHERE username = :id OR email = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $identifier]);
        $user = $stmt->fetch();

        // Throttle per account (not per IP alone) plus a higher global IP cap.
        // A few typos by one user must not lock every account behind the same
        // NAT or reverse proxy.
        $subject = $user ? (string)$user['username'] : $identifier;

        if (Security::tooManyAttempts($ip, $subject)) {
            // Do not record blocked requests here: the failures that caused the
            // block are already in login_attempts, and writing a row for every
            // blocked retry would let an attacker bloat the database.
            return 'locked';
        }

        if ($user && password_verify($password, $user['password_hash'])) {
            // Only this account's failed attempts are resolved; history stays.
            Security::clearAttempts($ip, $subject);

            // Opportunistically upgrade legacy hashes (cost, algorithm).
            if (password_needs_rehash((string)$user['password_hash'], PASSWORD_DEFAULT)) {
                try {
                    $db->prepare("UPDATE users SET password_hash = :hash WHERE id = :id")
                        ->execute([
                            ':hash' => password_hash($password, PASSWORD_DEFAULT),
                            ':id'   => (int)$user['id'],
                        ]);
                } catch (\Throwable $e) {
                    // A failed rehash must not block a valid login.
                }
            }

            // Second factor required: park a short-lived pending state.
            if ((int)($user['totp_enabled'] ?? 0) === 1 && !empty($user['totp_secret'])) {
                $_SESSION['pending_2fa_user_id'] = (int)$user['id'];
                $_SESSION['pending_2fa_started'] = time();
                $_SESSION['totp_attempts'] = 0;
                return 'totp';
            }

            self::establishSession($user);
            if (class_exists(Audit::class)) {
                Audit::log('auth.login', 'user:' . (int)$user['id']);
            }
            return 'ok';
        }

        Security::recordFailedAttempt($ip, $subject, (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if (class_exists(Audit::class)) {
            Audit::log('auth.login.failed', substr($identifier, 0, 120), [
                'user_agent' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            ]);
        }
        return 'fail';
    }

    /**
     * Establishes the authenticated session (shared by direct and 2FA logins).
     */
    private static function establishSession(array $user): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        self::$sessionValid = null;
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user_name'] = $user['username'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_admin_lang'] = $user['admin_lang'] ?? 'en';
        $_SESSION['user_admin_theme'] = self::normalizeAdminTheme((string)($user['admin_theme'] ?? 'auto'));
                    $_SESSION['user_admin_color_scheme'] = self::normalizeAdminColorScheme((string) ($user['admin_color_scheme'] ?? 'default'));
            $_SESSION['user_admin_nav_layout'] = self::normalizeAdminNavLayout((string) ($user['admin_nav_layout'] ?? 'vertical'));
            $_SESSION['user_admin_editor'] = self::normalizeEditorEngineOverride((string) ($user['admin_editor'] ?? ''));
            $_SESSION['user_admin_editor_layout'] = self::normalizeEditorLayout((string) ($user['admin_editor_layout'] ?? 'side'));
            $_SESSION['user_dashboard_prefs'] = self::decodeDashboardPrefs(isset($user['dashboard_prefs']) ? (string) $user['dashboard_prefs'] : null);
        $_SESSION['user_nav_prefs'] = self::decodeNavPrefs(isset($user['admin_nav_prefs']) ? (string) $user['admin_nav_prefs'] : null);
        $_SESSION['user_hidden_sections'] = self::decodeHiddenSections(isset($user['hidden_sections']) ? (string) $user['hidden_sections'] : null);
        $_SESSION['auth_time'] = time();
        $_SESSION['last_activity'] = time();

        // A token issued before authentication must not survive it.
        unset($_SESSION['csrf_token'], $_SESSION['totp_attempts'], $_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_started']);
    }

    /**
     * Returns the id of the user currently awaiting a 2FA code, or 0 when none
     * (the pending state expires after 5 minutes to limit brute-forcing codes).
     */
    public static function pendingTotpUserId(): int {
        $id = (int)($_SESSION['pending_2fa_user_id'] ?? 0);
        if ($id <= 0) {
            return 0;
        }
        if (time() - (int)($_SESSION['pending_2fa_started'] ?? 0) > 300) {
            unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_started']);
            return 0;
        }
        return $id;
    }

    /**
     * Validates a TOTP code against the pending user and, on success, completes
     * the login (regenerating the session id).
     */
    public static function verifyTotp(string $code): bool {
        $id = self::pendingTotpUserId();
        if ($id <= 0) {
            return false;
        }

        // Five wrong codes within a pending login lock the second factor for
        // five minutes; the IP bucket additionally stops scripted guessing.
        $attempts = (int)($_SESSION['totp_attempts'] ?? 0);
        if ($attempts >= 5) {
            return false;
        }
        if (!Security::rateLimit('totp:' . Security::clientIp(), 10, 300)) {
            return false;
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, username, email, role, admin_lang, admin_theme, admin_color_scheme, admin_nav_layout, admin_editor, admin_editor_layout, dashboard_prefs, admin_nav_prefs, totp_secret, hidden_sections FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $user = $stmt->fetch();

        if (!$user || empty($user['totp_secret']) || !Totp::verify((string)$user['totp_secret'], $code)) {
            $_SESSION['totp_attempts'] = $attempts + 1;
            return false;
        }

        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_started']);
        self::establishSession($user);
        return true;
    }

    /** Last positive session validation, avoids repeated queries per request. */
    private static ?bool $sessionValid = null;

    public static function check(): bool {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }

        if (self::$sessionValid !== null) {
            return self::$sessionValid;
        }

        $now = time();
        $idleMinutes = (int)Router::getOption('session_idle_timeout', '180');
        $lastActivity = (int)($_SESSION['last_activity'] ?? 0);
        if ($idleMinutes > 0 && $lastActivity > 0 && ($now - $lastActivity) > ($idleMinutes * 60)) {
            self::logout();
            self::$sessionValid = false;
            return false;
        }
        $_SESSION['last_activity'] = $now;

        // Always resolve the account from the database. A session must stop
        // working as soon as the account is deleted or demoted, and the role
        // kept in $_SESSION cannot be trusted for access control.
        try {
            $stmt = Database::getConnection()->prepare(
                "SELECT id, role, password_changed_at, admin_lang, admin_theme, admin_color_scheme, admin_nav_layout, admin_editor, admin_editor_layout, dashboard_prefs, admin_nav_prefs, hidden_sections
                 FROM users WHERE id = :id LIMIT 1"
            );
            $stmt->execute([':id' => self::id()]);
            $user = $stmt->fetch();

            if (!$user) {
                self::logout();
                return false;
            }

            $_SESSION['user_role'] = (string) $user['role'];
            $_SESSION['user_admin_lang'] = (string) ($user['admin_lang'] ?? 'en');
            $_SESSION['user_admin_theme'] = self::normalizeAdminTheme((string) ($user['admin_theme'] ?? 'auto'));
            $_SESSION['user_admin_color_scheme'] = self::normalizeAdminColorScheme((string) ($user['admin_color_scheme'] ?? 'default'));
            $_SESSION['user_admin_nav_layout'] = self::normalizeAdminNavLayout((string) ($user['admin_nav_layout'] ?? 'vertical'));
            $_SESSION['user_admin_editor'] = self::normalizeEditorEngineOverride((string) ($user['admin_editor'] ?? ''));
            $_SESSION['user_admin_editor_layout'] = self::normalizeEditorLayout((string) ($user['admin_editor_layout'] ?? 'side'));
            $_SESSION['user_dashboard_prefs'] = self::decodeDashboardPrefs(isset($user['dashboard_prefs']) ? (string) $user['dashboard_prefs'] : null);
            $_SESSION['user_nav_prefs'] = self::decodeNavPrefs(isset($user['admin_nav_prefs']) ? (string) $user['admin_nav_prefs'] : null);
            $_SESSION['user_hidden_sections'] = self::decodeHiddenSections(isset($user['hidden_sections']) ? (string) $user['hidden_sections'] : null);

            // Password changes invalidate every session started before the change.
            $changedAt = $user['password_changed_at'] ?? null;
            $authTime = (int)($_SESSION['auth_time'] ?? 0);
            if (is_string($changedAt) && $changedAt !== '' && strtotime($changedAt) > $authTime) {
                self::logout();
                return false;
            }
        } catch (\Throwable $e) {
            // Never lock an administrator out because of a transient query error.
            Logger::exception($e, 'Session account check failed');
        }

        self::$sessionValid = true;
        return true;
    }

    public static function id(): int {
        return (int)($_SESSION['user_id'] ?? 0);
    }

    public static function role(): string {
        return (string)($_SESSION['user_role'] ?? 'guest');
    }

    public static function adminLang(): string {
        return (string)($_SESSION['user_admin_lang'] ?? 'en');
    }

    /** Admin panel colour mode: auto, light or dark. */
    public static function adminTheme(): string {
        return self::normalizeAdminTheme((string)($_SESSION['user_admin_theme'] ?? 'auto'));
    }

    /** Persists the admin theme for the current user and updates the session. */
    public static function setAdminTheme(string $theme): bool {
        $theme = self::normalizeAdminTheme($theme);
        if (!self::check()) {
            return false;
        }

        try {
            Database::getConnection()
                ->prepare("UPDATE users SET admin_theme = :theme WHERE id = :id")
                ->execute([':theme' => $theme, ':id' => self::id()]);
            $_SESSION['user_admin_theme'] = $theme;
            if ($theme === 'auto') {
                $_SESSION['admin_theme_reset'] = 1;
            }
            return true;
        } catch (\Throwable $e) {
            Logger::exception($e, 'Could not save the admin theme');
            return false;
        }
    }

    private static function normalizeAdminTheme(string $theme): string {
        return in_array($theme, ['auto', 'light', 'dark'], true) ? $theme : 'auto';
    }

    /** Admin panel colour scheme: default, wordpress, grav or bludit. */
    public static function adminColorScheme(): string
    {
        return self::normalizeAdminColorScheme((string)($_SESSION['user_admin_color_scheme'] ?? 'default'));
    }

    /** @return list<string> */
    public static function adminColorSchemeNames(): array
    {
        return ['default', 'wordpress', 'grav', 'bludit'];
    }

    private static function normalizeAdminColorScheme(string $scheme): string
    {
        return in_array($scheme, self::adminColorSchemeNames(), true) ? $scheme : 'default';
    }

    /** Persists the admin colour scheme for the current user and updates the session. */
    public static function setAdminColorScheme(string $scheme): bool
    {
        $scheme = self::normalizeAdminColorScheme($scheme);
        if (!self::check()) {
            return false;
        }
        try {
            Database::getConnection()
                ->prepare("UPDATE users SET admin_color_scheme = :scheme WHERE id = :id")
                ->execute([':scheme' => $scheme, ':id' => self::id()]);
            $_SESSION['user_admin_color_scheme'] = $scheme;
            return true;
        } catch (\Throwable $e) {
            Logger::exception($e, 'Could not save the admin colour scheme');
            return false;
        }
    }

    /**
     * Content editor engines available for pages and snippets.
     * Each engine works on HTML, so switching never converts stored content.
     */
    public static function editorEngineNames(): array
    {
        return ['tinymce', 'tiptap', 'quill', 'html'];
    }

    private static function normalizeEditorEngine(string $engine, string $fallback = 'tinymce'): string
    {
        return in_array($engine, self::editorEngineNames(), true) ? $engine : $fallback;
    }

    /** Per-user editor override: '' (use site default), tinymce, tiptap, quill or html. */
    private static function normalizeEditorEngineOverride(string $engine): string
    {
        return $engine === '' ? '' : self::normalizeEditorEngine($engine, '');
    }

    /** Per-user editor override saved in the profile ('' = follow site settings). */
    public static function editorEngineOverride(): string
    {
        return self::normalizeEditorEngineOverride((string)($_SESSION['user_admin_editor'] ?? ''));
    }

    /** Effective content editor: the global choice in Settings -> Content. */
    public static function editorEngine(): string
    {
        return self::normalizeEditorEngine((string)Router::getOption('editor_engine', 'tinymce'));
    }

    /** Admin panel navigation layout: vertical (sidebar) or horizontal (top bar). */
    public static function adminNavLayout(): string {
        return self::normalizeAdminNavLayout((string)($_SESSION['user_admin_nav_layout'] ?? 'vertical'));
    }

    /** Persists the admin navigation layout for the current user and updates the session. */
    public static function setAdminNavLayout(string $layout): bool {
        $layout = self::normalizeAdminNavLayout($layout);
        if (!self::check()) {
            return false;
        }

        try {
            Database::getConnection()
                ->prepare("UPDATE users SET admin_nav_layout = :layout WHERE id = :id")
                ->execute([':layout' => $layout, ':id' => self::id()]);
            $_SESSION['user_admin_nav_layout'] = $layout;
            return true;
        } catch (\Throwable $e) {
            Logger::exception($e, 'Could not save the admin navigation layout');
            return false;
        }
    }

        private static function normalizeAdminNavLayout(string $layout): string {
        return in_array($layout, ['vertical', 'horizontal'], true) ? $layout : 'vertical';
    }

    /** Document edit layout: sidebar on the side ('side') or below the editor ('below'). */
    private static function normalizeEditorLayout(string $layout): string {
        return in_array($layout, ['side', 'below'], true) ? $layout : 'side';
    }

    /** Document edit layout for the current user. */
    public static function editorLayout(): string {
        return self::normalizeEditorLayout((string) ($_SESSION['user_admin_editor_layout'] ?? 'side'));
    }

    /** Persists the document edit layout for the current user and updates the session. */
    public static function setEditorLayout(string $layout): bool {
        $layout = self::normalizeEditorLayout($layout);
        if (!self::check()) {
            return false;
        }

        try {
            Database::getConnection()
                ->prepare("UPDATE users SET admin_editor_layout = :layout WHERE id = :id")
                ->execute([':layout' => $layout, ':id' => self::id()]);
            $_SESSION['user_admin_editor_layout'] = $layout;
            return true;
        } catch (\Throwable $e) {
            Logger::exception($e, 'Could not save the editor layout');
            return false;
        }
    }

    /**
     * Dashboard widget keys => translated labels.
     *
     * @return array<string,string>
     */
    public static function dashboardWidgets(): array
    {
        $widgets = [];
        foreach (self::DASHBOARD_WIDGETS as $key => $label) {
            $widgets[$key] = __($label);
        }
        return $widgets;
    }

    /**
     * Built-in dashboard preferences used when no admin default is set.
     *
     * @return array{columns:int,order:list<string>,hidden:list<string>,full:list<string>}
     */
    public static function builtinDashboardPrefs(): array
    {
        return [
            'columns' => 2,
            'order' => array_keys(self::DASHBOARD_WIDGETS),
            'hidden' => [],
            'full' => ['site_health', 'metrics'],
        ];
    }

    /**
     * Start layout for new accounts: the admin default when set, else built-in.
     *
     * @return array{columns:int,order:list<string>,hidden:list<string>,full:list<string>}
     */
    public static function defaultDashboardPrefs(): array
    {
        $raw = Router::getOption('dashboard_default_prefs', '');
        if (trim($raw) === '') {
            return self::builtinDashboardPrefs();
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::builtinDashboardPrefs();
        }
        return self::normalizeDashboardPrefs($decoded);
    }

    /**
     * Stores the start layout used for new accounts.
     *
     * @param array<string,mixed> $prefs
     */
    public static function setDashboardDefaults(array $prefs): bool
    {
        $prefs = self::normalizeDashboardPrefs($prefs);
        try {
            Database::getConnection()
                ->prepare("INSERT INTO settings (key, value) VALUES ('dashboard_default_prefs', :v) ON CONFLICT(key) DO UPDATE SET value = :v")
                ->execute([':v' => json_encode($prefs)]);
            Router::clearOptionCache();
            return true;
        } catch (\Throwable $e) {
            Logger::exception($e, 'Could not save the dashboard defaults');
            return false;
        }
    }

    /**
     * Normalises dashboard preferences: valid keys only, missing keys appended,
     * duplicate order entries removed and column count clamped to 1..4.
     *
     * @param array<string,mixed> $raw
     * @return array{columns:int,order:list<string>,hidden:list<string>,full:list<string>}
     */
    public static function normalizeDashboardPrefs(array $raw): array
    {
        $valid = array_keys(self::DASHBOARD_WIDGETS);
        $columnOptions = [1, 2, 3, 4];
        $columns = isset($raw['columns']) && is_numeric($raw['columns']) ? (int) $raw['columns'] : 2;
        if (!in_array($columns, $columnOptions, true)) {
            $columns = 2;
        }

        $order = [];
        if (isset($raw['order']) && is_array($raw['order'])) {
            foreach ($raw['order'] as $key) {
                if (is_string($key) && in_array($key, $valid, true) && !in_array($key, $order, true)) {
                    $order[] = $key;
                }
            }
        }
        foreach ($valid as $key) {
            if (!in_array($key, $order, true)) {
                $order[] = $key;
            }
        }

        $hidden = [];
        if (isset($raw['hidden']) && is_array($raw['hidden'])) {
            foreach ($raw['hidden'] as $key) {
                if (is_string($key) && in_array($key, $valid, true) && !in_array($key, $hidden, true)) {
                    $hidden[] = $key;
                }
            }
        }

        $full = [];
        if (isset($raw['full']) && is_array($raw['full'])) {
            foreach ($raw['full'] as $key) {
                if (is_string($key) && in_array($key, $valid, true) && !in_array($key, $full, true)) {
                    $full[] = $key;
                }
            }
        }

        return ['columns' => $columns, 'order' => $order, 'hidden' => $hidden, 'full' => $full];
    }

    /**
     * Builds dashboard preferences from a POST payload (form or AJAX).
     *
     * @param array<string,mixed> $post
     * @param array{columns:int,order:list<string>,hidden:list<string>,full:list<string>} $fallback
     * @return array{columns:int,order:list<string>,hidden:list<string>,full:list<string>}
     */
    public static function dashboardPrefsFromPost(array $post, array $fallback): array
    {
        $allKeys = array_keys(self::DASHBOARD_WIDGETS);
        $shown = isset($post['dashboard_show']) && is_array($post['dashboard_show']) ? array_map('strval', $post['dashboard_show']) : [];
        $full = isset($post['dashboard_full']) && is_array($post['dashboard_full']) ? array_map('strval', $post['dashboard_full']) : [];
        $orderRaw = trim((string) ($post['dashboard_order'] ?? ''));
        $order = $orderRaw !== '' ? array_map('trim', explode(',', $orderRaw)) : $fallback['order'];

        return self::normalizeDashboardPrefs([
            'columns' => (int) ($post['dashboard_columns'] ?? $fallback['columns']),
            'order' => $order,
            'hidden' => array_values(array_diff($allKeys, $shown)),
            'full' => $full,
        ]);
    }

    /**
     * @return array{columns:int,order:list<string>,hidden:list<string>,full:list<string>}
     */
    public static function decodeDashboardPrefs(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return self::defaultDashboardPrefs();
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::defaultDashboardPrefs();
        }
        return self::normalizeDashboardPrefs($decoded);
    }

    /**
     * Dashboard preferences for the current user.
     *
     * @return array{columns:int,order:list<string>,hidden:list<string>}
     */
    public static function dashboardPrefs(): array
    {
        $prefs = $_SESSION['user_dashboard_prefs'] ?? null;
        return is_array($prefs) ? self::normalizeDashboardPrefs($prefs) : self::defaultDashboardPrefs();
    }

    /**
     * Persists dashboard preferences for the current user.
     *
     * @param array<string,mixed> $prefs
     */
    public static function saveDashboardPrefs(array $prefs): bool
    {
        if (!self::check()) {
            return false;
        }
        $prefs = self::normalizeDashboardPrefs($prefs);

        try {
            Database::getConnection()
                ->prepare("UPDATE users SET dashboard_prefs = :prefs WHERE id = :id")
                ->execute([':prefs' => json_encode($prefs), ':id' => self::id()]);
            $_SESSION['user_dashboard_prefs'] = $prefs;
            return true;
        } catch (\Throwable $e) {
            Logger::exception($e, 'Could not save the dashboard preferences');
            return false;
        }
    }

    /**
     * Definition of the configurable admin navigation items.
     *
     * @return array<string,array{label:string,group:string}>
     */
    public static function navItemDefinitions(): array
    {
        return self::NAV_ITEMS;
    }

    /**
     * Items the current user can actually see, taking capabilities and
     * administrator-hidden sections into account.
     *
     * @return array<string,array{label:string,group:string}>
     */
    public static function availableNavItems(): array
    {
        $items = ['dashboard' => ['label' => __('Dashboard'), 'group' => 'top']];
        foreach (self::NAV_ITEMS as $key => $definition) {
            if (self::canSeeNavItem($key)) {
                $items[$key] = ['label' => __($definition['label']), 'group' => $definition['group']];
            }
        }
        return $items;
    }

    private static function canSeeNavItem(string $key): bool
    {
        switch ($key) {
            case 'content':
            case 'categories':
            case 'page_types':
                return self::can('manage_pages') && self::canAccessSection($key);
            case 'media':
                return self::canAccessSection('media');
            case 'navigation':
            case 'snippets':
            case 'theme_editor':
            case 'customizer':
            case 'plugins':
            case 'users':
            case 'security':
            case 'languages':
            case 'backups':
            case 'settings':
                return self::can('manage_settings') && self::canAccessSection($key);
        }
        return false;
    }

    /**
     * Built-in navigation presets.
     *
     * @return list<string>
     */
    public static function navPresetNames(): array
    {
        return self::NAV_PRESETS;
    }

    /**
     * Builds a navigation preset layout.
     *
     * @return array{preset:string,dropdowns:bool,hidden:list<string>,groups:array<string,string>}
     */
    public static function navPreset(string $name): array
    {
        if (!in_array($name, self::NAV_PRESETS, true)) {
            $name = 'grouped';
        }
        $defaultGroups = [];
        foreach (array_keys(self::NAV_ITEMS) as $key) {
            $defaultGroups[$key] = self::NAV_ITEMS[$key]['group'];
        }
        $variants = [
            'grouped' => ['dropdowns' => true, 'hidden' => [], 'groups' => $defaultGroups],
            'flat' => ['dropdowns' => false, 'hidden' => [], 'groups' => $defaultGroups],
            'compact' => ['dropdowns' => true, 'hidden' => [], 'groups' => array_fill_keys(array_keys(self::NAV_ITEMS), 'more')],
            'minimal' => [
                'dropdowns' => false,
                'hidden' => ['categories', 'page_types', 'navigation', 'snippets', 'theme_editor', 'customizer', 'plugins', 'security', 'languages', 'backups'],
                'groups' => $defaultGroups,
            ],
        ];
        return self::normalizeNavPrefs($variants[$name] + ['preset' => $name]);
    }

    /**
     * Default navigation preferences (the "grouped" preset).
     *
     * @return array{preset:string,dropdowns:bool,hidden:list<string>,groups:array<string,string>}
     */
    public static function defaultNavPrefs(): array
    {
        return self::navPreset('grouped');
    }

    private static function normalizeNavGroupValue(mixed $value, string $fallback): string
    {
        return is_string($value) && in_array($value, self::NAV_GROUPS, true) ? $value : $fallback;
    }

    /**
     * @param array<string,mixed> $raw
     * @return array{preset:string,dropdowns:bool,hidden:list<string>,groups:array<string,string>}
     */
    public static function normalizeNavPrefs(array $raw): array
    {
        $validKeys = array_keys(self::NAV_ITEMS);
        $dropdowns = array_key_exists('dropdowns', $raw) ? (bool) $raw['dropdowns'] : true;

        $hidden = [];
        if (isset($raw['hidden']) && is_array($raw['hidden'])) {
            foreach ($raw['hidden'] as $key) {
                if (is_string($key) && in_array($key, $validKeys, true) && !in_array($key, $hidden, true)) {
                    $hidden[] = $key;
                }
            }
        }

        $groups = [];
        $rawGroups = isset($raw['groups']) && is_array($raw['groups']) ? $raw['groups'] : [];
        foreach ($validKeys as $key) {
            $default = self::NAV_ITEMS[$key]['group'];
            $groups[$key] = self::normalizeNavGroupValue($rawGroups[$key] ?? $default, $default);
        }

        $preset = isset($raw['preset']) && is_string($raw['preset']) ? $raw['preset'] : 'custom';
        if (!in_array($preset, array_merge(self::NAV_PRESETS, ['custom']), true)) {
            $preset = 'custom';
        }

        $align = isset($raw['align']) && in_array($raw['align'], ['left', 'right'], true) ? $raw['align'] : 'left';

        return ['preset' => $preset, 'dropdowns' => $dropdowns, 'hidden' => $hidden, 'groups' => $groups, 'align' => $align];
    }

    /**
     * @return array{preset:string,dropdowns:bool,hidden:list<string>,groups:array<string,string>}
     */
    public static function decodeNavPrefs(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return self::defaultNavPrefs();
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::defaultNavPrefs();
        }
        return self::normalizeNavPrefs($decoded);
    }

    /**
     * Navigation preferences for the current user.
     *
     * @return array{preset:string,dropdowns:bool,hidden:list<string>,groups:array<string,string>}
     */
    public static function navPrefs(): array
    {
        $prefs = $_SESSION['user_nav_prefs'] ?? null;
        return is_array($prefs) ? self::normalizeNavPrefs($prefs) : self::defaultNavPrefs();
    }

    /**
     * Builds navigation preferences from the profile form. Items that are not
     * available to the user (hidden by an administrator or missing capability)
     * keep their previous settings and stay out of the rendered menu.
     *
     * @param array<string,mixed> $post
     * @param array{preset:string,dropdowns:bool,hidden:list<string>,groups:array<string,string>} $fallback
     * @return array{preset:string,dropdowns:bool,hidden:list<string>,groups:array<string,string>}
     */
    public static function navPrefsFromPost(array $post, array $fallback): array
    {
        $shown = isset($post['nav_show']) && is_array($post['nav_show']) ? array_map('strval', $post['nav_show']) : [];
        $postedGroups = isset($post['nav_group']) && is_array($post['nav_group']) ? $post['nav_group'] : [];
        $available = self::availableNavItems();

        $hidden = [];
        $groups = [];
        foreach (array_keys(self::NAV_ITEMS) as $key) {
            $fallbackGroup = $fallback['groups'][$key] ?? self::NAV_ITEMS[$key]['group'];
            if (isset($available[$key])) {
                if (!in_array($key, $shown, true)) {
                    $hidden[] = $key;
                }
                $groups[$key] = self::normalizeNavGroupValue($postedGroups[$key] ?? $fallbackGroup, $fallbackGroup);
            } else {
                if (in_array($key, $fallback['hidden'] ?? [], true)) {
                    $hidden[] = $key;
                }
                $groups[$key] = $fallbackGroup;
            }
        }

        return self::normalizeNavPrefs([
            'preset' => 'custom',
            'dropdowns' => !empty($post['nav_dropdowns']),
            'hidden' => $hidden,
            'groups' => $groups,
            'align' => isset($post['nav_align']) && $post['nav_align'] === 'right' ? 'right' : 'left',
        ]);
    }

    /**
     * Persists navigation preferences for the current user.
     *
     * @param array<string,mixed> $prefs
     */
    public static function saveNavPrefs(array $prefs): bool
    {
        if (!self::check()) {
            return false;
        }
        $prefs = self::normalizeNavPrefs($prefs);
        try {
            Database::getConnection()
                ->prepare("UPDATE users SET admin_nav_prefs = :prefs WHERE id = :id")
                ->execute([':prefs' => json_encode($prefs), ':id' => self::id()]);
            $_SESSION['user_nav_prefs'] = $prefs;
            return true;
        } catch (\Throwable $e) {
            Logger::exception($e, 'Could not save the navigation preferences');
            return false;
        }
    }

    public static function user(): array {
        if (!self::check()) return [];
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, username, email, role, admin_lang, admin_theme, admin_color_scheme, admin_nav_layout, admin_editor, admin_editor_layout, created_at FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => self::id()]);
        return $stmt->fetch() ?: [];
    }

    /**
     * Validates whether the currently authenticated user possesses a given capability.
     */
    public static function can(string $capability): bool {
        return self::roleCan(self::role(), $capability);
    }

    /**
     * Returns hideable admin sections as key => translated label.
     *
     * @return array<string,string>
     */
    public static function adminSections(): array {
        $sections = [];
        foreach (self::HIDEABLE_SECTIONS as $key => $definition) {
            $sections[$key] = __($definition['label']);
        }
        return $sections;
    }

    /**
     * Filters a stored JSON list to valid section keys.
     *
     * @return list<string>
     */
    public static function decodeHiddenSections(?string $raw): array {
        if ($raw === null || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $decoded = array_map('strval', array_filter($decoded, 'is_scalar'));
        return array_values(array_intersect(array_keys(self::HIDEABLE_SECTIONS), $decoded));
    }

    /**
     * Returns the sections hidden for a given user id (loaded from the database).
     *
     * @return list<string>
     */
    public static function hiddenSectionsForUser(int $userId): array {
        if ($userId <= 0) {
            return [];
        }
        $stmt = Database::getConnection()->prepare('SELECT hidden_sections FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $raw = $stmt->fetchColumn();
        return self::decodeHiddenSections(is_string($raw) ? $raw : null);
    }

    /**
     * Whether the current user has the given admin section hidden.
     */
    public static function isSectionHidden(string $section): bool {
        $hidden = $_SESSION['user_hidden_sections'] ?? [];
        return is_array($hidden) && in_array($section, $hidden, true);
    }

    /**
     * Whether the current user may open the given admin section.
     */
    public static function canAccessSection(string $section): bool {
        return !self::isSectionHidden($section);
    }

    /**
     * Access gatekeeper for hidden admin sections. Halts with HTTP 403.
     */
    public static function requireSection(string $section, bool $json = false): void {
        if (!self::isSectionHidden($section)) {
            return;
        }
        http_response_code(403);
        if ($json) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Forbidden']);
            exit;
        }
        die('<div style="font-family:system-ui; padding:40px; text-align:center;"><h2>403 - Forbidden</h2><p>This section is hidden for your account.</p><a href="index.php">Back to Dashboard</a></div>');
    }

    /** Capability check for an explicit role (used by bearer-token API calls). */
    public static function roleCan(string $role, string $capability): bool {
        if (!isset(self::$roleCapabilities[$role])) {
            return false;
        }

        return in_array($capability, self::$roleCapabilities[$role], true);
    }

    /**
     * Access gatekeeper. Halts execution with HTTP 403 if permission is missing.
     */
    public static function requireCapability(string $capability): void {
        if (!self::check()) {
            header('Location: login.php');
            exit;
        }
        if (!self::can($capability)) {
            http_response_code(403);
            die('<div style="font-family:system-ui; padding:40px; text-align:center;"><h2>403 - Forbidden</h2><p>You do not have permission to access this resource.</p><a href="index.php">Back to Dashboard</a></div>');
        }
    }

    public static function logout(): void {
        self::$sessionValid = false;
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();
    }
}