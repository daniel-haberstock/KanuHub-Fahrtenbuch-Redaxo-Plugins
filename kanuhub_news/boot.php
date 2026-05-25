<?php
/**
 * Slug-URL-Auflösung via yrewrite.
 *
 * Mappt URLs wie "/news/sommerfest-2026/" auf den konfigurierten Detail-
 * Artikel und setzt $_GET['news_id']. Genutzt wird ausschließlich der
 * öffentliche Extension Point YREWRITE_PREPARE.
 *
 * Defensiv: bricht bei API-Drift, fehlendem yrewrite oder unerwarteten
 * Werten ab — der Detail-Aufruf funktioniert dann via "?news_id=" weiter.
 *
 * Debug: an die Slug-URL "?news_debug=1" anhängen, gibt Diagnose-Infos aus.
 */
if (
    rex::isFrontend()
    && rex_addon::get('yrewrite')->isAvailable()
    && (string) rex_config::get('news', 'url_mode', 'slug') === 'slug'
) {
    rex_extension::register('YREWRITE_PREPARE', static function (rex_extension_point $ep) {
        $existing = $ep->getSubject();
        if (is_array($existing) && !empty($existing['article_id'])) {
            return $existing;
        }

        $debug = isset($_GET['news_debug']);
        $diag  = [];

        $finish = static function ($result, array $diag, bool $debug) {
            if ($debug) {
                header('Content-Type: text/plain; charset=utf-8');
                echo "news YREWRITE_PREPARE Diagnose\n";
                echo str_repeat('=', 50) . "\n";
                foreach ($diag as $line) {
                    echo '- ' . $line . "\n";
                }
                echo str_repeat('=', 50) . "\n";
                echo 'Result: ' . (is_array($result) ? json_encode($result) : var_export($result, true)) . "\n";
                exit;
            }
            return $result;
        };

        try {
            $detailArticleId = News::newsArticleId();
            if ($detailArticleId <= 0) {
                $diag[] = 'Kein news_article_id konfiguriert.';
                return $finish($existing, $diag, $debug);
            }

            $url = (string) $ep->getParam('url');
            $diag[] = 'YREWRITE_PREPARE url="' . $url . '"';
            if ($url === '') {
                return $finish($existing, $diag, $debug);
            }

            $slugPrefix = News::slugPathPrefix();
            $diag[] = 'slugPrefix=' . var_export($slugPrefix, true);
            if ($slugPrefix === null) {
                return $finish($existing, $diag, $debug);
            }

            $current = trim($url, '/');
            $diag[] = 'current="' . $current . '"';

            if ($slugPrefix === '') {
                $remaining = $current;
            } else {
                if (!str_starts_with($current, $slugPrefix . '/')) {
                    $diag[] = 'URL beginnt nicht mit "' . $slugPrefix . '/"';
                    return $finish($existing, $diag, $debug);
                }
                $remaining = substr($current, strlen($slugPrefix) + 1);
            }
            $remaining = trim($remaining, '/');
            // Optionale Datei-Endung entfernen ("foo.html" → "foo")
            $remaining = preg_replace('/\.(html?|php)$/i', '', $remaining);
            $diag[] = 'remaining="' . $remaining . '"';

            if ($remaining === '' || str_contains($remaining, '/')) {
                $diag[] = 'kein einzelner Slug-Teil';
                return $finish($existing, $diag, $debug);
            }

            $slug = rawurldecode($remaining);
            $news = News::getBySlug((string) $slug);
            if ($news === null) {
                $diag[] = 'Slug "' . $slug . '" nicht in DB gefunden';
                return $finish($existing, $diag, $debug);
            }

            $isPublished = ($news['status'] ?? '') === News::STATUS_PUBLISHED
                           && strtotime((string) $news['publish_date']) <= time();
            // Backend-Login-Check nur, wenn nötig (teuer)
            if (!$isPublished && !News::isBackendUserLoggedIn()) {
                $diag[] = 'News nicht öffentlich (status=' . ($news['status'] ?? '?') . ', publish_date=' . ($news['publish_date'] ?? '?') . ')';
                return $finish($existing, $diag, $debug);
            }

            $newsId = (int) $news['id'];
            $_GET['news_id']     = $newsId;
            $_REQUEST['news_id'] = $newsId;
            $diag[] = 'TREFFER: news_id=' . $newsId . ', article_id=' . $detailArticleId;

            return $finish([
                'article_id' => $detailArticleId,
                'clang'      => rex_clang::getCurrentId(),
            ], $diag, $debug);
        } catch (\Throwable $e) {
            $diag[] = 'EXCEPTION: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
            return $finish($existing, $diag, $debug);
        }
    });
}
