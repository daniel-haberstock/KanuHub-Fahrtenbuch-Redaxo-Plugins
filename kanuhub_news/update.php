<?php
$sql = rex_sql::factory();

// 1.1.0 → button_label-Spalte ergänzen
try {
    $cols = $sql->getArray("SHOW COLUMNS FROM `rex_news` LIKE 'button_label'");
    if (empty($cols)) {
        $sql->setQuery("ALTER TABLE `rex_news` ADD COLUMN `button_label` VARCHAR(100) NOT NULL DEFAULT '' COLLATE utf8mb4_unicode_ci AFTER `sticky`");
    }
} catch (rex_sql_exception $e) {
    // ignore
}
