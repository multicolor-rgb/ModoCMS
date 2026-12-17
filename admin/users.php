<?php
define('IN_ADMIN', true);
require_once __DIR__ . '/../core/bootstrap.php';
use Core\Auth;
use Core\Database;
use Core\Security;

Auth::requireCapability('manage_users');
Auth::requireSection('users');

$db = Database::getConnection();
$message = '';
$error = '';
$sections = Auth::adminSections();

if (isset($_GET['saved'])) {
    $message = __('Hidden sections saved.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_user') {
    if (!Security::verifyCsrfToken($_POST['csrf_token'] ?? '')) die('Invalid CSRF');

    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'editor';

    if (!in_array($role, ['admin', 'editor', 'author'], true)) $role = 'editor';

    if ($username && $email && strlen($password) >= 8) {
        try {
            $stmt = $db->prepare("INSERT INTO users (username, email, password_hash, role) VALUES (:u, :e, :p, :r)");
            $stmt->execute([
                ':u' => $username,
                ':e' => $email,
                ':p' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
                ':r' => $role
            ]);
            \Core\Audit::log('user.create', 'user:' . (int)$db->lastInsertId());
            $message = __('User added successfully.');
        } catch (\PDOException $e) {
            $message = 'Username or email already exists.';
        }
    } else {
        $message = __('Password must be at least 8 characters.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_user') {
    if (!Security::verifyCsrfToken($_POST['csrf_token'] ?? '')) die('Invalid CSRF');

    $delId = (int)($_POST['id'] ?? 0);
    if ($delId > 0 && $delId !== Auth::id()) {
        $db->prepare("DELETE FROM users WHERE id = :id")->execute([':id' => $delId]);
        \Core\Audit::log('user.delete', 'user:' . $delId);
        header('Location: users.php');
        exit;
    }

    $message = 'You cannot delete your own account.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_sections') {
    if (!Security::verifyCsrfToken($_POST['csrf_token'] ?? '')) die('Invalid CSRF');

    $targetId = (int)($_POST['user_id'] ?? 0);
    if ($targetId <= 0) {
        $error = __('User not found.');
    } elseif ($targetId === Auth::id()) {
        $error = __('You cannot change hidden sections for your own account.');
    } else {
        $stmt = $db->prepare("SELECT id FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $targetId]);

        if (!$stmt->fetchColumn()) {
            $error = __('User not found.');
        } else {
            $raw = $_POST['hidden_sections'] ?? [];
            $raw = is_array($raw) ? array_map('strval', array_filter($raw, 'is_scalar')) : [];
            $selected = array_values(array_intersect(array_keys($sections), $raw));

            $stmt = $db->prepare("UPDATE users SET hidden_sections = :sections WHERE id = :id");
            $stmt->execute([
                ':sections' => json_encode($selected, JSON_UNESCAPED_UNICODE),
                ':id'       => $targetId,
            ]);
            \Core\Audit::log('user.sections.update', 'user:' . $targetId, ['hidden_sections' => $selected]);

            header('Location: users.php?saved=1');
            exit;
        }
    }
}

$editId = (int)($_GET['edit'] ?? 0);
$editUser = null;
if ($editId > 0) {
    if ($editId === Auth::id()) {
        $error = __('You cannot change hidden sections for your own account.');
    } else {
        $stmt = $db->prepare("SELECT id, username, email, role, hidden_sections FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $editId]);
        $editUser = $stmt->fetch() ?: null;
        if (!$editUser) {
            $error = __('User not found.');
        }
    }
}

$users = $db->query("SELECT id, username, email, role, hidden_sections, created_at FROM users ORDER BY id ASC")->fetchAll();
require_once __DIR__ . '/views/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= _e('Users & Permissions') ?></h1>
        <p style="color: var(--text-muted); font-size: 13px;"><?= _e('Manage your editorial team and access rights') ?></p>
    </div>
</div>

<?php if ($message): ?>
    <div class="card" style="border-left: 4px solid var(--primary); padding: 12px; margin-bottom: 20px;">
        <?= Security::sanitize($message) ?>
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="card" style="border-left: 4px solid var(--danger, #ef4444); padding: 12px; margin-bottom: 20px;">
        <?= Security::sanitize($error) ?>
    </div>
<?php endif; ?>

<?php if ($editUser): ?>
    <?php $hiddenForEdit = Auth::decodeHiddenSections(isset($editUser['hidden_sections']) ? (string) $editUser['hidden_sections'] : null); ?>
    <div class="card" style="margin-bottom: 24px;">
        <h2 style="font-size: 15px; font-weight: 600; margin-bottom: 6px;">
            <?= Security::sanitize(sprintf(__('Hidden sections for: %s'), (string) $editUser['username'])) ?>
        </h2>
        <p style="color: var(--text-muted); font-size: 13px; margin-bottom: 16px;">
            <?= _e('Select the sections that are hidden for this user. Hidden sections disappear from the menu and cannot be opened directly.') ?>
        </p>
        <form method="POST" action="users.php">
            <input type="hidden" name="action" value="save_sections">
            <input type="hidden" name="user_id" value="<?= (int) $editUser['id'] ?>">
            <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 10px 18px; margin-bottom: 18px;">
                <?php foreach ($sections as $key => $label): ?>
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 13px;">
                        <input type="checkbox" name="hidden_sections[]" value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"<?= in_array($key, $hiddenForEdit, true) ? ' checked' : '' ?>>
                        <span><?= Security::sanitize($label) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-primary"><?= _e('Save changes') ?></button>
                <a href="users.php" class="btn btn-secondary"><?= _e('Cancel') ?></a>
            </div>
        </form>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 24px;">
    <div class="table-container">
        <table class="pro-table">
            <thead>
                <tr><th><?= _e('Username') ?></th><th><?= _e('Email Address') ?></th><th><?= _e('Role') ?></th><th><?= _e('Hidden sections') ?></th><th><?= _e('Updated') ?></th><th style="text-align: right;"><?= _e('Actions') ?></th></tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <?php
                    $hidden = Auth::decodeHiddenSections(isset($u['hidden_sections']) ? (string) $u['hidden_sections'] : null);
                    $hiddenLabels = array_map(static fn (string $key): string => $sections[$key] ?? $key, $hidden);
                    ?>
                    <tr>
                        <td><strong><?= Security::sanitize($u['username']) ?></strong></td>
                        <td style="color: var(--text-muted);"><?= Security::sanitize($u['email']) ?></td>
                        <td><span class="badge <?= $u['role'] === 'admin' ? 'badge-warning' : 'badge-success' ?>"><?= strtoupper(Security::sanitize($u['role'])) ?></span></td>
                        <td style="color: var(--text-muted); font-size: 12px; max-width: 220px;">
                            <?= empty($hiddenLabels) ? '&mdash;' : Security::sanitize(implode(', ', $hiddenLabels)) ?>
                        </td>
                        <td style="color: var(--text-muted); font-size: 12px;"><?= $u['created_at'] ?></td>
                        <td style="text-align: right;">
                            <?php if ($u['id'] !== Auth::id()): ?>
                                <a href="users.php?edit=<?= (int)$u['id'] ?>" class="btn btn-secondary" style="padding: 4px 10px; font-size: 12px;"><?= _e('Sections') ?></a>
                                <form method="POST" action="" style="display: inline;">
                                    <input type="hidden" name="action" value="delete_user">
                                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                                    <button type="submit"
                                            class="btn btn-danger-ghost" style="padding: 4px 10px; font-size: 12px;"
                                            data-confirm
                                            data-confirm-title="<?= _e('Delete User') ?>"
                                            data-confirm-message="<?= _e('Delete this user account permanently? This action cannot be undone.') ?>"
                                            data-confirm-ok="<?= _e('Delete') ?>"
                                            data-confirm-danger><?= _e('Delete') ?></button>
                                </form>
                            <?php else: ?>
                                <span style="color: var(--text-muted); font-size: 12px;">(You)</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2 style="font-size: 15px; font-weight: 600; margin-bottom: 16px;"><?= _e('Create New User') ?></h2>
        <form method="POST" action="">
            <input type="hidden" name="action" value="add_user">
            <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
            <div class="form-group">
                <label class="form-label" for="username"><?= _e('Username') ?></label>
                <input class="form-control" type="text" id="username" name="username" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="email"><?= _e('Email Address') ?></label>
                <input class="form-control" type="email" id="email" name="email" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="password"><?= _e('Password') ?></label>
                <input class="form-control" type="password" id="password" name="password" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="role"><?= _e('Role in System') ?></label>
                <select class="form-control" name="role" id="role">
                    <option value="editor"><?= _e('Editor (Manage all content)') ?></option>
                    <option value="author"><?= _e('Author (Create & edit own content)') ?></option>
                    <option value="admin"><?= _e('Administrator (Full system control)') ?></option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary" style="width: 100%;"><?= _e('Create Account') ?></button>
        </form>
    </div>
</div>
<?php require_once __DIR__ . '/views/footer.php'; ?>
