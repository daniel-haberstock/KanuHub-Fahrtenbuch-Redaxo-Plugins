<?php
$error   = '';
$success = '';

// Manueller Cronjob-Trigger
if (rex_post('run_now', 'string') !== '') {
    try {
        $chunkSize = max(1, (int)rex_config::get('newsletter', 'chunk_size', 50));
        $pause     = max(0, (int)rex_config::get('newsletter', 'chunk_pause', 60));

        $pending = rex_sql::factory()->getArray(
            'SELECT id FROM rex_newsletter WHERE status IN ("queued","sending") AND scheduled_at <= NOW()'
        );

        if (empty($pending)) {
            $success = 'Keine fälligen Newsletter in der Warteschlange.';
        } else {
            foreach ($pending as $row) {
                $sender = new NewsletterSender((int)$row['id']);
                $sender->processChunk($chunkSize, $pause);
            }
            $success = count($pending) . ' Newsletter verarbeitet.';
        }
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}
?>
<div class="page-header">
    <h1 class="rex-title">Warteschlange</h1>
</div>

<?php
if ($error   !== '') echo rex_view::error($error);
if ($success !== '') echo rex_view::success($success);
?>

<section class="rex-page-section">
    <form method="post" action="<?= rex_url::currentBackendPage() ?>">
        <input type="hidden" name="run_now" value="1">
        <button type="submit" class="btn btn-warning"
            onclick="return confirm('Cronjob jetzt manuell ausführen? Dies kann je nach Empfängerzahl mehrere Minuten dauern.')">
            <i class="rex-icon fa-play"></i> Jetzt ausführen (manuell)
        </button>
        <span class="text-muted" style="margin-left:10px;font-size:12px;">Üblicherweise läuft der Versand automatisch via Cronjob alle 2 Stunden.</span>
    </form>
</section>

<?php
$newsletters = rex_sql::factory()->getArray(
    "SELECT * FROM rex_newsletter WHERE status IN ('queued','sending','sent') ORDER BY scheduled_at DESC LIMIT 30"
);

if (!empty($newsletters)) : ?>
<section class="rex-page-section">
    <div class="panel panel-default">
        <div class="panel-heading"><div class="panel-title">Versandstatus</div></div>
        <div class="panel-body" style="padding:0;">
            <table class="table table-condensed table-hover" style="margin:0;">
                <thead>
                    <tr>
                        <th>Newsletter</th>
                        <th>Status</th>
                        <th>Fortschritt</th>
                        <th>Fehler</th>
                        <th>Geöffnet</th>
                        <th>Geklickt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($newsletters as $nl) :
                        $total = max(1, (int)$nl['total_count']);
                        $sent  = (int)$nl['sent_count'];
                        $pct   = min(100, (int)round($sent / $total * 100));
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($nl['title']) ?><br><small class="text-muted"><?= htmlspecialchars($nl['subject']) ?></small></td>
                        <td>
                            <?php if ($nl['status'] === 'sent') echo '<span class="label label-success">Versendet</span>';
                            elseif ($nl['status'] === 'sending') echo '<span class="label label-warning">Läuft...</span>';
                            else echo '<span class="label label-info">Warteschlange</span>'; ?>
                        </td>
                        <td style="min-width:160px;">
                            <div class="progress" style="margin:0;">
                                <div class="progress-bar" style="width:<?= $pct ?>%"><?= $sent ?> / <?= $nl['total_count'] ?></div>
                            </div>
                            <small class="text-muted"><?= $pct ?>%</small>
                        </td>
                        <td><?= (int)$nl['failed_count'] > 0 ? '<span class="text-danger">' . (int)$nl['failed_count'] . '</span>' : '0' ?></td>
                        <td><?= (int)$nl['opened_count'] ?></td>
                        <td><?= (int)$nl['clicked_count'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
<?php endif; ?>

<?php
// Fehlerhafte Queue-Einträge
$failed = rex_sql::factory()->getArray(
    'SELECT q.email, q.error_message, q.sent_at, n.title
     FROM rex_newsletter_queue q
     JOIN rex_newsletter n ON n.id = q.newsletter_id
     WHERE q.status = "failed"
     ORDER BY q.newsletter_id DESC, q.id DESC
     LIMIT 100'
);

if (!empty($failed)) : ?>
<section class="rex-page-section">
    <div class="panel panel-danger">
        <div class="panel-heading"><div class="panel-title">Fehlgeschlagene Sends (<?= count($failed) ?>)</div></div>
        <div class="panel-body" style="padding:0;">
            <table class="table table-condensed table-hover" style="margin:0;">
                <thead>
                    <tr><th>Newsletter</th><th>E-Mail</th><th>Fehlermeldung</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($failed as $f) : ?>
                    <tr>
                        <td><?= htmlspecialchars($f['title']) ?></td>
                        <td><?= htmlspecialchars($f['email']) ?></td>
                        <td><small class="text-danger"><?= htmlspecialchars($f['error_message']) ?></small></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
<?php endif; ?>
