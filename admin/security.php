<?php
define('IN_ADMIN', true);
require_once __DIR__ . '/../core/bootstrap.php';

use Core\Audit;
use Core\Auth;
use Core\Security;

Auth::requireCapability('manage_settings');
Auth::requireSection('security');

$done = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }

    $action = (string)($_POST['action'] ?? '');
    $ip = trim((string)($_POST['ip'] ?? ''));
    $subject = trim((string)($_POST['subject'] ?? ''));

    switch ($action) {
        case 'unblock_subject':
            if ($ip !== '' && $subject !== '') {
                Security::unblockSubject($ip, $subject);
                Audit::log('security.unblock_subject', $subject, ['ip' => $ip]);
                $done = 'unblock_subject';
            }
            break;

        case 'unblock_ip':
            if ($ip !== '') {
                Security::unblockIp($ip);
                Audit::log('security.unblock_ip', $ip);
                $done = 'unblock_ip';
            }
            break;

        case 'trust_ip':
            if ($ip !== '' && Security::addIpException($ip)) {
                Audit::log('security.trust_ip', $ip);
                $done = 'trust_ip';
            } else {
                $error = 'invalid_ip';
            }
            break;

        case 'untrust_ip':
            if ($ip !== '' && Security::removeIpException($ip)) {
                Audit::log('security.untrust_ip', $ip);
                $done = 'untrust_ip';
            }
            break;

        case 'add_exception':
            $entry = trim((string)($_POST['exception'] ?? ''));
            if ($entry !== '' && Security::addIpException($entry)) {
                Audit::log('security.trust_ip', $entry);
                $done = 'trust_ip';
            } else {
                $error = 'invalid_ip';
            }
            break;
    }

    if ($done !== '' || $error !== '') {
        $query = $done !== '' ? 'done=' . urlencode($done) : 'error=' . urlencode($error);
        header('Location: security.php?' . $query);
        exit;
    }
}

$ipFilter = trim((string)($_GET['ip'] ?? ''));
$exceptions = Security::ipExceptions();
$blocks = Security::activeBlocks(50);
$attempts = Security::recentAttempts(150, $ipFilter !== '' ? $ipFilter : null);
$failed24h = Security::countFailedAttempts(24);
$window = Security::bruteForceWindow();
$maxPerAccount = Security::bruteForceMax();
$maxPerIp = Security::bruteForceIpMax();

$messages = [
    'unblock_subject' => __('The account has been unblocked for this IP address.'),
    'unblock_ip'      => __('All failed attempts for this IP address have been resolved.'),
    'trust_ip'        => __('The IP address was added to the trusted list.'),
    'untrust_ip'      => __('The IP address was removed from the trusted list.'),
];
$errors = [
    'invalid_ip' => __('Enter a valid IP address, address prefix or CIDR range.'),
];

// Flash messages arrive through the redirect (Post/Redirect/Get).
$done = is_string($_GET['done'] ?? null) ? (string)$_GET['done'] : '';
$error = is_string($_GET['error'] ?? null) ? (string)$_GET['error'] : '';

$statusLabels = [
    'active'   => __('Counted'),
    'resolved' => __('Resolved'),
    'expired'  => __('Expired'),
];

// Which addresses/accounts are actually over a limit (used for the log badges).
$blockedIps = [];
$blockedPairs = [];
foreach ($blocks as $block) {
    $blockIp = (string)$block['ip_address'];
    if (!empty($block['global_blocked'])) {
        $blockedIps[$blockIp] = true;
    }
    foreach (($block['subjects'] ?? []) as $blockSubject) {
        if (!empty($blockSubject['blocked'])) {
            $blockedPairs[$blockIp . '|' . (string)$blockSubject['username']] = true;
        }
    }
}

require_once __DIR__ . '/views/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= _e('Security & Sign-in Log') ?></h1>
        <p style="color: var(--text-muted); font-size: 13px;">
            <?= Security::sanitize(sprintf(__('Failed sign-ins from the last %d minutes are counted towards the limits below.'), $window)) ?>
        </p>
    </div>
</div>

