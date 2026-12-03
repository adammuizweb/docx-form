<?php
declare(strict_types=1);

if (!defined('DASHBOARD_CONTEXT')) { http_response_code(403); exit; }
$pdo = $GLOBALS['pdo'] ?? null;
if (!$pdo instanceof PDO) throw new RuntimeException('DOCX Form database is unavailable.');
if (!dxf_schema_ready($pdo)) throw new RuntimeException(dxf_t('Document form storage is unavailable.'));
if (!function_exists('adiwira_redirect_with_flash') && defined('DASH_PATH')) require_once rtrim((string)DASH_PATH, DIRECTORY_SEPARATOR) . '/admin/_notify.php';

function dxf_admin_guard(PDO $pdo, string $permission): int
{
    [$actorId] = adiwira_require_permission($pdo, $permission, false);
    return (int)$actorId;
}

function dxf_admin_can(PDO $pdo, int $actorId, string $permission): bool
{
    return function_exists('user_can') && user_can($pdo, $actorId, $permission);
}

function dxf_admin_icon(string $name, string $class = ''): string
{
    return function_exists('svg_ico') ? (string)svg_ico($name, $class) : '';
}

function dxf_admin_overflow_trigger(): string
{
    $label = dxf_h(dxf_t('More actions'));
    return '<summary class="dxf-overflow-trigger" title="' . $label . '" aria-label="' . $label . '"><svg class="dxf-overflow-trigger-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg></summary>';
}

function dxf_admin_url(string $route = '', array $query = []): string
{
    $page = 'admin/tools/docx-form' . ($route === '' ? '' : '/' . trim($route, '/'));
    return rtrim((string)ADMIN_BASE_PATH, '/') . '/?' . http_build_query(['page' => $page] + $query);
}

function dxf_admin_redirect(string $type, string $message, string $route = '', array $query = []): never
{
    $target = dxf_admin_url($route, $query);
    if (function_exists('adiwira_redirect_with_flash')) adiwira_redirect_with_flash($target, $type, $message, 303);
    header('Location: ' . $target, true, 303); exit;
}

function dxf_admin_require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { adiwira_render_404(); exit; }
    $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!csrf_check($token)) dxf_admin_redirect('error', dxf_t('The security token is invalid or expired.'));
}

/** Parse bounded, optimistic selection posted by the results table. */
function dxf_admin_selected_versions(mixed $selected, int $maximum = 20): array
{
    if (!is_array($selected) || count($selected) < 1 || count($selected) > $maximum) throw new DomainException(dxf_t('Select between 1 and %d results.', $maximum));
    $versions = [];
    foreach ($selected as $id => $version) {
        $validId = dxf_positive_id($id);
        $validVersion = dxf_bounded_int($version, 1, PHP_INT_MAX, 0);
        if ($validId < 1 || $validVersion < 1) throw new DomainException(dxf_t('The selected results are invalid.'));
        $versions[$validId] = $validVersion;
    }
    ksort($versions, SORT_NUMERIC);
    return $versions;
}

function dxf_admin_reauthorize(PDO $pdo, int $actorId, string $permission): void
{
    if (!$pdo->inTransaction() || !authorization_lock_actor_permissions($pdo, $actorId) || !user_can($pdo, $actorId, $permission)) throw new RuntimeException('DOCX Form permission changed.');
}

function dxf_admin_nav(PDO $pdo, int $actorId, string $active): void
{
    $items = [
        ['workspace', '', dxf_t('Overview'), DXF_PERMISSION_READ],
        ['docx', 'templates', 'DOCX', DXF_PERMISSION_READ],
        ['audit', 'audit', dxf_t('Activity'), DXF_PERMISSION_AUDIT],
        ['settings', 'settings', dxf_t('Settings'), DXF_PERMISSION_SETTINGS],
    ];
    echo '<nav class="dxf-admin-nav" aria-label="' . dxf_h(dxf_t('DOCX Form workspace')) . '">';
    foreach ($items as [$key,$route,$label,$permission]) if (dxf_admin_can($pdo,$actorId,$permission)) echo '<a href="' . dxf_h(dxf_admin_url($route)) . '"' . ($active === $key ? ' aria-current="page"' : '') . '>' . dxf_h($label) . '</a>';
    echo '</nav>';
}

