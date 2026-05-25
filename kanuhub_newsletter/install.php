<?php
$sql = rex_sql::factory();

$sql->setQuery('
    CREATE TABLE IF NOT EXISTS `rex_newsletter` (
        `id`               INT           NOT NULL AUTO_INCREMENT,
        `title`            VARCHAR(191)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `article_id`       INT           NOT NULL DEFAULT 0,
        `subject`          VARCHAR(255)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `preheader`        VARCHAR(255)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `sender_email`     VARCHAR(191)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `sender_name`      VARCHAR(191)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `header_media`     VARCHAR(191)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `recipient_groups` VARCHAR(191)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `scheduled_at`     DATETIME      NOT NULL,
        `status`           ENUM(\'draft\',\'queued\',\'sending\',\'sent\',\'cancelled\') NOT NULL DEFAULT \'draft\',
        `total_count`      INT           NOT NULL DEFAULT 0,
        `sent_count`       INT           NOT NULL DEFAULT 0,
        `failed_count`     INT           NOT NULL DEFAULT 0,
        `opened_count`     INT           NOT NULL DEFAULT 0,
        `clicked_count`    INT           NOT NULL DEFAULT 0,
        `created_at`       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `created_by`       VARCHAR(191)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
');

$sql->setQuery('
    CREATE TABLE IF NOT EXISTS `rex_newsletter_queue` (
        `id`             INT          NOT NULL AUTO_INCREMENT,
        `newsletter_id`  INT          NOT NULL,
        `user_id`        INT          NOT NULL,
        `email`          VARCHAR(191) NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `token`          VARCHAR(64)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `status`         ENUM(\'pending\',\'sent\',\'failed\') NOT NULL DEFAULT \'pending\',
        `error_message`  TEXT         COLLATE utf8mb4_unicode_ci,
        `sent_at`        DATETIME     NULL,
        `opened_at`      DATETIME     NULL,
        `clicked_at`     DATETIME     NULL,
        PRIMARY KEY (`id`),
        KEY `newsletter_status` (`newsletter_id`, `status`),
        KEY `token` (`token`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
');

$sql->setQuery('
    CREATE TABLE IF NOT EXISTS `rex_newsletter_links` (
        `id`             INT          NOT NULL AUTO_INCREMENT,
        `newsletter_id`  INT          NOT NULL,
        `short_key`      VARCHAR(16)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `url`            TEXT         COLLATE utf8mb4_unicode_ci,
        `click_count`    INT          NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`),
        KEY `newsletter_id` (`newsletter_id`),
        KEY `short_key` (`short_key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
');

$defaults = [
    'chunk_size'           => '50',
    'chunk_pause'          => '60',
    'newsletter_category_id' => '',
    'default_sender_email' => '',
    'default_sender_name'  => '',
];
foreach ($defaults as $key => $value) {
    if (rex_config::get('newsletter', $key) === null) {
        rex_config::set('newsletter', $key, $value);
    }
}