<?php if (isset($messages[$done])): ?>
    <div class="card" style="border-left: 4px solid var(--success, #10b981); padding: 12px 16px; margin-bottom: 20px;">
        <?= Security::sanitize($messages[$done]) ?>
    </div>
<?php endif; ?>
<?php if (isset($errors[$error])): ?>
    <div class="card" style="border-left: 4px solid var(--danger, #ef4444); padding: 12px 16px; margin-bottom: 20px; color: #f87171;">
        <?= Security::sanitize($errors[$error]) ?>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 18px; margin-bottom: 24px;">
    <div class="card" style="padding: 18px;">
        <span style="display: block; font-size: 12px; color: var(--text-muted); margin-bottom: 6px;"><?= _e('Failed sign-ins (24 h)') ?></span>
        <strong style="font-size: 26px; color: var(--text-main);"><?= (int)$failed24h ?></strong>
    </div>
    <div class="card" style="padding: 18px;">
        <span style="display: block; font-size: 12px; color: var(--text-muted); margin-bottom: 6px;"><?= _e('Active blocks') ?></span>
        <strong style="font-size: 26px; color: var(--text-main);"><?= count($blocks) ?></strong>
    </div>
    <div class="card" style="padding: 18px;">
        <span style="display: block; font-size: 12px; color: var(--text-muted); margin-bottom: 6px;"><?= _e('Trusted IP addresses') ?></span>
        <strong style="font-size: 26px; color: var(--text-main);"><?= count($exceptions) ?></strong>
    </div>
    <div class="card" style="padding: 18px;">
        <span style="display: block; font-size: 12px; color: var(--text-muted); margin-bottom: 6px;"><?= _e('Limits') ?></span>
        <strong style="font-size: 14px; color: var(--text-main); display: block;"><?= sprintf(__('%d per account / %d per IP'), $maxPerAccount, $maxPerIp) ?></strong>
        <a href="settings.php?tab=security" style="font-size: 12px; color: var(--primary);"><?= _e('Change limits') ?></a>
    </div>
</div>

