<?php
declare(strict_types=1);

define('IN_ADMIN', true);
require_once __DIR__ . '/../core/bootstrap.php';

use Core\Auth;
use Core\Security;

header('Content-Type: application/json; charset=utf-8');

if (!Auth::check()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$token = (string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!Security::verifyCsrfToken($token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$layout = strtolower(trim((string)($_POST['layout'] ?? '')));
if (!in_array($layout, ['vertical', 'horizontal'], true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid layout']);
    exit;
}

if (!Auth::setAdminNavLayout($layout)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not save the layout']);
    exit;
}

\Core\Audit::log('settings.admin_nav_layout', 'user:' . Auth::id(), ['layout' => $layout]);

echo json_encode(['ok' => true, 'layout' => $layout]);
