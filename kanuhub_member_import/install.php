<?php
rex_sql::factory()->setQuery('
    CREATE TABLE IF NOT EXISTS `rex_import_log` (
        `id`               INT          NOT NULL AUTO_INCREMENT,
        `import_date`      DATETIME     NOT NULL,
        `admin_user_id`    INT          NOT NULL,
        `admin_username`   VARCHAR(191) NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `new_count`        INT          NOT NULL DEFAULT 0,
        `updated_count`    INT          NOT NULL DEFAULT 0,
        `unchanged_count`  INT          NOT NULL DEFAULT 0,
        `removed_count`    INT          NOT NULL DEFAULT 0,
        `detail_json`      LONGTEXT     COLLATE utf8mb4_unicode_ci,
        `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
');

rex_dir::create(rex_path::addonData('member_import'));