<!-- Active blocks -->
<div class="card" style="margin-bottom: 24px;">
    <h2 style="font-size: 15px; font-weight: 700; margin: 0 0 6px 0; color: var(--text-main);"><?= _e('Active blocks') ?></h2>
    <p style="font-size: 12px; color: var(--text-muted); margin: 0 0 16px 0;">
        <?= _e('Unblock a single account or the whole IP address. Unblocking keeps the history below.') ?>
    </p>

    <?php if (empty($blocks)): ?>
        <p style="font-size: 13px; color: var(--text-muted); margin: 0;"><?= _e('No IP address is currently blocked.') ?></p>
    <?php else: ?>
        <div class="table-container">
            <table class="pro-table">
                <thead>
                    <tr>
                        <th><?= _e('IP address') ?></th>
                        <th><?= _e('Accounts') ?></th>
                        <th><?= _e('Attempts') ?></th>
                        <th><?= _e('Last attempt') ?></th>
                        <th style="text-align: right;"><?= _e('Actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($blocks as $block): ?>
                        <tr>
                            <td>
                                <code style="font-size: 12px;"><?= Security::sanitize((string)$block['ip_address']) ?></code>
                                <?php if (!empty($block['global_blocked'])): ?>
                                    <span class="badge badge-warning" style="margin-left: 6px;"><?= _e('IP blocked') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (empty($block['subjects'])): ?>
                                    <span style="color: var(--text-muted); font-size: 12px;">&mdash;</span>
                                <?php else: ?>
                                    <div style="display: flex; flex-direction: column; gap: 6px;">
                                        <?php foreach ($block['subjects'] as $subject): ?>
                                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                                <code style="font-size: 11px;"><?= Security::sanitize((string)$subject['username']) ?></code>
                                                <span style="font-size: 11px; color: var(--text-muted);">(<?= (int)$subject['attempts'] ?>)</span>
                                                <?php if (!empty($subject['blocked'])): ?>
                                                    <span class="badge badge-warning"><?= _e('Blocked') ?></span>
                                                <?php endif; ?>
                                                <form method="POST" action="" style="margin: 0;">
                                                    <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                                                    <input type="hidden" name="action" value="unblock_subject">
                                                    <input type="hidden" name="ip" value="<?= Security::sanitize((string)$block['ip_address']) ?>">
                                                    <input type="hidden" name="subject" value="<?= Security::sanitize((string)$subject['username']) ?>">
                                                    <button type="submit" class="btn btn-secondary" style="padding: 2px 8px; font-size: 11px;"><?= _e('Unblock account') ?></button>
                                                </form>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><strong><?= (int)$block['attempts'] ?></strong></td>
                            <td style="font-size: 12px; color: var(--text-muted); white-space: nowrap;"><?= Security::sanitize((string)$block['last_attempt']) ?></td>
                            <td style="text-align: right; white-space: nowrap;">
                                <form method="POST" action="" style="display: inline; margin: 0;">
                                    <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                                    <input type="hidden" name="action" value="unblock_ip">
                                    <input type="hidden" name="ip" value="<?= Security::sanitize((string)$block['ip_address']) ?>">
                                    <button type="submit" class="btn btn-secondary" style="padding: 4px 10px; font-size: 12px;"
                                            data-confirm
                                            data-confirm-title="<?= _e('Unblock IP') ?>"
                                            data-confirm-message="<?= _e('Resolve every failed attempt from this IP address?') ?>"
                                            data-confirm-ok="<?= _e('Unblock') ?>"><?= _e('Unblock IP') ?></button>
                                </form>
                                <form method="POST" action="" style="display: inline; margin: 0;">
                                    <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                                    <input type="hidden" name="action" value="trust_ip">
                                    <input type="hidden" name="ip" value="<?= Security::sanitize((string)$block['ip_address']) ?>">
                                    <button type="submit" class="btn btn-primary" style="padding: 4px 10px; font-size: 12px;"><?= _e('Trust IP') ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Recent attempts -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 12px;">
        <div>
            <h2 style="font-size: 15px; font-weight: 700; margin: 0 0 4px 0; color: var(--text-main);"><?= _e('Recent failed sign-ins') ?></h2>
            <p style="font-size: 12px; color: var(--text-muted); margin: 0;"><?= _e('Newest first. User-Agent helps identify scripted attempts.') ?></p>
        </div>
        <form method="GET" action="security.php" style="display: flex; gap: 8px; margin: 0;">
            <input class="form-control" type="text" name="ip" value="<?= Security::sanitize($ipFilter) ?>" placeholder="<?= _e('Filter by IP') ?>" style="min-width: 180px;">
            <button type="submit" class="btn btn-secondary"><?= _e('Filter') ?></button>
            <?php if ($ipFilter !== ''): ?>
                <a href="security.php" class="btn btn-secondary"><?= _e('Reset') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($attempts)): ?>
        <p style="font-size: 13px; color: var(--text-muted); margin: 0;"><?= _e('No failed sign-ins recorded yet.') ?></p>
    <?php else: ?>
        <div style="max-height: 460px; overflow: auto;">
            <table class="pro-table" style="width: 100%;">
                <thead>
                    <tr>
                        <th><?= _e('When') ?></th>
                        <th><?= _e('IP address') ?></th>
                        <th><?= _e('Account') ?></th>
                        <th><?= _e('User-Agent') ?></th>
                        <th><?= _e('Status') ?></th>
                        <th style="text-align: right;"><?= _e('Actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attempts as $attempt): ?>
                        <?php
                        $status = (string)($attempt['status'] ?? 'expired');
                        $attemptUser = trim((string)($attempt['username'] ?? ''));
                        $attemptIp = (string)($attempt['ip_address'] ?? '');
                        ?>
                        <tr>
                            <td style="font-size: 12px; color: var(--text-muted); white-space: nowrap;"><?= Security::sanitize((string)$attempt['attempted_at']) ?></td>
                            <td><code style="font-size: 12px;"><?= Security::sanitize($attemptIp) ?></code></td>
                            <td>
                                <?php if ($attemptUser !== ''): ?>
                                    <code style="font-size: 12px;"><?= Security::sanitize($attemptUser) ?></code>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-size: 12px;">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size: 11px; color: var(--text-muted); max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= Security::sanitize((string)($attempt['user_agent'] ?? '')) ?>">
                                <?= Security::sanitize((string)($attempt['user_agent'] ?? '') ?: '—') ?>
                            </td>
                            <td>
                                <?php
                                $isBlocked = $status === 'active' && (
                                    isset($blockedIps[$attemptIp])
                                    || ($attemptUser !== '' && isset($blockedPairs[$attemptIp . '|' . $attemptUser]))
                                );
                                ?>
                                <?php if ($isBlocked): ?>
                                    <span class="badge badge-warning"><?= _e('Blocked now') ?></span>
                                <?php elseif ($status === 'active'): ?>
                                    <span style="font-size: 12px; color: var(--text-muted);"><?= Security::sanitize($statusLabels['active']) ?></span>
                                <?php elseif ($status === 'resolved'): ?>
                                    <span class="badge badge-success"><?= Security::sanitize($statusLabels['resolved']) ?></span>
                                <?php else: ?>
                                    <span style="font-size: 12px; color: var(--text-muted);"><?= Security::sanitize($statusLabels['expired']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <?php if ($status === 'active'): ?>
                                    <form method="POST" action="" style="display: inline; margin: 0;">
                                        <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                                        <input type="hidden" name="action" value="unblock_ip">
                                        <input type="hidden" name="ip" value="<?= Security::sanitize($attemptIp) ?>">
                                        <button type="submit" class="btn btn-secondary" style="padding: 2px 8px; font-size: 11px;"><?= _e('Unblock IP') ?></button>
                                    </form>
                                    <?php if ($attemptUser !== ''): ?>
                                        <form method="POST" action="" style="display: inline; margin: 0;">
                                            <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                                            <input type="hidden" name="action" value="unblock_subject">
                                            <input type="hidden" name="ip" value="<?= Security::sanitize($attemptIp) ?>">
                                            <input type="hidden" name="subject" value="<?= Security::sanitize($attemptUser) ?>">
                                            <button type="submit" class="btn btn-secondary" style="padding: 2px 8px; font-size: 11px;"><?= _e('Unblock account') ?></button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Trusted IP exceptions -->
<div class="card">
    <h2 style="font-size: 15px; font-weight: 700; margin: 0 0 6px 0; color: var(--text-main);"><?= _e('Trusted IP addresses') ?></h2>
    <p style="font-size: 12px; color: var(--text-muted); margin: 0 0 16px 0;">
        <?= _e('These addresses never trigger brute-force protection. Use an IP, an address prefix (203.0.113.) or a CIDR range (203.0.113.0/24).') ?>
    </p>

    <form method="POST" action="" style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 18px;">
        <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
        <input type="hidden" name="action" value="add_exception">
        <input class="form-control" type="text" name="exception" placeholder="203.0.113.0/24" style="flex: 1; min-width: 220px;" required>
        <button type="submit" class="btn btn-primary"><?= _e('Add trusted IP') ?></button>
    </form>

    <?php if (empty($exceptions)): ?>
        <p style="font-size: 13px; color: var(--text-muted); margin: 0;"><?= _e('No trusted IP addresses configured.') ?></p>
    <?php else: ?>
        <div style="display: flex; flex-direction: column; gap: 8px;">
            <?php foreach ($exceptions as $exception): ?>
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 8px 12px; border: 1px solid var(--border-subtle); border-radius: var(--radius-sm);">
                    <code style="font-size: 12px;"><?= Security::sanitize($exception) ?></code>
                    <form method="POST" action="" style="margin: 0;">
                        <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                        <input type="hidden" name="action" value="untrust_ip">
                        <input type="hidden" name="ip" value="<?= Security::sanitize($exception) ?>">
                        <button type="submit" class="btn btn-danger-ghost" style="padding: 4px 10px; font-size: 12px;"
                                data-confirm
                                data-confirm-title="<?= _e('Remove trusted IP') ?>"
                                data-confirm-message="<?= _e('Brute-force protection will apply to this address again.') ?>"
                                data-confirm-ok="<?= _e('Remove') ?>"><?= _e('Remove') ?></button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/views/footer.php'; ?>
