<?php
if (rex_post('save', 'string') !== '') {
    $fields = ['chunk_size','chunk_pause','newsletter_category_id','default_sender_email','default_sender_name'];
    foreach ($fields as $key) {
        rex_config::set('newsletter', $key, rex_post($key, 'string', ''));
    }
    echo rex_view::success('Einstellungen gespeichert.');
}

$cfg = [];
foreach (['chunk_size','chunk_pause','newsletter_category_id','default_sender_email','default_sender_name'] as $k) {
    $cfg[$k] = rex_config::get('newsletter', $k, '');
}
?>
<div class="page-header">
    <h1 class="rex-title">Newsletter-Einstellungen</h1>
</div>

<form method="post" action="<?= rex_url::currentBackendPage() ?>">
    <input type="hidden" name="save" value="1">

    <section class="rex-page-section">
        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">Inhalte</div></div>
            <div class="panel-body">
                <div class="form-group">
                    <label>Newsletter-Kategorie-ID <small class="text-muted">(REDAXO-Kategorie-ID der "Newsletter"-Kategorie)</small></label>
                    <input type="number" name="newsletter_category_id" class="form-control" style="width:200px;"
                        value="<?= htmlspecialchars($cfg['newsletter_category_id']) ?>" placeholder="z. B. 5">
                    <p class="help-block">In dieser Kategorie werden REDAXO-Artikel als Newsletter-Inhalte angelegt.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="rex-page-section">
        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">Standard-Absender</div></div>
            <div class="panel-body">
                <div class="form-group">
                    <label>Absender-Name</label>
                    <input type="text" name="default_sender_name" class="form-control"
                        value="<?= htmlspecialchars($cfg['default_sender_name']) ?>" placeholder="Verein: Vorname Nachname">
                </div>
                <div class="form-group">
                    <label>Absender-E-Mail (Reply-To)</label>
                    <input type="email" name="default_sender_email" class="form-control"
                        value="<?= htmlspecialchars($cfg['default_sender_email']) ?>" placeholder="vorstand@paddel-freude.de">
                </div>
            </div>
        </div>
    </section>

    <section class="rex-page-section">
        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">Versand-Einstellungen (Strato)</div></div>
            <div class="panel-body">
                <div class="row">
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label>Chunk-Größe <small class="text-muted">(E-Mails pro Durchlauf)</small></label>
                            <input type="number" name="chunk_size" class="form-control"
                                value="<?= htmlspecialchars($cfg['chunk_size'] ?: '50') ?>" min="1" max="500">
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label>Pause zwischen Chunks <small class="text-muted">(Sekunden)</small></label>
                            <input type="number" name="chunk_pause" class="form-control"
                                value="<?= htmlspecialchars($cfg['chunk_pause'] ?: '60') ?>" min="0" max="3600">
                        </div>
                    </div>
                </div>
                <div class="alert alert-info">
                    <strong>Empfehlung für Strato:</strong> Chunk-Größe 50, Pause 60 Sekunden, Cronjob alle 2 Stunden.
                    Bei ~400 Mitgliedern werden so alle E-Mails in einem Cronjob-Lauf verschickt (8 Chunks × 50, ca. 7 Minuten).
                </div>
            </div>
        </div>
    </section>

    <section class="rex-page-section">
        <button type="submit" class="btn btn-primary"><i class="rex-icon fa-save"></i> Einstellungen speichern</button>
    </section>
</form>
