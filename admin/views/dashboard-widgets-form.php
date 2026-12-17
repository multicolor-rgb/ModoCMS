<?php
/**
 * Shared dashboard layout form: columns, widget visibility, full width and order.
 *
 * Expected variables:
 * - array $dashFormPrefs    Auth::dashboardPrefs() / Auth::defaultDashboardPrefs()
 * - array $dashFormWidgets  Auth::dashboardWidgets()
 * - string $dashFormId      unique form id prefix
 * - bool   $dashAjax        save through dashboard-layout.php without reload
 * - string $dashFormAction  POST action value
 * - string $dashFormTarget  form action URL ('' = current page)
 * - bool   $dashShowReset   show the "Reset to default" button
 * - string $dashSubmitLabel submit button label
 * - bool   $dashShowStatus  show the inline status message
 */
$dashFormAction = $dashFormAction ?? 'save_dashboard';
$dashFormTarget = $dashFormTarget ?? '';
$dashAjax = $dashAjax ?? false;
$dashShowReset = $dashShowReset ?? false;
$dashSubmitLabel = $dashSubmitLabel ?? __('Save dashboard');
$dashShowStatus = $dashShowStatus ?? true;

$formOrder = $dashFormPrefs['order'];
foreach (array_keys($dashFormWidgets) as $formWidgetKey) {
    if (!in_array($formWidgetKey, $formOrder, true)) {
        $formOrder[] = $formWidgetKey;
    }
}
$formAttrs = 'data-dashboard-form';
if ($dashAjax) {
    $formAttrs .= ' data-dashboard-ajax="1" data-dashboard-endpoint="dashboard-layout.php"';
}
?>
<form method="POST" action="<?= htmlspecialchars($dashFormTarget, ENT_QUOTES, 'UTF-8') ?>" id="<?= htmlspecialchars($dashFormId, ENT_QUOTES, 'UTF-8') ?>" <?= $formAttrs ?>>
    <input type="hidden" name="action" value="<?= htmlspecialchars($dashFormAction, ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="csrf_token" value="<?= \Core\Security::generateCsrfToken() ?>">
    <input type="hidden" name="dashboard_order" value="<?= htmlspecialchars(implode(',', $formOrder), ENT_QUOTES, 'UTF-8') ?>">

    <div class="form-group" style="max-width: 220px;">
        <label class="form-label" for="<?= htmlspecialchars($dashFormId, ENT_QUOTES, 'UTF-8') ?>_columns"><?= _e('Grid columns') ?></label>
        <select class="form-control" name="dashboard_columns" id="<?= htmlspecialchars($dashFormId, ENT_QUOTES, 'UTF-8') ?>_columns">
            <?php foreach ([1, 2, 3, 4] as $colCount): ?>
                <option value="<?= $colCount ?>" <?= (int)$dashFormPrefs['columns'] === $colCount ? 'selected' : '' ?>><?= $colCount ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <label class="form-label"><?= _e('Widgets') ?></label>
    <ul class="dash-widget-list" data-dashboard-list>
        <?php foreach ($formOrder as $wKey): if (!isset($dashFormWidgets[$wKey])) continue; ?>
        <li class="dash-widget-row" data-widget-row data-key="<?= htmlspecialchars($wKey, ENT_QUOTES, 'UTF-8') ?>" draggable="true">
            <span class="dash-widget-handle" title="<?= _e('Drag to reorder') ?>">&#8942;&#8942;</span>
            <label class="dash-widget-label">
                <input type="checkbox" name="dashboard_show[]" value="<?= htmlspecialchars($wKey, ENT_QUOTES, 'UTF-8') ?>" <?= in_array($wKey, $dashFormPrefs['hidden'], true) ? '' : 'checked' ?>>
                <span><?= \Core\Security::sanitize($dashFormWidgets[$wKey]) ?></span>
            </label>
            <label class="dash-widget-full" title="<?= _e('Full width') ?>">
                <input type="checkbox" name="dashboard_full[]" value="<?= htmlspecialchars($wKey, ENT_QUOTES, 'UTF-8') ?>" <?= in_array($wKey, $dashFormPrefs['full'], true) ? 'checked' : '' ?>>
                <span><?= _e('Full width') ?></span>
            </label>
            <span class="dash-widget-actions">
                <button type="button" class="btn btn-secondary" data-widget-move="up" aria-label="<?= _e('Move up') ?>" title="<?= _e('Move up') ?>">&uarr;</button>
                <button type="button" class="btn btn-secondary" data-widget-move="down" aria-label="<?= _e('Move down') ?>" title="<?= _e('Move down') ?>">&darr;</button>
            </span>
        </li>
        <?php endforeach; ?>
    </ul>

    <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-top:14px;">
        <button type="submit" class="btn btn-primary"><?= \Core\Security::sanitize($dashSubmitLabel) ?></button>
        <?php if ($dashShowReset): ?>
        <button type="submit" form="<?= htmlspecialchars($dashFormId, ENT_QUOTES, 'UTF-8') ?>_reset" class="btn btn-secondary"><?= _e('Reset to default') ?></button>
        <?php endif; ?>
        <?php if ($dashShowStatus): ?>
        <span class="dash-status" data-dashboard-status aria-live="polite" style="font-size: 12px; color: var(--success, #10b981);"></span>
        <?php endif; ?>
    </div>
</form>
<?php if ($dashShowReset): ?>
<form method="POST" action="<?= htmlspecialchars($dashFormTarget, ENT_QUOTES, 'UTF-8') ?>" id="<?= htmlspecialchars($dashFormId, ENT_QUOTES, 'UTF-8') ?>_reset" data-dashboard-reset-form <?= $dashAjax ? 'data-dashboard-ajax="1" data-dashboard-endpoint="dashboard-layout.php"' : '' ?> hidden>
    <input type="hidden" name="action" value="reset_dashboard">
    <input type="hidden" name="csrf_token" value="<?= \Core\Security::generateCsrfToken() ?>">
</form>
<?php endif; ?>
