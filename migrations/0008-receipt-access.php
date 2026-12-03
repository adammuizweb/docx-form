<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $columns = [
        'dxf_templates' => [
            'receipt_expiry_hours' => 'ALTER TABLE `dxf_templates` ADD COLUMN `receipt_expiry_hours` INT UNSIGNED DEFAULT NULL',
        ],
        'dxf_submissions' => [
            'receipt_opened_at_utc' => 'ALTER TABLE `dxf_submissions` ADD COLUMN `receipt_opened_at_utc` DATETIME DEFAULT NULL',
            'receipt_session_hash' => 'ALTER TABLE `dxf_submissions` ADD COLUMN `receipt_session_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL',
            'receipt_session_expires_at_utc' => 'ALTER TABLE `dxf_submissions` ADD COLUMN `receipt_session_expires_at_utc` DATETIME DEFAULT NULL',
        ],
    ];
    $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    foreach ($columns as $table => $definitions) foreach ($definitions as $name => $ddl) {
        $check->execute([$table, $name]);
        if ((int)$check->fetchColumn() === 0) $pdo->exec($ddl);
    }
};
