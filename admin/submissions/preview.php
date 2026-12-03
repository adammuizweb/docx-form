<?php
declare(strict_types=1);
require dirname(__DIR__) . '/common.php';
$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_REVIEW);
dxf_admin_require_post();
$stage = '';
try {
    $id = dxf_positive_id($_POST['id'] ?? 0);
    $version = dxf_bounded_int($_POST['version'] ?? 0, 1, PHP_INT_MAX, 0);
    $query = $pdo->prepare('SELECT s.*,v.descriptor_json,v.descriptor_sha256,v.docx_storage_name,v.docx_sha256 FROM dxf_submissions s JOIN dxf_template_versions v ON v.id=s.template_version_id AND v.template_id=s.template_id WHERE s.id=? LIMIT 1');
    $query->execute([$id]); $submission = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($submission) || (int)$submission['version'] !== $version) throw new DomainException(dxf_t('This result changed after it was loaded. Reload and try again.'));
    $descriptor = dxf_descriptor_decode((string)$submission['descriptor_json']);
    $values = (array)json_decode((string)$submission['values_json'], true, 32, JSON_THROW_ON_ERROR);
    $identity = (array)json_decode((string)$submission['identity_json'], true, 16, JSON_THROW_ON_ERROR);
    if (!hash_equals((string)$submission['descriptor_sha256'], hash('sha256', dxf_descriptor_json($descriptor))) || !hash_equals((string)$submission['values_sha256'], hash('sha256', dxf_values_json($descriptor, $values))) || !hash_equals((string)$submission['identity_sha256'], hash('sha256', dxf_identity_json($identity)))) throw new RuntimeException('Submission integrity check failed.');
    $source = dxf_assert_file_integrity((string)$submission['docx_storage_name'], (string)$submission['docx_sha256']);
    if (isset($_POST['values'])) {
        if (!in_array((string)$submission['status'], ['pending','ready'], true)) throw new DomainException(dxf_t('This result cannot be edited.'));
        $verifiedEmail = $submission['identity_mode'] === 'email_otp' ? (string)($identity['email'] ?? '') : null;
        $validated = dxf_validate_values($descriptor, $_POST['values'], (string)$submission['identity_mode'], $verifiedEmail, true);
        $values = $validated['values'];
    } elseif (in_array((string)$submission['status'], ['ready','approved'], true) && $submission['output_docx_storage_name']) {
        $source = dxf_assert_file_integrity((string)$submission['output_docx_storage_name'], (string)$submission['output_docx_sha256']);
    } else {
        $stage = dxf_new_stage_path('docx');
        dxf_generate_docx($source, $descriptor, $values, $stage);
        $source = $stage;
    }
    if (isset($_POST['values'])) {
        $stage = dxf_new_stage_path('docx');
        dxf_generate_docx($source, $descriptor, $values, $stage);
        $source = $stage;
    }
    register_shutdown_function(static function () use (&$stage): void { if ($stage !== '') try { dxf_discard_stage($stage); } catch (Throwable) {} });
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Length: ' . (string)filesize($source));
    header('Content-Disposition: inline; filename="result-preview.docx"');
    header('Cache-Control: no-store, private, max-age=0');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    readfile($source);
    exit;
} catch (Throwable $error) {
    if ($stage !== '') try { dxf_discard_stage($stage); } catch (Throwable) {}
    if (!$error instanceof DomainException) error_log('[docx-form] result preview failed: ' . $error->getMessage());
    http_response_code($error instanceof DomainException ? 422 : 500);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['error'=>$error instanceof DomainException ? $error->getMessage() : dxf_t('The document preview is temporarily unavailable.')], JSON_UNESCAPED_UNICODE);
    exit;
}