function dxf_admin_datetime(?string $value): string
{
    if (!$value) return '-';
    if (function_exists('app_utc_mysql_to_site') && function_exists('app_display_datetime')) {
        $date = app_utc_mysql_to_site($value);
        if ($date instanceof DateTimeInterface) return app_display_datetime($date);
    }
    return substr($value, 0, 16) . ' UTC';
}

/** An operator retrieves the retained artifact, independently of public receipts. */
function dxf_admin_submission_output(PDO $pdo, int $actorId, int $id, string $kind, bool $head = false): array
{
    if ($id < 1 || !in_array($kind, ['docx', 'pdf'], true)) throw new DomainException('Output not found.');
    $pdo->beginTransaction();
    try {
        dxf_admin_reauthorize($pdo, $actorId, DXF_PERMISSION_REVIEW);
        $query = $pdo->prepare('SELECT s.*,v.descriptor_json,v.descriptor_sha256,v.allow_docx_download,v.allow_pdf FROM dxf_submissions s JOIN dxf_template_versions v ON v.id=s.template_version_id AND v.template_id=s.template_id WHERE s.id=? LIMIT 1 FOR UPDATE');
        $query->execute([$id]);
        $submission = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($submission) || !in_array($submission['status'], ['approved', 'ready'], true)
            || !(int)$submission[$kind === 'docx' ? 'allow_docx_download' : 'allow_pdf']
            || !$submission['output_' . $kind . '_storage_name']) throw new DomainException('Output not found.');
        $descriptor = dxf_descriptor_decode((string)$submission['descriptor_json']);
        $values = (array)json_decode((string)$submission['values_json'], true, 32, JSON_THROW_ON_ERROR);
        $identity = (array)json_decode((string)$submission['identity_json'], true, 16, JSON_THROW_ON_ERROR);
        if (!hash_equals((string)$submission['descriptor_sha256'], hash('sha256', dxf_descriptor_json($descriptor)))
            || !hash_equals((string)$submission['values_sha256'], hash('sha256', dxf_values_json($descriptor, $values)))
            || !hash_equals((string)$submission['identity_sha256'], hash('sha256', dxf_identity_json($identity)))) throw new RuntimeException('Submission integrity check failed.');
        $output = ['name' => (string)$submission['output_' . $kind . '_storage_name'], 'sha256' => (string)$submission['output_' . $kind . '_sha256']];
        dxf_assert_file_integrity($output['name'], $output['sha256']);
        $output['filename'] = dxf_safe_download_name(pathinfo($descriptor['document_filename'], PATHINFO_FILENAME) . '-' . $submission['public_id'], $kind);
        $output['content_type'] = $kind === 'docx' ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' : 'application/pdf';
        if (!$head) {
            dxf_event($pdo, $kind . '_download_started', (int)$submission['template_id'], (int)$submission['template_version_id'], $id, null, ['access' => 'operator'], $actorId);
            dxf_core_audit($pdo, $actorId, 'submission.' . $kind . '_download_started', 'docx-form-submission', $id, (string)$submission['public_id'], [], ['access' => 'operator', 'sha256' => $output['sha256']]);
        }
        $pdo->commit();
        return $output;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function dxf_admin_uploaded_path(string $key, bool $required): ?string
{
    $file = $_FILES[$key] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if ($required) throw new DomainException(dxf_t('Choose the required upload.'));
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) throw new DomainException(dxf_t('The upload did not complete safely.'));
    return $file['tmp_name'];
}
