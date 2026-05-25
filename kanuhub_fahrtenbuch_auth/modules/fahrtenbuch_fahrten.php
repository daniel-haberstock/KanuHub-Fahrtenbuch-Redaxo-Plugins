<div class="REX_VALUE[19] REX_VALUE[20]">
    <section class="section front-eventsx REX_VALUE[18]">
        <div class="container">
<?php
/**
 * Fahrtenbuch – Persönliches Fahrtenbuch (neues System)
 *
 * Zeigt dem eingeloggten Mitglied alle eigenen Fahrten,
 * filterbar nach Paddeljahr (01.10. - 30.09.).
 *
 * Datenschutz: hide_statistics=1 → kein Zugriff
 */

require_once rex_path::base('addons/kanuhub_fahrtenbuch_auth/lib/fahrtenbuch_db.php');

$ycom_user = rex_ycom_auth::getUser();

if (!$ycom_user) {
    echo '<p>Bitte melde dich an, um dein Fahrtenbuch zu sehen.</p>';
    echo '</div></section></div>';
    return;
}

$mitgliedsNr = trim($ycom_user->getValue('mitglied_nr'));

if (empty($mitgliedsNr)) {
    echo '<h2>Daten nicht verfügbar</h2>';
    echo '<p>Bitte wende dich an den Boots- oder Wanderwart, damit deine Mitgliedsnummer hinterlegt wird.</p>';
    echo '</div></section></div>';
    return;
}

