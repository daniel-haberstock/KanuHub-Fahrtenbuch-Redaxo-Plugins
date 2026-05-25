<?php
/**
 * Frontend-Rendering der News (Bootstrap 4/5-kompatibel).
 *
 * Nutzung im Modul:
 *   echo NewsRenderer::renderList();
 *   echo NewsRenderer::renderDetail();
 */
class NewsRenderer
{
    private static bool $cssEmitted = false;

    /**
     * Auto-Modus: rendert die Detailseite, wenn news_id (per Slug-URL oder
     * GET-Parameter) gesetzt ist — sonst die Übersicht.
     *
     * Damit kannst du Übersicht und Detail in EINEM Modul auf EINEM Artikel
     * unterbringen. Das Slug-URL-Mapping (boot.php) setzt news_id automatisch.
     *
     * Diagnose: ?news_state=1 zeigt oben auf der Seite, welcher Modus erkannt wurde.
     */
    public static function render(?int $perPage = null): string
    {
        return self::renderList($perPage);
    }

    /**
     * Gibt einmalig das Frontend-CSS aus (selbst-eingebettet).
     * Verhindert doppelte Einbindung, wenn renderList() und renderDetail()
     * auf der gleichen Seite aufgerufen werden.
     */
    private static function ensureCss(): string
    {
        if (self::$cssEmitted) {
            return '';
        }
        self::$cssEmitted = true;
        $cssFile = rex_addon::get('news')->getPath('assets/news.css');
        if (!is_file($cssFile)) {
            return '';
        }
        return '<style data-pf-news>' . file_get_contents($cssFile) . '</style>';
    }

    /**
     * Rendert die News-Übersicht inkl. Pagination.
     *
     * Sicherheits-Fallback: wenn news_id gesetzt ist, wird automatisch
     * auf renderDetail() umgeleitet. Damit funktioniert das Detail-Switching
     * auch dann, wenn das Modul noch nicht auf render() umgestellt wurde
     * oder ein veralteter Artikel-Cache aktiv ist.
     */
    public static function renderList(?int $perPage = null): string
    {
        $debugBlock = self::stateDebugBlock();

        if ((int) rex_request('news_id', 'int', 0) > 0) {
            return self::renderDetail();
        }

        if ($perPage === null) {
            $perPage = (int)rex_config::get('news', 'items_per_page', 10);
        }
        $page = max(1, (int)rex_request('news_page', 'int', 1));
        $data = News::published($page, $perPage);

        if (empty($data['items'])) {
            return $debugBlock . self::ensureCss() . '<div class="alert alert-info">Aktuell sind keine News veröffentlicht.</div>';
        }

        $html  = $debugBlock . self::ensureCss();
        $html .= '<div class="row offset-70 pf-news-list">';
        foreach ($data['items'] as $news) {
            $html .= self::renderListItem($news);
        }
        $html .= '</div>';
        $html .= self::renderPagination($data['page'], $data['pages']);
        return $html;
    }

    /**
     * Diagnose-Block (nur aktiv wenn ?news_state=1 in URL).
     */
    private static function stateDebugBlock(): string
    {
        if (!isset($_GET['news_state'])) {
            return '';
        }
        $newsId = (int) rex_request('news_id', 'int', 0);
        return '<div class="alert alert-info" style="font-family:monospace;font-size:12px;">'
            . '<strong>news Diagnose</strong><br>'
            . 'rex_request news_id = ' . htmlspecialchars((string) $newsId) . '<br>'
            . '$_GET[news_id] = ' . htmlspecialchars(var_export($_GET['news_id'] ?? null, true)) . '<br>'
            . '$_REQUEST[news_id] = ' . htmlspecialchars(var_export($_REQUEST['news_id'] ?? null, true)) . '<br>'
            . 'url_mode = ' . htmlspecialchars((string) rex_config::get('news', 'url_mode', 'slug')) . '<br>'
            . 'news_article_id = ' . htmlspecialchars((string) News::newsArticleId()) . '<br>'
            . 'aktueller article_id = ' . htmlspecialchars((string) rex_article::getCurrentId()) . '<br>'
            . '→ Modus: <strong>' . ($newsId > 0 ? 'DETAIL' : 'LISTE') . '</strong>'
            . '</div>';
    }

