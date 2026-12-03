<?php
declare(strict_types=1);
require dirname(__DIR__) . '/common.php';

$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_TEMPLATES);
dxf_admin_require_post();
$id = dxf_positive_id($_POST['id'] ?? 0);
$version = dxf_bounded_int($_POST['version'] ?? 0, 0, PHP_INT_MAX, 0);

try {
    if ($id < 1) throw new DomainException(dxf_t('The selected template is unavailable.'));
    $pdo->beginTransaction();
    dxf_admin_reauthorize($pdo, $actorId, DXF_PERMISSION_TEMPLATES);
    $query = $pdo->prepare('SELECT id,title,status,version FROM dxf_templates WHERE id=? LIMIT 1 FOR UPDATE');
    $query->execute([$id]);
    $template = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($template) || (int)$template['version'] !== $version) throw new DomainException(dxf_t('This template changed after it was loaded. Reload and try again.'));
    if ((string)$template['status'] === 'archived') throw new DomainException(dxf_t('The selected template is already archived.'));
    $now = dxf_now_utc();
    $update = $pdo->prepare('UPDATE dxf_templates SET status="archived",version=version+1,updated_by=?,updated_at_utc=? WHERE id=? AND version=?');
    $update->execute([$actorId, $now, $id, $version]);
    if ($update->rowCount() !== 1) throw new DomainException(dxf_t('This template changed after it was loaded. Reload and try again.'));
    dxf_core_audit($pdo, $actorId, 'template.archived', 'docx-form-template', $id, (string)$template['title'], ['before'=>['status'=>$template['status'],'version'=>$version],'after'=>['status'=>'archived','version'=>$version+1]], []);
    $pdo->commit();
    dxf_admin_redirect('success', dxf_t('Template archived.'), 'templates');
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (!$error instanceof DomainException) error_log('[docx-form] template archive failed: ' . $error->getMessage());
    dxf_admin_redirect('error', $error instanceof DomainException ? $error->getMessage() : dxf_t('The template could not be archived.'), 'templates');
}
