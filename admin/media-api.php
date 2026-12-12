<?php
declare(strict_types=1);

define('IN_ADMIN', true);
require_once __DIR__ . '/../core/bootstrap.php';

use Core\Auth;
use Core\MediaLibrary;

header('Content-Type: application/json; charset=utf-8');

if (!Auth::check()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'unauthorized']);
    exit;
}

if (!Auth::can('manage_media') && !Auth::can('manage_pages')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'forbidden']);
    exit;
}

$folderParam = $_GET['folder'] ?? null;
$folder = null; // all folders
if (is_string($folderParam) && $folderParam !== '__all__') {
    if ($folderParam === '' || $folderParam === 'root') {
        $folder = '';
    } else {
        $resolved = MediaLibrary::resolveFolder($folderParam);
        if ($resolved === null) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'invalid_folder']);
            exit;
        }
        $folder = basename($resolved);
    }
}

$limit = max(1, min(100, (int) ($_GET['limit'] ?? 24)));
$offset = max(0, (int) ($_GET['offset'] ?? 0));
$all = MediaLibrary::listImages($folder, $folder === null);
$total = count($all);
$items = MediaLibrary::listImages($folder, $folder === null, $limit, $offset);

$payload = [];
foreach ($items as $item) {
    $path = (string) ($item['path'] ?? '');
    if ($path === '') {
        continue;
    }
    $payload[] = [
        'url'      => (string) ($item['url'] ?? ''),
        'name'     => (string) ($item['name'] ?? basename($path)),
        'folder'   => (string) ($item['folder'] ?? ''),
        'thumb'    => MediaLibrary::thumbnailUrl($path, 160),
        'thumb2x'  => MediaLibrary::thumbnailUrl($path, 240),
    ];
}

echo json_encode([
    'ok'     => true,
    'total'  => $total,
    'offset' => $offset,
    'limit'  => $limit,
    'items'  => $payload,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
