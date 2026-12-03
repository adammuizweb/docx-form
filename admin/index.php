<?php
declare(strict_types=1);
require __DIR__ . '/common.php';

$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_READ);
$canReview = dxf_admin_can($pdo, $actorId, DXF_PERMISSION_REVIEW);
$page = dxf_bounded_int($_GET['p'] ?? 1, 1, 1000000, 1);
$perPage = dxf_bounded_int($_GET['per_page'] ?? 25, 1, 50, 25);
if (!in_array($perPage, [10, 25, 50], true)) $perPage = 25;
$search = trim(dxf_scalar($_GET['q'] ?? ''));
if (mb_strlen($search) > 100) $search = mb_substr($search, 0, 100);
$status = dxf_scalar($_GET['status'] ?? '');
if (!in_array($status, ['', 'pending', 'ready', 'approved', 'rejected'], true)) $status = '';
$templateId = dxf_positive_id($_GET['template_id'] ?? 0);
$submissions = $templates = [];
$total = $pendingCount = 0;
$pages = 1;

if ($canReview) {
    $templates = $pdo->query('SELECT id,title FROM dxf_templates ORDER BY title,id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (!in_array($templateId, array_map('intval', array_column($templates, 'id')), true)) $templateId = 0;
    $where = []; $params = [];
    if ($status !== '') { $where[] = 's.status=?'; $params[] = $status; }
    if ($templateId > 0) { $where[] = 's.template_id=?'; $params[] = $templateId; }
    if ($search !== '') {
        $where[] = "(s.public_id LIKE ? ESCAPE '!' OR s.identity_json LIKE ? ESCAPE '!' OR v.display_title LIKE ? ESCAPE '!')";
        $term = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
        array_push($params, $term, $term, $term);
    }
    $from = ' FROM dxf_submissions s JOIN dxf_template_versions v ON v.id=s.template_version_id AND v.template_id=s.template_id';
    $condition = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $count = $pdo->prepare('SELECT COUNT(*)' . $from . $condition);
    $count->execute($params);
    $total = (int)$count->fetchColumn();
    $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM dxf_submissions WHERE status='pending'")->fetchColumn();
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);
    $query = $pdo->prepare('SELECT s.id,s.public_id,s.status,s.receipt_revoked_at_utc,s.identity_json,s.version,s.created_at_utc,v.display_title AS title,v.allow_docx_download,v.allow_pdf,s.output_docx_storage_name,s.output_pdf_storage_name' . $from . $condition . " ORDER BY (s.status='pending') DESC,s.created_at_utc DESC,s.id DESC LIMIT ? OFFSET ?");
    foreach ($params as $i => $value) $query->bindValue($i + 1, $value);
    $query->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
    $query->bindValue(count($params) + 2, ($page - 1) * $perPage, PDO::PARAM_INT);
    $query->execute();
    $submissions = $query->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
$filters = array_filter(['q'=>$search,'status'=>$status,'template_id'=>$templateId ?: null,'per_page'=>$perPage], static fn($v) => $v !== '' && $v !== null);
$columns = ['submission'=>dxf_t('Submission'),'submitter'=>dxf_t('Submitted by'),'template'=>dxf_t('Template'),'status'=>dxf_t('Status'),'received'=>dxf_t('Received')];
?>
<div class="dxf-admin dxf-results" data-dxf-results
     data-dxf-selected-label="<?=dxf_h(dxf_t('selected'))?>"
     data-dxf-bulk-confirm="<?=dxf_h(dxf_t('Apply this action to the selected results?'))?>"
     data-dxf-pending-only="<?=dxf_h(dxf_t('Only pending results can be rejected.'))?>"
     data-dxf-revoke-only="<?=dxf_h(dxf_t('Receipt access has already been revoked for a selected result.'))?>"
     data-dxf-pdf-only="<?=dxf_h(dxf_t('Every selected result must have an available PDF.'))?>"
     data-dxf-print-only="<?=dxf_h(dxf_t('Every selected result must be ready for printing.'))?>"
     data-dxf-select-required="<?=dxf_h(dxf_t('Select at least one result.'))?>"
     data-dxf-select-limit="<?=dxf_h(dxf_t('Choose no more than 20 results for download or print.'))?>"
     data-dxf-apply-label="<?=dxf_h(dxf_t('Apply to selected'))?>"
     data-dxf-review-url="<?=dxf_h(dxf_admin_url('submissions/bulk'))?>"
     data-dxf-download-url="<?=dxf_h(dxf_admin_url('submissions/bulk-download'))?>"
     data-dxf-print-url="<?=dxf_h(dxf_admin_url('submissions/bulk-print'))?>">
    <?php dxf_admin_nav($pdo, $actorId, 'workspace'); ?>
    <header class="dxf-admin-head"><div><span><?=dxf_h(dxf_t('Document workflow'))?></span><h1><?=dxf_h(dxf_t('Results'))?></h1><p><?=dxf_h(dxf_t('Review documents submitted by users.'))?></p></div></header>
    <?php if (!$canReview): ?>
        <section class="dxf-admin-card"><p><?=dxf_h(dxf_t('Results are available to reviewers.'))?></p></section>
    <?php else: ?>
    <section class="dxf-summary-grid">
        <div class="dxf-summary-card"><span><?=dxf_h(dxf_t('Submissions'))?></span><strong><?=$total?></strong><small><?=dxf_h(dxf_t('Matching results.'))?></small></div>
        <div class="dxf-summary-card"><span><?=dxf_h(dxf_t('Needs review'))?></span><strong><?=$pendingCount?></strong><small><?=dxf_h(dxf_t('Submissions waiting for academic action.'))?></small></div>
    </section>
    <section class="dxf-admin-card">
        <div class="dxf-card-heading"><div><h2><?=dxf_h(dxf_t('Submitted results'))?></h2><p><?=dxf_h(dxf_t('Open a result to inspect its document and history.'))?></p></div>
            <details class="dxf-column-picker"><summary><?=dxf_admin_icon('columns-2')?> <?=dxf_h(dxf_t('Columns'))?></summary><div><?php foreach ($columns as $key=>$label): ?><label><input type="checkbox" data-dxf-column-toggle="<?=dxf_h($key)?>" checked> <?=dxf_h($label)?></label><?php endforeach; ?></div></details>
        </div>
        <form class="dxf-results-filters" method="get" action="<?=dxf_h(rtrim((string)ADMIN_BASE_PATH, '/') . '/')?>">
            <input type="hidden" name="page" value="admin/tools/docx-form">
            <label><?=dxf_h(dxf_t('Search'))?><input class="inp" type="search" name="q" value="<?=dxf_h($search)?>" placeholder="<?=dxf_h(dxf_t('ID, name or document'))?>"></label>
            <label><?=dxf_h(dxf_t('Status'))?><select class="inp" name="status"><option value=""><?=dxf_h(dxf_t('All statuses'))?></option><?php foreach (['pending','ready','approved','rejected'] as $item): ?><option value="<?=dxf_h($item)?>"<?=$status===$item?' selected':''?>><?=dxf_h(dxf_t(ucfirst($item)))?></option><?php endforeach; ?></select></label>
            <label><?=dxf_h(dxf_t('Template'))?><select class="inp" name="template_id"><option value="0"><?=dxf_h(dxf_t('All templates'))?></option><?php foreach ($templates as $template): ?><option value="<?=(int)$template['id']?>"<?=$templateId===(int)$template['id']?' selected':''?>><?=dxf_h($template['title'])?></option><?php endforeach; ?></select></label>
            <label><?=dxf_h(dxf_t('Rows'))?><select class="inp" name="per_page"><?php foreach ([10,25,50] as $size): ?><option value="<?=$size?>"<?=$perPage===$size?' selected':''?>><?=$size?></option><?php endforeach; ?></select></label>
            <button class="dxf-secondary-btn" type="submit"><?=dxf_admin_icon('search')?> <?=dxf_h(dxf_t('Apply'))?></button>
        </form>
        <form id="dxf-bulk-results" class="dxf-bulk-results" method="post" action="<?=dxf_h(dxf_admin_url('submissions/bulk'))?>">
            <input type="hidden" name="csrf_token" value="<?=dxf_h(csrf_token())?>">
            <label><?=dxf_h(dxf_t('Bulk action'))?><select class="inp" name="decision" required><option value=""><?=dxf_h(dxf_t('Choose action'))?></option><option value="download_pdf"><?=dxf_h(dxf_t('Download selected PDFs'))?></option><option value="print_selected"><?=dxf_h(dxf_t('Print selected'))?></option><option value="reject"><?=dxf_h(dxf_t('Reject selected pending results'))?></option><option value="revoke_receipt"><?=dxf_h(dxf_t('Revoke public receipt access'))?></option></select></label>
            <label data-dxf-reason-field hidden><?=dxf_h(dxf_t('Reason'))?><input class="inp" name="reason" maxlength="1000" disabled placeholder="<?=dxf_h(dxf_t('Required for audit'))?>"></label>
            <button class="dxf-secondary-btn" type="submit" data-dxf-bulk-submit><?=dxf_h(dxf_t('Apply to selected'))?></button>
        </form>
        <div class="dxf-selection-help"><span><?=dxf_h(dxf_t('Bulk actions apply only to selected rows on this page. Downloads and print are limited to 20 results.'))?></span><strong data-dxf-selected-count aria-live="polite"></strong></div>
        <div class="dxf-admin-table"><table class="adam-table"><thead><tr><th class="dxf-select-column"><input type="checkbox" data-dxf-select-all aria-label="<?=dxf_h(dxf_t('Select all on this page'))?>"></th><?php foreach ($columns as $key=>$label): ?><th data-dxf-column="<?=dxf_h($key)?>"><?=dxf_h($label)?></th><?php endforeach; ?><th><?=dxf_h(dxf_t('Action'))?></th></tr></thead><tbody>
        <?php if (!$submissions): ?><tr><td colspan="7" class="dxf-empty"><?=dxf_h(dxf_t('No matching submissions.'))?></td></tr><?php endif; ?>
        <?php foreach ($submissions as $row):
            $identity = json_decode((string)$row['identity_json'], true) ?: [];
            $id = (int)$row['id'];
            $complete = in_array($row['status'], ['ready','approved'], true);
            $canPdf = $complete && (int)$row['allow_pdf'] && $row['output_pdf_storage_name'];
            $canDocx = $complete && (int)$row['allow_docx_download'] && $row['output_docx_storage_name'];
            $downloadKind = $canPdf ? 'pdf' : ($canDocx ? 'docx' : null);
        ?>
        <tr>
            <td class="dxf-select-column"><input type="checkbox" name="selected[<?=$id?>]" value="<?=(int)$row['version']?>" form="dxf-bulk-results" data-dxf-select-row data-dxf-status="<?=dxf_h($row['status'])?>" data-dxf-can-pdf="<?=$canPdf?'1':'0'?>" data-dxf-can-print="<?=$complete?'1':'0'?>" data-dxf-revoked="<?=$row['receipt_revoked_at_utc']===null?'0':'1'?>" aria-label="<?=dxf_h(dxf_t('Select submission'))?> <?=dxf_h($row['public_id'])?>"></td>
            <td data-dxf-column="submission"><code><?=dxf_h($row['public_id'])?></code></td>
            <td data-dxf-column="submitter"><?=dxf_h($identity['name'] ?? '-')?><small><?=dxf_h($identity['reference'] ?? '')?></small></td>
            <td data-dxf-column="template"><?=dxf_h($row['title'])?></td>
            <td data-dxf-column="status"><span class="dxf-status-badge dxf-status-<?=dxf_h($row['status'])?>"><?=dxf_h(dxf_t(ucfirst((string)$row['status'])))?></span></td>
            <td data-dxf-column="received"><?=dxf_h(dxf_admin_datetime($row['created_at_utc']))?></td>
            <td class="dxf-row-actions"><details class="dxf-overflow" data-dxf-overflow><?=dxf_admin_overflow_trigger()?><div class="dxf-overflow-menu" role="menu">
                <a role="menuitem" href="<?=dxf_h(dxf_admin_url('submissions/view',['id'=>$id]))?>"><?=dxf_admin_icon('eye')?> <span><?=dxf_h(dxf_t('View'))?></span></a>
                <?php if ($downloadKind !== null): ?><a role="menuitem" href="<?=dxf_h(dxf_admin_url('submissions/download',['id'=>$id,'kind'=>$downloadKind]))?>" title="<?=dxf_h($downloadKind === 'pdf' ? dxf_t('Download PDF') : dxf_t('Download DOCX'))?>"><?=dxf_admin_icon('download')?> <span><?=dxf_h(dxf_t('Download'))?></span></a><?php endif; ?>
                <?php if ($complete): ?><form method="post" target="_blank" rel="noopener" action="<?=dxf_h(dxf_admin_url('submissions/bulk-print'))?>"><input type="hidden" name="csrf_token" value="<?=dxf_h(csrf_token())?>"><input type="hidden" name="selected[<?=$id?>]" value="<?=(int)$row['version']?>"><button role="menuitem" type="submit"><svg class="lucide-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg> <span><?=dxf_h(dxf_t('Print'))?></span></button></form><?php endif; ?>
            </div></details></td>
        </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <nav class="dxf-pagination" aria-label="<?=dxf_h(dxf_t('Submission pagination'))?>"><span><?=dxf_h(dxf_t('Page %d of %d',$page,$pages))?> · <?=$total?> <?=dxf_h(dxf_t('results'))?></span><?php if ($page>1): ?><a href="<?=dxf_h(dxf_admin_url('',$filters+['p'=>$page-1]))?>"><?=dxf_h(dxf_t('Previous'))?></a><?php endif; ?><?php if ($page<$pages): ?><a href="<?=dxf_h(dxf_admin_url('',$filters+['p'=>$page+1]))?>"><?=dxf_h(dxf_t('Next'))?></a><?php endif; ?></nav>
    </section>
    <?php endif; ?>
</div>