try {
    $pdo = FahrtenbuchDB::getConnection();

    // Mitglied laden + Datenschutz prüfen
    $stmtMember = $pdo->prepare("SELECT id, first_name, last_name, hide_statistics FROM members WHERE membership_no = ? LIMIT 1");
    $stmtMember->execute([$mitgliedsNr]);
    $member = $stmtMember->fetch();

    if (!$member) {
        echo '<h2>Daten nicht verfügbar</h2>';
        echo '<p>Deine Mitgliedsnummer ist im neuen Fahrtenbuch noch nicht hinterlegt.</p>';
        echo '</div></section></div>';
        return;
    }

    if ((int)$member['hide_statistics'] === 1) {
        echo '<h2>Fahrtenbuch deaktiviert</h2>';
        echo '<p><i class="fa fa-info-circle"></i> Du hast die Statistik in deinen <a href="/mitglieder-bereich/einstellungen/">Einstellungen</a> deaktiviert.</p>';
        echo '</div></section></div>';
        return;
    }

    $memberId = (int)$member['id'];

    // ----------------------------------------------------------------
    // Saison-Auswahl via GET-Parameter
    // ----------------------------------------------------------------
    $now          = new DateTime();
    $currentMonth = (int)$now->format('m');
    $currentYear  = (int)$now->format('Y');
    if ($currentMonth >= 10) {
        $defaultSaison = $currentYear . '-' . ($currentYear + 1);
    } else {
        $defaultSaison = ($currentYear - 1) . '-' . $currentYear;
    }

    $selectedSaison = rex_request('saison', 'string', $defaultSaison);

    // Alle verfügbaren Saisonen des Mitglieds ermitteln
    $stmtSaisonen = $pdo->prepare("
        SELECT DISTINCT
            CONCAT(
                YEAR(DATE_SUB(t.start_date, INTERVAL IF(MONTH(t.start_date) >= 10, 0, 1) YEAR)),
                '-',
                YEAR(DATE_SUB(t.start_date, INTERVAL IF(MONTH(t.start_date) >= 10, 0, 1) YEAR)) + 1
            ) AS saison
        FROM trips t
        JOIN trip_crew tc ON t.id = tc.trip_id
        WHERE tc.member_id = ?
          AND t.is_completed = 1
        ORDER BY saison DESC
    ");
    $stmtSaisonen->execute([$memberId]);
    $alleSaisonen = $stmtSaisonen->fetchAll(PDO::FETCH_COLUMN);

    // Saison-Datumsbereich berechnen
    if (preg_match('/^(\d{4})-(\d{4})$/', $selectedSaison, $m)) {
        $saisonStart = $m[1] . '-10-01';
        $saisonEnd   = $m[2] . '-09-30';
    } else {
        // Fallback auf aktuelle Saison
        $selectedSaison = $defaultSaison;
        if ($currentMonth >= 10) {
            $saisonStart = $currentYear . '-10-01';
            $saisonEnd   = ($currentYear + 1) . '-09-30';
        } else {
            $saisonStart = ($currentYear - 1) . '-10-01';
            $saisonEnd   = $currentYear . '-09-30';
        }
    }

    // ----------------------------------------------------------------
    // Fahrten der ausgewählten Saison laden
    // ----------------------------------------------------------------
    $stmtFahrten = $pdo->prepare("
        SELECT
            t.id,
            DATE_FORMAT(t.start_date, '%d.%m.%Y') AS datum,
            t.start_time,
            t.end_time,
            t.boat_name,
            b.boat_name AS boot_offiziell,
            t.route_custom AS strecke,
            r.start_point,
            r.end_point,
            t.distance,
            t.session_type,
            t.comments,
            GROUP_CONCAT(
                CASE
                    WHEN tc2.member_id IS NOT NULL THEN CONCAT(m2.first_name, ' ', m2.last_name)
                    ELSE tc2.member_name
                END
                ORDER BY tc2.seat_position SEPARATOR ', '
            ) AS besatzung
        FROM trips t
        JOIN trip_crew tc ON t.id = tc.trip_id AND tc.member_id = ?
        LEFT JOIN boats b ON t.boat_id = b.id
        LEFT JOIN routes r ON t.route_id = r.id
        LEFT JOIN trip_crew tc2 ON t.id = tc2.trip_id
        LEFT JOIN members m2 ON tc2.member_id = m2.id
        WHERE t.is_completed = 1
          AND t.start_date BETWEEN ? AND ?
        GROUP BY t.id
        ORDER BY t.start_date DESC, t.start_time DESC
    ");
    $stmtFahrten->execute([$memberId, $saisonStart, $saisonEnd]);
    $fahrten = $stmtFahrten->fetchAll();

    // Saison-Summen
    $totalKm     = array_sum(array_column($fahrten, 'distance'));
    $totalFahrten = count($fahrten);

    // ----------------------------------------------------------------
    // HTML AUSGABE
    // ----------------------------------------------------------------
    echo '<h2>Mein Fahrtenbuch</h2>';

    // Saison-Dropdown
    echo '<form method="get" style="margin-bottom:15px;">';
    echo '<label for="saison"><strong>Saison:</strong></label> ';
    echo '<select name="saison" id="saison" onchange="this.form.submit()" class="form-control" style="display:inline-block;width:auto;">';
    foreach ($alleSaisonen as $s) {
        $selected = ($s === $selectedSaison) ? ' selected' : '';
        echo '<option value="' . htmlspecialchars($s) . '"' . $selected . '>' . htmlspecialchars($s) . '</option>';
    }
    echo '</select></form>';

    // Zusammenfassung
    echo '<div style="margin-bottom:15px;padding:10px;background:#f0f8ff;border-radius:4px;">';
    echo '<strong>' . $totalFahrten . ' Fahrten</strong> | ';
    echo '<strong>' . number_format($totalKm, 1, ',', '.') . ' km</strong>';
    if ($totalFahrten > 0) {
        echo ' | Ø ' . number_format($totalKm / $totalFahrten, 1, ',', '.') . ' km/Fahrt';
    }
    echo '</div>';

    if (empty($fahrten)) {
        echo '<p>Keine Fahrten in der Saison ' . htmlspecialchars($selectedSaison) . ' gefunden.</p>';
    } else {
        echo '<table class="table table-striped">';
        echo '<thead><tr>';
        echo '<th>Datum</th>';
        echo '<th>Boot</th>';
        echo '<th>Besatzung</th>';
        echo '<th>Start / Ende</th>';
        echo '<th>Ziel</th>';
        echo '<th>km</th>';
        echo '</tr></thead>';
        echo '<tbody>';

        foreach ($fahrten as $fahrt) {
            // Bootname: bevorzuge offiziellen Namen, sonst Freitext
            $boot = $fahrt['boot_offiziell'] ?? $fahrt['boat_name'] ?? '–';

            // Strecke: bevorzuge route_custom, sonst start→end aus routes
            $strecke = $fahrt['strecke'];
            if (empty($strecke) && !empty($fahrt['start_point'])) {
                $strecke = $fahrt['start_point'] . ' → ' . $fahrt['end_point'];
            }
            $strecke = $strecke ?: '–';

            $startTime = $fahrt['start_time'] ? substr($fahrt['start_time'], 0, 5) : '–';
            $endTime   = $fahrt['end_time']   ? substr($fahrt['end_time'],   0, 5) : '–';

            echo '<tr>';
            echo '<td>' . htmlspecialchars($fahrt['datum']) . '</td>';
            echo '<td>' . htmlspecialchars($boot) . '</td>';
            echo '<td>' . htmlspecialchars($fahrt['besatzung'] ?? '–') . '</td>';
            echo '<td>' . $startTime . '<br>' . $endTime . '</td>';
            echo '<td>' . htmlspecialchars($strecke) . '</td>';
            echo '<td>' . ($fahrt['distance'] ? number_format((float)$fahrt['distance'], 0, ',', '.') . ' km' : '–') . '</td>';
            echo '</tr>';

            if (!empty($fahrt['comments'])) {
                echo '<tr style="background:#fffef0;font-size:12px;">';
                echo '<td colspan="6" style="padding-left:20px;color:#666;"><i class="fa fa-comment"></i> ' . htmlspecialchars($fahrt['comments']) . '</td>';
                echo '</tr>';
            }
        }

        echo '</tbody></table>';
    }

} catch (Exception $e) {
    echo '<p class="text-danger">Fehler beim Laden des Fahrtenbuchs: ' . htmlspecialchars($e->getMessage()) . '</p>';
}
?>
        </div>
    </section>
</div>
