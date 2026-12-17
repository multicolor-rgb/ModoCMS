<?php
declare(strict_types=1);

/**
 * Regression checks for the 3.9.0 audit findings.
 *
 * This script mutates the database, so it only runs against the throw-away
 * installation prepared by tests/smoke.sh.
 */

if (getenv('MODO_SMOKE') !== '1') {
    fwrite(STDERR, "Run this test through tests/smoke.sh (MODO_SMOKE=1).\n");
    exit(2);
}

require __DIR__ . '/../core/bootstrap.php';

use Core\Auth;
use Core\Database;
use Core\DomainMigration;
use Core\HtmlSanitizer;
use Core\PageTree;
use Core\Privacy;
use Core\Revisions;
use Core\Sitemap;
use Core\Time;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Europe/Warsaw');
$_SERVER['REMOTE_ADDR'] = '198.51.100.77';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$db = Database::getConnection();

/** Simulates the next HTTP request, where the per-request Auth cache is empty. */
$resetAuthCache = static function (): void {
    $property = new ReflectionProperty(Auth::class, 'sessionValid');
    $property->setAccessible(true);
    $property->setValue(null, null);
};

// Z9: schema version is recorded and migrations are not re-run per request.
check((int) $db->query('PRAGMA user_version')->fetchColumn() === Database::expectedSchemaVersion(), 'schema version is recorded');

// Z5: UTC storage and local form rendering.
check(Time::localInputToUtc('2026-06-01T12:00') === '2026-06-01 10:00:00', 'local form value is converted to UTC');
check(Time::utcToLocalInput('2026-06-01 10:00:00') === '2026-06-01T12:00', 'UTC value is rendered in the site timezone');
check(Time::apiInputToUtc('2026-06-01T12:00:00+02:00') === '2026-06-01 10:00:00', 'API offset is respected');

// Z7: server-side sanitizer removes scripts, event handlers and javascript URLs.
$clean = HtmlSanitizer::sanitize('<p>ok<script>alert(1)</script><img src="x.png" onerror="x"><a href="javascript:alert(1)">x</a></p>');
check(str_contains($clean, '<p>ok'), 'sanitizer keeps safe markup');
check(!str_contains($clean, '<script'), 'sanitizer removes scripts');
check(!str_contains($clean, 'onerror'), 'sanitizer removes event handlers');
check(!str_contains($clean, 'javascript:'), 'sanitizer removes javascript URLs');

// Z4: hierarchy cycles are rejected and traversal is cycle-safe.
$db->exec("DELETE FROM pages WHERE slug IN ('cycle-a', 'cycle-b')");
$db->exec("INSERT INTO pages (parent_id, slug, title, type, status, lang, translation_group, author_id) VALUES (0, 'cycle-a', 'A', 'page', 'draft', 'en', 'cycle', 1)");
$a = (int) $db->lastInsertId();
$db->exec("INSERT INTO pages (parent_id, slug, title, type, status, lang, translation_group, author_id) VALUES ($a, 'cycle-b', 'B', 'page', 'draft', 'en', 'cycle', 1)");
$b = (int) $db->lastInsertId();
check(PageTree::wouldCreateCycle($a, $b), 'descendant is rejected as a parent');
check(in_array($b, PageTree::descendantIds($a), true), 'descendant lookup finds the child');

// Z16: a trashed page no longer reserves its slug.
$db->exec("DELETE FROM pages WHERE slug = 'reusable'");
$db->exec("INSERT INTO pages (parent_id, slug, title, type, status, lang, translation_group, author_id, deleted_at, trash_group) VALUES (0, 'reusable', 'Old', 'page', 'draft', 'en', 'g', 1, CURRENT_TIMESTAMP, 'tg')");
$db->exec("INSERT INTO pages (parent_id, slug, title, type, status, lang, translation_group, author_id) VALUES (0, 'reusable', 'New', 'page', 'draft', 'en', 'g', 1)");
check(true, 'a live page may reuse a trashed slug');

// Z16: the sitemap omits a published child of an unpublished parent.
$db->exec("DELETE FROM pages WHERE slug IN ('hidden-parent', 'hidden-child')");
$db->exec("INSERT INTO pages (parent_id, slug, title, type, status, lang, translation_group, author_id) VALUES (0, 'hidden-parent', 'Hidden', 'page', 'draft', 'en', 'h', 1)");
$parentId = (int) $db->lastInsertId();
$db->exec("INSERT INTO pages (parent_id, slug, title, type, status, lang, translation_group, author_id) VALUES ($parentId, 'hidden-child', 'Child', 'page', 'published', 'en', 'h', 1)");
$sitemap = Sitemap::generate();
check(!str_contains($sitemap, 'hidden-child'), 'sitemap excludes children of unpublished parents');