    private static function renderListItem(array $news): string
    {
        $link     = News::primaryLink($news);
        $url      = htmlspecialchars($link['url']);
        $target   = $link['target'] !== '' ? ' target="' . htmlspecialchars($link['target']) . '"' : '';
        $rel      = $link['rel']    !== '' ? ' rel="'    . htmlspecialchars($link['rel'])    . '"' : '';
        $extIcon  = $link['external'] ? ' <i class="fa fa-external-link"></i>' : '';
        $customLabel = trim((string)($news['button_label'] ?? ''));
        $btnLabel = $customLabel !== ''
            ? htmlspecialchars($customLabel)
            : ($link['external'] ? 'Zum Link' : 'Weiterlesen');

        $title    = htmlspecialchars((string)$news['title']);
        $date     = self::formatDate($news['news_date']);
        $preview  = nl2br(htmlspecialchars((string)$news['preview_text']));
        $sticky   = (int)$news['sticky'] === 1;
        $previewImg = News::previewImage($news);

        $hasImg = $previewImg !== null && $previewImg !== '';
        $imgHtml = '';
        if ($hasImg) {
            $imgUrl = htmlspecialchars(self::mediaUrl($previewImg));
            $alt    = htmlspecialchars(self::mediaAlt($previewImg, (string)$news['title']));
            $imgHtml = '<div class="col-lg-6">'
                     . '<div class="donation-item__img">'
                     . '<a href="' . $url . '"' . $target . $rel . '>'
                     . '<img class="img--bg" src="' . $imgUrl . '" alt="' . $alt . '">'
                     . '</a>'
                     . '</div>'
                     . '</div>';
        }

        $textColClass = $hasImg ? 'col-lg-6' : 'col-lg-12';

        $stickyBadge = $sticky
            ? '<span class="pf-news-sticky-badge">Wichtig</span> '
            : '';

        return <<<HTML
<div class="col-lg-10 offset-lg-1 col-xl-8 offset-xl-2">
    <div class="donation-item pf-news-item">
        <div class="row">
            {$imgHtml}
            <div class="{$textColClass}">
                <h4 class="donation-item__title">
                    {$stickyBadge}<a href="{$url}"{$target}{$rel}>{$title}{$extIcon}</a>
                </h4>
                <p class="pf-news-date">{$date}</p>
                <p>{$preview}</p>
                <a class="button button--primary" href="{$url}"{$target}{$rel}>{$btnLabel}</a>
            </div>
        </div>
    </div>
</div>
HTML;
    }

