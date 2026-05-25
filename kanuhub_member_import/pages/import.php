<?php
$importer = new MemberImporter();

// Log-Detailansicht hat Vorrang
$logId = rex_get('log_id', 'int', 0);
if ($logId > 0) {
    include __DIR__ . '/log.php';
    return;
}

$step = rex_post('step', 'string', 'upload');
$error    = '';
$result   = null;
$tmpFile  = rex_path::addonData('member_import') . '/import_' . session_id() . '.csv';

// ----------------------------------------------------------------
// Schritt 2: Datei hochgeladen → Spalten-Mapping anzeigen
// ----------------------------------------------------------------
if ($step === 'map') {
    if (empty($_FILES['csv_file']['tmp_name'])) {
        $error = 'Bitte eine CSV-Datei auswählen.';
        $step  = 'upload';
    } elseif ($_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Fehler beim Datei-Upload (Code ' . (int)$_FILES['csv_file']['error'] . ').';
        $step  = 'upload';
    } else {
        $ext = strtolower(pathinfo($_FILES['csv_file']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'txt'], true)) {
            $error = 'Nur CSV-Dateien sind erlaubt.';
            $step  = 'upload';
        } elseif (!move_uploaded_file($_FILES['csv_file']['tmp_name'], $tmpFile)) {
            $error = 'Temporäre Datei konnte nicht gespeichert werden.';
            $step  = 'upload';
        }
    }
}

// ----------------------------------------------------------------
// Schritt 3: Import ausführen
// ----------------------------------------------------------------
if ($step === 'import') {
    if (!file_exists($tmpFile)) {
        $error = 'Temporäre Datei nicht mehr vorhanden. Bitte erneut hochladen.';
        $step  = 'upload';
    } else {
        $colMap = [
            'mitglieds_id' => rex_post('col_mitglieds_id', 'string', ''),
            'nachname'     => rex_post('col_nachname', 'string', ''),
            'vorname'      => rex_post('col_vorname', 'string', ''),
            'anrede'       => rex_post('col_anrede', 'string', ''),
            'kategorie'    => rex_post('col_kategorie', 'string', ''),
            'email'        => rex_post('col_email', 'string', ''),
        ];

        $missing = [];
        foreach (['mitglieds_id' => 'Mitglieds-ID', 'nachname' => 'Nachname', 'vorname' => 'Vorname', 'kategorie' => 'Kategorie'] as $key => $label) {
            if ($colMap[$key] === '') {
                $missing[] = $label;
            }
        }

        if (!empty($missing)) {
            $error = 'Bitte folgende Pflichtfelder zuweisen: ' . implode(', ', $missing);
            $step  = 'map';
        } else {
            try {
                $backupFile = $importer->createBackup();
                $result = $importer->import($tmpFile, $colMap);
                @unlink($tmpFile);

                $adminUser  = rex::getUser();
                $adminEmail = $adminUser->getValue('email');
                $adminName  = trim($adminUser->getValue('firstname') . ' ' . $adminUser->getValue('name'));
                if ($adminName === '') {
                    $adminName = $adminUser->getLogin();
                }

                $importer->saveLog($adminUser->getId(), $adminName, $result);

                if (!empty($result['passwords']) && !empty($adminEmail)) {
                    $importer->sendPasswordEmail($adminEmail, $adminName, $result['passwords']);
                }

                $step = 'result';
            } catch (Exception $e) {
                $error = 'Import fehlgeschlagen: ' . $e->getMessage();
                $step  = 'upload';
            }
        }
    }
}

// ----------------------------------------------------------------
// Ausgabe – Fehler
// ----------------------------------------------------------------
if ($error !== '') {
    echo rex_view::error($error);
}

// ================================================================
// SCHRITT: upload – Datei-Upload-Formular
// ================================================================
if ($step === 'upload') :
?>
<div class="page-header">
    <h1 class="rex-title">Mitglieder-Import</h1>
</div>

