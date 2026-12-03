<?php
declare(strict_types=1);
require dirname(__DIR__) . '/common.php';

$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_REVIEW);
$id = dxf_positive_id($_GET['id'] ?? 0);
$query = $pdo->prepare('SELECT s.*,v.display_title AS title,v.workflow_mode,v.descriptor_json,v.descriptor_sha256 FROM dxf_submissions s JOIN dxf_template_versions v ON v.id=s.template_version_id AND v.template_id=s.template_id WHERE s.id=? LIMIT 1');
$query->execute([$id]);
$submission = $query->fetch(PDO::FETCH_ASSOC);
if (!is_array($submission)) { adiwira_render_404(); return; }

$descriptor = dxf_descriptor_validate((array)json_decode((string)$submission['descriptor_json'], true, 32, JSON_THROW_ON_ERROR));
$values = (array)json_decode((string)$submission['values_json'], true, 32, JSON_THROW_ON_ERROR);
$identity = (array)json_decode((string)$submission['identity_json'], true, 16, JSON_THROW_ON_ERROR);
if (!hash_equals((string)$submission['descriptor_sha256'], hash('sha256', dxf_descriptor_json($descriptor)))
    || !hash_equals((string)$submission['values_sha256'], hash('sha256', dxf_values_json($descriptor, $values)))
    || !hash_equals((string)$submission['identity_sha256'], hash('sha256', dxf_identity_json($identity)))) {
    throw new RuntimeException('Submission integrity check failed.');
}
if (!in_array((string)$submission['status'], ['pending','ready'], true)) {
    dxf_admin_redirect('error', dxf_t('This result cannot be edited.'), 'submissions/view', ['id' => $id]);
}

