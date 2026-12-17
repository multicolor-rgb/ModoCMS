<?php
declare(strict_types=1);

namespace Core;

use PDO;
use PDOException;

/**
 * Class Database
 * Handles SQLite3 PDO connection, Write-Ahead Logging (WAL) configuration, and schema initialization.
 */
final class Database {
    /**
     * Bump when ensureSchemaAdditions() gains a new structural or data step.
     * PRAGMA user_version records the last applied schema revision, so an
     * ordinary request never runs the migration chain again.
     */
    private const SCHEMA_VERSION = 10;

    private static ?PDO $instance = null;

    /**
     * Retrieves the shared PDO database instance (Singleton pattern).
     */
    public static function schemaVersion(): int
    {
        return (int) self::getConnection()->query('PRAGMA user_version')->fetchColumn();
    }

    public static function expectedSchemaVersion(): int
    {
        return self::SCHEMA_VERSION;
    }

    /** Releases the PDO handle (used before replacing the SQLite file). */
    public static function close(): void
    {
        self::$instance = null;
    }

    public static function getConnection(): PDO {
        if (self::$instance === null) {
            $dataDir = __DIR__ . '/../data';
            if (!is_dir($dataDir)) {
                @mkdir($dataDir, 0775, true);
            }

            $dbPath = $dataDir . '/cms.sqlite';
            $isFirstRun = !file_exists($dbPath);

            try {
                self::$instance = new PDO('sqlite:' . $dbPath);
                self::$instance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                self::$instance->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

                // Optimization pragmas for concurrency and durability
                self::$instance->exec('PRAGMA journal_mode = WAL;');
                self::$instance->exec('PRAGMA synchronous = NORMAL;');
                self::$instance->exec('PRAGMA foreign_keys = ON;');
                self::$instance->exec('PRAGMA busy_timeout = 5000;');

                if ($isFirstRun) {
                    self::initSchema(self::$instance);
                    self::$instance->exec('PRAGMA user_version = ' . self::SCHEMA_VERSION);
                } else {
                    // Apply migrations only when the stored schema version is
                    // behind the code. This avoids dozens of writes per request.
                    $schemaVersion = (int) self::$instance->query('PRAGMA user_version')->fetchColumn();
                    if ($schemaVersion < self::SCHEMA_VERSION) {
                        self::applySchemaUpdates(self::$instance);
                    }
                }
            } catch (PDOException $e) {
                http_response_code(500);
                die('Database initialization error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
            }
        }
        return self::$instance;
    }

    /**
     * Runs the migration chain in a single transaction and records the schema
     * version only after it commits successfully.
     */
    private static function applySchemaUpdates(PDO $db): void
    {
        try {
            $db->beginTransaction();
            self::ensureSchemaAdditions($db);
            $db->commit();
            $db->exec('PRAGMA user_version = ' . self::SCHEMA_VERSION);
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            Logger::exception($e, 'Database schema migration failed');
        }
    }

    /**
     * Initializes database table structures and populates default configuration records.
     */
    private static function initSchema(PDO $db): void {
        $db->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                email TEXT UNIQUE NOT NULL,
                role TEXT NOT NULL DEFAULT 'editor',
                admin_lang TEXT NOT NULL DEFAULT 'en',
                admin_theme TEXT NOT NULL DEFAULT 'auto',
                admin_nav_layout TEXT NOT NULL DEFAULT 'vertical',
                dashboard_prefs TEXT,
                admin_nav_prefs TEXT,
                admin_color_scheme TEXT NOT NULL DEFAULT 'default',
                admin_editor TEXT NOT NULL DEFAULT '',
                admin_editor_layout TEXT NOT NULL DEFAULT 'side',
                api_token TEXT UNIQUE,
                api_token_expires DATETIME,
                reset_token TEXT UNIQUE,
                reset_expires DATETIME,
                password_changed_at DATETIME,
                totp_secret TEXT,
                totp_enabled INTEGER NOT NULL DEFAULT 0,
                hidden_sections TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                parent_id INTEGER DEFAULT 0,
                slug TEXT NOT NULL,
                title TEXT NOT NULL,
                content TEXT,
                type TEXT NOT NULL DEFAULT 'page',
                page_type_id INTEGER,
                status TEXT DEFAULT 'published',
                lang TEXT NOT NULL DEFAULT 'en',
                translation_group TEXT NOT NULL,
                sort_order INTEGER NOT NULL DEFAULT 0,
                featured_image TEXT,
                meta_title TEXT,
                meta_description TEXT,
                author_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
                published_at DATETIME,
                deleted_at DATETIME,
                trash_group TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE UNIQUE INDEX IF NOT EXISTS idx_pages_slug_lang ON pages(slug, lang) WHERE deleted_at IS NULL;
            CREATE INDEX IF NOT EXISTS idx_pages_trans_group ON pages(translation_group);
            CREATE INDEX IF NOT EXISTS idx_pages_parent_id ON pages(parent_id);
            CREATE INDEX IF NOT EXISTS idx_pages_page_type ON pages(page_type_id);
            CREATE INDEX IF NOT EXISTS idx_pages_type_status_lang ON pages(type, status, lang);
            CREATE INDEX IF NOT EXISTS idx_pages_status_created ON pages(status, created_at);
            CREATE INDEX IF NOT EXISTS idx_pages_deleted ON pages(deleted_at);
            CREATE INDEX IF NOT EXISTS idx_pages_type_parent_sort ON pages(type, parent_id, sort_order);

            -- Tabela na pola niestandardowe (Custom Fields) z obsługą typów danych
            CREATE TABLE IF NOT EXISTS page_meta (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE,
                meta_key TEXT NOT NULL,
                meta_value TEXT,
                meta_type TEXT DEFAULT 'text',
                meta_label TEXT,
                sort_order INTEGER NOT NULL DEFAULT 0,
                UNIQUE(page_id, meta_key)
            );
            CREATE INDEX IF NOT EXISTS idx_page_meta_page ON page_meta(page_id);

            -- Predefiniowane typy treści (stron i wpisów) z domyślnymi polami.
            CREATE TABLE IF NOT EXISTS page_types (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                description TEXT,
                base_type TEXT NOT NULL DEFAULT 'page',
                sort_order INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX IF NOT EXISTS idx_page_types_slug ON page_types(slug);

            CREATE TABLE IF NOT EXISTS page_type_fields (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                type_id INTEGER NOT NULL REFERENCES page_types(id) ON DELETE CASCADE,
                field_key TEXT NOT NULL,
                label TEXT,
                field_type TEXT NOT NULL DEFAULT 'text',
                default_value TEXT,
                required INTEGER NOT NULL DEFAULT 0,
                sort_order INTEGER NOT NULL DEFAULT 0,
                UNIQUE(type_id, field_key)
            );
            CREATE INDEX IF NOT EXISTS idx_page_type_fields_type ON page_type_fields(type_id);

            -- Tabela na wycinki treści (Reusable Snippets) wstawiane przez [snippet:nazwa]
            CREATE TABLE IF NOT EXISTS snippets (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                label TEXT,
                content TEXT,
                enabled INTEGER NOT NULL DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX IF NOT EXISTS idx_snippets_name ON snippets(name);

            -- Tabela na ustawienia Theme Customizera
            CREATE TABLE IF NOT EXISTS theme_mods (
                theme TEXT NOT NULL,
                mod_key TEXT NOT NULL,
                mod_value TEXT,
                PRIMARY KEY (theme, mod_key)
            );

            -- Tabela na schemę customizera tworzoną w builderze GUI (sekcje + kontrolki)
            CREATE TABLE IF NOT EXISTS customize_schema (
                theme TEXT PRIMARY KEY,
                schema TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS tags (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE
            );

            CREATE TABLE IF NOT EXISTS page_tags (
                page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE,
                tag_id INTEGER NOT NULL REFERENCES tags(id) ON DELETE CASCADE,
                PRIMARY KEY (page_id, tag_id)
            );
            CREATE INDEX IF NOT EXISTS idx_page_tags_page ON page_tags(page_id);
            CREATE INDEX IF NOT EXISTS idx_page_tags_tag ON page_tags(tag_id);

            CREATE TABLE IF NOT EXISTS categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                parent_id INTEGER NOT NULL DEFAULT 0,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                description TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX IF NOT EXISTS idx_categories_slug ON categories(slug);
            CREATE INDEX IF NOT EXISTS idx_categories_parent ON categories(parent_id);

            CREATE TABLE IF NOT EXISTS page_categories (
                page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE,
                category_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE CASCADE,
                PRIMARY KEY (page_id, category_id)
            );
            CREATE INDEX IF NOT EXISTS idx_page_categories_page ON page_categories(page_id);
            CREATE INDEX IF NOT EXISTS idx_page_categories_cat ON page_categories(category_id);

            -- Tabela wersji (backupów) wpisów i stron z możliwością przywracania
            CREATE TABLE IF NOT EXISTS page_revisions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                page_id INTEGER NOT NULL,
                title TEXT,
                slug TEXT,
                content TEXT,
                type TEXT,
                page_type_id INTEGER,
                status TEXT,
                parent_id INTEGER DEFAULT 0,
                lang TEXT,
                translation_group TEXT,
                featured_image TEXT,
                meta_title TEXT,
                meta_description TEXT,
                meta_json TEXT,
                tags TEXT,
                category_ids TEXT,
                published_at DATETIME,
                sort_order INTEGER NOT NULL DEFAULT 0,
                author_id INTEGER,
                source TEXT NOT NULL DEFAULT 'save',
                note TEXT,
                content_hash TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX IF NOT EXISTS idx_page_revisions_page ON page_revisions(page_id);
            CREATE INDEX IF NOT EXISTS idx_page_revisions_created ON page_revisions(page_id, created_at DESC);

            CREATE TABLE IF NOT EXISTS menus (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT UNIQUE NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS menu_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                menu_id INTEGER NOT NULL REFERENCES menus(id) ON DELETE CASCADE,
                parent_id INTEGER DEFAULT 0,
                title TEXT NOT NULL,
                url TEXT NOT NULL,
                target TEXT DEFAULT '_self',
                sort_order INTEGER DEFAULT 0
            );

            CREATE TABLE IF NOT EXISTS media (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                filename TEXT NOT NULL,
                filepath TEXT NOT NULL,
                mime_type TEXT NOT NULL,
                file_size INTEGER NOT NULL,
                webp_path TEXT,
                alt_text TEXT,
                caption TEXT,
                user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX IF NOT EXISTS idx_media_filepath ON media(filepath);

            CREATE TABLE IF NOT EXISTS settings (
                key TEXT PRIMARY KEY,
                value TEXT
            );

            CREATE TABLE IF NOT EXISTS plugins (
                folder TEXT PRIMARY KEY,
                is_active INTEGER DEFAULT 0
            );

            CREATE TABLE IF NOT EXISTS visits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                path TEXT NOT NULL,
                ip_hash TEXT NOT NULL,
                user_agent TEXT,
                visited_at DATE DEFAULT (DATE('now'))
            );
            CREATE INDEX IF NOT EXISTS idx_visits_date ON visits(visited_at);

            CREATE TABLE IF NOT EXISTS login_attempts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ip_address TEXT NOT NULL,
                username TEXT,
                user_agent TEXT,
                outcome TEXT NOT NULL DEFAULT 'failed',
                resolved_at DATETIME,
                attempted_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX IF NOT EXISTS idx_login_attempts_ip_time ON login_attempts(ip_address, attempted_at);
            CREATE INDEX IF NOT EXISTS idx_login_attempts_ip_user_time ON login_attempts(ip_address, username, attempted_at);

            CREATE TABLE IF NOT EXISTS rate_limits (
                bucket TEXT PRIMARY KEY,
                hits INTEGER NOT NULL DEFAULT 0,
                reset_at INTEGER NOT NULL
            );

            CREATE TABLE IF NOT EXISTS audit_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER,
                action TEXT NOT NULL,
                target TEXT,
                ip_address TEXT,
                meta TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX IF NOT EXISTS idx_audit_created ON audit_log(created_at DESC);
            CREATE INDEX IF NOT EXISTS idx_audit_user ON audit_log(user_id);
            CREATE INDEX IF NOT EXISTS idx_audit_action ON audit_log(action);

            CREATE TABLE IF NOT EXISTS redirects (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                from_path TEXT NOT NULL UNIQUE,
                to_path TEXT NOT NULL,
                hits INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX IF NOT EXISTS idx_redirects_from ON redirects(from_path);
        ");

        // Seed default administrator. The installer replaces this database with
        // the account chosen by the user; until then the random password makes
        // the auto-created demo site impossible to log into.
        $stmt = $db->prepare("INSERT OR IGNORE INTO users (id, username, password_hash, email, role, admin_lang) VALUES (1, 'admin', :h, 'admin@example.com', 'admin', 'en')");
        $stmt->execute([':h' => password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT, ['cost' => 12])]);

        // Seed configuration settings
        $defaultSettings = [
            'demo_seed' => '1',
            'site_title' => 'Modo CMS',
            'site_description' => 'Lightweight, modern SQLite3 powered CMS',
            'site_url' => '',
            'active_theme' => 'default',
            'posts_per_page' => '6',
            'multilingual_frontend' => '0',
            'default_language' => 'en',
            'available_languages' => 'en:English,pl:Polski',
            'header_menu_slug' => 'main-menu',
            'lang_switcher_style' => 'inline',
            'security_brute_force_enabled' => '1',
            'security_headers_enabled' => '1',
            'security_brute_force_max' => '5',
            'security_brute_force_ip_max' => '30',
            'security_brute_force_window' => '15',
            'security_brute_force_exceptions' => '',
            'security_2fa_enabled' => '0',
            'security_csp_enabled' => '1',
            'session_idle_timeout' => '180',
            'login_attempts_retention_days' => '30',
            'analytics_retention_days' => '365',
            'form_retention_days' => '90',
            'consent_retention_days' => '365',
            'audit_retention_days' => '365',
            'api_token_lifetime_days' => '0',
            'trash_retention_days' => '30',
            'backup_retention_days' => '30',
            'cache_enabled' => '0',
            'cache_ttl' => '3600',
            'webp_enabled' => '0',
            'webp_quality' => '82',
            'redirects_enabled' => '1',
            'hreflang_enabled' => '0',
            'mail_driver' => 'mail',
            'mail_from_email' => '',
            'mail_from_name' => '',
            'mail_smtp_host' => '',
            'mail_smtp_port' => '587',
            'mail_smtp_user' => '',
            'mail_smtp_pass' => '',
            'mail_smtp_secure' => 'tls',
            'mail_smtp_auth' => '1',
            'mail_smtp_timeout' => '15',
            'css_grid' => 'none',
            'css_grid_inject_frontend' => '1',
            'css_grid_inject_editor' => '1',
            'css_grid_custom_css' => '',
            'analytics_mode' => 'both',
            'analytics_chart_type' => 'bar',
            'analytics_chart_palette' => 'primary',
            'analytics_chart_custom_color' => '#6366f1',
            'analytics_chart_height' => '110',
            'analytics_chart_period' => '7',
            'analytics_chart_show_values' => '1',
            'analytics_chart_show_legend' => '1',
            'analytics_chart_show_grid' => '0',
        ];

        $setStmt = $db->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES (:k, :v)");
        foreach ($defaultSettings as $k => $v) {
            $setStmt->execute([':k' => $k, ':v' => $v]);
        }

        // Demo content: English
        $db->exec("
            INSERT OR IGNORE INTO pages (id, parent_id, slug, title, content, type, status, lang, translation_group, author_id)
            VALUES (1, 0, 'home', 'Welcome to Modo CMS', '<p>Welcome to your fast, modular and secure CMS powered by SQLite3.</p>', 'page', 'published', 'en', 'home-group', 1);

            INSERT OR IGNORE INTO pages (id, parent_id, slug, title, content, type, status, lang, translation_group, author_id)
            VALUES (2, 0, 'first-post', 'First Blog Post', '<p>This is your first blog post generated inside the articles loop.</p>', 'post', 'published', 'en', 'first-post-group', 1);
        ");

        // Demo content: Polish translation
        $db->exec("
            INSERT OR IGNORE INTO pages (id, parent_id, slug, title, content, type, status, lang, translation_group, author_id)
            VALUES (3, 0, 'home', 'Witaj w Modo CMS', '<p>Witamy w szybkim, modułowym i bezpiecznym systemie CMS opartym o SQLite3.</p>', 'page', 'published', 'pl', 'home-group', 1);

            INSERT OR IGNORE INTO pages (id, parent_id, slug, title, content, type, status, lang, translation_group, author_id)
            VALUES (4, 0, 'pierwszy-artykul', 'Pierwszy artykuł na blogu', '<p>To jest Twój pierwszy wpis wygenerowany w pętli artykułów.</p>', 'post', 'published', 'pl', 'first-post-group', 1);
        ");

        // Demo Custom Fields dla strony domowej (przykład wykorzystania page_meta)
        $db->exec("
            INSERT OR IGNORE INTO page_meta (page_id, meta_key, meta_value, meta_type, sort_order)
            VALUES (1, 'banner_subtitle', 'Fast, lightweight and independent CMS', 'text', 0);
            
            INSERT OR IGNORE INTO page_meta (page_id, meta_key, meta_value, meta_type, sort_order)
            VALUES (3, 'banner_subtitle', 'Szybki, lekki i niezależny CMS', 'text', 0);
        ");

        // Default Main Menu
        $db->exec("INSERT OR IGNORE INTO menus (id, name, slug) VALUES (1, 'Main Menu', 'main-menu')");
        $db->exec("INSERT OR IGNORE INTO menu_items (menu_id, parent_id, title, url, sort_order) VALUES (1, 0, 'Home', '/', 1)");
        $db->exec("INSERT OR IGNORE INTO menu_items (menu_id, parent_id, title, url, sort_order) VALUES (1, 0, 'Blog', '/blog', 2)");
    }

    /**
     * Applies additive, idempotent schema changes so databases created by older
     * versions of the CMS pick up newly introduced tables without a reinstall.
     */
    private static function ensureSchemaAdditions(PDO $db): void
    {
        try {
            $db->exec("
                CREATE TABLE IF NOT EXISTS customize_schema (
                    theme TEXT PRIMARY KEY,
                    schema TEXT NOT NULL
                );

                CREATE INDEX IF NOT EXISTS idx_media_filepath ON media(filepath);

                CREATE TABLE IF NOT EXISTS login_attempts (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    ip_address TEXT NOT NULL,
                    username TEXT,
                    user_agent TEXT,
                    outcome TEXT NOT NULL DEFAULT 'failed',
                    resolved_at DATETIME,
                    attempted_at DATETIME DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_login_attempts_ip_time ON login_attempts(ip_address, attempted_at);

                CREATE TABLE IF NOT EXISTS redirects (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    from_path TEXT NOT NULL UNIQUE,
                    to_path TEXT NOT NULL,
                    hits INTEGER NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_redirects_from ON redirects(from_path);

                CREATE TABLE IF NOT EXISTS visits (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    path TEXT NOT NULL,
                    ip_hash TEXT NOT NULL,
                    user_agent TEXT,
                    visited_at DATETIME DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_visits_date ON visits(visited_at);

                CREATE TABLE IF NOT EXISTS page_meta (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE,
                    meta_key TEXT NOT NULL,
                    meta_value TEXT,
                    meta_type TEXT DEFAULT 'text',
                    meta_label TEXT,
                    sort_order INTEGER NOT NULL DEFAULT 0,
                    UNIQUE(page_id, meta_key)
                );
                CREATE INDEX IF NOT EXISTS idx_page_meta_page ON page_meta(page_id);

                CREATE TABLE IF NOT EXISTS page_types (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    slug TEXT NOT NULL UNIQUE,
                    name TEXT NOT NULL,
                    description TEXT,
                    base_type TEXT NOT NULL DEFAULT 'page',
                    sort_order INTEGER NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_page_types_slug ON page_types(slug);

                CREATE TABLE IF NOT EXISTS page_type_fields (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    type_id INTEGER NOT NULL REFERENCES page_types(id) ON DELETE CASCADE,
                    field_key TEXT NOT NULL,
                    label TEXT,
                    field_type TEXT NOT NULL DEFAULT 'text',
                    default_value TEXT,
                    required INTEGER NOT NULL DEFAULT 0,
                    sort_order INTEGER NOT NULL DEFAULT 0,
                    UNIQUE(type_id, field_key)
                );
                CREATE INDEX IF NOT EXISTS idx_page_type_fields_type ON page_type_fields(type_id);

                CREATE TABLE IF NOT EXISTS snippets (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name TEXT NOT NULL UNIQUE,
                    label TEXT,
                    content TEXT,
                    enabled INTEGER NOT NULL DEFAULT 1,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_snippets_name ON snippets(name);

                CREATE TABLE IF NOT EXISTS categories (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    parent_id INTEGER NOT NULL DEFAULT 0,
                    name TEXT NOT NULL,
                    slug TEXT NOT NULL UNIQUE,
                    description TEXT,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_categories_slug ON categories(slug);
                CREATE INDEX IF NOT EXISTS idx_categories_parent ON categories(parent_id);

                CREATE TABLE IF NOT EXISTS page_categories (
                    page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE,
                    category_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE CASCADE,
                    PRIMARY KEY (page_id, category_id)
                );
                CREATE INDEX IF NOT EXISTS idx_page_categories_page ON page_categories(page_id);
                CREATE INDEX IF NOT EXISTS idx_page_categories_cat ON page_categories(category_id);

                CREATE TABLE IF NOT EXISTS page_revisions (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    page_id INTEGER NOT NULL,
                    title TEXT,
                    slug TEXT,
                    content TEXT,
                    type TEXT,
                    page_type_id INTEGER,
                    status TEXT,
                    parent_id INTEGER DEFAULT 0,
                    lang TEXT,
                    translation_group TEXT,
                    featured_image TEXT,
                    meta_title TEXT,
                    meta_description TEXT,
                    meta_json TEXT,
                    tags TEXT,
                    category_ids TEXT,
                    published_at DATETIME,
                    sort_order INTEGER NOT NULL DEFAULT 0,
                    author_id INTEGER,
                    source TEXT NOT NULL DEFAULT 'save',
                    note TEXT,
                    content_hash TEXT,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_page_revisions_page ON page_revisions(page_id);
                CREATE INDEX IF NOT EXISTS idx_page_revisions_created ON page_revisions(page_id, created_at DESC);

                CREATE TABLE IF NOT EXISTS rate_limits (
                    bucket TEXT PRIMARY KEY,
                    hits INTEGER NOT NULL DEFAULT 0,
                    reset_at INTEGER NOT NULL
                );

                CREATE TABLE IF NOT EXISTS audit_log (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    user_id INTEGER,
                    action TEXT NOT NULL,
                    target TEXT,
                    ip_address TEXT,
                    meta TEXT,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_audit_created ON audit_log(created_at DESC);
                CREATE INDEX IF NOT EXISTS idx_audit_user ON audit_log(user_id);
                CREATE INDEX IF NOT EXISTS idx_audit_action ON audit_log(action);
            ");
        } catch (PDOException $e) {
            // Roll back the whole migration and retry on the next request.
            throw $e;
        }

        // Additive column migrations (idempotent — guarded by a column presence check).
        self::ensureColumn($db, 'users', 'admin_theme', "TEXT NOT NULL DEFAULT 'auto'");
        self::ensureColumn($db, 'users', 'api_token_expires', 'DATETIME');
        self::ensureColumn($db, 'users', 'password_changed_at', 'DATETIME');
        self::ensureColumn($db, 'users', 'totp_secret', 'TEXT');
        self::ensureColumn($db, 'users', 'totp_enabled', 'INTEGER NOT NULL DEFAULT 0');
        self::ensureColumn($db, 'users', 'hidden_sections', 'TEXT');
        self::ensureColumn($db, 'users', 'admin_nav_layout', "TEXT NOT NULL DEFAULT 'vertical'");
        self::ensureColumn($db, 'users', 'dashboard_prefs', 'TEXT');
        self::ensureColumn($db, 'users', 'admin_nav_prefs', 'TEXT');
        self::ensureColumn($db, 'users', 'admin_color_scheme', "TEXT NOT NULL DEFAULT 'default'");
        self::ensureColumn($db, 'users', 'admin_editor', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn($db, 'users', 'admin_editor_layout', "TEXT NOT NULL DEFAULT 'side'");
        self::ensureColumn($db, 'login_attempts', 'username', 'TEXT');
        self::ensureColumn($db, 'login_attempts', 'user_agent', 'TEXT');
        self::ensureColumn($db, 'login_attempts', 'outcome', "TEXT NOT NULL DEFAULT 'failed'");
        self::ensureColumn($db, 'login_attempts', 'resolved_at', 'DATETIME');
        self::ensureColumn($db, 'pages', 'published_at', 'DATETIME');
        self::ensureColumn($db, 'pages', 'deleted_at', 'DATETIME');
        self::ensureColumn($db, 'media', 'webp_path', 'TEXT');
        self::ensureColumn($db, 'media', 'alt_text', 'TEXT');
        self::ensureColumn($db, 'media', 'caption', 'TEXT');
        self::ensureColumn($db, 'pages', 'page_type_id', 'INTEGER');
        self::ensureColumn($db, 'pages', 'sort_order', 'INTEGER NOT NULL DEFAULT 0');
        self::ensureColumn($db, 'pages', 'trash_group', 'TEXT');
        self::ensureColumn($db, 'page_meta', 'meta_label', 'TEXT');
        self::ensureColumn($db, 'page_meta', 'sort_order', 'INTEGER NOT NULL DEFAULT 0');
        self::ensureColumn($db, 'page_revisions', 'page_type_id', 'INTEGER');
        self::ensureColumn($db, 'page_revisions', 'published_at', 'DATETIME');
        self::ensureColumn($db, 'page_revisions', 'category_ids', 'TEXT');
        self::ensureColumn($db, 'page_revisions', 'sort_order', 'INTEGER NOT NULL DEFAULT 0');
        self::ensureColumn($db, 'categories', 'parent_id', 'INTEGER NOT NULL DEFAULT 0');

        // The slug uniqueness only applies to live documents, so a page in the
        // trash no longer reserves its URL forever.
        try {
            $db->exec("DROP INDEX IF EXISTS idx_pages_slug_lang");
            $db->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_pages_slug_lang ON pages(slug, lang) WHERE deleted_at IS NULL");
        } catch (PDOException $e) {
            Logger::exception($e, 'Could not rebuild the page slug index');
        }

        // The index can only be created after the column exists on older installs.
        try {
            $db->exec("CREATE INDEX IF NOT EXISTS idx_pages_page_type ON pages(page_type_id)");
            $db->exec("CREATE INDEX IF NOT EXISTS idx_pages_type_status_lang ON pages(type, status, lang)");
            $db->exec("CREATE INDEX IF NOT EXISTS idx_pages_status_created ON pages(status, created_at)");
            $db->exec("CREATE INDEX IF NOT EXISTS idx_pages_deleted ON pages(deleted_at)");
            $db->exec("CREATE INDEX IF NOT EXISTS idx_pages_type_parent_sort ON pages(type, parent_id, sort_order)");
            $db->exec("CREATE INDEX IF NOT EXISTS idx_categories_parent ON categories(parent_id)");
            $db->exec("CREATE INDEX IF NOT EXISTS idx_login_attempts_ip_user_time ON login_attempts(ip_address, username, attempted_at)");
        } catch (PDOException $e) {
            // Optional — ignore.
        }

        // Older installs stored some visits as DATE only. Normalise them to a
        // full datetime once (a flag avoids scanning the table on every boot).
        try {
            $normalized = $db->query("SELECT value FROM settings WHERE key = 'analytics_dates_normalized' LIMIT 1")->fetchColumn();
            if (!$normalized) {
                $db->exec("UPDATE visits SET visited_at = visited_at || ' 00:00:00' WHERE length(visited_at) = 10");
                $markStmt = $db->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES ('analytics_dates_normalized', '1')");
                $markStmt->execute();
            }
        } catch (PDOException $e) {
            // Optional — ignore.
        }

        // Older versions stored published_at in the site timezone while SQLite
        // compares it with UTC. Shift those values exactly once.
        self::migrateTimestampsToUtc($db);

        // Seed newly introduced settings on databases created by older versions.
        try {
            $seed = [
                'security_brute_force_enabled' => '1',
                'security_headers_enabled' => '1',
                'security_brute_force_max' => '5',
                'security_brute_force_ip_max' => '30',
                'security_brute_force_window' => '15',
                'security_brute_force_exceptions' => '',
                'security_2fa_enabled' => '0',
                'security_csp_enabled' => '1',
                'session_idle_timeout' => '180',
                'login_attempts_retention_days' => '30',
                'analytics_retention_days' => '365',
                'form_retention_days' => '90',
                'consent_retention_days' => '365',
                'audit_retention_days' => '365',
                'api_token_lifetime_days' => '0',
                'trash_retention_days' => '30',
                'backup_retention_days' => '30',
                'cache_enabled' => '0',
                'cache_ttl' => '3600',
                'webp_enabled' => '0',
                'webp_quality' => '82',
                'redirects_enabled' => '1',
                'hreflang_enabled' => '0',
                'mail_driver' => 'mail',
                'mail_from_email' => '',
                'mail_from_name' => '',
                'mail_smtp_host' => '',
                'mail_smtp_port' => '587',
                'mail_smtp_user' => '',
                'mail_smtp_pass' => '',
                'mail_smtp_secure' => 'tls',
                'mail_smtp_auth' => '1',
                'mail_smtp_timeout' => '15',
                'revisions_enabled' => '1',
                'revisions_max' => '30',
                'autosave_interval' => '60',
                'editor_engine' => 'tinymce',
                'tiptap_preset' => 'standard',
                'quill_preset' => 'standard',
                'quill_custom_toolbar' => '',
                'css_grid' => 'none',
                'css_grid_inject_frontend' => '1',
                'css_grid_inject_editor' => '1',
                'css_grid_custom_css' => '',
                'analytics_mode' => 'both',
                'analytics_chart_type' => 'bar',
                'analytics_chart_palette' => 'primary',
                'analytics_chart_custom_color' => '#6366f1',
                'analytics_chart_height' => '110',
                'analytics_chart_period' => '7',
                'analytics_chart_show_values' => '1',
                'analytics_chart_show_legend' => '1',
                'analytics_chart_show_grid' => '0',
            ];
            $stmt = $db->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES (:k, :v)");
            foreach ($seed as $k => $v) {
                $stmt->execute([':k' => $k, ':v' => $v]);
            }
        } catch (PDOException $e) {
            // Optional — ignore.
        }
    }

    /**
     * One-time conversion of legacy local-time timestamps to UTC.
     *
     * publish_at and scheduler_last_run used to be written with PHP's date(),
     * which uses the configured site timezone. The comparison queries in
     * SQLite use datetime('now') in UTC, so the two clocks differed.
     */
    private static function migrateTimestampsToUtc(PDO $db): void
    {
        try {
            $flag = $db->query("SELECT value FROM settings WHERE key = 'timestamps_utc_migrated' LIMIT 1")->fetchColumn();
            if ($flag !== false && $flag !== '') {
                return;
            }

            $ownTransaction = !$db->inTransaction();
            if ($ownTransaction) {
                $db->beginTransaction();
            }

            $rows = $db->query("SELECT id, published_at FROM pages WHERE published_at IS NOT NULL AND published_at <> ''")->fetchAll();
            $update = $db->prepare("UPDATE pages SET published_at = :value WHERE id = :id");
            foreach ($rows as $row) {
                $utc = Time::localDbValueToUtc((string) $row['published_at']);
                if ($utc !== null && $utc !== (string) $row['published_at']) {
                    $update->execute([':value' => $utc, ':id' => (int) $row['id']]);
                }
            }

            $lastRun = $db->query("SELECT value FROM settings WHERE key = 'scheduler_last_run' LIMIT 1")->fetchColumn();
            if (is_string($lastRun) && $lastRun !== '') {
                $utc = Time::localDbValueToUtc($lastRun);
                if ($utc !== null) {
                    $db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('scheduler_last_run', :value)")
                        ->execute([':value' => $utc]);
                }
            }

            $db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('timestamps_utc_migrated', '1')")
                ->execute();

            if ($ownTransaction) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if (isset($ownTransaction) && $ownTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            // Let applySchemaUpdates() roll back and leave the schema version
            // behind so the migration is retried on the next request.
            throw $e;
        }
    }

    /**
     * Adds a column to an existing table only when it is not already present.
     * SQLite has no "ADD COLUMN IF NOT EXISTS", so the current schema is
     * inspected through PRAGMA table_info first.
     */
    private static function ensureColumn(PDO $db, string $table, string $column, string $definition): void
    {
        try {
            $exists = false;
            foreach ($db->query("PRAGMA table_info(" . $table . ")") as $info) {
                if (($info['name'] ?? '') === $column) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $db->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
            }
        } catch (PDOException $e) {
            // A missing required column would break the application; let the
            // caller roll back and retry instead of silently continuing.
            throw $e;
        }
    }
}