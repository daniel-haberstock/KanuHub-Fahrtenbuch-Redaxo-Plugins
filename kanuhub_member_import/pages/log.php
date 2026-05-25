<?php
$logId = rex_get('log_id', 'int', 0);

echo '<div class="page-header"><h1 class="rex-title">Import-Protokoll</h1></div>';

try {
    if ($logId > 0) {
        // ----------------------------------------------------------------
        // Einzelnen Import-Eintrag anzeigen
        // ----------------------------------------------------------------
        $rows = rex_sql::factory()->getArray(
            'SELECT * FROM rex_import_log WHERE id = ? LIMIT 1',
            [$logId]
        );

        if (empty($rows)) {
            echo '<section class="rex-page-section">' . rex_view::error('Eintrag nicht gefunden.') . '</section>';
            return;
        }

        $log    = $rows[0];
        $detail = json_decode((string)$log['detail_json'], true) ?: [];
        ?>
        <section class="rex-page-section">
            <p>
                <a href="<?= rex_url::currentBackendPage() ?>" class="btn btn-default btn-sm">
                    &larr; Zurück zur Übersicht
                </a>
            </p>

            <div class="panel panel-default">
                <div class="panel-heading">
                    <div class="panel-title">
                        <strong><?= htmlspecialchars(date('d.m.Y H:i', strtotime($log['import_date']))) ?></strong>
                        &nbsp;&ndash;&nbsp;
                        <em><?= htmlspecialchars($log['admin_username']) ?></em>
                        &nbsp;&nbsp;
                        <span class="label label-success"><?= (int)$log['new_count'] ?> neu</span>
                        <span class="label label-info"><?= (int)$log['updated_count'] ?> aktualisiert</span>
                        <span class="label label-warning"><?= (int)$log['removed_count'] ?> inaktiv</span>
                    </div>
                </div>
                <div class="panel-body" style="padding:0;">
                    <?php
                    $sections = [
                        ['new',     'Neu angelegt',    '#dff0d8'],
                        ['updated', 'Aktualisiert',    '#d9edf7'],
                        ['removed', 'Inaktiv gesetzt', '#fcf8e3'],
                    ];
                    $hasAny = false;
                    foreach ($sections as [$key, $label, $bg]) :
                        if (empty($detail[$key])) continue;
                        $hasAny = true;
                    ?>
                        <div style="background:<?= $bg ?>;padding:6px 14px;font-weight:bold;border-top:1px solid #ddd;">
                            <?= $label ?> (<?= count($detail[$key]) ?>)
                        </div>
                        <div style="overflow-x:auto;">
                            <table class="table table-condensed table-hover" style="margin:0;">
                                <thead>
                                    <tr>
                                        <th>Mitglieds-ID</th>
                                        <th>Vorname</th>
                                        <th>Nachname</th>
                                        <th>Gruppe</th>
                                        <th>E-Mail / Login</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($detail[$key] as $u) : ?>
                                        <tr>
                                            <td><?= htmlspecialchars((string)($u['mitglieds_id'] ?? '')) ?></td>
                                            <td><?= htmlspecialchars($u['vorname'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($u['nachname'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($u['gruppe'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($u['email'] ?? '') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$hasAny) : ?>
                        <div style="padding:12px 14px;color:#888;">Keine Änderungen bei diesem Import.</div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        <?php

    } else {
        // ----------------------------------------------------------------
        // Übersichtsliste aller Importe
        // ----------------------------------------------------------------
        $logs = rex_sql::factory()->getArray(
            'SELECT id, import_date, admin_username, new_count, updated_count, removed_count
             FROM rex_import_log ORDER BY import_date DESC LIMIT 50'
        );

        if (empty($logs)) {
            echo '<section class="rex-page-section">' . rex_view::info('Noch keine Importe durchgeführt.') . '</section>';
            return;
        }
        ?>
        <section class="rex-page-section">
            <div class="panel panel-default">
                <div class="panel-body" style="padding:0;">
                    <table class="table table-condensed table-hover" style="margin:0;">
                        <thead>
                            <tr>
                                <th>Wann</th>
                                <th>Wer</th>
                                <th>Neu</th>
                                <th>Aktualisiert</th>
                                <th>Inaktiv</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $log) : ?>
                                <tr>
                                    <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime($log['import_date']))) ?></td>
                                    <td><?= htmlspecialchars($log['admin_username']) ?></td>
                                    <td><?= (int)$log['new_count'] ?></td>
                                    <td><?= (int)$log['updated_count'] ?></td>
                                    <td><?= (int)$log['removed_count'] ?></td>
                                    <td>
                                        <a href="<?= rex_url::backendPage('member_import/log', ['log_id' => (int)$log['id']]) ?>" class="btn btn-xs btn-default">
                                            Details
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php
    }

} catch (rex_sql_exception $e) {
    echo '<section class="rex-page-section">' . rex_view::error('Tabelle nicht gefunden – bitte das Addon neu installieren.') . '</section>';
}