function dxf_result_input(array $field, string $value): string
{
    $key = dxf_h((string)$field['key']);
    $label = dxf_h((string)$field['label']);
    $type = (string)$field['type'];
    $name = 'values[' . $key . ']';
    $required = !empty($field['required']) ? ' required' : '';
    $common = ' class="inp" id="dxf-result-' . $key . '" name="' . $name . '"' . $required;
    if ($type === 'textarea') return '<textarea' . $common . ' maxlength="' . (int)$field['max_length'] . '" rows="4">' . dxf_h($value) . '</textarea>';
    if ($type === 'select' || $type === 'radio') {
        $html = '<select' . $common . '><option value="">' . dxf_h(dxf_t('Choose an option')) . '</option>';
        foreach ((array)($field['options'] ?? []) as $option) {
            $optionValue = (string)($option['value'] ?? '');
            $html .= '<option value="' . dxf_h($optionValue) . '"' . ($value === $optionValue ? ' selected' : '') . '>' . dxf_h((string)($option['label'] ?? $optionValue)) . '</option>';
        }
        return $html . '</select>';
    }
    if ($type === 'checkbox') return '<label class="dxf-result-checkbox"><input type="checkbox" name="' . $name . '" value="1"' . ($value === 'Yes' ? ' checked' : '') . '> <span>' . $label . '</span></label>';
    $inputType = in_array($type, ['email', 'tel', 'number', 'date'], true) ? $type : 'text';
    return '<input type="' . $inputType . '"' . $common . ' maxlength="' . (int)$field['max_length'] . '" value="' . dxf_h($value) . '">';
}
?>
<div class="dxf-admin dxf-result-editor dxf-template-inspect" data-dxf-template-inspect data-dxf-preview-url="<?=dxf_h(dxf_admin_url('submissions/preview'))?>" data-dxf-labels="<?=dxf_h(json_encode(['loading'=>dxf_t('Rendering document preview...'),'ready'=>dxf_t('Document preview updated.'),'unavailable'=>dxf_t('The document preview is temporarily unavailable.')],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))?>">
    <?php dxf_admin_nav($pdo, $actorId, 'workspace'); ?>
    <header class="dxf-editor-head">
        <div>
            <span class="dxf-kicker"><?=dxf_h(dxf_t('Result editor'))?></span>
            <h1><?=dxf_h($submission['title'])?></h1>
            <p><?=dxf_h(dxf_t('Correct submitted answers and inspect the rendered document before saving.'))?> <code><?=dxf_h($submission['public_id'])?></code></p>
        </div>
        <div class="dxf-head-actions"><a class="dxf-secondary-btn" href="<?=dxf_h(dxf_admin_url('submissions/view', ['id' => $id]))?>"><?=dxf_h(dxf_t('Back to result'))?></a></div>
    </header>

    <form class="dxf-result-layout" data-dxf-preview-request method="post" action="<?=dxf_h(dxf_admin_url('submissions/update'))?>">
        <input type="hidden" name="csrf_token" value="<?=dxf_h(csrf_token())?>">
        <input type="hidden" name="id" value="<?=$id?>">
        <input type="hidden" name="version" value="<?= (int)$submission['version'] ?>">
        <section class="dxf-builder-card">
            <div class="dxf-section-heading"><div><span class="dxf-step">1</span><div><h2><?=dxf_h(dxf_t('Submitted answers'))?></h2><p><?=dxf_h(dxf_t('This screen edits submission data only. It does not change the DOCX template.'))?></p></div></div><span class="dxf-live-pill"><?=dxf_h(dxf_t(ucfirst((string)$submission['status'])))?></span></div>
            <div class="dxf-result-fields">
                <?php foreach ($descriptor['fields'] as $field): $fieldValue = (string)($values[$field['key']] ?? ''); ?>
                    <label class="dxf-result-field"><span><strong><?=dxf_h($field['label'])?></strong><?php if (!empty($field['identity'])): ?><small><?=dxf_h(dxf_t('Identity field'))?></small><?php endif; ?><?php if (($field['help'] ?? '') !== ''): ?><small><?=dxf_h($field['help'])?></small><?php endif; ?></span><?=dxf_result_input($field, $fieldValue)?></label>
                <?php endforeach; ?>
            </div>
        </section>
        <aside class="dxf-result-side">
            <section class="dxf-builder-card"><div class="dxf-section-heading"><div><span class="dxf-step">2</span><div><h2><?=dxf_h(dxf_t('What happens next'))?></h2></div></div></div><p class="dxf-preview-tip"><?=dxf_h($submission['status']==='ready' ? dxf_t('Saving replaces the generated result available through the public receipt. Review your changes carefully.') : dxf_t('Saving keeps this result pending. The reviewer can then approve or reject it.'))?></p><button class="adam-btn dxf-save-result" type="submit"><?=dxf_h(dxf_t('Save corrected result'))?></button></section>
            <section class="dxf-builder-card"><h2><?=dxf_h(dxf_t('Original identity'))?></h2><dl><?php foreach ($identity as $key => $value): ?><div><dt><?=dxf_h(dxf_t(ucwords(str_replace('_', ' ', $key))))?></dt><dd><?=dxf_h(is_bool($value) ? ($value ? dxf_t('Yes') : dxf_t('No')) : (string)$value)?></dd></div><?php endforeach; ?></dl></section>
        </aside>
    </form>
    <section class="dxf-builder-card dxf-result-preview"><div class="dxf-card-heading"><div><h2><?=dxf_h(dxf_t('Live document preview'))?></h2><p><?=dxf_h(dxf_t('Shows the document with the answers above. This preview is not saved.'))?></p></div><div class="dxf-document-preview-toolbar"><button class="dxf-secondary-btn" type="button" data-dxf-render-document><?=dxf_h(dxf_t('Refresh preview'))?></button><button class="dxf-secondary-btn" type="button" data-dxf-print-document disabled><?=dxf_h(dxf_t('Print preview'))?></button></div></div><div class="dxf-rendered-document" data-dxf-rendered-document aria-live="polite"></div><p class="dxf-preview-status" data-dxf-document-status></p></section>
</div>
