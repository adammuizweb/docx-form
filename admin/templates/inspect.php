<?php
declare(strict_types=1);
require dirname(__DIR__) . '/common.php';

$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_TEMPLATES);
$id = dxf_positive_id($_GET['id'] ?? 0);
$query = $pdo->prepare('SELECT t.id,t.title,t.slug,t.status,v.revision,v.descriptor_json,v.descriptor_sha256 FROM dxf_templates t JOIN dxf_template_versions v ON v.id=t.current_version_id AND v.template_id=t.id WHERE t.id=? LIMIT 1');
$query->execute([$id]);
$template = $query->fetch(PDO::FETCH_ASSOC);
if (!is_array($template)) { adiwira_render_404(); return; }
$descriptor = dxf_descriptor_decode((string)$template['descriptor_json']);
if (!hash_equals((string)$template['descriptor_sha256'], hash('sha256', dxf_descriptor_json($descriptor)))) {
    throw new RuntimeException('Template descriptor integrity check failed.');
}
$labels = [
    'loading' => dxf_t('Rendering document preview...'),
    'ready' => dxf_t('Document preview updated.'),
    'unavailable' => dxf_t('The document preview is temporarily unavailable.'),
];
?>
<div class="dxf-admin dxf-template-inspect" data-dxf-template-inspect data-dxf-preview-url="<?=dxf_h(dxf_admin_url('templates/preview'))?>" data-dxf-labels="<?=dxf_h(json_encode($labels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))?>">
    <?php dxf_admin_nav($pdo, $actorId, 'docx'); ?>
    <header class="dxf-editor-head">
        <div>
            <span class="dxf-kicker"><?=dxf_h(dxf_t('Template preview'))?></span>
            <h1><?=dxf_h($template['title'])?></h1>
            <p><?=dxf_h(dxf_t('DOCX sample'))?> · <?=dxf_h(dxf_t('Revision'))?> <?= (int)$template['revision'] ?> · <?=dxf_h(dxf_t('Sample only'))?></p>
        </div>
        <div class="dxf-head-actions">
            <a class="dxf-secondary-btn" href="<?=dxf_h(dxf_admin_url('templates'))?>"><?=dxf_h(dxf_t('Back to DOCX'))?></a>
            <a class="dxf-secondary-btn" href="<?=dxf_h(dxf_admin_url('templates/edit', ['id' => $id]))?>"><?=dxf_h(dxf_t('Edit'))?></a>
            <?php if ($template['status'] === 'published'): ?><a class="dxf-secondary-btn" href="/document-forms/<?=dxf_h(rawurlencode((string)$template['slug']))?>/" target="_blank" rel="noopener"><?=dxf_h(dxf_t('Open form'))?></a><?php endif; ?>
        </div>
    </header>
    <section class="dxf-builder-card">
        <div class="dxf-section-heading"><div><span class="dxf-step">1</span><div><h2><?=dxf_h(dxf_t('DOCX sample'))?></h2><p><?=dxf_h(dxf_t('This is a sample rendered from the DOCX source template. It is not a submitted result.'))?></p></div></div></div>
        <div class="dxf-document-preview-toolbar">
            <button class="dxf-secondary-btn" type="button" data-dxf-render-document><?=dxf_h(dxf_t('Render DOCX sample'))?></button>
            <button class="dxf-secondary-btn" type="button" data-dxf-print-document disabled><?=dxf_h(dxf_t('Print sample'))?></button>
            <label class="dxf-preview-sample-toggle"><input type="checkbox" name="sample_values" value="1" form="dxf-template-preview-request" data-dxf-sample-values> <?=dxf_h(dxf_t('Fill example answers'))?></label>
        </div>
        <div class="dxf-rendered-document" data-dxf-rendered-document aria-live="polite"><div class="dxf-preview-placeholder"><?=dxf_h(dxf_t('Choose Render DOCX sample to inspect the template.'))?></div></div>
        <p class="dxf-preview-status" data-dxf-document-status></p>
    </section>
    <form id="dxf-template-preview-request" data-dxf-preview-request hidden method="post" action="<?=dxf_h(dxf_admin_url('templates/preview'))?>">
        <input type="hidden" name="csrf_token" value="<?=dxf_h(csrf_token())?>">
        <input type="hidden" name="id" value="<?=$id?>">
        <textarea name="descriptor_json"><?=dxf_h((string)$template['descriptor_json'])?></textarea>
    </form>
</div>