<section class="rex-page-section">
    <div class="panel panel-default">
        <div class="panel-heading"><div class="panel-title">CSV-Datei hochladen</div></div>
        <div class="panel-body">
            <p>Exportiere die Mitgliederliste aus Excel als <strong>CSV</strong> (Trennzeichen Semikolon oder Komma) und lade sie hier hoch.</p>
            <form method="post" action="<?= rex_url::currentBackendPage() ?>" enctype="multipart/form-data">
                <input type="hidden" name="step" value="map" />
                <div class="form-group">
                    <label for="csv_file">CSV-Datei</label>
                    <input type="file" id="csv_file" name="csv_file" accept=".csv,.txt" required class="form-control" />
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="rex-icon fa-upload"></i> Hochladen &amp; Spalten zuweisen
                </button>
            </form>
        </div>
    </div>
</section>

<?php
try {
    $recentLogs = rex_sql::factory()->getArray(
        'SELECT id, import_date, admin_username, new_count, updated_count, removed_count
         FROM rex_import_log ORDER BY import_date DESC LIMIT 20'
    );
} catch (rex_sql_exception $e) {
    $recentLogs = [];
}
if (!empty($recentLogs)) : ?>
<section class="rex-page-section">
    <div class="panel panel-default">
        <div class="panel-heading"><div class="panel-title">Letzte Importe</div></div>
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
                    <?php foreach ($recentLogs as $log) : ?>
                        <tr>
                            <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime($log['import_date']))) ?></td>
                            <td><?= htmlspecialchars($log['admin_username']) ?></td>
                            <td><?= (int)$log['new_count'] ?></td>
                            <td><?= (int)$log['updated_count'] ?></td>
                            <td><?= (int)$log['removed_count'] ?></td>
                            <td>
                                <a href="<?= rex_url::currentBackendPage(['log_id' => (int)$log['id']]) ?>" class="btn btn-xs btn-default">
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
<?php endif; ?>

<?php

// ================================================================
// SCHRITT: map – Spalten-Mapping
// ================================================================
elseif ($step === 'map') :
    try {
        $headers = $importer->parseCsvHeaders($tmpFile);
        $autoMap = $importer->autoDetectMapping($headers);
        $preview = $importer->getParsedPreview($tmpFile, 5);
    } catch (Exception $e) {
        echo rex_view::error('Fehler beim Lesen der CSV: ' . $e->getMessage());
        $step = 'upload';
        return;
    }

    $fields = [
        'mitglieds_id' => ['label' => 'Mitglieds-ID *', 'required' => true],
        'nachname'     => ['label' => 'Nachname *', 'required' => true],
        'vorname'      => ['label' => 'Vorname *', 'required' => true],
        'kategorie'    => ['label' => 'Kategorie (Gruppe) *', 'required' => true],
        'email'        => ['label' => 'E-Mail', 'required' => false],
        'anrede'       => ['label' => 'Anrede', 'required' => false],
    ];
?>
<div class="page-header">
    <h1 class="rex-title">Spalten zuweisen</h1>
</div>

<section class="rex-page-section">
    <div class="panel panel-default">
        <div class="panel-heading"><div class="panel-title">Vorschau der ersten Zeilen</div></div>
        <div class="panel-body" style="overflow-x:auto;">
            <table class="table table-bordered table-condensed table-hover" style="font-size:12px;">
                <thead>
                    <tr>
                        <?php foreach ($preview['headers'] as $h) : ?>
                            <th><?= htmlspecialchars($h) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($preview['rows'] as $row) : ?>
                        <tr>
                            <?php foreach ($preview['headers'] as $h) : ?>
                                <td><?= htmlspecialchars($row[$h] ?? '') ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel panel-default">
        <div class="panel-heading"><div class="panel-title">Spalten zuweisen</div></div>
        <div class="panel-body">
            <form method="post" action="<?= rex_url::currentBackendPage() ?>">
                <input type="hidden" name="step" value="import" />

                <?php foreach ($fields as $key => $field) : ?>
                    <div class="form-group">
                        <label><?= $field['label'] ?></label>
                        <select name="col_<?= $key ?>" class="form-control selectpicker" <?= $field['required'] ? 'required' : '' ?>>
                            <option value="">– nicht zugewiesen –</option>
                            <?php foreach ($headers as $h) : ?>
                                <option value="<?= htmlspecialchars($h) ?>" <?= $autoMap[$key] === $h ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($h) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endforeach; ?>

                <hr />
                <div class="alert alert-warning">
                    <strong>Achtung:</strong> Der Import ändert Nutzerdaten dauerhaft. Nicht in der Liste enthaltene aktive Mitglieder werden auf Status -1 gesetzt.
                    Bitte die Spalten-Zuweisungen vor dem Import sorgfältig prüfen.
                </div>

                <button type="submit" class="btn btn-danger">
                    <i class="rex-icon fa-play"></i> Import jetzt starten
                </button>
                <a href="<?= rex_url::currentBackendPage() ?>" class="btn btn-default" style="margin-left:8px;">Abbrechen</a>
            </form>
        </div>
    </div>
