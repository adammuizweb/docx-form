<?php
declare(strict_types=1);
require dirname(__DIR__) . '/common.php';
$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_REVIEW);
dxf_admin_require_post();
$archivePath = null;
try {
    $versions = dxf_admin_selected_versions($_POST['selected'] ?? null);
    $pdo->beginTransaction();
    dxf_admin_reauthorize($pdo, $actorId, DXF_PERMISSION_REVIEW);
    $query = $pdo->prepare('SELECT s.*,v.allow_pdf,v.descriptor_json,v.descriptor_sha256 FROM dxf_submissions s JOIN dxf_template_versions v ON v.id=s.template_version_id AND v.template_id=s.template_id WHERE s.id=? LIMIT 1 FOR UPDATE');
    $items = [];
    $totalBytes = 0;
    foreach ($versions as $id => $version) {
        $query->execute([$id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || (int)$row['version'] !== $version || !in_array($row['status'], ['ready','approved'], true)
            || !(int)$row['allow_pdf'] || !$row['output_pdf_storage_name']) throw new DomainException(dxf_t('Every selected result must have an available PDF. Reload and try again.'));
        $descriptor = dxf_descriptor_decode((string)$row['descriptor_json']);
        $values = (array)json_decode((string)$row['values_json'], true, 32, JSON_THROW_ON_ERROR);
        $identity = (array)json_decode((string)$row['identity_json'], true, 16, JSON_THROW_ON_ERROR);
        if (!hash_equals((string)$row['descriptor_sha256'], hash('sha256', dxf_descriptor_json($descriptor)))
            || !hash_equals((string)$row['values_sha256'], hash('sha256', dxf_values_json($descriptor, $values)))
            || !hash_equals((string)$row['identity_sha256'], hash('sha256', dxf_identity_json($identity)))) throw new RuntimeException('Submission integrity check failed.');
        $path = dxf_assert_file_integrity((string)$row['output_pdf_storage_name'], (string)$row['output_pdf_sha256']);
        $bytes = filesize($path);
        if ($bytes === false || $bytes < 1 || ($totalBytes += $bytes) > 104857600) throw new DomainException(dxf_t('Selected PDFs exceed the 100 MB archive limit.'));
        $items[] = ['row'=>$row, 'path'=>$path];
    }
    $archivePath = dxf_staging_root() . '/' . bin2hex(random_bytes(24)) . '.zip.tmp';
    $zip = new ZipArchive();
    if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new RuntimeException('Private ZIP staging failed.');
    foreach ($items as $index => $item) {
        $filename = sprintf('%02d-%s.pdf', $index + 1, (string)$item['row']['public_id']);
        if (!$zip->addFile($item['path'], $filename)) { $zip->close(); throw new RuntimeException('A selected PDF could not be archived.'); }
    }
    if (!$zip->close() || !is_file($archivePath)) throw new RuntimeException('Private ZIP archive could not be finalized.');
    foreach ($items as $item) {
        $row = $item['row'];
        dxf_event($pdo, 'pdf_download_started', (int)$row['template_id'], (int)$row['template_version_id'], (int)$row['id'], null, ['access'=>'operator','bulk'=>true], $actorId);
        dxf_core_audit($pdo, $actorId, 'submission.pdf_download_started', 'docx-form-submission', (int)$row['id'], (string)$row['public_id'], [], ['access'=>'operator','bulk'=>true,'sha256'=>(string)$row['output_pdf_sha256']]);
    }
    $pdo->commit();
    $size = filesize($archivePath);
    if ($size === false || $size < 1) throw new RuntimeException('Private ZIP archive is empty.');
    header('Content-Type: application/zip');
    header('Content-Length: ' . $size);
    header('Content-Disposition: attachment; filename="document-results-pdf.zip"');
    header('Cache-Control: no-store, private, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
    register_shutdown_function(static function () use ($archivePath): void { if ($archivePath !== null) dxf_discard_stage($archivePath); });
    readfile($archivePath);
    exit;
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($archivePath !== null) try { dxf_discard_stage($archivePath); } catch (Throwable) {}
    if (!$error instanceof DomainException) error_log('[docx-form] bulk PDF download failed: ' . $error->getMessage());
    dxf_admin_redirect('error', $error instanceof DomainException ? $error->getMessage() : dxf_t('The selected PDFs could not be downloaded.'));
}
