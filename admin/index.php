<?php
declare(strict_types=1);
require __DIR__ . '/common.php';

$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_READ);
$canReview = dxf_admin_can($pdo, $actorId, DXF_PERMISSION_REVIEW);
$submissions = [];
$page = dxf_bounded_int($_GET['p'] ?? 1, 1, 1000000, 1);
$perPage = 25;
$pages = 1;
$total = 0;
$pendingCount = 0;
if ($canReview) {
    $total = (int)$pdo->query('SELECT COUNT(*) FROM dxf_submissions')->fetchColumn();
    $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM dxf_submissions WHERE status='pending'")->fetchColumn();
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);
    $query = $pdo->prepare("SELECT s.id,s.public_id,s.status,s.identity_mode,s.identity_json,s.version,s.created_at_utc,v.display_title AS title FROM dxf_submissions s JOIN dxf_template_versions v ON v.id=s.template_version_id AND v.template_id=s.template_id ORDER BY (s.status='pending') DESC,s.created_at_utc DESC,s.id DESC LIMIT :limit OFFSET :offset");
    $query->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $query->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
    $query->execute();
    $submissions = $query->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
?>
<div class="dxf-admin">
  <?php dxf_admin_nav($pdo, $actorId, 'workspace'); ?>
  <header class="dxf-admin-head"><div><span><?=dxf_h(dxf_t('Document workflow'))?></span><h1><?=dxf_h(dxf_t('Results'))?></h1><p><?=dxf_h(dxf_t('Review documents submitted by users and edit pending results.'))?></p></div></header>
  <?php if ($canReview): ?>
  <section class="dxf-summary-grid"><div class="dxf-summary-card"><span><?=dxf_h(dxf_t('Submissions'))?></span><strong><?=$total?></strong><small><?=dxf_h(dxf_t('Documents submitted by users.'))?></small></div><div class="dxf-summary-card"><span><?=dxf_h(dxf_t('Needs review'))?></span><strong><?=$pendingCount?></strong><small><?=dxf_h(dxf_t('Submissions waiting for academic action.'))?></small></div></section>
  <section class="dxf-admin-card"><div class="dxf-card-heading"><div><h2><?=dxf_h(dxf_t('Submitted results'))?></h2><p><?=dxf_h(dxf_t('Open a submission to review or download it. Pending results can be edited here.'))?></p></div></div><div class="dxf-admin-table"><table class="adam-table"><thead><tr><th><?=dxf_h(dxf_t('Submission'))?></th><th><?=dxf_h(dxf_t('Submitted by'))?></th><th><?=dxf_h(dxf_t('Template'))?></th><th><?=dxf_h(dxf_t('Status'))?></th><th><?=dxf_h(dxf_t('Received'))?></th><th><?=dxf_h(dxf_t('Action'))?></th></tr></thead><tbody>
  <?php if ($submissions === []): ?><tr><td colspan="6"><?=dxf_h(dxf_t('No submissions have been received.'))?></td></tr><?php endif; ?>
  <?php foreach ($submissions as $row): $identity = json_decode((string)$row['identity_json'], true) ?: []; $submissionId = (int)$row['id']; ?><tr><td><code><?=dxf_h($row['public_id'])?></code></td><td><?=dxf_h($identity['name'] ?? '-')?><small><?=dxf_h($identity['reference'] ?? '')?></small></td><td><?=dxf_h($row['title'])?></td><td><?=dxf_h(dxf_t(ucfirst((string)$row['status'])))?></td><td><?=dxf_h(dxf_admin_datetime($row['created_at_utc']))?></td><td><div class="dxf-result-row-actions"><a href="<?=dxf_h(dxf_admin_url('submissions/view', ['id' => $submissionId]))?>"><?=dxf_h(dxf_t('View'))?></a><?php if ($row['status'] === 'pending'): ?><a href="<?=dxf_h(dxf_admin_url('submissions/edit', ['id' => $submissionId]))?>"><?=dxf_h(dxf_t('Edit result'))?></a><?php endif; ?></div></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php if ($pages > 1): ?>
  <nav class="dxf-pagination" aria-label="<?=dxf_h(dxf_t('Submission pagination'))?>"><span><?=dxf_h(dxf_t('Page %d of %d', $page, $pages))?></span><?php if ($page > 1): ?><a href="<?=dxf_h(dxf_admin_url('', ['p' => $page - 1]))?>"><?=dxf_h(dxf_t('Previous'))?></a><?php endif; ?><?php if ($page < $pages): ?><a href="<?=dxf_h(dxf_admin_url('', ['p' => $page + 1]))?>"><?=dxf_h(dxf_t('Next'))?></a><?php endif; ?></nav>
  <?php endif; ?>
  </section>
  <?php else: ?>
  <section class="dxf-admin-card"><p><?=dxf_h(dxf_t('Results are available to reviewers.'))?></p></section>
  <?php endif; ?>
</div>
