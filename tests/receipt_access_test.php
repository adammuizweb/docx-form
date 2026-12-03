<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/validation.php';
require dirname(__DIR__) . '/includes/repository.php';

$defaults = dxf_settings_from_rows([]);
$checks = [
    'existing installations retain repeat access until changed' => $defaults['receipt_revisit_enabled'] === 1,
    'global switch accepts one-opening mode' => dxf_settings_from_rows([['key'=>'dxf_receipt_revisit_enabled','value'=>'0']])['receipt_revisit_enabled'] === 0,
    'global cap shortens existing receipts' => dxf_receipt_effective_expiry(['created_at_utc'=>'2026-12-01 00:00:00','receipt_expires_at_utc'=>'2026-12-08 00:00:00','receipt_expiry_hours'=>null], ['receipt_expiry_hours'=>24]) === '2026-12-02 00:00:00',
    'template cap cannot exceed global cap' => dxf_receipt_effective_expiry(['created_at_utc'=>'2026-12-01 00:00:00','receipt_expires_at_utc'=>'2026-12-08 00:00:00','receipt_expiry_hours'=>72], ['receipt_expiry_hours'=>24]) === '2026-12-02 00:00:00',
    'template can shorten receipt lifetime' => dxf_receipt_effective_expiry(['created_at_utc'=>'2026-12-01 00:00:00','receipt_expires_at_utc'=>'2026-12-08 00:00:00','receipt_expiry_hours'=>12], ['receipt_expiry_hours'=>24]) === '2026-12-01 12:00:00',
    'old receipt expiry is never extended' => dxf_receipt_effective_expiry(['created_at_utc'=>'2026-12-01 00:00:00','receipt_expires_at_utc'=>'2026-12-01 06:00:00','receipt_expiry_hours'=>null], ['receipt_expiry_hours'=>168]) === '2026-12-01 06:00:00',
];
$failed = false;
foreach ($checks as $label => $valid) { echo ($valid ? 'ok' : 'not ok') . ' - ' . $label . PHP_EOL; $failed = $failed || !$valid; }
exit($failed ? 1 : 0);
