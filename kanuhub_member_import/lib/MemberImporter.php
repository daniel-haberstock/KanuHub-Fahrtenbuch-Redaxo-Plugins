<?php

class MemberImporter
{
    private const VORSTAND_GROUP_ID = 4;
    private const DUMMY_DOMAIN      = '@paddel-freude.de';

    private array $groupMapping = [
        'kind'                       => 3,
        'schnuppermitglied'          => 2,
        'erwachsene/r'               => 1,
        'erwachsener'                => 1,
        'ehrenmitglied'              => 1,
        'passivmitglied'             => 5,
        'erwachsene/r in ausbildung' => 1,
        'erwachsener in ausbildung'  => 1,
        'jugendliche/r'              => 3,
        'jugendlicher'               => 3,
    ];

    private array $newUsers      = [];
    private array $updatedUsers  = [];
    private array $unchangedUsers = [];
    private array $removedUsers  = [];
    private array $passwordList  = [];

    // ----------------------------------------------------------------
    // CSV-Verarbeitung
    // ----------------------------------------------------------------

    public function parseCsvHeaders(string $filePath): array
    {
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            throw new RuntimeException('CSV-Datei konnte nicht geöffnet werden.');
        }
        $this->skipBom($handle);
        $firstLine = fgets($handle);
        $sep = $this->detectSeparator($firstLine);
        fclose($handle);

        $handle = fopen($filePath, 'r');
        $this->skipBom($handle);
        $headers = fgetcsv($handle, 0, $sep);
        fclose($handle);