</section>
<?php

// ================================================================
// SCHRITT: result – Ergebnis anzeigen
// ================================================================
elseif ($step === 'result' && $result !== null) :
    $adminUser  = rex::getUser();
    $adminEmail = $adminUser->getValue('email');
    $emailSent  = !empty($result['passwords']) && !empty($adminEmail);
?>
<div class="page-header">
    <h1 class="rex-title">Import abgeschlossen</h1>
</div>

<section class="rex-page-section">
    <div class="row">
        <div class="col-xs-6 col-sm-3">
            <div class="panel panel-success">
                <div class="panel-body text-center">
                    <div style="font-size:2em;font-weight:bold;"><?= count($result['new']) ?></div>
                    <div>Neu angelegt</div>
                </div>
            </div>
        </div>
        <div class="col-xs-6 col-sm-3">
            <div class="panel panel-info">
                <div class="panel-body text-center">
                    <div style="font-size:2em;font-weight:bold;"><?= count($result['updated']) ?></div>
                    <div>Aktualisiert</div>
                </div>
            </div>
        </div>
        <div class="col-xs-6 col-sm-3">
            <div class="panel panel-default">
                <div class="panel-body text-center">
                    <div style="font-size:2em;font-weight:bold;"><?= count($result['unchanged']) ?></div>
                    <div>Unverändert</div>
                </div>
            </div>
        </div>
        <div class="col-xs-6 col-sm-3">
            <div class="panel panel-warning">
                <div class="panel-body text-center">
                    <div style="font-size:2em;font-weight:bold;"><?= count($result['removed']) ?></div>
                    <div>Deaktiviert</div>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($backupFile)) : ?>
        <?= rex_view::info('SQL-Backup erstellt: <code>' . htmlspecialchars($backupFile) . '</code>') ?>
    <?php endif; ?>

    <?php if ($emailSent) : ?>
        <?= rex_view::success('Die Passwortliste (' . count($result['passwords']) . ' Einträge) wurde an <strong>' . htmlspecialchars($adminEmail) . '</strong> gesendet.') ?>
    <?php elseif (!empty($result['passwords'])) : ?>
        <?= rex_view::warning('Keine Admin-E-Mail hinterlegt – Passwortliste konnte nicht gesendet werden.') ?>
    <?php endif; ?>

    <?php foreach ([
        ['new',       'Neu angelegt',  'success'],
        ['updated',   'Aktualisiert',  'info'],
        ['removed',   'Deaktiviert',   'warning'],
        ['unchanged', 'Unverändert',   'default'],
    ] as [$key, $label, $style]) : ?>
        <?php if (!empty($result[$key])) : ?>
        <div class="panel panel-<?= $style ?>" style="margin-top:16px;">
            <div class="panel-heading">
                <div class="panel-title"><?= $label ?> (<?= count($result[$key]) ?>)</div>
            </div>
            <div class="panel-body" style="padding:0;">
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
                        <?php foreach ($result[$key] as $u) : ?>
                            <tr>
                                <td><?= htmlspecialchars((string)$u['mitglieds_id']) ?></td>
                                <td><?= htmlspecialchars($u['vorname']) ?></td>
                                <td><?= htmlspecialchars($u['nachname']) ?></td>
                                <td><?= htmlspecialchars($u['gruppe']) ?></td>
                                <td><?= htmlspecialchars($u['email']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    <?php endforeach; ?>

    <div style="margin-top:16px;">
        <a href="<?= rex_url::currentBackendPage() ?>" class="btn btn-default">
            <i class="rex-icon fa-upload"></i> Neuen Import starten
        </a>
        <a href="<?= rex_url::backendPage('member_import/log') ?>" class="btn btn-default" style="margin-left:8px;">
            <i class="rex-icon fa-list"></i> Protokoll anzeigen
        </a>
    </div>
</section>
<?php endif; ?>
