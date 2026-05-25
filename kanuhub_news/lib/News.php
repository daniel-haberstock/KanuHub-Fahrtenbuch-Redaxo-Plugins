<?php
/**
 * Datenzugriff für News-Einträge (rex_news).
 */
class News
{
    public const STATUS_DRAFT     = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED  = 'archived';

    /**
     * Liefert die Artikel-ID, in der das News-Modul eingebaut ist.
     * Diese ID wird sowohl als Übersichts- als auch als Detail-Ziel verwendet
     * (Übersicht und Detail laufen auf demselben Artikel via Auto-Switching).
     *
     * Fallback auf die alten Einstellungen detail_article_id / list_article_id,
     * falls die Migration noch nicht gelaufen ist.
     */
    public static function newsArticleId(): int
    {
        $id = (int) rex_config::get('news', 'news_article_id', 0);
        if ($id > 0) {
            return $id;
        }
        // Fallback auf alte Settings (Pre-Vereinfachung)
        $id = (int) rex_config::get('news', 'detail_article_id', 0);
        if ($id > 0) {
            return $id;
        }
        return (int) rex_config::get('news', 'list_article_id', 0);
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_DRAFT     => 'Entwurf',
            self::STATUS_PUBLISHED => 'Veröffentlicht',
            self::STATUS_ARCHIVED  => 'Archiviert',
        ];
    }

    public static function statusBadge(string $status): string
    {
        $cls = match ($status) {
            self::STATUS_PUBLISHED => 'label-success',
            self::STATUS_ARCHIVED  => 'label-default',
            default                => 'label-warning',
        };
        $label = self::statusLabels()[$status] ?? $status;
        return '<span class="label ' . $cls . '">' . htmlspecialchars($label) . '</span>';
    }

    /**
     * Holt eine News inkl. Autor-Daten.
     */
    public static function get(int $id): ?array
    {
        $rows = rex_sql::factory()->getArray(
            'SELECT n.*, u.name AS author_name, u.login AS author_login
             FROM rex_news n
             LEFT JOIN rex_user u ON u.id = n.author_id
             WHERE n.id = ? LIMIT 1',
            [$id]
        );
        return $rows[0] ?? null;
    }

    /**
     * Liefert eine paginierte Liste der veröffentlichten News.
     * Sticky-News werden zuerst gelistet, danach absteigend nach news_date.
     *
     * @return array{items: array, total: int, page: int, perPage: int, pages: int}
     */
    public static function published(int $page = 1, int $perPage = 10): array
    {
        $page    = max(1, $page);
        $perPage = max(1, $perPage);
        $offset  = ($page - 1) * $perPage;

        $sql = rex_sql::factory();

        $totalRows = $sql->getArray(
            'SELECT COUNT(*) AS c
             FROM rex_news
             WHERE status = ? AND publish_date <= NOW()',
            [self::STATUS_PUBLISHED]
        );
        $total = (int)($totalRows[0]['c'] ?? 0);

        $items = $sql->getArray(
            'SELECT n.*, u.name AS author_name, u.login AS author_login
             FROM rex_news n
             LEFT JOIN rex_user u ON u.id = n.author_id
             WHERE n.status = ? AND n.publish_date <= NOW()
             ORDER BY n.sticky DESC, n.news_date DESC, n.id DESC
             LIMIT ' . (int)$offset . ', ' . (int)$perPage,
            [self::STATUS_PUBLISHED]
        );

        return [
            'items'   => $items,
            'total'   => $total,
            'page'    => $page,
            'perPage' => $perPage,
            'pages'   => (int)ceil($total / $perPage),
        ];
    }

    /**
     * Listet alle News fürs Backend (alle Status).
     */
    public static function allForBackend(): array
    {
        return rex_sql::factory()->getArray(
            'SELECT n.*, u.name AS author_name, u.login AS author_login
             FROM rex_news n
             LEFT JOIN rex_user u ON u.id = n.author_id
             ORDER BY n.sticky DESC, n.news_date DESC, n.id DESC'
        );
    }

    /**
     * Speichert (insert/update) und gibt die ID zurück.
     * Erzwingt dabei einen eindeutigen Slug.
     *
     * @param array $data assoziative Felder
     */
    public static function save(int $id, array $data): int
    {
        // Slug eindeutig machen
        $rawSlug = trim((string)($data['slug'] ?? ''));
        if ($rawSlug === '') {
            $rawSlug = self::makeSlug((string)($data['title'] ?? ''));
        } else {
            $rawSlug = self::makeSlug($rawSlug);
        }
        $data['slug'] = self::ensureUniqueSlug($rawSlug, $id);

        $sql = rex_sql::factory();
        $sql->setTable('rex_news');
        foreach ($data as $k => $v) {
            $sql->setValue($k, $v);
        }
        if ($id > 0) {
            $sql->setWhere(['id' => $id]);
            $sql->update();
            return $id;
        }
        $sql->insert();
        return (int)$sql->getLastId();
    }

    public static function delete(int $id): void
    {
        rex_sql::factory()->setQuery('DELETE FROM rex_news WHERE id = ?', [$id]);
    }

    /**
     * Setzt nur den Status (Workflow-Aktion).
     */
    public static function setStatus(int $id, string $status): void
    {
        if (!in_array($status, [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_ARCHIVED], true)) {
            return;
        }
        rex_sql::factory()->setQuery(
            'UPDATE rex_news SET status = ? WHERE id = ?',
            [$status, $id]
        );
    }

    /**
     * Erzeugt einen URL-Slug aus dem Titel.
     */
    public static function makeSlug(string $title): string
    {
        $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','Ä'=>'Ae','Ö'=>'Oe','Ü'=>'Ue','ß'=>'ss'];
        $s = strtr($title, $map);
        $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s;
        $s = strtolower((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $s));
        return trim($s, '-');
    }

    /**
     * Bilder-Spalte ist eine durch "," getrennte Liste von Mediendateinamen.
     */
    public static function parseImages(?string $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }

    public static function imagesToString(array $images): string
    {
        return implode(',', array_filter(array_map('trim', $images)));
    }

    /**
     * Erstes Bild = Vorschaubild.
     */
    public static function previewImage(array $news): ?string
    {
        $imgs = self::parseImages($news['images'] ?? null);
        return $imgs[0] ?? null;
    }

    /**
     * Bilder ohne Vorschaubild (= ab dem 2. Bild).
     */
    public static function galleryImages(array $news): array
    {
        $imgs = self::parseImages($news['images'] ?? null);
        return array_slice($imgs, 1);
    }

    /**
     * URL der Detailseite.
     *
     * Akzeptiert entweder die News-ID oder den fertig geladenen News-Datensatz.
     *
     * Bei verfügbarem yrewrite + Slug → Slug-URL.
     * Beispiele:
     *   - Detail-Artikel ist Kategorie-Startartikel (URL "/news/detail/")
     *     → "/news/detail/sommerfest-2026/"
     *   - Detail-Artikel ist normaler Artikel (URL "/news/detail.html")
     *     → "/news/sommerfest-2026/" (Slug ersetzt den Dateinamen)
     * Sonst Fallback auf ?news_id=.
     *
     * @param int|array{id:int,slug?:string|null} $newsOrId
     */
    public static function detailUrl($newsOrId): string
    {
        $detailArticleId = self::newsArticleId();
        if ($detailArticleId <= 0) {
            return '#';
        }

        if (is_array($newsOrId)) {
            $newsId = (int)($newsOrId['id'] ?? 0);
            $slug   = trim((string)($newsOrId['slug'] ?? ''));
        } else {
            $newsId = (int)$newsOrId;
            $slug   = '';
            if ($newsId > 0) {
                $rows = rex_sql::factory()->getArray(
                    'SELECT slug FROM rex_news WHERE id = ? LIMIT 1',
                    [$newsId]
                );
                $slug = trim((string)($rows[0]['slug'] ?? ''));
            }
        }

        $yrewriteAvailable = rex_addon::get('yrewrite')->isAvailable()
                             && method_exists('rex_yrewrite', 'getFullUrlByArticleId');

        $urlMode = (string) rex_config::get('news', 'url_mode', 'slug');

        if ($urlMode === 'slug' && $yrewriteAvailable && $slug !== '') {
            try {
                $base = rex_yrewrite::getFullUrlByArticleId($detailArticleId);
                $slugBase = self::slugBaseUrl($base);
                if ($slugBase !== null) {
                    return $slugBase . rawurlencode($slug) . '/';
                }
            } catch (\Throwable $e) {
                // bei API-Drift: fallback unten
            }
        }

        $params = ['news_id' => $newsId];
        if ($yrewriteAvailable) {
            try {
                return rex_yrewrite::getFullUrlByArticleId($detailArticleId, null, $params);
            } catch (\Throwable $e) {
                // weiter mit Core-URL
            }
        }
        return rex_getUrl($detailArticleId, null, $params);
    }

    /**
     * Liefert das Verzeichnis-Präfix für Slug-URLs.
     *
     *   "https://x.de/news/detail/"     → "https://x.de/news/detail/"
     *   "https://x.de/news/detail.html" → "https://x.de/news/"
     *   "https://x.de/index.html"       → "https://x.de/"
     *   "https://x.de/"                 → "https://x.de/"
     *
     * Gibt null zurück, wenn der Pfad nicht plausibel ist.
     */
    public static function slugBaseUrl(string $articleUrl): ?string
    {
        if ($articleUrl === '') {
            return null;
        }
        // Endet die URL auf "/" → bereits ein Verzeichnis
        if (str_ends_with($articleUrl, '/')) {
            return $articleUrl;
        }
        // Endet die URL auf "/dateiname.ext" → nur das Verzeichnis nutzen
        $pos = strrpos($articleUrl, '/');
        if ($pos === false) {
            return null;
        }
        return substr($articleUrl, 0, $pos + 1);
    }

    /**
     * Liefert den URL-Pfad-Präfix (ohne Domain) für die Slug-Auflösung im Hook.
     * Rückgabe ohne führenden/abschließenden "/", z. B. "news/detail" oder "news".
     */
    public static function slugPathPrefix(): ?string
    {
        static $cached = false;
        static $value  = null;
        if ($cached) {
            return $value;
        }
        $cached = true;

        $detailArticleId = self::newsArticleId();
        if ($detailArticleId <= 0) {
            return $value = null;
        }
        if (!rex_addon::get('yrewrite')->isAvailable() || !method_exists('rex_yrewrite', 'getFullUrlByArticleId')) {
            return $value = null;
        }
        try {
            $fullUrl = rex_yrewrite::getFullUrlByArticleId($detailArticleId);
        } catch (\Throwable $e) {
            return $value = null;
        }
        $base = self::slugBaseUrl($fullUrl);
        if ($base === null) {
            return $value = null;
        }
        $path = parse_url($base, PHP_URL_PATH);
        if (!is_string($path)) {
            return $value = null;
        }
        return $value = trim($path, '/'); // "" für "/" (Root-Domain)
    }

    /**
     * Pro-Request-Cache für rex_backend_login::createUser().
     * Der Aufruf ist relativ teuer (Session + DB) und wird sonst pro Request
     * mehrfach ausgeführt (Hook + Renderer).
     */
    public static function isBackendUserLoggedIn(): bool
    {
        static $cached = null;
        if ($cached === null) {
            try {
                $cached = rex_backend_login::createUser() !== null;
            } catch (\Throwable $e) {
                $cached = false;
            }
        }
        return $cached;
    }

    /**
     * Liefert die primäre Link-Information für eine News:
     *   - hat die News einen Langtext       → Detailseite
     *   - kein Langtext, externer Link da   → externer Link (target=_blank)
     *   - kein Langtext, interner Link da   → interner Artikel
     *   - sonst                             → Detailseite (Fallback)
     *
     * @return array{url:string,target:string,rel:string,external:bool}
     */
    public static function primaryLink(array $news): array
    {
        $longText = (string)($news['long_text'] ?? '');
        $hasLong  = trim(strip_tags($longText)) !== '';

        if (!$hasLong) {
            $linkExt = trim((string)($news['link_external'] ?? ''));
            if ($linkExt !== '') {
                return [
                    'url'      => $linkExt,
                    'target'   => '_blank',
                    'rel'      => 'noopener noreferrer',
                    'external' => true,
                ];
            }
            $linkInt = (int)($news['link_internal'] ?? 0);
            if ($linkInt > 0) {
                $url = rex_addon::get('yrewrite')->isAvailable() && method_exists('rex_yrewrite', 'getFullUrlByArticleId')
                    ? rex_yrewrite::getFullUrlByArticleId($linkInt)
                    : rex_getUrl($linkInt);
                return [
                    'url'      => $url,
                    'target'   => '',
                    'rel'      => '',
                    'external' => false,
                ];
            }
        }
        return [
            'url'      => self::detailUrl($news),
            'target'   => '',
            'rel'      => '',
            'external' => false,
        ];
    }

    /**
     * URL der Listenseite (für "Zurück"-Links etc.).
     */
    public static function listUrl(int $page = 1): string
    {
        $listArticleId = self::newsArticleId();
        if ($listArticleId <= 0) {
            return '#';
        }
        $params = $page > 1 ? ['news_page' => $page] : [];
        if (rex_addon::get('yrewrite')->isAvailable() && method_exists('rex_yrewrite', 'getFullUrlByArticleId')) {
            try {
                return rex_yrewrite::getFullUrlByArticleId($listArticleId, null, $params);
            } catch (\Throwable $e) {
                // fall through
            }
        }
        return rex_getUrl($listArticleId, null, $params);
    }

    /**
     * Sucht einen News-Datensatz anhand des Slugs (case-insensitive).
     */
    public static function getBySlug(string $slug): ?array
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }
        $rows = rex_sql::factory()->getArray(
            'SELECT n.*, u.name AS author_name, u.login AS author_login
             FROM rex_news n
             LEFT JOIN rex_user u ON u.id = n.author_id
             WHERE n.slug = ? LIMIT 1',
            [$slug]
        );
        return $rows[0] ?? null;
    }

    /**
     * Erzeugt einen kollisionsfreien Slug.
     * Falls $base schon belegt ist (von anderer ID als $excludeId),
     * wird "-2", "-3", … angehängt.
     */
    public static function ensureUniqueSlug(string $base, int $excludeId = 0): string
    {
        $base = trim($base);
        if ($base === '') {
            $base = 'news';
        }
        $candidate = $base;
        $i = 2;
        $sql = rex_sql::factory();
        while (true) {
            $rows = $sql->getArray(
                'SELECT id FROM rex_news WHERE slug = ? AND id != ? LIMIT 1',
                [$candidate, $excludeId]
            );
            if (empty($rows)) {
                return $candidate;
            }
            $candidate = $base . '-' . $i;
            $i++;
            if ($i > 1000) {
                // Sicherheits-Anker
                return $base . '-' . substr(md5(uniqid('', true)), 0, 6);
            }
        }
    }
}
