<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require __DIR__ . '/../core/Version.php';
require __DIR__ . '/../core/PluginCatalog.php';
require __DIR__ . '/../core/PluginInstaller.php';

use Core\PluginCatalog;
use Core\PluginInstaller;

function assertSameValue($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}\nExpected: " . var_export($expected, true) . "\nActual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
}

function assertTrue(bool $condition, string $message): void
{
    assertSameValue(true, $condition, $message);
}

// Version constraints used by plugins.json.
assertTrue(PluginCatalog::requirementSatisfied('>=8.0', '8.3.0'), 'PHP minimum is met');
assertSameValue(false, PluginCatalog::requirementSatisfied('>=9.0', '8.3.0'), 'PHP maximum rejects an older runtime');
assertTrue(PluginCatalog::requirementSatisfied('>=8.0 <9.0', '8.3.0'), 'range constraint');
assertTrue(PluginCatalog::requirementSatisfied('8.0', '8.0.0'), 'plain version means minimum');
assertTrue(PluginCatalog::requirementSatisfied('^8.0', '8.4.0'), 'caret constraint');
assertSameValue(false, PluginCatalog::requirementSatisfied('>=3.0', '2.9.0'), 'Modo version constraint');

// Downloads may only come from the ModoCMS-Plugins organisation.
assertTrue(PluginCatalog::isAllowedDownloadUrl('https://github.com/ModoCMS-Plugins/plugin-demo/archive/refs/heads/main.zip'), 'GitHub archive URL');
assertSameValue(false, PluginCatalog::isAllowedDownloadUrl('https://github.com/other/plugin-demo/archive/refs/heads/main.zip'), 'foreign GitHub repository');
assertSameValue(false, PluginCatalog::isAllowedDownloadUrl('http://github.com/ModoCMS-Plugins/plugin-demo/archive/refs/heads/main.zip'), 'plain HTTP is rejected');
assertSameValue(false, PluginCatalog::isAllowedDownloadUrl('https://example.com/plugin.zip'), 'foreign host is rejected');

$valid = PluginCatalog::normalizeEntry([
    'id'           => 'demo',
    'name'         => 'Demo Plugin',
    'version'      => '1.2.3',
    'summary'      => ['pl' => 'Opis', 'en' => 'Description'],
    'download'     => [
        'url'    => 'https://github.com/ModoCMS-Plugins/plugin-demo/archive/refs/heads/main.zip',
        'target' => 'plugins/somewhere-else',
        'entry'  => 'demo.php',
    ],
    'requires'     => ['php' => '>=8.0', 'modo' => '>=3.0'],
]);
assertTrue(is_array($valid), 'valid catalog entry is normalised');
assertSameValue('demo', $valid['id'], 'identifier');
assertSameValue('plugins/demo', $valid['download']['target'], 'target is always plugins/<id>');
assertSameValue('demo.php', $valid['download']['entry'], 'entry file');
assertSameValue('>=8.0', $valid['requires']['php'], 'PHP requirement');

assertSameValue(null, PluginCatalog::normalizeEntry([
    'id'       => '../evil',
    'download' => ['url' => 'https://github.com/ModoCMS-Plugins/plugin-demo/archive/refs/heads/main.zip'],
]), 'unsafe identifier is rejected');
assertSameValue(null, PluginCatalog::normalizeEntry([
    'id'       => 'demo',
    'download' => ['url' => 'https://evil.example/plugin.zip'],
]), 'unsafe download URL is rejected');

assertTrue(PluginInstaller::isSafeIdentifier('modo-form'), 'safe identifier');
assertTrue(PluginInstaller::isSafeIdentifier('hello-world.php'), 'single-file identifier');
assertSameValue(false, PluginInstaller::isSafeIdentifier('../modo-form'), 'path traversal is rejected');
assertSameValue(false, PluginInstaller::isSafeIdentifier('.htaccess'), 'dotfiles are rejected');
assertTrue(PluginInstaller::isBundled('modo-gallery'), 'bundled plugin detection');
assertSameValue(false, PluginInstaller::isBundled('modo-watermark'), 'catalog plugin is not bundled');

echo "OK plugin catalog\n";
