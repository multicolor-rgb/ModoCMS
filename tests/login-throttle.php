<?php
declare(strict_types=1);

/**
 * Regression test for the brute-force throttle. It must only run against the
 * throw-away database created by tests/smoke.sh, so it refuses to start unless
 * MODO_SMOKE=1 is set.
 *
 * Run via: tests/smoke.sh
 */

if (getenv('MODO_SMOKE') !== '1') {
    fwrite(STDERR, "This test modifies the database; run it through tests/smoke.sh (MODO_SMOKE=1).\n");
    exit(2);
}

require __DIR__ . '/../core/bootstrap.php';

use Core\Auth;
use Core\Database;
use Core\Security;

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function assertFalse(bool $condition, string $message): void
{
    assertTrue(!$condition, $message);
}

$db = Database::getConnection();
$db->exec("DELETE FROM login_attempts");
\Core\Router::clearOptionCache();

$set = $db->prepare("INSERT INTO settings (key, value) VALUES (:k, :v) ON CONFLICT(key) DO UPDATE SET value = :v");
foreach ([
    'security_brute_force_enabled'    => '1',
    'security_brute_force_max'        => '3',
    'security_brute_force_ip_max'     => '10',
    'security_brute_force_window'     => '15',
    'security_brute_force_exceptions' => '',
] as $key => $value) {
    $set->execute([':k' => $key, ':v' => $value]);
}
\Core\Router::clearOptionCache();

$ip = '203.0.113.10';

// A failed password for one account must not lock another account on the same IP.
for ($i = 0; $i < 3; $i++) {
    Security::recordFailedAttempt($ip, 'alice', 'test-agent');
}
assertTrue(Security::tooManyAttempts($ip, 'alice'), 'alice is blocked after 3 failures');
assertFalse(Security::tooManyAttempts($ip, 'bob'), 'bob is not blocked by alice failures');
assertFalse(Security::tooManyAttempts($ip, ''), 'global IP limit is not reached by one account');

// Unblocking resolves the active attempts but keeps the history.
$resolved = Security::unblockSubject($ip, 'alice');
assertTrue($resolved === 3, 'unblocking resolves the three alice attempts');
assertFalse(Security::tooManyAttempts($ip, 'alice'), 'alice is unblocked');
$history = (int)$db->query("SELECT COUNT(*) FROM login_attempts WHERE ip_address = '203.0.113.10' AND username = 'alice'")->fetchColumn();
assertTrue($history === 3, 'history rows are kept after unblocking');

// Trusted IP exceptions bypass both limits.
$db->exec("DELETE FROM login_attempts");
for ($i = 0; $i < 3; $i++) {
    Security::recordFailedAttempt($ip, 'alice', 'test-agent');
}
assertTrue(Security::tooManyAttempts($ip, 'alice'), 'alice blocked before adding the exception');
assertTrue(Security::addIpException($ip), 'IP exception is stored');
assertFalse(Security::tooManyAttempts($ip, 'alice'), 'trusted IP bypasses the account limit');
assertFalse(in_array($ip, array_column(Security::activeBlocks(), 'ip_address'), true), 'trusted IP is not listed as an active block');
assertTrue(Security::removeIpException($ip), 'IP exception is removed');
assertTrue(Security::tooManyAttempts($ip, 'alice'), 'account limit applies again after removing the exception');
assertTrue(in_array($ip, array_column(Security::activeBlocks(), 'ip_address'), true), 'IP is listed as an active block again');

// Global per-IP limit stops password spraying across many accounts.
$db->exec("DELETE FROM login_attempts");
for ($i = 0; $i < 10; $i++) {
    Security::recordFailedAttempt($ip, 'spray-' . $i, 'test-agent');
}
assertTrue(Security::tooManyAttempts($ip, 'carol'), 'global per-IP limit blocks a new account');
assertFalse(Security::tooManyAttempts('198.51.100.20', 'carol'), 'other IPs are unaffected');

// Input validation for exception entries.
assertTrue(Security::normalizeIpEntry('203.0.113.7') === '203.0.113.7', 'plain IPv4 is accepted');
assertTrue(Security::normalizeIpEntry('203.0.113.0/24') === '203.0.113.0/24', 'CIDR is accepted');
assertTrue(Security::normalizeIpEntry('203.0.113.') === '203.0.113.', 'address prefix is accepted');
assertTrue(Security::normalizeIpEntry('::1') === '::1', 'IPv6 is accepted');
assertTrue(Security::normalizeIpEntry('not-an-ip') === null, 'garbage is rejected');
assertTrue(Security::normalizeIpEntry('999.1.1.1') === null, 'invalid IPv4 is rejected');

// End-to-end: Auth::login failures for alice must not lock bob on the same IP.
$db->exec("DELETE FROM login_attempts");
$db->exec("DELETE FROM users WHERE username IN ('throttle-alice', 'throttle-bob')");
$insert = $db->prepare("INSERT INTO users (username, password_hash, email, role) VALUES (:u, :p, :e, 'editor')");
$insert->execute([
    ':u' => 'throttle-alice',
    ':p' => password_hash('correct-password', PASSWORD_DEFAULT),
    ':e' => 'throttle-alice@example.com',
]);
$insert->execute([
    ':u' => 'throttle-bob',
    ':p' => password_hash('correct-password', PASSWORD_DEFAULT),
    ':e' => 'throttle-bob@example.com',
]);

$_SERVER['REMOTE_ADDR'] = '198.51.100.30';
for ($i = 0; $i < 3; $i++) {
    assertTrue(Auth::login('throttle-alice', 'wrong-password') === 'fail', 'alice wrong password is rejected');
}
assertTrue(Auth::login('throttle-alice', 'correct-password') === 'locked', 'alice is locked out');
assertTrue(Auth::login('throttle-bob', 'correct-password') === 'ok', 'bob can still sign in from the same IP');
assertTrue(Security::tooManyAttempts('198.51.100.30', 'throttle-alice'), 'bob sign-in did not clear alice attempts');

echo "Login throttle test passed.\n";
