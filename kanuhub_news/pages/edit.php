<?php
/** @var rex_addon $this */

$id     = rex_request('id', 'int', 0);
$error  = '';
$success = '';

// Speichern
if (rex_post('save', 'string') !== '') {
    $title = trim((string)rex_post('title', 'string', ''));
    if ($title === '') {
        $error = 'Bitte einen Titel angeben.';
    } else {
        $news_date    = rex_post('news_date', 'string', date('Y-m-d\TH:i'));
        $publish_date = rex_post('publish_date', 'string', date('Y-m-d\TH:i'));

        $imagesPosted = (string)rex_post('images', 'string', '');
        // Format vom medialist-Widget normalisieren
        $imagesArr = News::parseImages($imagesPosted);

        $data = [
            'title'            => $title,
            'slug'             => trim((string)rex_post('slug', 'string', '')) ?: News::makeSlug($title),
            'news_date'        => str_replace('T', ' ', $news_date) . ':00',
            'publish_date'     => str_replace('T', ' ', $publish_date) . ':00',
            'preview_text'     => trim((string)rex_post('preview_text', 'string', '')),
            'long_text'        => (string)rex_post('long_text', 'string', ''),
            'link_external'    => trim((string)rex_post('link_external', 'string', '')),
            'link_internal'    => (int)rex_post('link_internal', 'int', 0),
            'images'           => News::imagesToString($imagesArr),
            'author_id'        => (int)rex_post('author_id', 'int', 0),
            'status'           => (string)rex_post('status', 'string', News::STATUS_DRAFT),
            'sticky'           => (int)rex_post('sticky', 'int', 0) === 1 ? 1 : 0,
            'button_label'     => trim((string)rex_post('button_label', 'string', '')),
            'meta_title'       => trim((string)rex_post('meta_title', 'string', '')),
            'meta_description' => trim((string)rex_post('meta_description', 'string', '')),
            'og_image'         => trim((string)rex_post('og_image', 'string', '')),
        ];

        $newId = News::save($id, $data);
        // Nach Save zurück zur Übersicht (egal ob neu oder Update)
        rex_response::sendRedirect(
            rex_url::backendPage('news/list', ['saved' => $newId])
        );
    }
}

// Daten laden
if ($id > 0) {
    $news = News::get($id);
    if ($news === null) {
        echo rex_view::error('News-ID nicht gefunden.');
        return;
    }
} else {
    $news = [
        'id'               => 0,
        'title'            => '',
        'slug'             => '',
        'news_date'        => date('Y-m-d H:i:s'),
        'publish_date'     => date('Y-m-d H:i:s'),
        'preview_text'     => '',
        'long_text'        => '',
        'link_external'    => '',
        'link_internal'    => 0,
        'images'           => '',
        'author_id'        => (int)rex::getUser()->getId(),
        'status'           => News::STATUS_DRAFT,
        'sticky'           => 0,
        'button_label'     => '',
        'meta_title'       => '',
        'meta_description' => '',
        'og_image'         => '',
    ];
}

// REDAXO-Admin-User für Autor-Auswahl
$users = rex_sql::factory()->getArray(
    'SELECT id, name, login FROM rex_user WHERE status = 1 ORDER BY name, login'
);

// Hilfen für Datetime-Formatierung
$toLocal = static function (string $value): string {
    if ($value === '' || $value === '0000-00-00 00:00:00') {
        return date('Y-m-d\TH:i');
    }
    $ts = strtotime($value);
    return $ts ? date('Y-m-d\TH:i', $ts) : date('Y-m-d\TH:i');
};

$detailUrl = '';
if (News::newsArticleId() > 0 && $id > 0) {
    $detailUrl = News::detailUrl($news);
}

if ($error !== '')   echo rex_view::error($error);
if ($success !== '') echo rex_view::success($success);
?>
<div class="page-header">
    <h1 class="rex-title"><?= $id > 0 ? 'News bearbeiten' : 'Neue News' ?></h1>
</div>