        return array_map('trim', $headers ?: []);
    }

    public function autoDetectMapping(array $headers): array
    {
        $mapping = [
            'mitglieds_id' => '',
            'nachname'     => '',
            'vorname'      => '',
            'anrede'       => '',
            'kategorie'    => '',
            'email'        => '',
        ];

        foreach ($headers as $h) {
            $lower = mb_strtolower(trim($h));
            if (str_contains($lower, 'adress') || preg_match('/\bnr\b/', $lower) || $lower === 'id') {
                if ($mapping['mitglieds_id'] === '') {
                    $mapping['mitglieds_id'] = $h;
                }
            } elseif (str_contains($lower, 'nachname') || str_contains($lower, 'firma')) {
                if ($mapping['nachname'] === '') {
                    $mapping['nachname'] = $h;
                }
            } elseif (str_contains($lower, 'vorname')) {
                if ($mapping['vorname'] === '') {
                    $mapping['vorname'] = $h;
                }
            } elseif (str_contains($lower, 'anrede')) {
                if ($mapping['anrede'] === '') {
                    $mapping['anrede'] = $h;
                }
            } elseif (str_contains($lower, 'kategorie') || str_contains($lower, 'gruppe')) {
                if ($mapping['kategorie'] === '') {
                    $mapping['kategorie'] = $h;
                }
            } elseif (str_contains($lower, 'mail')) {
                if ($mapping['email'] === '') {
                    $mapping['email'] = $h;
                }
            }
        }

        return $mapping;
    }

    public function getParsedPreview(string $filePath, int $limit = 5): array
    {
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            return [];
        }
        $this->skipBom($handle);
        $firstLine = fgets($handle);
        $sep = $this->detectSeparator($firstLine);
        fclose($handle);

        $handle = fopen($filePath, 'r');
        $this->skipBom($handle);
        $headers = array_map('trim', fgetcsv($handle, 0, $sep) ?: []);
        $rows = [];
        $count = 0;
        while ($count < $limit && ($line = fgetcsv($handle, 0, $sep)) !== false) {
            $row = [];
            foreach ($headers as $i => $h) {
                $row[$h] = isset($line[$i]) ? trim($line[$i]) : '';
            }
            $rows[] = $row;
            $count++;
        }
        fclose($handle);

        return ['headers' => $headers, 'rows' => $rows];
    }

    // ----------------------------------------------------------------
    // Import-Hauptmethode
    // ----------------------------------------------------------------

    public function import(string $filePath, array $colMap): array
    {
        $rows = $this->parseCsv($filePath, $colMap);
        $importedNrs = [];

        foreach ($rows as $row) {
            $nr = trim($row['mitglieds_id']);
            if ($nr !== '') {
                $importedNrs[] = $nr;
            }
            $this->processRow($row);
        }

        $this->deactivateMissing($importedNrs);

        return [
            'new'       => $this->newUsers,
            'updated'   => $this->updatedUsers,
            'unchanged' => $this->unchangedUsers,
            'removed'   => $this->removedUsers,
            'passwords' => $this->passwordList,
        ];
    }

    // ----------------------------------------------------------------
    // Einzelnen CSV-Datensatz verarbeiten
    // ----------------------------------------------------------------

    private function processRow(array $row): void
    {
        $memberNr  = trim($row['mitglieds_id']);
        $firstname = trim($row['vorname']);
        $lastname  = trim($row['nachname']);
        $anrede    = trim($row['anrede']);
        $category  = trim($row['kategorie']);
        $csvEmail  = trim($row['email']);

        if ($firstname === '' && $lastname === '') {
            if ($memberNr !== '') {
                $this->deactivateByMemberNr($memberNr);
            }
            return;
        }

        $targetGroupId = $this->mapGroup($category);

        $existing = rex_sql::factory()->getArray(
            'SELECT id, email, login, password, ycom_groups, firstname, name, anrede, Mitglieds_Nummer, mitglied_nr
             FROM rex_ycom_user WHERE Mitglieds_Nummer = ? LIMIT 1',
            [$memberNr]
        );

        if (!empty($existing)) {
            $this->updateUser($existing[0], $firstname, $lastname, $anrede, $csvEmail, $targetGroupId, $memberNr, $category);
        } else {
            $this->createUser($firstname, $lastname, $anrede, $csvEmail, $targetGroupId, $memberNr, $category);
        }
    }

    private function updateUser(array $u, string $firstname, string $lastname, string $anrede, string $csvEmail, ?int $targetGroupId, string $memberNr, string $category): void
    {
        $userId    = (int)$u['id'];
        $dbEmail   = (string)$u['email'];
        $dbGroups  = (string)$u['ycom_groups'];

        // Gruppen: Zielgruppe + Vorstand erhalten
        $currentGroups = array_filter(array_map('intval', explode(',', $dbGroups)));
        $newGroups = [];
        if ($targetGroupId !== null) {
            $newGroups[] = $targetGroupId;
        }
        if (in_array(self::VORSTAND_GROUP_ID, $currentGroups, true)) {
            $newGroups[] = self::VORSTAND_GROUP_ID;
        }
        $newGroups = array_unique($newGroups);
        sort($newGroups);
        $newGroupsStr = implode(',', $newGroups);

        // E-Mail: CSV-E-Mail übernehmen wenn vorhanden, sonst bestehende behalten
        $newEmail = !empty($csvEmail) ? $csvEmail : $dbEmail;

        $dbMitgliedNr  = (int)$u['mitglied_nr'];
        $newMitgliedNr = is_numeric($memberNr) ? (int)$memberNr : 0;

        $nameChanged      = ((string)$u['firstname'] !== $firstname || (string)$u['name'] !== $lastname);
        $emailChanged     = ($dbEmail !== $newEmail);
        $groupChanged     = ($dbGroups !== $newGroupsStr);
        $anredeChanged    = ($anrede !== '' && (string)$u['anrede'] !== $anrede);
        $mitgliedNrChanged = ($dbMitgliedNr !== $newMitgliedNr);

        if (!$nameChanged && !$emailChanged && !$groupChanged && !$anredeChanged && !$mitgliedNrChanged) {
            $this->unchangedUsers[] = $this->buildEntry($memberNr, $firstname, $lastname, $category, $dbEmail);
            return;
        }

        $update = rex_sql::factory();
        $update->setTable('rex_ycom_user');
        $update->setValue('firstname', $firstname);
        $update->setValue('name', $lastname);
        $update->setValue('email', $newEmail);
        $update->setValue('login', $newEmail);
        $update->setValue('ycom_groups', $newGroupsStr);
        $update->setValue('status', '1');
        $update->setValue('mitglied_nr', $newMitgliedNr);
        if ($anrede !== '') {
            $update->setValue('anrede', $anrede);
        }
        $update->setWhere(['id' => $userId]);
        $update->update();

        $this->updatedUsers[] = $this->buildEntry($memberNr, $firstname, $lastname, $category, $newEmail);
    }

    private function createUser(string $firstname, string $lastname, string $anrede, string $csvEmail, ?int $targetGroupId, string $memberNr, string $category): void
    {
        $plain  = $this->generatePassword();
        $hashed = rex_login::passwordHash($plain);

        $email = !empty($csvEmail)
            ? $csvEmail
            : $this->slugify($firstname) . '.' . $this->slugify($lastname) . '.fahrtenbuch' . self::DUMMY_DOMAIN;

        $groups    = $targetGroupId !== null ? [$targetGroupId] : [];
        $groupsStr = implode(',', $groups);
        $now       = date('Y-m-d H:i:s');

        $sql = rex_sql::factory();
        $sql->setTable('rex_ycom_user');
        $sql->setValue('login', $email);
        $sql->setValue('email', $email);
        $sql->setValue('password', $hashed);
        $sql->setValue('firstname', $firstname);
        $sql->setValue('name', $lastname);
        $sql->setValue('anrede', $anrede);
        $sql->setValue('Mitglieds_Nummer', $memberNr);
        $sql->setValue('mitglied_nr', is_numeric($memberNr) ? (int)$memberNr : 0);
        $sql->setValue('ycom_groups', $groupsStr);
        $sql->setValue('status', '1');
        $sql->setValue('activation_key', '');
        $sql->setValue('Initial_Passwort', $plain);
        $sql->setValue('termsofuse_accepted', 1);
        $sql->setValue('termofuse_accepted', 1);
        $sql->setValue('new_password_required', 0);
        $sql->setValue('last_action_time', $now);
        $sql->setValue('last_login_time', $now);
        $sql->setValue('termination_time', $now);
        $sql->insert();

        $entry = $this->buildEntry($memberNr, $firstname, $lastname, $category, $email);
        $this->newUsers[] = $entry;
        if (empty($csvEmail)) {
            $this->passwordList[] = array_merge($entry, ['passwort' => $plain]);
        }
    }

    // ----------------------------------------------------------------
    // Nicht mehr enthaltene Nutzer deaktivieren
    // ----------------------------------------------------------------

    private function deactivateByMemberNr(string $memberNr): void
    {
        $rows = rex_sql::factory()->getArray(
            'SELECT id, firstname, name, ycom_groups FROM rex_ycom_user WHERE Mitglieds_Nummer = ? LIMIT 1',
            [$memberNr]
        );
        if (empty($rows)) {
            return;
        }
        $u         = $rows[0];
        $groups    = array_filter(array_map('intval', explode(',', (string)$u['ycom_groups'])));
        if (in_array(self::VORSTAND_GROUP_ID, $groups, true)) {
            return;
        }
        $firstname     = (string)$u['firstname'];
        $lastname      = (string)$u['name'];
        $inactiveEmail = 'inaktiv.' . $this->slugify($firstname) . '.' . $this->slugify($lastname) . '.fahrtenbuch' . self::DUMMY_DOMAIN;

        $sql = rex_sql::factory();
        $sql->setTable('rex_ycom_user');
        $sql->setValue('status', '-1');
        $sql->setValue('email', $inactiveEmail);
        $sql->setValue('login', $inactiveEmail);
        $sql->setValue('ycom_groups', '');
        $sql->setWhere(['id' => (int)$u['id']]);
        $sql->update();

        $this->removedUsers[] = $this->buildEntry($memberNr, $firstname, $lastname, '', $inactiveEmail);
    }

    private function deactivateMissing(array $importedNrs): void
    {
        if (empty($importedNrs)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($importedNrs), '?'));
        $existing = rex_sql::factory()->getArray(
            "SELECT id, firstname, name, email, ycom_groups
             FROM rex_ycom_user
             WHERE status != '-1'
               AND (Mitglieds_Nummer = '' OR Mitglieds_Nummer NOT IN ($placeholders))",
            $importedNrs
        );

        foreach ($existing as $u) {
            $groups = array_filter(array_map('intval', explode(',', (string)$u['ycom_groups'])));
            if (in_array(self::VORSTAND_GROUP_ID, $groups, true)) {
                continue;
            }

            $firstname     = (string)$u['firstname'];
            $lastname      = (string)$u['name'];
            $inactiveEmail = 'dummy.inaktiv.' . $this->slugify($firstname) . '.' . $this->slugify($lastname) . self::DUMMY_DOMAIN;

            $update = rex_sql::factory();
            $update->setTable('rex_ycom_user');
            $update->setValue('status', '-1');
            $update->setValue('email', $inactiveEmail);
            $update->setValue('login', $inactiveEmail);
            $update->setValue('ycom_groups', '');
            $update->setWhere(['id' => (int)$u['id']]);
            $update->update();

            $this->removedUsers[] = $this->buildEntry('', $firstname, $lastname, '', $inactiveEmail);
        }
    }

    // ----------------------------------------------------------------
    // SQL-Backup vor dem Import
    // ----------------------------------------------------------------

    public function createBackup(): string
    {
        $filename = 'backup_ycom_user_' . date('Y-m-d_H-i-s') . '.sql';
        $filepath = rex_path::addonData('member_import') . '/' . $filename;

        $createRow = rex_sql::factory()->getArray('SHOW CREATE TABLE `rex_ycom_user`');
        $createStmt = $createRow[0]['Create Table'] ?? '';

        $rows = rex_sql::factory()->getArray('SELECT * FROM `rex_ycom_user`');

        $sql  = '-- Backup rex_ycom_user: ' . date('Y-m-d H:i:s') . "\n";
        $sql .= "-- Erstellt von member_import vor dem Import\n\n";
        $sql .= "SET NAMES utf8mb4;\n";
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        if ($createStmt) {
            $sql .= "DROP TABLE IF EXISTS `rex_ycom_user`;\n";
            $sql .= $createStmt . ";\n\n";
        }

        if (!empty($rows)) {
            $columns = '`' . implode('`, `', array_keys($rows[0])) . '`';
            foreach ($rows as $row) {
                $values = array_map(static function ($v) {
                    if ($v === null) {
                        return 'NULL';
                    }
                    return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], (string)$v) . "'";
                }, array_values($row));
                $sql .= "INSERT INTO `rex_ycom_user` ($columns) VALUES (" . implode(', ', $values) . ");\n";
            }
            $sql .= "\n";
        }

        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        file_put_contents($filepath, $sql);

        $this->cleanupOldBackups(10);

        return $filename;
    }

    private function cleanupOldBackups(int $keep): void
    {
        $files = glob(rex_path::addonData('member_import') . '/backup_ycom_user_*.sql');
        if (!$files || count($files) <= $keep) {
            return;
        }
        usort($files, static fn($a, $b) => filemtime($a) <=> filemtime($b));
        foreach (array_slice($files, 0, count($files) - $keep) as $file) {
            @unlink($file);
        }
    }

    // ----------------------------------------------------------------
    // Protokoll speichern
    // ----------------------------------------------------------------

    public function saveLog(int $adminId, string $adminName, array $result): void
    {
        $detail = [
            'new'       => $result['new'],
            'updated'   => $result['updated'],
            'unchanged' => $result['unchanged'],
            'removed'   => $result['removed'],
        ];

        $sql = rex_sql::factory();
        $sql->setTable('rex_import_log');
        $sql->setValue('import_date', date('Y-m-d H:i:s'));
        $sql->setValue('admin_user_id', $adminId);
        $sql->setValue('admin_username', $adminName);
        $sql->setValue('new_count', count($result['new']));
        $sql->setValue('updated_count', count($result['updated']));
        $sql->setValue('unchanged_count', count($result['unchanged']));
        $sql->setValue('removed_count', count($result['removed']));
        $sql->setValue('detail_json', json_encode($detail, JSON_UNESCAPED_UNICODE));
        $sql->insert();
    }

    // ----------------------------------------------------------------
    // Admin-E-Mail mit generierten Passwörtern
    // ----------------------------------------------------------------

    public function sendPasswordEmail(string $adminEmail, string $adminName, array $passwordList): void
    {
        if (empty($passwordList)) {
            return;
        }

        $rows = '';
        foreach ($passwordList as $u) {
            $rows .= '<tr>'
                . '<td style="padding:4px 8px;">' . htmlspecialchars((string)$u['mitglieds_id']) . '</td>'
                . '<td style="padding:4px 8px;">' . htmlspecialchars($u['vorname']) . '</td>'
                . '<td style="padding:4px 8px;">' . htmlspecialchars($u['nachname']) . '</td>'
                . '<td style="padding:4px 8px;">' . htmlspecialchars($u['gruppe']) . '</td>'
                . '<td style="padding:4px 8px;">' . htmlspecialchars($u['email']) . '</td>'
                . '<td style="padding:4px 8px;font-family:monospace;"><strong>' . htmlspecialchars($u['passwort']) . '</strong></td>'
                . '</tr>';
        }

        $body = '
            <p>Hallo ' . htmlspecialchars($adminName) . ',</p>
            <p>der Mitglieder-Import wurde soeben durchgeführt. Folgende ' . count($passwordList) . ' Mitglieder haben neu generierte Passwörter erhalten:</p>
            <table border="1" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:13px;margin:16px 0;">
                <thead>
                    <tr style="background:#f0f0f0;">
                        <th style="padding:6px 8px;">Mitglieds-ID</th>
                        <th style="padding:6px 8px;">Vorname</th>
                        <th style="padding:6px 8px;">Nachname</th>
                        <th style="padding:6px 8px;">Gruppe</th>
                        <th style="padding:6px 8px;">E-Mail / Login</th>
                        <th style="padding:6px 8px;">Passwort</th>
                    </tr>
                </thead>
                <tbody>' . $rows . '</tbody>
            </table>
            <p style="font-size:12px;color:#666;margin-top:20px;">
                Mein Verein e.V. | <a href="https://paddel-freude.de">paddel-freude.de</a>
            </p>';

        try {
            $mail = new rex_mailer();
            $mail->addAddress($adminEmail);
            $mail->Subject = 'Mitglieder-Import: Generierte Passwörter – Mein Verein';
            $mail->isHTML(true);
            $mail->Body    = $body;
            $mail->AltBody = 'Bitte die E-Mail als HTML ansehen, um die Passwortliste zu sehen.';
            $mail->send();
        } catch (Exception $e) {
            rex_logger::logError(E_ERROR, 'Import-E-Mail fehlgeschlagen: ' . $e->getMessage(), __FILE__, __LINE__);
        }
    }

    // ----------------------------------------------------------------
    // Hilfsmethoden
    // ----------------------------------------------------------------

    private function parseCsv(string $filePath, array $colMap): array
    {
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            throw new RuntimeException('CSV-Datei konnte nicht geöffnet werden.');
        }

        $this->skipBom($handle);
        $firstLine = fgets($handle);
        $sep = $this->detectSeparator($firstLine);

        fclose($handle);
        $handle = fopen($filePath, 'r');
        $this->skipBom($handle);

        $headers = array_map('trim', fgetcsv($handle, 0, $sep) ?: []);
        $rows    = [];

        while (($line = fgetcsv($handle, 0, $sep)) !== false) {
            $raw = [];
            foreach ($headers as $i => $h) {
                $raw[$h] = isset($line[$i]) ? trim($line[$i]) : '';
            }

            $rows[] = [
                'mitglieds_id' => $colMap['mitglieds_id'] !== '' ? ($raw[$colMap['mitglieds_id']] ?? '') : '',
                'nachname'     => $colMap['nachname']     !== '' ? ($raw[$colMap['nachname']]     ?? '') : '',
                'vorname'      => $colMap['vorname']      !== '' ? ($raw[$colMap['vorname']]      ?? '') : '',
                'anrede'       => $colMap['anrede']       !== '' ? ($raw[$colMap['anrede']]       ?? '') : '',
                'kategorie'    => $colMap['kategorie']    !== '' ? ($raw[$colMap['kategorie']]    ?? '') : '',
                'email'        => $colMap['email']        !== '' ? ($raw[$colMap['email']]        ?? '') : '',
            ];
        }

        fclose($handle);
        return $rows;
    }

    private function skipBom($handle): void
    {
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }
    }

    private function detectSeparator(string $line): string
    {
        return substr_count($line, ';') >= substr_count($line, ',') ? ';' : ',';
    }

    private function mapGroup(string $category): ?int
    {
        $key = mb_strtolower(trim($category));
        return $this->groupMapping[$key] ?? null;
    }

    private function generatePassword(): string
    {
        $sets = [
            'ABCDEFGHIJKLMNOPQRSTUVWXYZ',
            'abcdefghijklmnopqrstuvwxyz',
            '0123456789',
            '!@#$%^&*()_+-=[]{}|;:,.<>?',
        ];
        $password = '';
        foreach ($sets as $set) {
            $password .= $set[random_int(0, strlen($set) - 1)];
        }
        $all = implode('', $sets);
        for ($i = 4; $i < 10; $i++) {
            $password .= $all[random_int(0, strlen($all) - 1)];
        }
        return str_shuffle($password);
    }

    private function slugify(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = str_replace(['ä', 'ö', 'ü', 'ß', 'Ä', 'Ö', 'Ü'], ['ae', 'oe', 'ue', 'ss', 'ae', 'oe', 'ue'], $text);
        $text = preg_replace('/[^a-z0-9]+/', '.', $text);
        return trim($text, '.');
    }

    private function buildEntry(string $memberNr, string $firstname, string $lastname, string $category, string $email): array
    {
        return [
            'mitglieds_id' => $memberNr,
            'vorname'      => $firstname,
            'nachname'     => $lastname,
            'gruppe'       => $category,
            'email'        => $email,
        ];
    }
}
