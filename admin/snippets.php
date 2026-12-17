<?php
define('IN_ADMIN', true);
require_once __DIR__ . '/../core/bootstrap.php';

use Core\Auth;
use Core\Database;
use Core\Security;

Auth::requireCapability('manage_settings');
Auth::requireSection('snippets');

$editorEngine = Auth::editorEngine();
$tiptapPreset = \Core\Router::getOption('tiptap_preset', 'standard') === 'basic' ? 'basic' : 'standard';
$quillPreset = (string) \Core\Router::getOption('quill_preset', 'standard');
if (!in_array($quillPreset, ['basic', 'standard', 'advanced', 'custom'], true)) {
    $quillPreset = 'standard';
}
$quillCustom = (string) \Core\Router::getOption('quill_custom_toolbar', '');
require_once __DIR__ . '/views/tiptap-labels.php';
require_once __DIR__ . '/views/quill-labels.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    \Core\PageCache::purge();
}

$db = Database::getConnection();

$message = '';
$messageType = 'success';

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$form = ['id' => 0, 'name' => '', 'label' => '', 'content' => '', 'enabled' => 1];

// Handle create / update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    if (!Security::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }

    $snippetId = (int) ($_POST['id'] ?? 0);
    $name = \Core\Slug::slugify((string) ($_POST['name'] ?? ''));
    $label = trim((string) ($_POST['label'] ?? ''));
    $content = (string) ($_POST['content'] ?? '');
    $enabled = !empty($_POST['enabled']) ? 1 : 0;

    $form = ['id' => $snippetId, 'name' => $name, 'label' => $label, 'content' => $content, 'enabled' => $enabled];

    if ($name === '') {
        $message = 'Name is required.';
        $messageType = 'danger';
    } else {
        try {
            if ($snippetId > 0) {
                $stmt = $db->prepare("UPDATE snippets SET name = :n, label = :l, content = :c, enabled = :e, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
                $stmt->execute([':n' => $name, ':l' => $label, ':c' => $content, ':e' => $enabled, ':id' => $snippetId]);
            } else {
                $stmt = $db->prepare("INSERT INTO snippets (name, label, content, enabled) VALUES (:n, :l, :c, :e)");
                $stmt->execute([':n' => $name, ':l' => $label, ':c' => $content, ':e' => $enabled]);
                $snippetId = (int) $db->lastInsertId();
            }
            header('Location: snippets.php?edit=' . $snippetId . '&saved=1');
            exit;
        } catch (\PDOException $e) {
            $message = 'A snippet with that name already exists.';
            $messageType = 'danger';
        }
    }
}

// Handle delete (POST only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!Security::verifyCsrfToken((string) ($_POST['csrf_token'] ?? ''))) die('Invalid CSRF');
    $stmt = $db->prepare("DELETE FROM snippets WHERE id = :id");
    $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
    \Core\Audit::log('snippet.delete', 'snippet:' . (int) ($_POST['id'] ?? 0));
    header('Location: snippets.php?deleted=1');
    exit;
}

// Handle enable/disable toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle') {
    if (!Security::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }
    $stmt = $db->prepare("UPDATE snippets SET enabled = CASE WHEN enabled = 1 THEN 0 ELSE 1 END, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
    header('Location: snippets.php?saved=1');
    exit;
}

