<?php
declare(strict_types=1);
require dirname(__DIR__) . '/common.php';

$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_REVIEW);
dxf_admin_require_post();
$id = dxf_positive_id($_POST['id'] ?? 0);
$version = dxf_bounded_int($_POST['version'] ?? 0, 1, PHP_INT_MAX, 0);

try {
    if ($id < 1) throw new DomainException(dxf_t('The selected result is unavailable.'));
    $query = $pdo->prepare('SELECT s.*,v.display_title AS title,v.descriptor_json,v.descriptor_sha256 FROM dxf_submissions s JOIN dxf_template_versions v ON v.id=s.template_version_id AND v.template_id=s.template_id WHERE s.id=? LIMIT 1');
    $query->execute([$id]);
    $candidate = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($candidate) || (int)$candidate['version'] !== $version || (string)$candidate['status'] !== 'pending') throw new DomainException(dxf_t('This result changed after it was loaded. Reload and try again.'));
    $descriptor = dxf_descriptor_validate((array)json_decode((string)$candidate['descriptor_json'], true, 32, JSON_THROW_ON_ERROR));
    $identity = (array)json_decode((string)$candidate['identity_json'], true, 16, JSON_THROW_ON_ERROR);
    $verifiedEmail = (string)$candidate['identity_mode'] === 'email_otp' ? (string)($identity['email'] ?? '') : null;
    $validated = dxf_validate_values($descriptor, is_array($_POST['values'] ?? null) ? $_POST['values'] : [], (string)$candidate['identity_mode'], $verifiedEmail);
    $valuesJson = dxf_values_json($descriptor, $validated['values']);
    $identityJson = dxf_identity_json($validated['identity']);
    if (strlen($valuesJson) > 131072) throw new DomainException(dxf_t('Submitted values exceed the allowed size.'));

    $before = (array)json_decode((string)$candidate['values_json'], true, 32, JSON_THROW_ON_ERROR);
    $changedFields = [];
    foreach ($descriptor['fields'] as $field) if ((string)($before[$field['key']] ?? '') !== (string)($validated['values'][$field['key']] ?? '')) $changedFields[] = (string)$field['key'];
    $changedFieldSample = array_slice($changedFields, 0, 40);

    $pdo->beginTransaction();
    dxf_admin_reauthorize($pdo, $actorId, DXF_PERMISSION_REVIEW);
    $lock = $pdo->prepare('SELECT status,version FROM dxf_submissions WHERE id=? LIMIT 1 FOR UPDATE');
    $lock->execute([$id]);
    $row = $lock->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row) || (int)$row['version'] !== $version || (string)$row['status'] !== 'pending') throw new DomainException(dxf_t('This result changed after it was loaded. Reload and try again.'));
    $now = dxf_now_utc();
    $update = $pdo->prepare('UPDATE dxf_submissions SET identity_json=?,identity_sha256=?,values_json=?,values_sha256=?,version=version+1,updated_at_utc=? WHERE id=? AND version=? AND status="pending"');
    $update->execute([$identityJson, hash('sha256', $identityJson), $valuesJson, hash('sha256', $valuesJson), $now, $id, $version]);
    if ($update->rowCount() !== 1) throw new DomainException(dxf_t('This result changed after it was loaded. Reload and try again.'));
    dxf_event($pdo, 'submission_values_edited', (int)$candidate['template_id'], (int)$candidate['template_version_id'], $id, null, ['changed_fields' => $changedFieldSample, 'changed_count' => count($changedFields)], $actorId);
    dxf_core_audit($pdo, $actorId, 'submission.values_edited', 'docx-form-submission', $id, (string)$candidate['public_id'], ['changed_fields' => ['from' => [], 'to' => $changedFieldSample]], ['template_id' => (int)$candidate['template_id'], 'changed_count' => count($changedFields)]);
    $pdo->commit();
    dxf_admin_redirect('success', dxf_t('Corrected result saved.'), 'submissions/view', ['id' => $id]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (!$error instanceof DomainException) error_log('[docx-form] result update failed: ' . $error->getMessage());
    dxf_admin_redirect('error', $error instanceof DomainException ? $error->getMessage() : dxf_t('The corrected result could not be saved.'), 'submissions/edit', ['id' => $id]);
}
