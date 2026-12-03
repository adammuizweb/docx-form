<?php
declare(strict_types=1);
require dirname(__DIR__) . '/common.php';

$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_TEMPLATES);
$id = dxf_positive_id($_GET['id'] ?? 0);
$template = null;
if ($id) {
    $statement = $pdo->prepare('SELECT t.*,v.* FROM dxf_templates t LEFT JOIN dxf_template_versions v ON v.id=t.current_version_id WHERE t.id=? LIMIT 1');
    $statement->execute([$id]);
    $template = $statement->fetch(PDO::FETCH_ASSOC);
    if (!is_array($template)) { adiwira_render_404(); return; }
}

$defaultDescriptor = [
    'schema' => 'docx-form/v1',
    'document_filename' => 'completed-document.docx',
    'fields' => [
        ['key' => 'person.full_name', 'label' => 'Full name', 'type' => 'text', 'required' => true, 'max_length' => 160, 'token' => '{{person.full_name}}', 'help' => '', 'identity' => 'name'],
        ['key' => 'person.email', 'label' => 'Email address', 'type' => 'email', 'required' => true, 'max_length' => 254, 'token' => '{{person.email}}', 'help' => '', 'identity' => 'email'],
    ],
    'print' => ['title' => 'Completed document', 'columns' => 1, 'show_description' => true],
];
$descriptor = $template ? json_decode((string)$template['descriptor_json'], true) : $defaultDescriptor;
if (!is_array($descriptor)) $descriptor = $defaultDescriptor;
$editorLabels = [
    'shortText' => dxf_t('Short text'),
    'email' => dxf_t('Email address'),
    'phone' => dxf_t('Phone number'),
    'number' => dxf_t('Number'),
    'date' => dxf_t('Date'),
    'longText' => dxf_t('Long text'),
    'dropdown' => dxf_t('Dropdown'),
    'singleChoice' => dxf_t('Single choice'),
    'checkbox' => dxf_t('Checkbox'),
    'noIdentity' => dxf_t('No identity binding'),
    'name' => dxf_t('Name'),
    'emailIdentity' => dxf_t('Email'),
    'reference' => dxf_t('Reference'),
];
?>
<div class="dxf-admin dxf-editor-page" data-dxf-editor data-dxf-labels="<?=dxf_h(json_encode($editorLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))?>">
    <?php dxf_admin_nav($pdo, $actorId, 'docx'); ?>

    <header class="dxf-editor-head">
        <div>
            <span class="dxf-kicker"><?=dxf_h(dxf_t('DOCX template editor'))?></span>
            <h1><?=dxf_h($template ? dxf_t('Edit DOCX form') : dxf_t('Create DOCX form'))?></h1>
            <p><?=dxf_h(dxf_t('Define the public questions and connect them to a DOCX source template.'))?></p>
        </div>
        <div class="dxf-head-actions">
            <a class="dxf-secondary-btn" href="<?=dxf_h(dxf_admin_url('templates'))?>"><?=dxf_h(dxf_t('Back to DOCX'))?></a>
            <?php if ($template): ?><a class="dxf-secondary-btn" href="<?=dxf_h(dxf_admin_url('templates/inspect', ['id' => $id]))?>"><?=dxf_h(dxf_t('Preview'))?></a><?php endif; ?>
            <button class="adam-btn" type="submit" form="dxf-form-editor"><?=dxf_h(dxf_t('Save new revision'))?></button>
        </div>
    </header>

    <form id="dxf-form-editor" class="dxf-editor-layout" data-dxf-editor-form method="post" enctype="multipart/form-data" action="<?=dxf_h(dxf_admin_url('templates/save'))?>">
        <input type="hidden" name="csrf_token" value="<?=dxf_h(csrf_token())?>">
        <input type="hidden" name="id" value="<?=$id?>">
        <input type="hidden" name="version" value="<?= (int)($template['version'] ?? 0) ?>">
        <textarea id="dxf-descriptor-json" class="dxf-visually-hidden" name="descriptor_json" maxlength="131072" required><?=dxf_h(json_encode($descriptor, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))?></textarea>

        <div class="dxf-editor-main">
            <section class="dxf-builder-card">
                <div class="dxf-section-heading"><div><span class="dxf-step">1</span><div><h2><?=dxf_h(dxf_t('Form information'))?></h2><p><?=dxf_h(dxf_t('Give the form a name that people will understand.'))?></p></div></div></div>
                <div class="dxf-admin-grid">
                    <label><?=dxf_h(dxf_t('Title'))?><small><?=dxf_h(dxf_t('Shown at the top of the public form.'))?></small><input class="inp" name="title" maxlength="191" required value="<?=dxf_h($template['title'] ?? '')?>"></label>
                    <label><?=dxf_h(dxf_t('Slug'))?><small><?=dxf_h(dxf_t('The short address used in the form link.'))?></small><input class="inp" name="slug" maxlength="100" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" required value="<?=dxf_h($template['slug'] ?? '')?>"></label>
                </div>
                <label class="dxf-wide-label"><?=dxf_h(dxf_t('Description'))?><small><?=dxf_h(dxf_t('Explain what the form is for and what the user should prepare.'))?></small><textarea class="inp" name="description" maxlength="2000"><?=dxf_h($template['description'] ?? '')?></textarea></label>
                <div class="dxf-admin-grid dxf-admin-grid-3">
                    <label><?=dxf_h(dxf_t('Status'))?><select class="inp" name="status"><?php foreach (['draft','published','archived'] as $status): ?><option value="<?=$status?>" <?=($template['status'] ?? 'draft') === $status ? 'selected' : ''?>><?=dxf_h(dxf_t(ucfirst($status)))?></option><?php endforeach; ?></select></label>
                    <label><?=dxf_h(dxf_t('Identity mode'))?><select class="inp" name="identity_mode"><option value="email_otp" <?=($template['identity_mode'] ?? 'self_declared') === 'email_otp' ? 'selected' : ''?>><?=dxf_h(dxf_t('Email verification'))?></option><option value="self_declared" <?=($template['identity_mode'] ?? 'self_declared') === 'self_declared' ? 'selected' : ''?>><?=dxf_h(dxf_t('Self-declared'))?></option></select></label>
                    <label><?=dxf_h(dxf_t('Workflow mode'))?><select class="inp" name="workflow_mode" required><option value="operator_review" <?=($template['workflow_mode'] ?? 'operator_review') === 'operator_review' ? 'selected' : ''?>><?=dxf_h(dxf_t('Review before download'))?></option><option value="immediate_download" <?=($template['workflow_mode'] ?? 'operator_review') === 'immediate_download' ? 'selected' : ''?>><?=dxf_h(dxf_t('Download immediately'))?></option></select></label>
                </div>
            </section>

            <section class="dxf-builder-card">
                <div class="dxf-section-heading"><div><span class="dxf-step">2</span><div><h2><?=dxf_h(dxf_t('Public form fields'))?></h2><p><?=dxf_h(dxf_t('These are the questions a public user answers. The technical JSON format is handled automatically.'))?></p></div></div><span class="dxf-live-pill" data-dxf-field-count>0 <?=dxf_h(dxf_t('fields'))?></span></div>
                <div class="dxf-field-list" data-dxf-field-list></div>
                <div class="dxf-empty-builder" data-dxf-empty-fields><strong><?=dxf_h(dxf_t('Start with the questions users need to answer.'))?></strong><span><?=dxf_h(dxf_t('Add your first field to start building the form.'))?></span></div>
                <div class="dxf-add-field-row"><button class="dxf-secondary-btn" type="button" data-dxf-add-field><?=dxf_h(dxf_t('Add field'))?></button><span><?=dxf_h(dxf_t('You can reorder fields at any time.'))?></span></div>
            </section>

            <section class="dxf-builder-card">
                <div class="dxf-section-heading"><div><span class="dxf-step">3</span><div><h2><?=dxf_h(dxf_t('DOCX source and output'))?></h2><p><?=dxf_h(dxf_t('Choose the DOCX source template and define the generated result settings.'))?></p></div></div></div>
                <div class="dxf-admin-grid dxf-admin-grid-3">
                    <label><?=dxf_h(dxf_t('Output filename'))?><small><?=dxf_h(dxf_t('Must end with .docx.'))?></small><input class="inp" data-dxf-root="document_filename" name="document_filename" value="<?=dxf_h($descriptor['document_filename'] ?? 'completed-document.docx')?>" maxlength="191"></label>
                    <label><?=dxf_h(dxf_t('Printed document title'))?><input class="inp" data-dxf-print="title" value="<?=dxf_h($descriptor['print']['title'] ?? 'Completed document')?>" maxlength="191"></label>
                    <label><?=dxf_h(dxf_t('Printed columns'))?><select class="inp" data-dxf-print="columns"><option value="1" <?=((int)($descriptor['print']['columns'] ?? 1)) === 1 ? 'selected' : ''?>>1</option><option value="2" <?=((int)($descriptor['print']['columns'] ?? 1)) === 2 ? 'selected' : ''?>>2</option></select></label>
                </div>
                <label class="dxf-check-label"><input type="checkbox" data-dxf-print="show_description" <?=!empty($descriptor['print']['show_description']) ? 'checked' : ''?>> <span><strong><?=dxf_h(dxf_t('Show description in print view'))?></strong><small><?=dxf_h(dxf_t('Include the form description when printing a submission.'))?></small></span></label>
                <div class="dxf-upload-grid">
                    <label><?=dxf_h(dxf_t('DOCX source template'))?><?php if ($template): ?><small><?=dxf_h(dxf_t('Leave empty to reuse the validated DOCX from the current revision.'))?></small><?php endif; ?><input class="inp" type="file" name="docx" accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" <?=$template ? '' : 'required'?>><small><?=dxf_h(dxf_t('The source document must contain matching tokens such as {{person.full_name}}.'))?></small></label>
                    <label><?=dxf_h(dxf_t('Source PDF'))?><?php if ($template): ?><small><?=dxf_h(dxf_t('Leave empty to reuse the current source PDF.'))?></small><?php endif; ?><input class="inp" type="file" name="source_pdf" accept=".pdf,application/pdf"><span class="dxf-check-label"><input type="checkbox" name="remove_source_pdf" value="1"> <?=dxf_h(dxf_t('Remove source PDF'))?></span></label>
                </div>
            </section>

            <section class="dxf-builder-card">
                <div class="dxf-section-heading"><div><span class="dxf-step">4</span><div><h2><?=dxf_h(dxf_t('Result delivery'))?></h2><p><?=dxf_h(dxf_t('Choose which actions are available for the generated result.'))?></p></div></div></div>
                <label class="dxf-wide-label"><?=dxf_h(dxf_t('Receipt lifetime for this template (hours)'))?><small><?=dxf_h(dxf_t('Leave blank to use the global maximum. A shorter value limits access even when global repeat access is on.'))?></small><input class="inp" type="number" min="1" max="8760" name="receipt_expiry_hours" value="<?=dxf_h($template['receipt_expiry_hours'] ?? '')?>" placeholder="<?=dxf_h(dxf_t('Use global maximum'))?>"></label>
                <div class="dxf-capability-grid">
                    <?php foreach ([['allow_source_view','View source PDF','Let the user see the original reference PDF.'],['allow_source_download','Download source PDF','Enable this option when users need a copy of the reference.'],['allow_docx_download','Download generated DOCX','Let the user download the completed document.'],['allow_print','Print submission','Let the user print the completed submission.'],['allow_pdf','Optional PDF output','Enable this only when a trusted PDF converter is registered.']] as [$key,$label,$help]): ?>
                        <label class="dxf-capability-option"><input type="checkbox" name="<?=$key?>" value="1" <?=($template ? (int)$template[$key] : in_array($key, ['allow_docx_download','allow_print'], true)) ? 'checked' : ''?>><span><strong><?=dxf_h(dxf_t($label))?></strong><small><?=dxf_h(dxf_t($help))?></small></span></label>
                    <?php endforeach; ?>
                </div>
                <p class="dxf-capability"><?=dxf_h(dxf_pdf_converter_available() ? dxf_t('A trusted PDF converter is registered.') : dxf_t('PDF remains unavailable until a trusted converter is registered.'))?></p>
            </section>
        </div>

    </form>
</div>