    /**
     * Rendert die News-Detailseite.
     * Liest die News-ID aus ?news_id=
     */
    public static function renderDetail(): string
    {
        $newsId = (int)rex_request('news_id', 'int', 0);
        if ($newsId <= 0) {
            return '<div class="alert alert-warning">Keine News-ID angegeben.</div>';
        }

        $news = News::get($newsId);
        if ($news === null) {
            return '<div class="alert alert-danger">News nicht gefunden.</div>';
        }

        // Nur veröffentlichte Artikel zeigen (Backend-Vorschau via Login möglich)
        $isPublished = $news['status'] === News::STATUS_PUBLISHED
                       && strtotime((string)$news['publish_date']) <= time();
        $isLoggedIn  = rex_backend_login::createUser() !== null;
        if (!$isPublished && !$isLoggedIn) {
            return '<div class="alert alert-warning">Diese News ist nicht öffentlich verfügbar.</div>';
        }

        $title       = htmlspecialchars((string)$news['title']);
        $date        = self::formatDate($news['news_date']);
        $longText    = (string)$news['long_text']; // bereits HTML aus Redactor
        $previewImg  = News::previewImage($news);
        $gallery     = News::galleryImages($news);
        $authorName  = trim((string)($news['author_name'] ?? '')) ?: (string)($news['author_login'] ?? '');
        $authorHtml  = $authorName !== '' ? htmlspecialchars($authorName) : '';

        // Externer Link (schlichter Text-Link)
        $linkExt = trim((string)$news['link_external']);
        $linkExtHtml = '';
        if ($linkExt !== '') {
            $linkExtSafe = htmlspecialchars($linkExt);
            $linkExtHtml = '<a class="pf-news-link" href="' . $linkExtSafe . '" target="_blank" rel="noopener noreferrer">'
                         . 'Zum externen Link <i class="fa fa-external-link"></i></a>';
        }

        // Interner Link (schlichter Text-Link)
        $linkInt = (int)$news['link_internal'];
        $linkIntHtml = '';
        if ($linkInt > 0) {
            $linkIntUrl = rex_addon::get('yrewrite')->isAvailable()
                ? rex_yrewrite::getFullUrlByArticleId($linkInt)
                : rex_getUrl($linkInt);
            $linkIntHtml = '<a class="pf-news-link" href="' . htmlspecialchars($linkIntUrl) . '">'
                         . 'Weiterführender Beitrag</a>';
        }

        // ---------- Header + Body in einer Sektion (Bild floatet, Text fließt drumrum) ----------
        $imgFloat = '';
        if ($previewImg !== null && $previewImg !== '') {
            $imgUrl = htmlspecialchars(self::mediaUrl($previewImg));
            $alt    = htmlspecialchars(self::mediaAlt($previewImg, (string)$news['title']));
            $imgFloat = <<<HTML
<img src="{$imgUrl}" alt="{$alt}" class="pf-news-detail-img">
HTML;
        }

        $bodyContent = '';
        if (trim(strip_tags($longText)) !== '') {
            $bodyContent = $longText;
        }

        $headerHtml = <<<HTML
<section class="section">
    <div class="container">
        <div class="pictext pf-news-detail">
            <div class="row">
                <div class="col-md-12">
                    {$imgFloat}
                    <h1 style="padding:0;">{$title}</h1>
                    <p class="pf-news-date">{$date}</p>
                    {$bodyContent}
                    <div class="pf-news-clear"></div>
                </div>
            </div>
        </div>
    </div>
</section>
HTML;

        // Body ist jetzt in Header-Section integriert
        $bodyHtml = '';

        // ---------- Verweise (Links) — kompakte Zeile, nicht als eigene Sektion ----------
        $linksHtml = '';
        $linkParts = array_filter([$linkExtHtml, $linkIntHtml]);
        if (!empty($linkParts)) {
            $sep = ' &middot; ';
            $linksRow = implode($sep, $linkParts);
            $linksHtml = <<<HTML
<section class="section pf-news-links-section">
    <div class="container">
        <p class="pf-news-links">{$linksRow}</p>
    </div>
</section>
HTML;
        }

        // ---------- Galerie ----------
        $galleryHtml = '';
        if (!empty($gallery)) {
            $thumbs = '';
            foreach ($gallery as $g) {
                $gUrl = htmlspecialchars(self::mediaUrl($g));
                $gAlt = htmlspecialchars(self::mediaAlt($g, (string)$news['title']));
                $gFull = htmlspecialchars(rex_url::media($g));
                $thumbs .= '<div class="col-6 col-md-4 col-lg-3 pf-news-gallery-item">'
                         . '<a href="' . $gFull . '" target="_blank" rel="noopener">'
                         . '<img class="img--bg" src="' . $gUrl . '" alt="' . $gAlt . '">'
                         . '</a></div>';
            }
            $galleryHtml = <<<HTML
<section class="section">
    <div class="container">
        <div class="pictext">
            <div class="row pf-news-gallery">{$thumbs}</div>
        </div>
    </div>
</section>
HTML;
        }

        // ---------- Autor + Zurück-Link (dezent) ----------
        $footerInner = '';
        if ($authorHtml !== '') {
            $footerInner .= '<span class="pf-news-author">Verfasst von ' . $authorHtml . '</span>';
        }
        $backUrl = News::listUrl();
        $backLinkHtml = '';
        if ($backUrl !== '#') {
            $backLinkHtml = '<a class="pf-news-link" href="' . htmlspecialchars($backUrl) . '">&larr; Zur&uuml;ck zur &Uuml;bersicht</a>';
        }
        $footerHtml = '';
        if ($footerInner !== '' || $backLinkHtml !== '') {
            $footerHtml = <<<HTML
<section class="section pf-news-footer-section">
    <div class="container">
        <p class="pf-news-footer">{$footerInner}</p>
        <p>{$backLinkHtml}</p>
    </div>
</section>
HTML;
        }

        return self::ensureCss()
            . $headerHtml
            . $bodyHtml
            . $linksHtml
            . $galleryHtml
            . $footerHtml;
    }

