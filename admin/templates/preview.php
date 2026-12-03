<?php
declare(strict_types=1);
require dirname(__DIR__) . '/common.php';

$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_TEMPLATES);
dxf_admin_require_post();
$id = dxf_positive_id($_POST['id'] ?? 0);
$stage = '';

try {
    $descriptor = dxf_descriptor_decode(dxf_scalar($_POST['descriptor_json'] ?? ''));
    $docxUpload = dxf_admin_uploaded_path('docx', $id === 0);
    if ($docxUpload !== null) {
        $source = $docxUpload;
    } else {
        if ($id < 1) throw new DomainException(dxf_t('Choose a DOCX template before previewing.'));
        $query = $pdo->prepare('SELECT v.docx_storage_name,v.docx_sha256 FROM dxf_templates t JOIN dxf_template_versions v ON v.id=t.current_version_id AND v.template_id=t.id WHERE t.id=? LIMIT 1');
        $query->execute([$id]);
        $stored = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($stored)) throw new DomainException(dxf_t('The selected template is unavailable.'));
        $source = dxf_assert_file_integrity((string)$stored['docx_storage_name'], (string)$stored['docx_sha256']);
    }

    $withSampleValues = ($_POST['sample_values'] ?? null) === '1';
    $values = [];
    foreach ($descriptor['fields'] as $field) {
        $type = (string)$field['type'];
        if (!$withSampleValues) $value = $type === 'checkbox' ? 'No' : '';
        elseif ($type === 'checkbox') $value = 'Yes';
        elseif ($type === 'date') $value = '2026-01-31';
        elseif (in_array($type, ['select', 'radio'], true)) $value = (string)($field['options'][0]['value'] ?? '');
        elseif ($type === 'email') $value = 'preview@example.com';
        elseif ($type === 'tel') $value = '0812 3456 7890';
        elseif ($type === 'number') $value = '123';
        elseif ($type === 'textarea') $value = 'Sample response for document preview.';
        else $value = 'Sample answer';
        $values[(string)$field['key']] = $value;
    }

    dxf_validate_docx($source, $descriptor);
    $stage = dxf_new_stage_path('docx');
    register_shutdown_function(static function () use (&$stage): void { if ($stage !== '') try { dxf_discard_stage($stage); } catch (Throwable) {} });
    $output = dxf_generate_docx($source, $descriptor, $values, $stage);
    $stream = fopen($stage, 'rb');
    if ($stream === false) throw new RuntimeException('Preview output could not be opened.');
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Length: ' . (string)$output['size']);
    header('Content-Disposition: inline; filename="document-preview.docx"');
    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
    fpassthru($stream);
    fclose($stream);
    exit;
} catch (Throwable $error) {
    if ($stage !== '') try { dxf_discard_stage($stage); } catch (Throwable) {}
    if ($error instanceof DomainException) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => dxf_t($error->getMessage())], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    error_log('[docx-form] admin preview failed: ' . $error->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => dxf_t('The document preview is temporarily unavailable.')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
