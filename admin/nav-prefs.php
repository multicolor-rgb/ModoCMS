<?php
declare(strict_types=1);

define('IN_ADMIN', true);
require_once __DIR__ . '/../core/bootstrap.php';

use Core\Auth;
use Core\Security;

if (!Auth::check()) {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Security::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit('Invalid CSRF token');
}

$action = (string)($_POST['action'] ?? '');
if ($action === 'apply_nav_preset') {
    $preset = (string)($_POST['preset'] ?? 'grouped');
    if (!in_array($preset, Auth::navPresetNames(), true)) {
        $preset = 'grouped';
    }
    $prefs = Auth::navPreset($preset);
    $prefs['align'] = Auth::navPrefs()['align'];
    \Core\Audit::log('settings.nav_preset', 'user:' . Auth::id(), ['preset' => $preset]);
} elseif ($action === 'save_nav_prefs') {
    $prefs = Auth::navPrefsFromPost($_POST, Auth::navPrefs());
    \Core\Audit::log('settings.nav_layout', 'user:' . Auth::id(), ['hidden' => $prefs['hidden'], 'dropdowns' => $prefs['dropdowns']]);
} else {
    http_response_code(422);
    exit('Unknown action');
}

if (!Auth::saveNavPrefs($prefs)) {
    http_response_code(500);
    exit('Could not save the navigation layout');
}

header('Location: profile.php?nav_saved=1#profile-navigation');
exit;
