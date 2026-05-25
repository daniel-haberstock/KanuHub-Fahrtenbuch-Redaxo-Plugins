<div class="REX_VALUE[19] REX_VALUE[20]">
    <section class="section front-eventsx REX_VALUE[18]">
        <div class="container">
<?php
/**
 * Fahrtenbuch – Persönliche Statistik (neues Fahrtenbuch)
 *
 * Zeigt dem eingeloggten Mitglied:
 *  - Vereinsstatistik (via API → api/statistics/club.php)
 *  - Persönliche Jahresstatistik (direkte DB-Abfrage, da memberId benötigt)
 *  - Badges & Errungenschaften (via API → api/badges/get-by-membership.php)
 *
 * API-Architektur:
 *  Badge-Logik und Vereinsstatistik-Logik liegen ausschließlich im Fahrtenbuch.
 *  REDAXO ruft nur die API auf und zeigt das Ergebnis an.
 *  → Bei Badge-Änderungen (neue Badges, geänderte Bedingungen) reicht es,
 *    BadgeChecker.php und BadgeRenderer.php im Fahrtenbuch anzupassen.
 *    Dieses REDAXO-Modul muss NICHT geändert werden.
 *
 * Datenschutz: hide_statistics=1 → in Ranglisten als "Versteckter Paddler"
 */

// ── Konfiguration ──────────────────────────────────────────────────────────
// URL und Token des Fahrtenbuchs (server-to-server, nicht öffentlich).
// Vor Inbetriebnahme die echten Werte hier eintragen — oder besser per
// rex_config / Umgebungsvariable laden.
define('FAHRTENBUCH_BASE_URL',    'https://fahrtenbuch.kanuhub.de');
define('FAHRTENBUCH_API_TOKEN',   'CHANGE_ME_TOKEN');
define('FAHRTENBUCH_API_TIMEOUT', 5); // Sekunden

require_once rex_path::base('addons/kanuhub_fahrtenbuch_auth/lib/fahrtenbuch_db.php');

// ── Hilfsfunktion: Fahrtenbuch-API aufrufen (cURL, mit file_get_contents Fallback) ──
function fbk_api(string $path, array $params = []): ?array
{
    $params['token'] = FAHRTENBUCH_API_TOKEN;
    $url  = FAHRTENBUCH_BASE_URL . $path . '?' . http_build_query($params);
    $json = false;

    // cURL bevorzugen (zuverlässiger auf Shared Hosting als file_get_contents)
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => FAHRTENBUCH_API_TIMEOUT,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT      => 'REDAXO-FBK/1.0',
        ]);
        $json = curl_exec($ch);
        if (curl_errno($ch)) { $json = false; }
        curl_close($ch);
    }

    // Fallback: file_get_contents (nur wenn cURL nicht verfügbar)
    if ($json === false && ini_get('allow_url_fopen')) {
        $ctx  = stream_context_create(['http' => ['timeout' => FAHRTENBUCH_API_TIMEOUT, 'ignore_errors' => true]]);
        $json = @file_get_contents($url, false, $ctx);
    }

    if ($json === false || $json === '') return null;
    $data = json_decode($json, true);
    return (is_array($data) && ($data['success'] ?? false)) ? $data : null;
}

// ── Auth & Mitglied laden ──────────────────────────────────────────────────
$ycom_user = rex_ycom_auth::getUser();

if (!$ycom_user) {
    echo '<p>Bitte melde dich an, um deine Statistik zu sehen.</p>';
    echo '</div></section></div>';
    return;
}

$mitgliedsNr   = trim($ycom_user->getValue('mitglied_nr'));

if (empty($mitgliedsNr)) {
    echo '<h2>Daten nicht verfügbar</h2>';
    echo '<p>Mit deiner Mitgliedsnummer sind keine Fahrten verfügbar.</p>';
    echo '<p>Bitte wende dich an den Boots- oder Wanderwart, damit deine Mitgliedsnummer hinterlegt wird.</p>';
    echo '</div></section></div>';
    return;
}

