<?php
declare(strict_types=1);
require dirname(__DIR__) . '/common.php';
$actorId = dxf_admin_guard($pdo, DXF_PERMISSION_REVIEW);
dxf_admin_require_post();
try {
    $versions = dxf_admin_selected_versions($_POST['selected'] ?? null);
    $pdo->beginTransaction();
    dxf_admin_reauthorize($pdo, $actorId, DXF_PERMISSION_REVIEW);
    $query = $pdo->prepare('SELECT s.id,s.public_id,s.status,s.version,v.display_title AS title FROM dxf_submissions s JOIN dxf_template_versions v ON v.id=s.template_version_id AND v.template_id=s.template_id WHERE s.id=? LIMIT 1 FOR UPDATE');
    $items = [];
    foreach ($versions as $id => $version) {
        $query->execute([$id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || (int)$row['version'] !== $version || !in_array($row['status'], ['ready','approved'], true)) throw new DomainException(dxf_t('Every selected result must be ready for printing. Reload and try again.'));
        $items[] = $row;
    }
    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (!$error instanceof DomainException) error_log('[docx-form] bulk print selection failed: ' . $error->getMessage());
    dxf_admin_redirect('error', $error instanceof DomainException ? $error->getMessage() : dxf_t('The selected results could not be printed.'));
}
$assetVersion = static function (string $path): string {
    $hash = hash_file('sha256', dirname(__DIR__, 2) . '/assets/' . $path);
    return rawurlencode(DXF_VERSION . '-' . substr($hash === false ? '0' : $hash, 0, 12));
};
$locale = function_exists('get_locale') ? str_replace('_', '-', (string)get_locale()) : 'en';
if (preg_match('/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?\z/D', $locale) !== 1) $locale = 'en';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
?><!doctype html>
<html lang="<?=dxf_h($locale)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=dxf_h(dxf_t('Print selected results'))?></title>
<link rel="stylesheet" href="/static/plugins/docx-form/bulk-print.css?v=<?=$assetVersion('css/bulk-print.css')?>">
<script src="/static/plugins/docx-form/vendor/jszip.min.js?v=3.10.1" defer></script>
<script src="/static/plugins/docx-form/vendor/docx-preview.min.js?v=0.4.1" defer></script>
<script src="/static/plugins/docx-form/bulk-print.js?v=<?=$assetVersion('js/bulk-print.js')?>" defer></script></head>
<body><header class="dxf-print-toolbar"><div><strong><?=dxf_h(dxf_t('Print selected results'))?></strong><span><?=count($items)?> <?=dxf_h(dxf_t('results'))?></span></div><p data-dxf-print-status aria-live="polite"><?=dxf_h(dxf_t('Preparing documents for print...'))?></p><button type="button" data-dxf-print-button disabled><?=dxf_h(dxf_t('Print'))?></button></header>
<main data-dxf-bulk-print data-preview-url="<?=dxf_h(dxf_admin_url('submissions/preview'))?>" data-csrf="<?=dxf_h(csrf_token())?>" data-error="<?=dxf_h(dxf_t('Some documents could not be prepared. Reload and try again.'))?>" data-ready="<?=dxf_h(dxf_t('Documents are ready to print.'))?>">
<?php foreach ($items as $item): ?><article class="dxf-print-item" data-dxf-print-item data-id="<?=(int)$item['id']?>" data-version="<?=(int)$item['version']?>"><h2><?=dxf_h($item['title'])?> <small><?=dxf_h($item['public_id'])?></small></h2><div data-dxf-print-document></div></article><?php endforeach; ?>
</main></body></html>
