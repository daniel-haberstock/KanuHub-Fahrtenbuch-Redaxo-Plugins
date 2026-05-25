<?php
$sql = rex_sql::factory();

$sql->setQuery('
    CREATE TABLE IF NOT EXISTS `rex_news` (
        `id`               INT           NOT NULL AUTO_INCREMENT,
        `title`            VARCHAR(255)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `slug`             VARCHAR(255)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `news_date`        DATETIME      NOT NULL,
        `publish_date`     DATETIME      NOT NULL,
        `preview_text`     TEXT          COLLATE utf8mb4_unicode_ci,
        `long_text`        LONGTEXT      COLLATE utf8mb4_unicode_ci,
        `link_external`    VARCHAR(500)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `link_internal`    INT           NOT NULL DEFAULT 0,
        `images`           TEXT          COLLATE utf8mb4_unicode_ci,
        `author_id`        INT           NOT NULL DEFAULT 0,
        `status`           ENUM(\'draft\',\'published\',\'archived\') NOT NULL DEFAULT \'draft\',
        `sticky`           TINYINT(1)    NOT NULL DEFAULT 0,
        `button_label`     VARCHAR(100)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `meta_title`       VARCHAR(255)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `meta_description` VARCHAR(500)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `og_image`         VARCHAR(255)  NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
        `created_at`       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at`       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `status_publish` (`status`, `publish_date`),
        KEY `slug` (`slug`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
');

// Migration für bereits installierte Versionen: Spalte ergänzen falls fehlt
try {
    $cols = $sql->getArray("SHOW COLUMNS FROM `rex_news` LIKE 'button_label'");
    if (empty($cols)) {
        $sql->setQuery("ALTER TABLE `rex_news` ADD COLUMN `button_label` VARCHAR(100) NOT NULL DEFAULT '' COLLATE utf8mb4_unicode_ci AFTER `sticky`");
    }
} catch (rex_sql_exception $e) {
    // Tabelle existiert noch nicht oder Spalte schon angelegt — ignorieren
}

$defaults = [
    'items_per_page'   => '10',
    'news_article_id'  => '0',
    'url_mode'         => 'slug', // 'slug' oder 'id'
];

// Migration: alte detail_article_id/list_article_id übernehmen, falls vorhanden
if (rex_config::get('news', 'news_article_id', null) === null
    || (int) rex_config::get('news', 'news_article_id', 0) === 0) {
    $migrated = (int) rex_config::get('news', 'detail_article_id', 0);
    if ($migrated <= 0) {
        $migrated = (int) rex_config::get('news', 'list_article_id', 0);
    }
    if ($migrated > 0) {
        rex_config::set('news', 'news_article_id', (string) $migrated);
    }
}
foreach ($defaults as $key => $value) {
    if (rex_config::get('news', $key) === null) {
        rex_config::set('news', $key, $value);
    }
}