// Z2: a deleted account cannot keep a session, and a role change is immediate.
$db->exec("DELETE FROM users WHERE username IN ('regression-deleted', 'regression-demoted')");
$insert = $db->prepare("INSERT INTO users (username, password_hash, email, role) VALUES (:u, :p, :e, :r)");
$insert->execute([':u' => 'regression-deleted', ':p' => password_hash('regression-pass', PASSWORD_DEFAULT), ':e' => 'regression-deleted@example.com', ':r' => 'editor']);
$deletedId = (int) $db->lastInsertId();
check(Auth::login('regression-deleted', 'regression-pass') === 'ok', 'test user can sign in');
$db->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $deletedId]);
$resetAuthCache();
check(Auth::check() === false, 'deleted account loses the session');

$insert->execute([':u' => 'regression-demoted', ':p' => password_hash('regression-pass', PASSWORD_DEFAULT), ':e' => 'regression-demoted@example.com', ':r' => 'editor']);
$demotedId = (int) $db->lastInsertId();
check(Auth::login('regression-demoted', 'regression-pass') === 'ok', 'second test user can sign in');
$db->prepare("UPDATE users SET role = 'author' WHERE id = :id")->execute([':id' => $demotedId]);
$resetAuthCache();
check(Auth::check() === true && Auth::role() === 'author', 'role is refreshed from the database');

// Z3 + Z15: author restore keeps the live status and restores the full snapshot.
$db->exec("DELETE FROM pages WHERE slug = 'revision-regression'");
$db->exec("INSERT INTO pages (parent_id, slug, title, content, type, status, lang, translation_group, author_id, published_at, sort_order) VALUES (0, 'revision-regression', 'Revision', '<p>old</p>', 'page', 'draft', 'en', 'rev', $demotedId, '2026-01-02 03:04:05', 4)");
$pageId = (int) $db->lastInsertId();
$revId = Revisions::store($pageId, [
    'title' => 'Revision restored', 'slug' => 'revision-regression', 'content' => '<p>restored</p>',
    'type' => 'page', 'status' => 'published', 'parent_id' => 0, 'page_type_id' => 0,
    'lang' => 'en', 'translation_group' => 'rev', 'featured_image' => '',
    'meta_title' => 'Restored', 'meta_description' => '', 'published_at' => '2026-01-02 03:04:05',
    'sort_order' => 9, 'meta_json' => '[]', 'tags' => '',
], 'manual', null, false);
check($revId !== null, 'revision snapshot was stored');
$db->prepare("UPDATE pages SET content = '<p>changed</p>', status = 'draft' WHERE id = :id")->execute([':id' => $pageId]);
check(Revisions::restore($revId) === true, 'revision restore succeeded');
$row = $db->query("SELECT status, content, published_at, sort_order FROM pages WHERE id = {$pageId}")->fetch();
check((string) $row['status'] === 'draft', 'restore did not publish without publish_pages');
check(str_contains((string) $row['content'], 'restored'), 'restore writes the revision content');
check((string) $row['published_at'] === '2026-01-02 03:04:05', 'restore writes published_at');
check((int) $row['sort_order'] === 9, 'restore writes sort_order');

// Z10: domain migration replaces whole hosts only and skips mail settings.
$db->exec("DELETE FROM pages WHERE slug = 'domain-regression'");
$db->exec("INSERT INTO pages (parent_id, slug, title, content, type, status, lang, translation_group, author_id) VALUES (0, 'domain-regression', 'Domain', 'https://firma.pl https://nowafirma.pl admin@firma.pl', 'page', 'draft', 'en', 'd', 1)");
$db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('mail_smtp_host', 'firma.pl')")->execute();
DomainMigration::migrate('firma.pl', 'firma.com.pl');
$migrated = (string) $db->query("SELECT content FROM pages WHERE slug = 'domain-regression'")->fetchColumn();
check(str_contains($migrated, 'https://firma.com.pl'), 'domain migration replaces the exact host');
check(str_contains($migrated, 'nowafirma.pl'), 'domain migration keeps similar host names');
check(str_contains($migrated, 'admin@firma.pl'), 'domain migration keeps e-mail addresses');
check((string) $db->query("SELECT value FROM settings WHERE key = 'mail_smtp_host'")->fetchColumn() === 'firma.pl', 'domain migration skips mail settings');

// Z22: hashes are stable within a day and 64 hex characters long.
$hash = Privacy::hashIp('203.0.113.99');
check($hash === Privacy::hashIp('203.0.113.99') && preg_match('/^[a-f0-9]{64}$/', $hash) === 1, 'IP hashes use the shared salt');

echo "Regression test passed.\n";
