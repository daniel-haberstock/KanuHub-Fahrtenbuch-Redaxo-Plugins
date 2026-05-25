<?php
/** @var rex_addon $this */

$action = rex_request('action', 'string', '');
$id     = rex_request('id', 'int', 0);
$saved  = rex_request('saved', 'int', 0);

if ($saved > 0) {
    echo rex_view::success('News gespeichert (ID ' . $saved . ').');
}

if ($action === 'delete' && $id > 0) {
    News::delete($id);
    echo rex_view::success('News gelöscht.');
}
if ($action === 'publish' && $id > 0) {
    News::setStatus($id, News::STATUS_PUBLISHED);
    echo rex_view::success('News veröffentlicht.');
}
if ($action === 'archive' && $id > 0) {
    News::setStatus($id, News::STATUS_ARCHIVED);
    echo rex_view::success('News archiviert.');
}
if ($action === 'draft' && $id > 0) {
    News::setStatus($id, News::STATUS_DRAFT);
    echo rex_view::success('News auf Entwurf gesetzt.');
}

$news = News::allForBackend();

$editUrl = rex_url::backendPage('news/edit');
?>
<div class="page-header">
    <h1 class="rex-title">News</h1>
</div>

<section class="rex-page-section">
    <p>
        <a href="<?= $editUrl ?>&id=0" class="btn btn-primary">
            <i class="rex-icon fa-plus"></i> Neue News anlegen
        </a>
        <a href="<?= rex_url::backendPage('news/settings') ?>" class="btn btn-default">
            <i class="rex-icon fa-cog"></i> Einstellungen
        </a>
        <a href="<?= rex_url::backendPage('news/docs') ?>" class="btn btn-default">
            <i class="rex-icon fa-book"></i> Dokumentation
        </a>
    </p>

    <?php
    $newsArticleId = News::newsArticleId();
    if ($newsArticleId === 0) :
        echo rex_view::warning(
            'In den <a href="' . rex_url::backendPage('news/settings') . '">Einstellungen</a> ist '
            . 'noch kein News-Artikel hinterlegt. Frontend-Links funktionieren erst, '
            . 'wenn dieser gesetzt ist.'
        );
    endif; ?>

    <?php if (empty($news)) : ?>
        <?= rex_view::info('Noch keine News angelegt.') ?>
    <?php else : ?>
    <div class="panel panel-default">
        <div class="panel-body" style="padding:0;">
            <table class="table table-hover" style="margin:0;">
                <thead>
                    <tr>
                        <th style="width:1%;">ID</th>
                        <th style="width:1%;"></th>
                        <th>Titel</th>
                        <th style="width:120px;">News-Datum</th>
                        <th style="width:140px;">Veröffentlicht ab</th>
                        <th style="width:120px;">Status</th>
                        <th style="width:160px;">Autor</th>
                        <th style="width:280px;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($news as $n) :
                    $editLink = $editUrl . '&id=' . (int)$n['id'];
                    $stickyIcon = (int)$n['sticky'] === 1
                        ? '<i class="rex-icon fa-thumb-tack" title="Angepinnt"></i>'
                        : '';
                    $authorLabel = trim((string)$n['author_name']) !== ''
                        ? htmlspecialchars((string)$n['author_name'])
                        : htmlspecialchars((string)($n['author_login'] ?? '–'));
                    ?>
                    <tr>
                        <td><?= (int)$n['id'] ?></td>
                        <td><?= $stickyIcon ?></td>
                        <td>
                            <a href="<?= $editLink ?>"><strong><?= htmlspecialchars((string)$n['title']) ?></strong></a>
                        </td>
                        <td><?= htmlspecialchars(date('d.m.Y', strtotime((string)$n['news_date']))) ?></td>
                        <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$n['publish_date']))) ?></td>
                        <td><?= News::statusBadge((string)$n['status']) ?></td>
                        <td><?= $authorLabel ?></td>
                        <td>
                            <a href="<?= $editLink ?>" class="btn btn-xs btn-default">
                                <i class="rex-icon fa-pencil"></i> Bearbeiten
                            </a>
                            <?php if ($n['status'] !== News::STATUS_PUBLISHED) : ?>
                                <a href="<?= rex_url::currentBackendPage(['action' => 'publish', 'id' => $n['id']]) ?>"
                                   class="btn btn-xs btn-success">
                                    <i class="rex-icon fa-check"></i> Veröffentlichen
                                </a>
                            <?php endif; ?>
                            <?php if ($n['status'] !== News::STATUS_ARCHIVED) : ?>
                                <a href="<?= rex_url::currentBackendPage(['action' => 'archive', 'id' => $n['id']]) ?>"
                                   class="btn btn-xs btn-default">
                                    <i class="rex-icon fa-archive"></i> Archivieren
                                </a>
                            <?php endif; ?>
                            <a href="<?= rex_url::currentBackendPage(['action' => 'delete', 'id' => $n['id']]) ?>"
                               class="btn btn-xs btn-danger"
                               onclick="return confirm('News wirklich löschen?')">
                                <i class="rex-icon fa-trash"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</section>
