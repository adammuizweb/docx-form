<?php
declare(strict_types=1);
require dirname(__DIR__) . '/common.php';
$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_REVIEW);
dxf_admin_require_post();
try {
    $selected = $_POST['selected'] ?? null;
    $reason = dxf_strict_text($_POST['reason'] ?? '', 1000, false);
    $decision = dxf_scalar($_POST['decision'] ?? '');
    if (!in_array($decision, ['reject','revoke_receipt'], true) || !is_array($selected) || count($selected) < 1 || count($selected) > 50 || $reason === '') throw new DomainException(dxf_t('Select results and provide a reason.'));
    $versions = [];
    foreach ($selected as $id => $version) {
        $validId = dxf_positive_id($id); $validVersion = dxf_bounded_int($version, 1, PHP_INT_MAX, 0);
        if ($validId < 1 || $validVersion < 1) throw new DomainException(dxf_t('The selected results are invalid.'));
        $versions[$validId] = $validVersion;
    }
    ksort($versions, SORT_NUMERIC);
    $pdo->beginTransaction();
    dxf_admin_reauthorize($pdo, $actorId, DXF_PERMISSION_REVIEW);
    $lock = $pdo->prepare('SELECT s.*,v.descriptor_json,v.descriptor_sha256 FROM dxf_submissions s JOIN dxf_template_versions v ON v.id=s.template_version_id AND v.template_id=s.template_id WHERE s.id=? FOR UPDATE');
    $update = $pdo->prepare("UPDATE dxf_submissions SET status='rejected',review_reason=?,reviewed_by=?,reviewed_at_utc=?,version=version+1,updated_at_utc=? WHERE id=? AND status='pending' AND version=?");
    $revokeUpdate = $pdo->prepare('UPDATE dxf_submissions SET receipt_revoked_at_utc=?,version=version+1,updated_at_utc=? WHERE id=? AND version=? AND receipt_revoked_at_utc IS NULL');
    foreach ($versions as $id => $version) {
        $lock->execute([$id]); $row = $lock->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || (int)$row['version'] !== $version || $row['receipt_revoked_at_utc'] !== null || ($decision === 'reject' && $row['status'] !== 'pending')) throw new DomainException(dxf_t('One of the selected results changed. Reload and try again.'));
        $descriptor = dxf_descriptor_decode((string)$row['descriptor_json']);
        $values = (array)json_decode((string)$row['values_json'], true, 32, JSON_THROW_ON_ERROR);
        $identity = (array)json_decode((string)$row['identity_json'], true, 16, JSON_THROW_ON_ERROR);
        if (!hash_equals((string)$row['descriptor_sha256'], hash('sha256', dxf_descriptor_json($descriptor))) || !hash_equals((string)$row['values_sha256'], hash('sha256', dxf_values_json($descriptor, $values))) || !hash_equals((string)$row['identity_sha256'], hash('sha256', dxf_identity_json($identity)))) throw new RuntimeException('Submission integrity check failed.');
        $now = dxf_now_utc();
        if ($decision === 'revoke_receipt') {
            $revokeUpdate->execute([$now,$now,$id,$version]);
            if ($revokeUpdate->rowCount() !== 1) throw new DomainException(dxf_t('One of the selected results changed. Reload and try again.'));
            dxf_event($pdo, 'receipt_revoked', (int)$row['template_id'], (int)$row['template_version_id'], $id, null, ['reason'=>$reason,'bulk'=>true], $actorId);
            dxf_core_audit($pdo, $actorId, 'submission.receipt_revoked', 'docx-form-submission', $id, (string)$row['public_id'], ['receipt_revoked_at_utc'=>['from'=>null,'to'=>$now]], ['bulk'=>true,'reason'=>$reason]);
            continue;
        }
        $update->execute([$reason, $actorId, $now, $now, $id, $version]);
        if ($update->rowCount() !== 1) throw new DomainException(dxf_t('One of the selected results changed. Reload and try again.'));
        dxf_event($pdo, 'submission_reviewed', (int)$row['template_id'], (int)$row['template_version_id'], $id, null, ['decision'=>'rejected','bulk'=>true], $actorId);
        dxf_event($pdo, 'submission_rejected', (int)$row['template_id'], (int)$row['template_version_id'], $id, null, ['bulk'=>true], $actorId);
        dxf_core_audit($pdo, $actorId, 'submission.rejected', 'docx-form-submission', $id, (string)$row['public_id'], ['status'=>['from'=>'pending','to'=>'rejected']], ['template_id'=>(int)$row['template_id'],'bulk'=>true,'reason'=>$reason]);
    }
    $pdo->commit();
    dxf_admin_redirect('success', $decision === 'reject' ? dxf_t('%d results rejected.', count($versions)) : dxf_t('%d public receipts revoked.', count($versions)));
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (!$error instanceof DomainException) error_log('[docx-form] bulk review failed: ' . $error->getMessage());
    dxf_admin_redirect('error', $error instanceof DomainException ? $error->getMessage() : dxf_t('The bulk action could not be saved.'));
}