// Load the snippet being edited
if ($editId > 0) {
    $stmt = $db->prepare("SELECT * FROM snippets WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $editId]);
    $found = $stmt->fetch();
    if ($found) {
        $form = $found;
    }
}

$allSnippets = $db->query("SELECT * FROM snippets ORDER BY name ASC")->fetchAll();

require_once __DIR__ . '/views/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title"><?= _e('Reusable Snippets') ?></h1>
        <p style="color: var(--text-muted); font-size: 13px;"><?= _e('Global HTML/text blocks. Insert them anywhere with the [snippet:name] shortcode.') ?></p>
    </div>
</div>

<?php if (isset($_GET['saved']) && $message === ''): ?>
    <div class="card" style="border-left: 4px solid var(--success); padding: 12px; margin-bottom: 20px;">
        <?= _e('Snippet saved successfully.') ?>
    </div>
<?php elseif (isset($_GET['deleted'])): ?>
    <div class="card" style="border-left: 4px solid var(--success); padding: 12px; margin-bottom: 20px;">
        <?= _e('Snippet deleted successfully.') ?>
    </div>
<?php endif; ?>

<?php if ($message !== ''): ?>
    <div class="card" style="border-left: 4px solid var(--<?= $messageType === 'danger' ? 'danger' : 'success' ?>); padding: 12px; margin-bottom: 20px;">
        <?= Security::sanitize($message) ?>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
    <div class="card">
        <h2 style="font-size: 15px; font-weight: 600; margin-bottom: 16px;">
            <?= $form['id'] > 0 ? _e('Edit Snippet') : _e('New Snippet') ?>
        </h2>

        <form method="POST" action="snippets.php">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
            <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

            <div class="form-group">
                <label class="form-label" for="name"><?= _e('Snippet Name') ?></label>
                <input class="form-control" type="text" id="name" name="name" value="<?= Security::sanitize((string) $form['name']) ?>" placeholder="footer-cta" pattern="[A-Za-z0-9_\-]+" required>
                <small style="color: var(--text-muted);"><?= _e('Letters, numbers, hyphens and underscores only.') ?></small>
            </div>

            <div class="form-group">
                <label class="form-label" for="label"><?= _e('Label') ?></label>
                <input class="form-control" type="text" id="label" name="label" value="<?= Security::sanitize((string) $form['label']) ?>" placeholder="<?= _e('Footer call to action') ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="content"><?= _e('Content') ?></label>
                <textarea class="form-control" id="snippet-editor" name="content" rows="12" placeholder="<p>...</p>"><?= htmlspecialchars((string) $form['content'], ENT_QUOTES, 'UTF-8') ?></textarea>
                <?php if ($editorEngine === 'tiptap'): ?>
                    <div id="snippet-editor-tiptap"></div>
                <?php elseif ($editorEngine === 'quill'): ?>
                    <div id="snippet-editor-quill"></div>
                <?php endif; ?>
                <small style="color: var(--text-muted);"><?= _e('Accepts HTML or plain text. Nested [snippet:...] tags are supported.') ?></small>
            </div>

            <div class="form-group">
                <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; cursor: pointer;">
                    <input type="checkbox" name="enabled" value="1" <?= !empty($form['enabled']) ? 'checked' : '' ?>>
                    <?= _e('Enabled') ?>
                </label>
            </div>

            <div style="display: flex; gap: 8px; align-items: center;">
                <button type="submit" class="btn btn-primary"><?= _e('Save Snippet') ?></button>
                <?php if ($form['id'] > 0): ?>
                    <a href="snippets.php" class="btn btn-secondary"><?= _e('New Snippet') ?></a>
                <?php endif; ?>
            </div>

            <?php if (class_exists(\Core\Hooks::class)) { \Core\Hooks::doAction('admin-edit-form', (int) $form['id']); } ?>
        </form>
    </div>
    <div class="card">
        <h2 style="font-size: 15px; font-weight: 600; margin-bottom: 16px;"><?= _e('Snippets') ?></h2>

        <?php if (empty($allSnippets)): ?>
            <p style="color: var(--text-muted); font-size: 13px;"><?= _e('No snippets yet. Create your first reusable block.') ?></p>
        <?php else: ?>
            <div class="table-container" style="overflow-x: auto;">
            <table class="pro-table">
                <thead>
                    <tr>
                        <th><?= _e('Snippet Name') ?></th>
                        <th><?= _e('Shortcode') ?></th>
                        <th><?= _e('Status') ?></th>
                        <th style="width: 170px;"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($allSnippets as $s): ?>
                        <tr>
                            <td>
                                <a href="snippets.php?edit=<?= (int) $s['id'] ?>" style="font-weight: 600; color: var(--text-main); text-decoration: none;">
                                    <?= Security::sanitize((string) $s['name']) ?>
                                </a>
                                <?php if (!empty($s['label'])): ?>
                                    <div style="font-size: 11px; color: var(--text-muted);"><?= Security::sanitize((string) $s['label']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 6px;">
                                    <code style="font-size: 12px;">[snippet:<?= Security::sanitize((string) $s['name']) ?>]</code>
                                    <button type="button" class="btn btn-secondary copy-shortcode" data-shortcode="[snippet:<?= Security::sanitize((string) $s['name']) ?>]" style="padding: 2px 8px; font-size: 11px;"><?= _e('Copy') ?></button>
                                </div>
                            </td>
                            <td>
                                <?php if (!empty($s['enabled'])): ?>
                                    <span class="badge" style="background:#dcfce7; color:#166534; font-size:11px;"><?= _e('Enabled') ?></span>
                                <?php else: ?>
                                    <span class="badge" style="background:#fee2e2; color:#991b1b; font-size:11px;"><?= _e('Disabled') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display: flex; gap: 6px; justify-content: flex-end;">
                                    <form method="POST" action="snippets.php" style="margin:0;">
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                                        <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                        <button type="submit" class="btn btn-secondary" style="padding: 2px 8px; font-size: 11px;">
                                            <?= !empty($s['enabled']) ? _e('Disable') : _e('Enable') ?>
                                        </button>
                                    </form>
                                    <a href="snippets.php?edit=<?= (int) $s['id'] ?>" class="btn btn-secondary" style="padding: 2px 8px; font-size: 11px;"><?= _e('Edit') ?></a>
                                    <form method="POST" action="snippets.php" style="margin:0;" onsubmit="return confirm('<?= _e('Delete this snippet? Pages using it will render an empty block.') ?>');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                        <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                                        <button type="submit" class="btn btn-danger-ghost" style="padding: 2px 8px; font-size: 11px;"><?= _e('Delete') ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.querySelectorAll('.copy-shortcode').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const text = btn.getAttribute('data-shortcode') || '';
        const done = function () {
            const original = btn.textContent;
            btn.textContent = '<?= _e('Copied!') ?>';
            setTimeout(function () { btn.textContent = original; }, 1500);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done).catch(done);
        } else {
            const tmp = document.createElement('textarea');
            tmp.value = text;
            document.body.appendChild(tmp);
            tmp.select();
            try { document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(tmp);
            done();
        }
    });
});
</script>

