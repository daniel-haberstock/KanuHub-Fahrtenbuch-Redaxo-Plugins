<?php
// Register cronjob type
if (rex_addon::get('cronjob')->isAvailable()) {
    rex_cronjob_manager::registerType('NewsletterCronjob');
}

// Tracking handler (open pixel + click redirect)
if (rex::isFrontend()) {
    rex_extension::register('PACKAGES_INCLUDED', static function () {
        $openToken = rex_get('pf_nl_open', 'string', '');
        if ($openToken !== '') {
            try {
                $queue = rex_sql::factory()->getArray(
                    'SELECT id, newsletter_id, opened_at FROM rex_newsletter_queue WHERE token = ? AND status = "sent" LIMIT 1',
                    [$openToken]
                );
                if (!empty($queue) && $queue[0]['opened_at'] === null) {
                    rex_sql::factory()->setQuery(
                        'UPDATE rex_newsletter_queue SET opened_at = NOW() WHERE id = ?',
                        [$queue[0]['id']]
                    );
                    rex_sql::factory()->setQuery(
                        'UPDATE rex_newsletter SET opened_count = opened_count + 1 WHERE id = ?',
                        [$queue[0]['newsletter_id']]
                    );
                }
            } catch (rex_sql_exception $e) {
                // silently fail – tracking must not break the page
            }
            header('Content-Type: image/gif');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('Pragma: no-cache');
            // 1×1 transparent GIF
            echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
            exit;
        }

        $clickToken = rex_get('pf_nl_click', 'string', '');
        $linkKey    = rex_get('pf_nl_link', 'string', '');
        if ($clickToken !== '' && $linkKey !== '') {
            $redirectUrl = '/';
            try {
                $link = rex_sql::factory()->getArray(
                    'SELECT id, url FROM rex_newsletter_links WHERE short_key = ? LIMIT 1',
                    [$linkKey]
                );
                if (!empty($link)) {
                    $redirectUrl = $link[0]['url'];
                    rex_sql::factory()->setQuery(
                        'UPDATE rex_newsletter_links SET click_count = click_count + 1 WHERE id = ?',
                        [$link[0]['id']]
                    );
                }
                $queue = rex_sql::factory()->getArray(
                    'SELECT id, newsletter_id, clicked_at FROM rex_newsletter_queue WHERE token = ? LIMIT 1',
                    [$clickToken]
                );
                if (!empty($queue) && $queue[0]['clicked_at'] === null) {
                    rex_sql::factory()->setQuery(
                        'UPDATE rex_newsletter_queue SET clicked_at = NOW() WHERE id = ?',
                        [$queue[0]['id']]
                    );
                    rex_sql::factory()->setQuery(
                        'UPDATE rex_newsletter SET clicked_count = clicked_count + 1 WHERE id = ?',
                        [$queue[0]['newsletter_id']]
                    );
                }
            } catch (rex_sql_exception $e) {
                // silently fail
            }
            header('Location: ' . $redirectUrl);
            exit;
        }
    });
}