    /**
     * Liefert SEO-Meta-Tags für die Detailseite (im <head>-Bereich aufrufen).
     */
    public static function renderMetaTags(): string
    {
        $newsId = (int)rex_request('news_id', 'int', 0);
        if ($newsId <= 0) {
            return '';
        }
        $news = News::get($newsId);
        if ($news === null) {
            return '';
        }

        $title = trim((string)$news['meta_title']);
        if ($title === '') {
            $title = (string)$news['title'];
        }
        $desc = trim((string)$news['meta_description']);
        if ($desc === '') {
            $desc = mb_substr(strip_tags((string)$news['preview_text']), 0, 200);
        }
        $ogImage = trim((string)$news['og_image']);
        if ($ogImage === '') {
            $ogImage = (string)News::previewImage($news);
        }
        $ogImageUrl = $ogImage !== '' ? self::absoluteUrl(rex_url::media($ogImage)) : '';

        $titleSafe = htmlspecialchars($title);
        $descSafe  = htmlspecialchars($desc);
        $imgSafe   = htmlspecialchars($ogImageUrl);
        $url       = self::absoluteUrl(News::detailUrl($news));
        $urlSafe   = htmlspecialchars($url);

        $html  = '<meta name="description" content="' . $descSafe . '">' . "\n";
        $html .= '<link rel="canonical" href="' . $urlSafe . '">' . "\n";
        $html .= '<meta property="og:type" content="article">' . "\n";
        $html .= '<meta property="og:title" content="' . $titleSafe . '">' . "\n";
        $html .= '<meta property="og:description" content="' . $descSafe . '">' . "\n";
        $html .= '<meta property="og:url" content="' . $urlSafe . '">' . "\n";
        if ($imgSafe !== '') {
            $html .= '<meta property="og:image" content="' . $imgSafe . '">' . "\n";
        }
        $html .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
        return $html;
    }

    private static function renderPagination(int $current, int $pages): string
    {
        if ($pages <= 1) {
            return '';
        }
        $html  = '<nav aria-label="News-Seiten"><ul class="pagination justify-content-center">';

        $listArticleId = News::newsArticleId();
        $baseUrl = rex_addon::get('yrewrite')->isAvailable() && $listArticleId > 0
            ? rex_yrewrite::getFullUrlByArticleId($listArticleId)
            : ($listArticleId > 0 ? rex_getUrl($listArticleId) : '');

        $linkFor = static function (int $p) use ($baseUrl): string {
            if ($baseUrl === '') {
                return '?news_page=' . $p;
            }
            $sep = str_contains($baseUrl, '?') ? '&' : '?';
            return $p === 1 ? $baseUrl : $baseUrl . $sep . 'news_page=' . $p;
        };

        // Zurück
        $prevDisabled = $current <= 1 ? ' disabled' : '';
        $html .= '<li class="page-item' . $prevDisabled . '">'
              . '<a class="page-link" href="' . htmlspecialchars($linkFor(max(1, $current - 1))) . '">&laquo;</a></li>';

        // Seitenzahlen (kompakt)
        $window = 2;
        for ($p = 1; $p <= $pages; $p++) {
            $isEdge = ($p === 1 || $p === $pages);
            $inWindow = abs($p - $current) <= $window;
            if (!$isEdge && !$inWindow) {
                if ($p === 2 || $p === $pages - 1) {
                    $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
                }
                continue;
            }
            $active = $p === $current ? ' active' : '';
            $html .= '<li class="page-item' . $active . '">'
                  . '<a class="page-link" href="' . htmlspecialchars($linkFor($p)) . '">' . $p . '</a></li>';
        }

        // Weiter
        $nextDisabled = $current >= $pages ? ' disabled' : '';
        $html .= '<li class="page-item' . $nextDisabled . '">'
              . '<a class="page-link" href="' . htmlspecialchars($linkFor(min($pages, $current + 1))) . '">&raquo;</a></li>';

        $html .= '</ul></nav>';
        return $html;
    }

    private static function formatDate(?string $datetime): string
    {
        if ($datetime === null || $datetime === '' || $datetime === '0000-00-00 00:00:00') {
            return '';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return '';
        }
        // Schweizer Format
        return date('d.m.Y', $ts);
    }

    private static function mediaUrl(string $filename): string
    {
        return rex_url::media($filename);
    }

    private static function mediaAlt(string $filename, string $fallback): string
    {
        $media = rex_media::get($filename);
        if ($media instanceof rex_media) {
            $alt = trim((string)$media->getValue('title'));
            if ($alt !== '') {
                return $alt;
            }
        }
        return $fallback;
    }

    private static function absoluteUrl(string $url): string
    {
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = (string)($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '') {
            return $url;
        }
        return $scheme . '://' . $host . (str_starts_with($url, '/') ? $url : '/' . $url);
    }
}
