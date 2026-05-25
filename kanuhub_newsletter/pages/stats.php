<?php
$nlId = rex_get('nl_id', 'int', 0);

echo '<div class="page-header"><h1 class="rex-title">Statistiken</h1></div>';

// Newsletter-Auswahl
$newsletters = rex_sql::factory()->getArray(
    "SELECT id, title, subject FROM rex_newsletter WHERE status IN ('sent','sending') ORDER BY created_at DESC"
);

if (empty($newsletters)) {
    echo '<section class="rex-page-section">' . rex_view::info('Noch keine versendeten Newsletter.') . '</section>';
    return;
}
?>
<section class="rex-page-section">
    <form method="get" action="<?= rex_url::currentBackendPage() ?>" class="form-inline">
        <input type="hidden" name="page" value="newsletter/stats">
        <div class="form-group">
            <label style="margin-right:8px;">Newsletter:</label>
            <select name="nl_id" class="form-control" onchange="this.form.submit()">
                <option value="">– wählen –</option>
                <?php foreach ($newsletters as $nl) : ?>
                    <option value="<?= (int)$nl['id'] ?>" <?= $nlId === (int)$nl['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($nl['title'] . ' – ' . $nl['subject']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
</section>

<?php if ($nlId <= 0) return;

$rows = rex_sql::factory()->getArray('SELECT * FROM rex_newsletter WHERE id = ? LIMIT 1', [$nlId]);
if (empty($rows)) { echo rex_view::error('Newsletter nicht gefunden.'); return; }
$nl = $rows[0];

$total   = max(1, (int)$nl['total_count']);
$sent    = (int)$nl['sent_count'];
$failed  = (int)$nl['failed_count'];
$opened  = (int)$nl['opened_count'];
$clicked = (int)$nl['clicked_count'];

$openRate  = $sent > 0 ? round($opened  / $sent * 100, 1) : 0;
$clickRate = $sent > 0 ? round($clicked / $sent * 100, 1) : 0;
?>

<section class="rex-page-section">
    <h3 style="margin-top:0;"><?= htmlspecialchars($nl['title']) ?> – <?= htmlspecialchars($nl['subject']) ?></h3>
    <p class="text-muted">Versand: <?= htmlspecialchars(date('d.m.Y H:i', strtotime($nl['scheduled_at']))) ?></p>

    <div class="row">
        <?php
        $tiles = [
            ['Versendet', $sent, 'default'],
            ['Fehlgeschlagen', $failed, $failed > 0 ? 'danger' : 'default'],
            ['Geöffnet', $opened . ' (' . $openRate . ' %)', 'info'],
            ['Geklickt', $clicked . ' (' . $clickRate . ' %)', 'success'],
        ];
        foreach ($tiles as [$label, $value, $style]) : ?>
        <div class="col-xs-6 col-sm-3">
            <div class="panel panel-<?= $style ?>">
                <div class="panel-body text-center">
                    <div style="font-size:1.8em;font-weight:bold;"><?= $value ?></div>
                    <div><?= $label ?></div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</section>

<?php
// Per-Link Statistiken
$links = rex_sql::factory()->getArray(
    'SELECT url, click_count FROM rex_newsletter_links WHERE newsletter_id = ? ORDER BY click_count DESC',
    [$nlId]
);

if (!empty($links)) : ?>
<section class="rex-page-section">
    <div class="panel panel-default">
        <div class="panel-heading"><div class="panel-title">Klicks pro Link</div></div>
        <div class="panel-body" style="padding:0;">
            <table class="table table-condensed table-hover" style="margin:0;">
                <thead>
                    <tr><th>Link-URL</th><th style="width:100px;text-align:right;">Klicks</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($links as $link) : ?>
                    <tr>
                        <td style="word-break:break-all;">
                            <a href="<?= htmlspecialchars($link['url']) ?>" target="_blank" rel="noopener">
                                <?= htmlspecialchars($link['url']) ?>
                            </a>
                        </td>
                        <td style="text-align:right;font-weight:bold;"><?= (int)$link['click_count'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
<?php endif; ?>

<?php
// Empfänger-Detailansicht
$queueRows = rex_sql::factory()->getArray(
    'SELECT email, status, sent_at, opened_at, clicked_at, error_message
     FROM rex_newsletter_queue WHERE newsletter_id = ?
     ORDER BY status, email',
    [$nlId]
);

if (!empty($queueRows)) : ?>
<section class="rex-page-section">
    <div class="panel panel-default">
        <div class="panel-heading"><div class="panel-title">Empfänger-Details</div></div>
        <div class="panel-body" style="padding:0;overflow-x:auto;">
            <table class="table table-condensed table-hover" style="margin:0;font-size:12px;">
                <thead>
                    <tr><th>E-Mail</th><th>Status</th><th>Versendet</th><th>Geöffnet</th><th>Geklickt</th><th>Fehler</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($queueRows as $q) : ?>
                    <tr>
                        <td><?= htmlspecialchars($q['email']) ?></td>
                        <td>
                            <?php if ($q['status'] === 'sent') echo '<span class="label label-success">OK</span>';
                            elseif ($q['status'] === 'failed') echo '<span class="label label-danger">Fehler</span>';
                            else echo '<span class="label label-default">Ausstehend</span>'; ?>
                        </td>
                        <td><?= $q['sent_at'] ? htmlspecialchars(date('d.m. H:i', strtotime($q['sent_at']))) : '–' ?></td>
                        <td><?= $q['opened_at']  ? '<span class="text-success">&#10003;</span> ' . htmlspecialchars(date('d.m. H:i', strtotime($q['opened_at']))) : '–' ?></td>
                        <td><?= $q['clicked_at'] ? '<span class="text-success">&#10003;</span> ' . htmlspecialchars(date('d.m. H:i', strtotime($q['clicked_at']))) : '–' ?></td>
                        <td><small class="text-danger"><?= htmlspecialchars($q['error_message'] ?? '') ?></small></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
<?php endif; ?>