<section class="rex-page-section">
    <p>
        <a href="<?= rex_url::backendPage('news/list') ?>" class="btn btn-default btn-sm">
            &larr; Zurück zur Übersicht
        </a>
        <a href="<?= rex_url::backendPage('news/settings') ?>" class="btn btn-default btn-sm">
            <i class="rex-icon fa-cog"></i> Einstellungen
        </a>
        <?php if ($detailUrl !== '' && $news['status'] === News::STATUS_PUBLISHED) : ?>
            <a href="<?= htmlspecialchars($detailUrl) ?>" target="_blank" rel="noopener" class="btn btn-default btn-sm">
                <i class="rex-icon fa-external-link"></i> Im Frontend ansehen
            </a>
        <?php endif; ?>
    </p>

    <form method="post" action="<?= rex_url::currentBackendPage(['id' => $id]) ?>">
        <input type="hidden" name="save" value="1">

        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">Inhalt</div></div>
            <div class="panel-body">
                <div class="form-group">
                    <label>Titel *</label>
                    <input type="text" name="title" class="form-control" required
                           value="<?= htmlspecialchars((string)$news['title']) ?>">
                </div>

                <div class="form-group">
                    <label>Slug <small class="text-muted">(URL-Teil, leer lassen für automatische Generierung aus dem Titel)</small></label>
                    <input type="text" name="slug" class="form-control"
                           value="<?= htmlspecialchars((string)$news['slug']) ?>"
                           placeholder="wird-automatisch-aus-dem-titel-erzeugt">
                    <p class="help-block">
                        Wird zur URL der Detailseite (z. B. <code>/news/sommerfest-2026/</code>).
                        Bei Doppelungen wird automatisch <code>-2</code>, <code>-3</code>… angehängt.
                        <strong>Achtung:</strong> Bei nachträglicher Änderung verlieren bereits geteilte
                        Links ihre Gültigkeit (404). Der Fallback <code>?news_id=…</code> bleibt aber stets verfügbar.
                    </p>
                </div>

                <div class="row">
                    <div class="col-sm-6 form-group">
                        <label>News-Datum *</label>
                        <input type="datetime-local" name="news_date" class="form-control" required
                               value="<?= $toLocal((string)$news['news_date']) ?>">
                    </div>
                    <div class="col-sm-6 form-group">
                        <label>Veröffentlichungsdatum *
                            <small class="text-muted">(News wird ab diesem Zeitpunkt im Frontend sichtbar)</small>
                        </label>
                        <input type="datetime-local" name="publish_date" class="form-control" required
                               value="<?= $toLocal((string)$news['publish_date']) ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label>Vorschau-Text</label>
                    <textarea name="preview_text" rows="3" class="form-control"
                              placeholder="Kurze Zusammenfassung für die News-Übersicht"><?= htmlspecialchars((string)$news['preview_text']) ?></textarea>
                </div>

                <div class="form-group">
                    <label>Langtext</label>
                    <textarea name="long_text" rows="15" class="form-control redactor-editor--default"><?= htmlspecialchars((string)$news['long_text']) ?></textarea>
                </div>
            </div>
        </div>

        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">Bilder</div></div>
            <div class="panel-body">
                <p class="help-block">
                    Das <strong>erste Bild</strong> wird als Vorschaubild auf der Übersicht und neben dem Titel
                    auf der Detailseite verwendet. Weitere Bilder werden in der Galerie unter dem Artikel angezeigt.
                    Der <em>alt</em>-Text wird aus den Mediathek-Eigenschaften (Titel) übernommen.
                </p>
                <?= rex_var_medialist::getWidget(1, 'images', (string)$news['images']) ?>
            </div>
        </div>

        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">Verweise</div></div>
            <div class="panel-body">
                <div class="form-group">
                    <label>Externer Link <small class="text-muted">(öffnet in neuem Fenster)</small></label>
                    <input type="url" name="link_external" class="form-control" placeholder="https://…"
                           value="<?= htmlspecialchars((string)$news['link_external']) ?>">
                </div>
                <div class="form-group">
                    <label>Interner Link <small class="text-muted">(REDAXO-Artikel)</small></label>
                    <?= rex_var_link::getWidget(1, 'link_internal', (string)(int)$news['link_internal']) ?>
                </div>
                <div class="form-group">
                    <label>Button-Beschriftung <small class="text-muted">(optional)</small></label>
                    <input type="text" name="button_label" class="form-control" maxlength="100"
                           value="<?= htmlspecialchars((string)($news['button_label'] ?? '')) ?>"
                           placeholder="Standard: „Weiterlesen“ bzw. „Zum Link“">
                    <p class="help-block">
                        Überschreibt die Beschriftung des „Weiterlesen“-Buttons in der Übersicht.
                        Leer lassen für den Standard. <strong>Hinweis:</strong> Hat die News keinen
                        Langtext aber einen Link (extern/intern), springt der Button direkt zum Link
                        statt zur Detailseite.
                    </p>
                </div>
            </div>
        </div>

        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">Veröffentlichung</div></div>
            <div class="panel-body">
                <div class="row">
                    <div class="col-sm-4 form-group">
                        <label>Status</label>
                        <select name="status" class="form-control">
                            <?php foreach (News::statusLabels() as $key => $label) : ?>
                                <option value="<?= $key ?>" <?= $news['status'] === $key ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-4 form-group">
                        <label>Autor</label>
                        <select name="author_id" class="form-control">
                            <option value="0">– kein Autor –</option>
                            <?php foreach ($users as $u) :
                                $label = trim((string)$u['name']) !== '' ? $u['name'] . ' (' . $u['login'] . ')' : $u['login'];
                                ?>
                                <option value="<?= (int)$u['id'] ?>" <?= (int)$news['author_id'] === (int)$u['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)$label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-4 form-group">
                        <label>Sticky</label>
                        <div class="checkbox" style="margin-top:6px;">
                            <label>
                                <input type="checkbox" name="sticky" value="1" <?= (int)$news['sticky'] === 1 ? 'checked' : '' ?>>
                                Diese News oben in der Übersicht anpinnen
                            </label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">SEO &amp; Social Media</div></div>
            <div class="panel-body">
                <div class="form-group">
                    <label>Meta-Title <small class="text-muted">(leer = Titel der News)</small></label>
                    <input type="text" name="meta_title" class="form-control"
                           value="<?= htmlspecialchars((string)$news['meta_title']) ?>">
                </div>
                <div class="form-group">
                    <label>Meta-Description <small class="text-muted">(max. 160 Zeichen empfohlen)</small></label>
                    <textarea name="meta_description" rows="2" class="form-control" maxlength="500"><?= htmlspecialchars((string)$news['meta_description']) ?></textarea>
                </div>
                <div class="form-group">
                    <label>OpenGraph-Bild <small class="text-muted">(für Social-Media-Vorschau, leer = erstes Bild)</small></label>
                    <?= rex_var_media::getWidget(2, 'og_image', (string)$news['og_image']) ?>
                </div>
            </div>
        </div>

        <section class="rex-page-section">
            <button type="submit" class="btn btn-primary">
                <i class="rex-icon fa-save"></i> Speichern
            </button>
            <a href="<?= rex_url::backendPage('news/list') ?>" class="btn btn-default">
                Abbrechen
            </a>
        </section>
    </form>
</section>