<?php if ($editorEngine === 'tinymce'): ?>
<script src="assets/vendor/tinymce/tinymce.min.js"></script>
<script src="assets/js/grid-editor.js"></script>
<?php elseif ($editorEngine === 'tiptap'): ?>
<link rel="stylesheet" href="assets/css/tiptap-editor.css">
<script src="assets/vendor/tiptap/tiptap.min.js"></script>
<script src="assets/js/modo-tiptap.js"></script>
<?php elseif ($editorEngine === 'quill'): ?>
<link rel="stylesheet" href="assets/vendor/quill/quill.snow.css">
<link rel="stylesheet" href="assets/css/quill-editor.css">
<script src="assets/vendor/quill/quill.min.js"></script>
<script src="assets/js/modo-quill.js"></script>
<?php else: ?>
<link rel="stylesheet" href="assets/vendor/codemirror/codemirror.min.css">
<link rel="stylesheet" href="assets/vendor/codemirror/dracula.min.css">
<script src="assets/vendor/codemirror/codemirror.min.js"></script>
<script src="assets/vendor/codemirror/mode/xml/xml.min.js"></script>
<script src="assets/vendor/codemirror/mode/javascript/javascript.min.js"></script>
<script src="assets/vendor/codemirror/mode/css/css.min.js"></script>
<script src="assets/vendor/codemirror/mode/htmlmixed/htmlmixed.min.js"></script>
<?php endif; ?>
<script>
    window.MODO_GRID_CSS = <?= json_encode(\Core\CssFramework::editorContentCss(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.MODO_GRID_STYLE = <?= json_encode(\Core\CssFramework::editorContentStyle(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.MODO_GRID_GUIDE = <?= json_encode(\Core\CssFramework::editorGuideCss(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.MODO_EDITOR_BASE_STYLE = <?= json_encode('*,*::before,*::after{box-sizing:border-box}html,body{overflow-x:hidden}body{padding:10px}', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.MODO_GRID = <?= json_encode(\Core\CssFramework::gridConfig(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.MODO_THEME_CSS = <?= json_encode(\Core\ThemeEditorStyles::contentCss(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.MODO_THEME_STYLE = <?= json_encode(\Core\ThemeEditorStyles::contentStyle(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.MODO_THEME_BODY_CLASS = <?= json_encode(\Core\ThemeEditorStyles::bodyClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<script>
(function () {
    const engine = <?= json_encode($editorEngine) ?>;
    const ta = document.getElementById('snippet-editor');
    if (!ta) return;
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    let tiptapEditor = null;
    let quillEditor = null;
    let htmlCm = null;

    if (engine === 'tiptap') {
        const host = document.getElementById('snippet-editor-tiptap');
        if (!host || typeof window.ModoTiptap === 'undefined') return;
        tiptapEditor = window.ModoTiptap.create({
            host: host,
            content: ta.value,
            preset: <?= json_encode($tiptapPreset) ?>,
            placeholder: <?= json_encode(__('Start writing...')) ?>,
            labels: <?= json_encode(modo_tiptap_labels(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
            onChange: function (html) { ta.value = html; }
        });
        ta.style.display = 'none';
    } else if (engine === 'quill') {
        const host = document.getElementById('snippet-editor-quill');
        if (!host || typeof window.ModoQuill === 'undefined') return;
        quillEditor = window.ModoQuill.create({
            host: host,
            content: ta.value,
            preset: <?= json_encode($quillPreset) ?>,
            customToolbar: <?= json_encode($quillCustom, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
            placeholder: <?= json_encode(__('Start writing...')) ?>,
            labels: <?= json_encode(modo_quill_labels(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
            onChange: function (html) { ta.value = html; }
        });
        ta.style.display = 'none';
    } else if (engine === 'html') {
        if (typeof CodeMirror === 'undefined') return;
        htmlCm = CodeMirror.fromTextArea(ta, {
            mode: 'htmlmixed',
            lineNumbers: true,
            lineWrapping: true,
            theme: isDark ? 'dracula' : 'default'
        });
        htmlCm.setSize(null, 420);
    }

    document.addEventListener('submit', function () {
        if (tiptapEditor) ta.value = tiptapEditor.getHTML();
        if (quillEditor) ta.value = quillEditor.getHTML();
        if (htmlCm) htmlCm.save();
    }, true);

    if (engine !== 'tinymce') return;
    if (typeof tinymce === 'undefined') return;
    tinymce.init({
        selector: '#snippet-editor',
        height: 420,
        menubar: false,
        plugins: 'advlist autolink lists link image charmap preview anchor searchreplace visualblocks code fullscreen table wordcount',
        toolbar: 'undo redo | blocks | bold italic underline strikethrough | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link image table | code fullscreen',
        skin: isDark ? 'oxide-dark' : 'oxide',
        content_css: ['default'].concat(
            window.MODO_GRID_CSS || [],
            window.MODO_THEME_CSS || []
        ),
        content_style: (window.MODO_EDITOR_BASE_STYLE || '') + (window.MODO_THEME_STYLE || '') + (window.MODO_GRID_GUIDE || '') + (window.MODO_GRID_STYLE || ''),
        body_class: window.MODO_THEME_BODY_CLASS || '',
        relative_urls: false,
        remove_script_host: false,
        images_upload_handler: (blobInfo) => new Promise((resolve, reject) => {
            const fd = new FormData();
            fd.append('file', blobInfo.blob(), blobInfo.filename());
            fd.append('csrf', window.MODO_CSRF || '');
            fetch('upload.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then((r) => r.json())
                .then((d) => (d && d.location) ? resolve(d.location) : reject((d && d.error) || 'Upload failed'))
                .catch(() => reject('Upload failed'));
        }),
        automatic_uploads: true,
        file_picker_types: 'image'
    });
})();
</script>

<?php require_once __DIR__ . '/views/footer.php'; ?>


