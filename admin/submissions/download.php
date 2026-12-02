<?php
declare(strict_types=1);

require dirname(__DIR__) . '/common.php';
$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_REVIEW);
$method = (string)($_SERVER['REQUEST_METHOD'] ?? '');
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    dxf_public_error(405, dxf_t('Method not allowed.'));
}
$id = dxf_positive_id($_GET['id'] ?? 0);
$kind = dxf_scalar($_GET['kind'] ?? '');
try {
    $output = dxf_admin_submission_output($pdo, $actorId, $id, $kind, $method === 'HEAD');
    dxf_stream_private_descriptor($output, $output['content_type'], $output['filename'], 'attachment', $method === 'HEAD');
} catch (Throwable $error) {
    if (!$error instanceof DomainException) error_log('[docx-form] operator download failed.');
    dxf_public_error(404, dxf_t('Output not found.'));
}