try {
    $pdo = FahrtenbuchDB::getConnection();

    // Mitglied laden (hide_statistics, id)
    $stmtMember = $pdo->prepare("
        SELECT id, first_name, last_name,
               hide_statistics, hide_statistics_locked, hide_statistics_returned_visible
        FROM members WHERE membership_no = ? LIMIT 1
    ");
    $stmtMember->execute([$mitgliedsNr]);
    $member = $stmtMember->fetch();

    if (!$member) {
        echo '<h2>Daten nicht verfügbar</h2>';
        echo '<p>Deine Mitgliedsnummer ist im neuen Fahrtenbuch noch nicht hinterlegt.</p>';
        echo '</div></section></div>';
        return;
    }

    $hideStatistics = $member['hide_statistics'];
    $hideLocked     = (int)($member['hide_statistics_locked']           ?? 0);
    $hideReturned   = (int)($member['hide_statistics_returned_visible'] ?? 0);
    $memberId       = (int)$member['id'];
    $memberName     = $member['first_name'] . ' ' . $member['last_name'];

    // ── Sichtbarkeits-Box ──────────────────────────────────────────
    echo '<div class="well" style="padding:10px 15px;margin-bottom:15px;background:#f8f9fa;border:1px solid #dee2e6;border-radius:4px;">';
    if ($hideLocked) {
        echo '<i class="fa fa-lock text-danger"></i> <strong>Dauerhaft unsichtbar.</strong> Eine Änderung ist nur noch über die Vorstandschaft möglich.';
    } elseif ((int)$hideStatistics === 1) {
        echo '<i class="fa fa-eye-slash text-muted"></i> Du bist <strong>unsichtbar</strong> in der Statistik. ';
        echo $hideReturned
            ? '<span class="text-danger"><i class="fa fa-exclamation-triangle"></i> Deinen freien Rückwechsel hast du bereits genutzt.</span>'
            : 'Du kannst dich einmalig über die <a href="/mitglieder-bereich/einstellungen/">Einstellungen</a> wieder sichtbar machen.';
    } else {
        echo '<i class="fa fa-eye text-success"></i> Du bist <strong>sichtbar</strong> in der Statistik. ';
        if ($hideReturned) {
            echo '<span class="text-danger"><i class="fa fa-exclamation-triangle"></i> <strong>Letzte Warnung:</strong> Erneutes Ausblenden ist dauerhaft!</span>';
        }
        echo ' <a href="/mitglieder-bereich/einstellungen/">Einstellungen ändern</a>';
    }
    echo '</div>';

    // ── Jahresstatistik (direkte DB) ───────────────────────────────
    $stmtJahre = $pdo->prepare("
        SELECT
            CONCAT(
                YEAR(DATE_SUB(t.start_date, INTERVAL IF(MONTH(t.start_date) >= 10, 0, 1) YEAR)),
                '-',
                YEAR(DATE_SUB(t.start_date, INTERVAL IF(MONTH(t.start_date) >= 10, 0, 1) YEAR)) + 1
            ) AS saison,
            COUNT(DISTINCT t.id)         AS fahrten,
            COALESCE(SUM(t.distance), 0) AS km,
            COALESCE(AVG(t.distance), 0) AS avg_km
        FROM trips t
        JOIN trip_crew tc ON t.id = tc.trip_id
        WHERE tc.member_id = ?
          AND t.is_completed = 1
        GROUP BY saison
        ORDER BY saison DESC
    ");
    $stmtJahre->execute([$memberId]);
    $jahresDaten = $stmtJahre->fetchAll();

    if (empty($jahresDaten)) {
        echo '<h2>Noch keine Fahrten vorhanden</h2>';
        echo '<p>Für deine Mitgliedsnummer sind noch keine Fahrten eingetragen.</p>';
        echo '</div></section></div>';
        return;
    }

    // Aktuelle Saison & Rekord berechnen
    $now          = new DateTime();
    $currentMonth = (int)$now->format('m');
    $currentYear  = (int)$now->format('Y');
    $currentSaison = $currentMonth >= 10
        ? $currentYear . '-' . ($currentYear + 1)
        : ($currentYear - 1) . '-' . $currentYear;

    $saisonStart = $currentMonth >= 10
        ? $currentYear . '-10-01'
        : ($currentYear - 1) . '-10-01';
    $saisonEnd = $currentMonth >= 10
        ? ($currentYear + 1) . '-09-30'
        : $currentYear . '-09-30';

    $maxKm = 0; $rekordSaison = ''; $currentKm = 0;
    foreach ($jahresDaten as $jahr) {
        $km = (float)$jahr['km'];
        if ($km > $maxKm) { $maxKm = $km; $rekordSaison = $jahr['saison']; }
        if ($jahr['saison'] === $currentSaison) $currentKm = $km;
    }
    $kmBisRekord = $maxKm - $currentKm;

    // Rangliste (für Rang des Mitglieds)
    $stmtRang = $pdo->prepare("
        SELECT m.id,
               CASE WHEN m.hide_statistics = 1 THEN 'Versteckter Paddler'
                    ELSE CONCAT(m.first_name, ' ', m.last_name) END AS name,
               m.hide_statistics,
               COALESCE(SUM(t.distance), 0) AS km
        FROM members m
        JOIN trip_crew tc ON m.id = tc.member_id
        JOIN trips t ON tc.trip_id = t.id
        WHERE t.is_completed = 1 AND t.start_date BETWEEN ? AND ?
        GROUP BY m.id
        ORDER BY km DESC
    ");
    $stmtRang->execute([$saisonStart, $saisonEnd]);
    $rangliste = $stmtRang->fetchAll();

    $meinRang = null;
    foreach ($rangliste as $idx => $eintrag) {
        if ((int)$eintrag['id'] === $memberId) { $meinRang = $idx + 1; break; }
    }

    // ──────────────────────────────────────────────────────────────
    // API-Aufrufe (parallel gestartet, Ergebnis erst bei Ausgabe verwendet)
    // ──────────────────────────────────────────────────────────────

    // Vereinsstatistik via API
    $clubData  = fbk_api('/api/statistics/club.php');

    // Badges via API (membership_no übergeben, API löst intern auf member_id auf)
    $badgeData = fbk_api('/api/badges/get-by-membership.php', [
        'membership_no' => $mitgliedsNr,
    ]);

    // ── HTML AUSGABE ───────────────────────────────────────────────

    // ── VEREINSSTATISTIK (API) ─────────────────────────────────────
    echo '<div class="well" style="background:#e8f5e9;border:1px solid #a5d6a7;border-radius:6px;padding:15px 20px;margin-bottom:20px;">';
    echo '<h3 style="margin-top:0;color:#1b5e20;"><i class="fa fa-users"></i> Vereinsstatistik</h3>';

    if ($clubData) {
        $sd = $clubData['season_diff'];
        $md = $clubData['month_diff'];
        $sdColor = $sd['direction'] === 'up' ? '#2e7d32' : '#c62828';
        $mdColor = $md['direction'] === 'up' ? '#2e7d32' : '#c62828';
        $sdIcon  = $sd['direction'] === 'up' ? '↑' : '↓';
        $mdIcon  = $md['direction'] === 'up' ? '↑' : '↓';

        echo '<div class="row">';
        echo '<div class="col-sm-6" style="margin-bottom:10px;">';
        echo '<strong>Saison ' . htmlspecialchars($clubData['current_season']['label']) . ':</strong><br>';
        echo '<span style="font-size:1.3em;">' . $clubData['current_season']['km_formatted'] . ' km</span>';
        echo ' <small class="text-muted">(' . $clubData['current_season']['trips'] . ' Fahrten)</small><br>';
        echo '<small>Vorjahr ' . htmlspecialchars($clubData['last_season']['label']) . ': ' . $clubData['last_season']['km_formatted'] . ' km</small> ';
        echo '<span style="color:' . $sdColor . ';font-weight:bold;">' . $sdIcon . ' ' . $sd['km_text'] . '</span>';
        echo '</div>';

        echo '<div class="col-sm-6" style="margin-bottom:10px;">';
        echo '<strong>' . htmlspecialchars($clubData['current_month']['label']) . ':</strong><br>';
        echo '<span style="font-size:1.3em;">' . $clubData['current_month']['km_formatted'] . ' km</span>';
        echo ' <small class="text-muted">(' . $clubData['current_month']['trips'] . ' Fahrten)</small><br>';
        echo '<small>Vorjahr ' . htmlspecialchars($clubData['last_year_month']['label']) . ': ' . $clubData['last_year_month']['km_formatted'] . ' km</small> ';
        echo '<span style="color:' . $mdColor . ';font-weight:bold;">' . $mdIcon . ' ' . $md['km_text'] . '</span>';
        echo '</div>';
        echo '</div>'; // row
    } else {
        echo '<p class="text-muted"><i class="fa fa-exclamation-triangle"></i> Vereinsstatistik konnte nicht geladen werden.</p>';
    }
    echo '</div>'; // vereinsstatistik block

    // ── PERSÖNLICHE STATISTIK ──────────────────────────────────────
    echo '<h2>Meine Paddel-Statistik</h2>';

    if ($rekordSaison === $currentSaison) {
        echo '<div class="alert alert-success" style="margin-bottom:15px;">';
        echo '<i class="fa fa-trophy" style="color:#D4AF37;"></i> <strong>Du bist auf Rekordkurs!</strong> ';
        echo 'Aktuell ' . number_format($currentKm, 1, ',', '.') . ' km – das ist dein persönlicher Rekord!';
        echo '</div>';
    } elseif ($kmBisRekord > 0) {
        echo '<div class="alert alert-info" style="margin-bottom:15px;">';
        echo '<i class="fa fa-info-circle"></i> Noch <strong>' . number_format($kmBisRekord, 1, ',', '.') . ' km</strong> ';
        echo 'bis zu deinem persönlichen Rekord (' . $rekordSaison . ': ' . number_format($maxKm, 1, ',', '.') . ' km)';
        echo '</div>';
    }

    if ($meinRang !== null) {
        $trophy = $meinRang === 1 ? '<i class="fa fa-trophy" style="color:#D4AF37;"></i> '
                : ($meinRang === 2 ? '<i class="fa fa-trophy" style="color:#C0C0C0;"></i> '
                : ($meinRang === 3 ? '<i class="fa fa-trophy" style="color:#965A38;"></i> ' : ''));
        echo '<p>' . $trophy . 'Aktuell auf Platz <strong>' . $meinRang . '</strong> in der Saison ' . htmlspecialchars($currentSaison) . '</p>';
    }

    echo '<table class="table table-striped">';
    echo '<thead><tr><th>Saison</th><th>Kilometer</th><th>Fahrten</th><th>Ø km/Fahrt</th></tr></thead><tbody>';

    $prevKm = null;
    foreach ($jahresDaten as $jahr) {
        $km       = (float)$jahr['km'];
        $saison   = htmlspecialchars($jahr['saison']);
        $isRekord = ($jahr['saison'] === $rekordSaison);

        echo '<tr><td>';
        echo '<a href="' . rex_getUrl(rex_article::getCurrentId(), '', ['saison' => $jahr['saison']]) . '">' . $saison . '</a>';
        if ($isRekord) echo ' <i class="fa fa-trophy" style="color:#D4AF37;" title="Persönlicher Rekord"></i>';
        echo '</td>';
        echo '<td>' . number_format($km, 1, ',', '.') . ' km</td>';
        echo '<td>' . (int)$jahr['fahrten'] . '</td>';
        echo '<td>' . number_format((float)$jahr['avg_km'], 1, ',', '.') . ' km</td>';
        echo '</tr>';

        if ($prevKm !== null && $prevKm !== false) {
            $diff = $km - $prevKm;
            $diffColor = $diff >= 0 ? 'green' : 'red';
            echo '<tr style="background:#f9f9f9;font-size:12px;color:' . $diffColor . ';">';
            echo '<td style="padding-left:20px;">↑ Differenz</td>';
            echo '<td>' . ($diff >= 0 ? '+' : '') . number_format($diff, 1, ',', '.') . ' km</td>';
            echo '<td colspan="2"></td></tr>';
        }
        $prevKm = ($prevKm === null) ? false : $prevKm;
        if ($prevKm === false) $prevKm = $km;
    }
    echo '</tbody></table>';

    // ── RANGLISTE ──────────────────────────────────────────────────
    if ((int)$hideStatistics === 1) {
        echo '<div class="alert alert-secondary"><i class="fa fa-eye-slash"></i> Du bist unsichtbar – die Rangliste anderer Mitglieder ist nicht einsehbar.</div>';
    } else {
        echo '<h3>Rangliste Saison ' . htmlspecialchars($currentSaison) . '</h3>';
        echo '<table class="table table-striped"><thead><tr><th>#</th><th>Paddler/in</th><th>Kilometer</th></tr></thead><tbody>';
        foreach ($rangliste as $idx => $eintrag) {
            $rang     = $idx + 1;
            $istIch   = ((int)$eintrag['id'] === $memberId);
            $rowStyle = $istIch ? ' style="font-weight:bold;background:#e8f5e9;"' : '';
            $trophy   = $rang === 1 ? '<i class="fa fa-trophy" style="color:#D4AF37;"></i> '
                      : ($rang === 2 ? '<i class="fa fa-trophy" style="color:#C0C0C0;"></i> '
                      : ($rang === 3 ? '<i class="fa fa-trophy" style="color:#965A38;"></i> ' : ''));
            echo '<tr' . $rowStyle . '>';
            echo '<td>' . $rang . ' ' . $trophy . '</td>';
            echo (int)$eintrag['hide_statistics'] === 1
                ? '<td><em>Versteckter Paddler</em></td>'
                : '<td>' . htmlspecialchars($eintrag['name']) . ($istIch ? ' <strong>(ich)</strong>' : '') . '</td>';
            echo '<td>' . number_format((float)$eintrag['km'], 1, ',', '.') . ' km</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }

    // ── BADGES (API) ───────────────────────────────────────────────
    echo '<hr>';
    echo '<h3><i class="fa fa-award" style="color:#F9A825;"></i> Meine Badges & Errungenschaften</h3>';

    if (!$badgeData) {
        echo '<div class="alert alert-warning"><i class="fa fa-exclamation-triangle"></i> ';
        echo 'Badges konnten nicht geladen werden. Bitte Seite neu laden.</div>';
    } elseif ($badgeData['earned_count'] === 0) {
        echo '<div class="alert alert-info"><i class="fa fa-info-circle"></i> ';
        echo 'Du hast noch keine Badges verdient. Starte deine erste Fahrt, um loszulegen!</div>';
    } else {
        echo '<p class="text-muted" style="margin-bottom:10px;">';
        echo '<strong>' . $badgeData['earned_count'] . '</strong> von <strong>' . $badgeData['total_count'] . '</strong> Badges verdient.</p>';

        // Fast-Badges Fortschrittsbalken
        if (!empty($badgeData['almost_badges'])) {
            echo '<p class="text-muted small mb-2"><i class="fa fa-hourglass-half"></i> <strong>Fast geschafft:</strong></p>';
            foreach ($badgeData['almost_badges'] as $ab) {
                $barColor = $ab['progress'] >= 90 ? '#28a745' : ($ab['progress'] >= 80 ? '#ffc107' : '#17a2b8');
                echo '<div style="margin-bottom:8px;">';
                echo '<div style="display:flex;justify-content:space-between;margin-bottom:3px;">';
                echo '<small style="font-weight:bold;">' . htmlspecialchars($ab['label']) . '</small>';
                echo '<small style="color:#888;">' . number_format($ab['current'], 0, ',', '.') . ' / ' . number_format($ab['target'], 0, ',', '.') . ' ' . htmlspecialchars($ab['unit']) . '</small>';
                echo '</div>';
                echo '<div style="background:#e9ecef;border-radius:4px;height:8px;">';
                echo '<div style="background:' . $barColor . ';width:' . $ab['progress'] . '%;height:8px;border-radius:4px;"></div>';
                echo '</div></div>';
            }
            echo '<hr>';
        }

        // Badge-Grid HTML kommt vollständig gerendert (Inline-SVG) von der API –
        // kein Badge-Wissen nötig in REDAXO, CSS wird mitgegeben
        echo '<style>
.badges-container{margin-top:8px}
.badge-category{margin-bottom:20px}
.badge-category-title{font-size:13px;color:#666;font-weight:600;margin-bottom:8px;padding-bottom:4px;border-bottom:1px solid #eee}
.badges-grid{display:flex;flex-wrap:wrap;gap:10px}
.badge-item{position:relative;display:inline-flex;flex-direction:column;align-items:center;width:90px;cursor:default}
.badge-svg{width:80px;height:auto;transition:transform 0.2s}
.badge-item:hover .badge-svg{transform:scale(1.12)}
.badge-item.badge-locked .badge-svg{filter:grayscale(100%) opacity(0.3)}
.badge-tooltip{display:none;position:absolute;bottom:105%;left:50%;transform:translateX(-50%);background:#333;color:#fff;font-size:11px;padding:4px 8px;border-radius:4px;white-space:nowrap;z-index:99}
.badge-item:hover .badge-tooltip{display:block}
</style>';
        echo $badgeData['badge_grid_html'];
    }

} catch (Exception $e) {
    echo '<p class="text-danger">Fehler beim Laden der Statistik: ' . htmlspecialchars($e->getMessage()) . '</p>';
}
?>
        </div>
    </section>
</div>
