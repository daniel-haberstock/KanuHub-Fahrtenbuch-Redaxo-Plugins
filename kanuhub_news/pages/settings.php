<?php
/** @var rex_addon $this */

$success = '';
$error   = '';

if (rex_post('save', 'string') !== '') {
    $itemsPerPage   = max(1, (int)rex_post('items_per_page', 'int', 10));
    $newsArticleId  = (int)rex_post('news_article_id', 'int', 0);
    $urlMode        = (string)rex_post('url_mode', 'string', 'slug');
    if (!in_array($urlMode, ['slug', 'id'], true)) {
        $urlMode = 'slug';
    }

    rex_config::set('news', 'items_per_page', (string)$itemsPerPage);
    rex_config::set('news', 'news_article_id', (string)$newsArticleId);
    rex_config::set('news', 'url_mode', $urlMode);
    // Alt-Settings synchron halten, falls anderer Code sie noch liest
    rex_config::set('news', 'detail_article_id', (string)$newsArticleId);
    rex_config::set('news', 'list_article_id', (string)$newsArticleId);

    $success = 'Einstellungen gespeichert.';
}

$itemsPerPage  = (int)rex_config::get('news', 'items_per_page', 10);
$newsArticleId = News::newsArticleId();
$urlMode       = (string)rex_config::get('news', 'url_mode', 'slug');

if ($success !== '') echo rex_view::success($success);
if ($error !== '')   echo rex_view::error($error);
?>
<div class="page-header">
    <h1 class="rex-title">News – Einstellungen</h1>
</div>

<section class="rex-page-section">
    <p>
        <a href="<?= rex_url::backendPage('news/list') ?>" class="btn btn-default btn-sm">
            &larr; Zurück zur Übersicht
        </a>
    </p>

    <form method="post" action="<?= rex_url::currentBackendPage() ?>">
        <input type="hidden" name="save" value="1">

        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">Anzeige</div></div>
            <div class="panel-body">
                <div class="form-group">
                    <label>Anzahl News pro Seite (Übersicht)</label>
                    <input type="number" name="items_per_page" class="form-control" min="1" max="100"
                           value="<?= $itemsPerPage ?>" style="max-width:140px;">
                    <p class="help-block">Standard: 10. Diese Anzahl gilt für die Übersichtsseite und die Pagination.</p>
                </div>
            </div>
        </div>

        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">URL-Modus</div></div>
            <div class="panel-body">
                <div class="radio">
                    <label>
                        <input type="radio" name="url_mode" value="slug" <?= $urlMode === 'slug' ? 'checked' : '' ?>>
                        <strong>Slug-URLs</strong> (z. B. <code>/aktuelles/sommerfest-2026/</code>)
                        <small class="text-muted d-block">Benötigt yrewrite. Hook fängt unbekannte URLs ab und mappt sie auf den Detail-Artikel.</small>
                    </label>
                </div>
                <div class="radio">
                    <label>
                        <input type="radio" name="url_mode" value="id" <?= $urlMode === 'id' ? 'checked' : '' ?>>
                        <strong>ID-URLs</strong> (z. B. <code>/aktuelles.html?news_id=42</code>)
                        <small class="text-muted d-block">Funktioniert immer, kein Hook erforderlich. Empfohlen zum Diagnosetest.</small>
                    </label>
                </div>
                <hr>
                <p class="help-block">
                    <strong>Debug-Hilfen</strong> (an die URL anhängen):<br>
                    <code>?news_debug=1</code> &mdash; zeigt, ob der yrewrite-Slug-Hook greift (nur bei Slug-URLs)<br>
                    <code>?news_state=1</code> &mdash; zeigt am Seitenanfang, ob das Auto-Modul Liste oder Detail erkennt
                </p>
                <p class="help-block">
                    <strong>Tipp:</strong> Nach Änderung des URL-Modus den REDAXO-Cache neu generieren
                    (System &rarr; Cache neu generieren), damit alte Modul-Outputs nicht weitergereicht werden.
                </p>
            </div>
        </div>

        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">News-Artikel</div></div>
            <div class="panel-body">
                <div class="form-group">
                    <label>REDAXO-Artikel mit dem News-Modul</label>
                    <p class="help-block">
                        Hier ist das News-Modul eingebaut. Übersicht und Detailansicht
                        laufen über denselben Artikel — bei Aufruf ohne Parameter wird die
                        Liste angezeigt, bei Slug-/ID-Anfragen die Detailseite.
                    </p>
                    <?= rex_var_link::getWidget(11, 'news_article_id', (string)$newsArticleId) ?>
                </div>
            </div>
        </div>

        <section class="rex-page-section">
            <button type="submit" class="btn btn-primary">
                <i class="rex-icon fa-save"></i> Speichern
            </button>
        </section>
    </form>
</section>

<section class="rex-page-section">
    <div class="panel panel-default">
        <div class="panel-heading"><div class="panel-title">Modul einbauen</div></div>
        <div class="panel-body">
            <p><strong>Empfohlen: ein Auto-Modul auf einem einzigen Artikel.</strong>
               Das Modul erkennt selbst, ob es eine Slug-/Detail-Anfrage ist
               (<code>news_id</code> gesetzt) oder ob es die Übersicht zeigen soll.
               Bei dieser Variante reicht es, oben in den Einstellungen <em>denselben</em>
               Artikel als Detail- und Übersichts-Artikel einzutragen.</p>

            <h4>Auto-Modul (empfohlen)</h4>
            <p>Eingabe (Input):</p>
            <pre><code>&lt;p&gt;News-Modul (Übersicht + Detail in einem). Detailseite wird per Slug-URL aufgerufen.&lt;/p&gt;</code></pre>
            <p>Ausgabe (Output):</p>
            <pre><code>&lt;?= NewsRenderer::render() ?&gt;</code></pre>

            <hr>

            <h4>Alternativ: zwei getrennte Module</h4>
            <p class="help-block">Nur nötig, wenn du Übersicht und Detail bewusst auf verschiedenen
               Artikeln haben willst.</p>
            <p>Übersicht — Output:</p>
            <pre><code>&lt;?= NewsRenderer::renderList() ?&gt;</code></pre>
            <p>Detail — Output:</p>
            <pre><code>&lt;?= NewsRenderer::renderDetail() ?&gt;</code></pre>

            <hr>

            <p class="help-block">
                Optional im Template im <code>&lt;head&gt;</code>-Bereich für SEO/OpenGraph:
                <br><code>&lt;?= NewsRenderer::renderMetaTags() ?&gt;</code>
                <br><small>(gibt nichts aus, wenn keine Detail-Anfrage vorliegt)</small>
            </p>
        </div>
    </div>
</section>
