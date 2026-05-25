<?php
$error   = '';
$success = '';
$action  = rex_request('action', 'string', '');
$editId  = rex_request('id', 'string', '');

// ----------------------------------------------------------------
// Aktionen verarbeiten
// ----------------------------------------------------------------

// Vorschau senden
if ($action === 'preview' && $editId !== '') {
    $previewEmail = rex_post('preview_email', 'string', '');
    if ($previewEmail !== '') {
        try {
            $sender = new NewsletterSender((int)$editId);
            $sender->sendPreview($previewEmail);
            $success = 'Vorschau wurde an <strong>' . htmlspecialchars($previewEmail) . '</strong> gesendet.';
        } catch (Exception $e) {
            $error = 'Fehler beim Senden der Vorschau: ' . $e->getMessage();
        }
    }
}

// In Warteschlange setzen
if ($action === 'queue' && $editId !== '') {
    try {
        $sender = new NewsletterSender((int)$editId);
        $count = $sender->buildQueue();
        $success = 'Newsletter in Warteschlange gesetzt. <strong>' . $count . ' Empfänger</strong> eingetragen.';
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
    $editId = '';
}

// Abbrechen/Löschen
if ($action === 'cancel' && $editId !== '') {
    rex_sql::factory()->setQuery(
        'UPDATE rex_newsletter SET status = "cancelled" WHERE id = ? AND status IN ("draft","queued")',
        [(int)$editId]
    );
    $success = 'Newsletter abgebrochen.';
    $editId = '';
}

if ($action === 'delete' && $editId !== '') {
    rex_sql::factory()->setQuery('DELETE FROM rex_newsletter_queue WHERE newsletter_id = ?', [(int)$editId]);
    rex_sql::factory()->setQuery('DELETE FROM rex_newsletter_links WHERE newsletter_id = ?', [(int)$editId]);
    rex_sql::factory()->setQuery('DELETE FROM rex_newsletter WHERE id = ? AND status IN ("draft","cancelled")', [(int)$editId]);
    $success = 'Newsletter gelöscht.';
    $editId = '';
}

// Speichern
if (rex_post('save', 'string') !== '') {
    $data = [
        'title'            => rex_post('title', 'string', ''),
        'article_id'       => rex_post('article_id', 'int', 0),
        'subject'          => rex_post('subject', 'string', ''),
        'preheader'        => rex_post('preheader', 'string', ''),
        'sender_email'     => rex_post('sender_email', 'string', ''),
        'sender_name'      => rex_post('sender_name', 'string', ''),
        'header_media'     => rex_post('header_media', 'string', ''),
        'recipient_groups' => implode(',', array_filter(array_map('intval', (array)rex_post('recipient_groups', 'array', [])))),
        'scheduled_at'     => rex_post('scheduled_at', 'string', date('Y-m-d H:i:s')),
    ];

    $saveSqlId = rex_post('nl_id', 'int', 0);
    if ($saveSqlId > 0) {
        $sql = rex_sql::factory();
        $sql->setTable('rex_newsletter');
        foreach ($data as $k => $v) $sql->setValue($k, $v);
        $sql->setWhere(['id' => $saveSqlId]);
        $sql->update();
        $success = 'Newsletter gespeichert.';
        $editId = (string)$saveSqlId;
    } else {
        $sql = rex_sql::factory();
        $sql->setTable('rex_newsletter');
        foreach ($data as $k => $v) $sql->setValue($k, $v);
        $sql->setValue('status', 'draft');
        $sql->setValue('created_by', rex::getUser()->getLogin());
        $sql->insert();
        $saveSqlId = (int)$sql->getLastId();
        $success = 'Newsletter angelegt.';
        $editId = (string)$saveSqlId;
    }
}

// ----------------------------------------------------------------
// Ausgabe
// ----------------------------------------------------------------
if ($error !== '')   echo rex_view::error($error);
if ($success !== '') echo rex_view::success($success);

// ================================================================
// BEARBEITUNGSANSICHT
// ================================================================
if ($editId !== '' && $editId !== 'new') {
    $rows = rex_sql::factory()->getArray('SELECT * FROM rex_newsletter WHERE id = ? LIMIT 1', [(int)$editId]);
    if (empty($rows)) { echo rex_view::error('Newsletter nicht gefunden.'); return; }
    $nl = $rows[0];
} elseif ($editId === 'new') {
    $nl = [
        'id' => 0, 'title' => '', 'article_id' => 0, 'subject' => '', 'preheader' => '',
        'sender_email' => rex_config::get('newsletter', 'default_sender_email', ''),
        'sender_name'  => rex_config::get('newsletter', 'default_sender_name', ''),
        'header_media' => '', 'recipient_groups' => '', 'scheduled_at' => date('Y-m-d H:i:s'),
        'status' => 'draft',
    ];
}

if ($editId !== '') :
    // Load articles from newsletter category
    $catId = (int)rex_config::get('newsletter', 'newsletter_category_id', 0);
    $articles = $catId > 0 ? rex_sql::factory()->getArray(
        'SELECT id, name FROM rex_article WHERE category_id = ? AND startarticle = 0 ORDER BY name',
        [$catId]
    ) : [];

    // Load ycom groups
    $groups = rex_sql::factory()->getArray('SELECT id, name FROM rex_ycom_group ORDER BY id');
    $activeGroups = array_filter(array_map('trim', explode(',', $nl['recipient_groups'])));

    $isEditable = in_array($nl['status'], ['draft', 'queued'], true);
    $adminEmail = rex::getUser()->getValue('email') ?: '';
?>
<div class="page-header">
    <h1 class="rex-title"><?= $nl['id'] > 0 ? 'Newsletter bearbeiten' : 'Newsletter anlegen' ?></h1>
</div>

<section class="rex-page-section">
    <p><a href="<?= rex_url::currentBackendPage() ?>" class="btn btn-default btn-sm">&larr; Zurück zur Übersicht</a></p>

    <?php if ($isEditable) : ?>
    <form method="post" action="<?= rex_url::currentBackendPage() ?>">
        <input type="hidden" name="save" value="1">
        <input type="hidden" name="nl_id" value="<?= (int)$nl['id'] ?>">

        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">Inhalt &amp; Versand</div></div>
            <div class="panel-body">
                <div class="form-group">
                    <label>Interner Titel</label>
                    <input type="text" name="title" class="form-control" value="<?= htmlspecialchars($nl['title']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Artikel (aus Newsletter-Kategorie)</label>
                    <select name="article_id" class="form-control" required>
                        <option value="">– Artikel wählen –</option>
                        <?php foreach ($articles as $art) : ?>
                            <option value="<?= (int)$art['id'] ?>" <?= (int)$nl['article_id'] === (int)$art['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($art['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($catId === 0) : ?>
                        <p class="help-block text-warning">Bitte zuerst die Newsletter-Kategorie-ID in den <a href="<?= rex_url::backendPage('newsletter/settings') ?>">Einstellungen</a> hinterlegen.</p>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Betreff</label>
                    <input type="text" name="subject" class="form-control" value="<?= htmlspecialchars($nl['subject']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Pre-Header <small class="text-muted">(Vorschautext im E-Mail-Client)</small></label>
                    <input type="text" name="preheader" class="form-control" value="<?= htmlspecialchars($nl['preheader']) ?>">
                </div>
                <div class="form-group">
                    <label>Header-Bild <small class="text-muted">(Dateiname aus Medienpool, z. B. newsletter-header.jpg)</small></label>
                    <input type="text" name="header_media" class="form-control" value="<?= htmlspecialchars($nl['header_media']) ?>" placeholder="bild.jpg">
                </div>
            </div>
        </div>

        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">Absender &amp; Empfänger</div></div>
            <div class="panel-body">
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label>Absender-Name</label>
                            <input type="text" name="sender_name" class="form-control" value="<?= htmlspecialchars($nl['sender_name']) ?>" placeholder="Verein: Max Mustermann" required>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label>Absender-E-Mail (Reply-To)</label>
                            <input type="email" name="sender_email" class="form-control" value="<?= htmlspecialchars($nl['sender_email']) ?>" required>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label>Geplanter Versand</label>
                    <input type="datetime-local" name="scheduled_at" class="form-control"
                        value="<?= date('Y-m-d\TH:i', strtotime($nl['scheduled_at'])) ?>" required>
                </div>
                <div class="form-group">
                    <label>Empfänger-Gruppen <small class="text-muted">(leer = alle aktiven Mitglieder)</small></label>
                    <?php foreach ($groups as $g) : ?>
                        <div class="checkbox">
                            <label>
                                <input type="checkbox" name="recipient_groups[]" value="<?= (int)$g['id'] ?>"
                                    <?= in_array((string)$g['id'], $activeGroups, true) ? 'checked' : '' ?>>
                                <?= htmlspecialchars($g['name']) ?>
                            </label>
                        </div>
                    <?php endforeach; ?>
                    <p class="help-block">Wenn keine Gruppe ausgewählt ist, erhalten alle aktiven Mitglieder (status=1, keine Dummy-E-Mail) den Newsletter.</p>
                </div>
            </div>
        </div>

        <section class="rex-page-section">
            <button type="submit" class="btn btn-primary"><i class="rex-icon fa-save"></i> Speichern</button>
        </section>
    </form>
    <?php endif; ?>

    <?php if ($nl['id'] > 0) : ?>
    <div class="panel panel-default" style="margin-top:16px;">
        <div class="panel-heading"><div class="panel-title">Aktionen</div></div>
        <div class="panel-body">
            <?php if ($nl['status'] === 'draft') : ?>
                <a href="<?= rex_url::currentBackendPage(['id' => $nl['id'], 'action' => 'queue']) ?>"
                   class="btn btn-success"
                   onclick="return confirm('Newsletter in Warteschlange setzen? Danach wird er vom nächsten Cronjob versendet.')">
                    <i class="rex-icon fa-play"></i> In Warteschlange setzen
                </a>
            <?php endif; ?>

            <!-- Vorschau -->
            <form method="post" action="<?= rex_url::currentBackendPage(['id' => $nl['id'], 'action' => 'preview']) ?>" style="display:inline-block;margin-left:8px;">
                <div class="input-group" style="width:340px;display:inline-table;">
                    <input type="email" name="preview_email" class="form-control" value="<?= htmlspecialchars($adminEmail) ?>" placeholder="Vorschau an E-Mail...">
                    <span class="input-group-btn">
                        <button type="submit" class="btn btn-default"><i class="rex-icon fa-eye"></i> Vorschau</button>
                    </span>
                </div>
            </form>

            <?php if (in_array($nl['status'], ['draft','queued'], true)) : ?>
                <a href="<?= rex_url::currentBackendPage(['id' => $nl['id'], 'action' => 'cancel']) ?>"
                   class="btn btn-warning" style="margin-left:8px;"
                   onclick="return confirm('Newsletter abbrechen?')">
                    <i class="rex-icon fa-stop"></i> Abbrechen
                </a>
            <?php endif; ?>

            <?php if (in_array($nl['status'], ['draft','cancelled'], true)) : ?>
                <a href="<?= rex_url::currentBackendPage(['id' => $nl['id'], 'action' => 'delete']) ?>"
                   class="btn btn-danger" style="margin-left:8px;"
                   onclick="return confirm('Newsletter endgültig löschen?')">
                    <i class="rex-icon fa-trash"></i> Löschen
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</section>

<?php return; endif; ?>

<?php
// ================================================================
// LISTENANSICHT
// ================================================================
?>
<div class="page-header">
    <h1 class="rex-title">Newsletter</h1>
</div>

<section class="rex-page-section">
    <p>
        <a href="<?= rex_url::currentBackendPage(['id' => 'new']) ?>" class="btn btn-primary">
            <i class="rex-icon fa-plus"></i> Neuen Newsletter anlegen
        </a>
    </p>

    <?php
    $newsletters = rex_sql::factory()->getArray(
        'SELECT * FROM rex_newsletter ORDER BY created_at DESC'
    );
    $statusLabels = [
        'draft'     => '<span class="label label-default">Entwurf</span>',
        'queued'    => '<span class="label label-info">Warteschlange</span>',
        'sending'   => '<span class="label label-warning">Wird gesendet</span>',
        'sent'      => '<span class="label label-success">Versendet</span>',
        'cancelled' => '<span class="label label-danger">Abgebrochen</span>',
    ];
    if (empty($newsletters)) :
        echo rex_view::info('Noch keine Newsletter angelegt.');
    else : ?>
    <div class="panel panel-default">
        <div class="panel-body" style="padding:0;">
            <table class="table table-condensed table-hover" style="margin:0;">
                <thead>
                    <tr>
                        <th>Titel</th>
                        <th>Betreff</th>
                        <th>Status</th>
                        <th>Geplant</th>
                        <th>Versandt/Gesamt</th>
                        <th>Geöffnet</th>
                        <th>Geklickt</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($newsletters as $nl) : ?>
                    <tr>
                        <td><?= htmlspecialchars($nl['title']) ?></td>
                        <td><?= htmlspecialchars($nl['subject']) ?></td>
                        <td><?= $statusLabels[$nl['status']] ?? $nl['status'] ?></td>
                        <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime($nl['scheduled_at']))) ?></td>
                        <td><?= (int)$nl['sent_count'] ?> / <?= (int)$nl['total_count'] ?></td>
                        <td><?= (int)$nl['opened_count'] ?></td>
                        <td><?= (int)$nl['clicked_count'] ?></td>
                        <td>
                            <a href="<?= rex_url::currentBackendPage(['id' => $nl['id']]) ?>" class="btn btn-xs btn-default">
                                <i class="rex-icon fa-edit"></i> <?= in_array($nl['status'], ['draft','queued'], true) ? 'Bearbeiten' : 'Details' ?>
                            </a>
                            <a href="<?= rex_url::backendPage('newsletter/stats', ['nl_id' => $nl['id']]) ?>" class="btn btn-xs btn-default">
                                <i class="rex-icon fa-bar-chart"></i>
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
