#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TMP="$(mktemp -d)"
PORT="${SMOKE_PORT:-8123}"
SERVER_PID=""

cleanup() {
    if [ -n "$SERVER_PID" ]; then
        kill "$SERVER_PID" 2>/dev/null || true
        wait "$SERVER_PID" 2>/dev/null || true
    fi
    rm -rf "$TMP"
}
trap cleanup EXIT

mkdir -p "$TMP"
tar -C "$ROOT" \
    --exclude=.git \
    --exclude=.build \
    --exclude=data/cms.sqlite \
    --exclude=data/cms.sqlite-wal \
    --exclude=data/cms.sqlite-shm \
    -cf - . | tar -C "$TMP" -xf -

# Create the schema and mark it as installed without driving the HTML wizard.
php -r '
chdir($argv[1]);
require "core/bootstrap.php";
$db = \Core\Database::getConnection();
$db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES (\"install_completed\", \"1\")")->execute();
$db->prepare("UPDATE users SET password_hash = :h WHERE id = 1")->execute([":h" => password_hash("test1234", PASSWORD_BCRYPT)]);
$columns = array_column($db->query("PRAGMA table_info(categories)")->fetchAll(), "name");
if (!in_array("parent_id", $columns, true)) {
    fwrite(STDERR, "FAIL: categories.parent_id is missing\n");
    exit(1);
}
' "$TMP"

# Simulate the first request after an upgrade: reset the schema revision and
# verify that the next bootstrap applies the migration chain exactly once.
php -r '
chdir($argv[1]);
require "core/bootstrap.php";
\Core\Database::getConnection()->exec("PRAGMA user_version = 0");
' "$TMP"
php -r '
chdir($argv[1]);
require "core/bootstrap.php";
$db = \Core\Database::getConnection();
if ((int) $db->query("PRAGMA user_version")->fetchColumn() !== \Core\Database::expectedSchemaVersion()) {
    fwrite(STDERR, "FAIL: schema version was not migrated\n");
    exit(1);
}
foreach ([["pages", "trash_group"], ["page_revisions", "category_ids"], ["users", "hidden_sections"], ["users", "admin_nav_layout"], ["users", "dashboard_prefs"], ["users", "admin_nav_prefs"], ["users", "admin_color_scheme"], ["users", "admin_editor"], ["users", "admin_editor_layout"]] as [$table, $column]) {
    $columns = array_column($db->query("PRAGMA table_info({$table})")->fetchAll(), "name");
    if (!in_array($column, $columns, true)) {
        fwrite(STDERR, "FAIL: {$table}.{$column} is missing after migration\n");
        exit(1);
    }
}
echo "OK schema migration\n";
' "$TMP"

php -S "127.0.0.1:${PORT}" -t "$TMP" "$TMP/tests/router.php" >"$TMP/server.log" 2>&1 &
SERVER_PID=$!

for _ in $(seq 1 40); do
    if curl -fsS "http://127.0.0.1:${PORT}/admin/login.php" >/dev/null 2>&1; then
        break
    fi
    sleep 0.25
done

expect_status() {
    local path="$1" expected="$2"
    local status
    status="$(curl -sS -o /dev/null -w '%{http_code}' "http://127.0.0.1:${PORT}${path}")"
    if [ "$status" != "$expected" ]; then
        echo "FAIL ${path}: expected ${expected}, got ${status}" >&2
        echo "--- server log ---" >&2
        tail -n 40 "$TMP/server.log" >&2 || true
        exit 1
    fi
    echo "OK ${path} -> ${status}"
}

expect_status "/" 200
expect_status "/blog" 200
expect_status "/admin/login.php" 200
expect_status "/sitemap.xml" 200
expect_status "/robots.txt" 200
expect_status "/api/content.php" 401
expect_status "/admin/upload.php" 401

# S1: the stored hash must never be accepted as a bearer token.
php -r '
chdir($argv[1]);
require "core/bootstrap.php";
\Core\Database::getConnection()
    ->prepare("UPDATE users SET api_token = :t, api_token_expires = NULL WHERE id = 1")
    ->execute([":t" => hash("sha256", "smoke-api-token")]);
' "$TMP"
HASH_STATUS="$(curl -sS -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $(php -r 'echo hash("sha256", "smoke-api-token");')" "http://127.0.0.1:${PORT}/api/content.php")"
RAW_STATUS="$(curl -sS -o /dev/null -w '%{http_code}' -H "Authorization: Bearer smoke-api-token" "http://127.0.0.1:${PORT}/api/content.php")"
if [ "$HASH_STATUS" != "401" ] || [ "$RAW_STATUS" != "200" ]; then
    echo "FAIL API auth: stored hash -> ${HASH_STATUS}, raw token -> ${RAW_STATUS}" >&2
    exit 1
fi
echo "OK API bearer token (hash rejected, raw accepted)"

php "$ROOT/tests/category-tree.php"
php "$ROOT/tests/slug.php"
MODO_SMOKE=1 php "$TMP/tests/login-throttle.php"
MODO_SMOKE=1 php "$TMP/tests/regressions.php"

echo "Smoke test passed."
