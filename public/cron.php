<?php
/**
 * Cronjob (Plesk → Geplante Aufgaben), am besten stündlich. Drei Varianten (siehe Einstellungen → System):
 *   1. «PHP-Skript ausführen»: Skript <domain>/public/cron.php, PHP 8.x
 *   2. «Befehl ausführen»:     /opt/plesk/php/8.x/bin/php /pfad/zu/public/cron.php
 *   3. «URL abrufen»:          https://<domain>/cron.php?key=<Schlüssel>
 */
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/actions.php';

// Aufruf über das Web nur mit Schlüssel; als Skript (CLI, Plesk «PHP-Skript ausführen») ohne
$viaWeb = PHP_SAPI !== 'cli' && isset($_SERVER['REQUEST_METHOD']);
if ($viaWeb) {
    if (!hash_equals(cron_key(), (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('forbidden'); }
    header('Content-Type: text/plain; charset=utf-8');
}

// Bricht der Lauf ab, Fehler merken – er erscheint im roten Hinweis oben in der App
set_exception_handler(function (Throwable $e) use ($viaWeb) {
    $msg = get_class($e) . ': ' . $e->getMessage();
    error_log('[lohn] Cronjob: ' . $msg . ' @ ' . $e->getFile() . ':' . $e->getLine());
    try { set_setting('_cron_error', date('c') . '|' . mb_substr($msg, 0, 300)); } catch (Throwable) {}
    if ($viaWeb) http_response_code(500);
    echo "FEHLER: $msg\n";
    exit(1);
});

function once(string $flag, callable $fn): void
{
    if (setting('_sent_' . $flag) !== '') return;
    $r = $fn();
    if ($r === true) set_setting('_sent_' . $flag, date('c'));
    echo "$flag: " . ($r === true ? 'gesendet' : (string)$r) . "\n";
}

$today = new DateTimeImmutable('today');
$y = (int)$today->format('Y'); $m = (int)$today->format('n'); $d = (int)$today->format('j');
$adminMail = setting('employer_email');
$active = employees(true);

// 1) Mitarbeitende: Stunden kontrollieren, kurz vor Monatsende
if (setting('remind_emp') === '1' && $d === last_day($y, $m) - max(0, (int)setting('remind_emp_days'))) {
    foreach ($active as $e) {
        if (!$e['emp_email']) continue;
        once("emp{$e['id']}_$y-$m", fn() => mail_reminder($e, $y, $m, preview_month($e, $y, $m)['hours']));
    }
}

// 2) Admin: offene Monatsabrechnungen (am Tag X und nochmals 5 Tage später)
$pm = $m === 1 ? 12 : $m - 1; $py = $m === 1 ? $y - 1 : $y;
$dayX = max(1, (int)setting('remind_admin_day'));
if (setting('remind_admin') === '1' && ($d === $dayX || $d === $dayX + 5) && $adminMail) {
    $open = [];
    foreach ($active as $e) {
        if (payslip_for($e['id'], $py, $pm)) continue;
        $p = preview_month($e, $py, $pm);
        if ($p['hours'] > 0) $open[] = [emp_first($e), hrs($p['hours']) . ' Std. · CHF ' . chf($p['payout'])];
    }
    if ($open) once("admin_$py-$pm-$d", fn() => send_admin_mail($adminMail, 'Lohn ' . MONTHS_DE[$pm] . " $py abrechnen", [
        'paras' => ['Folgende Abrechnungen für ' . MONTHS_DE[$pm] . " $py sind noch offen:"],
        'rows' => $open,
        'button' => ['Jetzt abrechnen', base_url() . "/index.php?p=month&y=$py&m=$pm"],
    ]));
}

// 3) Jahresabschluss im Januar
if (setting('remind_year') === '1' && $m === 1 && $d === 5 && $adminMail) {
    once('year_' . ($y - 1), function () use ($y, $adminMail) {
        $ly = $y - 1;
        $t = year_totals($ly);
        $rows = [['AHV-/UVG-Lohnsumme', 'CHF ' . chf($t['gross'])]];
        if (sva_ordinary($ly)) { $ak = sva_akonto_total($ly); $rows[] = ['SVA-Beiträge ca. / Akonto bezahlt', 'CHF ' . chf(sva_expected($t)) . ' / ' . chf($ak)]; }
        else $rows[] = ['Steuerabzug total', 'CHF ' . chf($t['tax'])];
        foreach (employees() as $e) {
            $te = year_totals($ly, $e['id']);
            if ($te['count']) $rows[] = ['Bruttolohn ' . emp_first($e), 'CHF ' . chf($te['gross'])];
        }
        return send_admin_mail($adminMail, "Jahresabschluss Lohn $ly", [
            'paras' => ['Bis Ende Januar zu erledigen:', "1. SVA Zürich: Lohndeklaration $ly einreichen\n2. " . setting('uvg_insurer') . ": UVG-Lohnmeldung\n3. Lohnausweise $ly erstellen und versenden (Jahr → Lohnausweis)"],
            'rows' => $rows,
            'button' => ['Checkliste öffnen', base_url() . "/index.php?p=year&y=$ly#abschluss"],
            'note' => 'Alle Zahlen stehen auch im PDF im Anhang.',
        ], [["Jahresuebersicht_Lohn_$ly.pdf", year_pdf($ly), 'application/pdf']]);
    });
}

// 3b) Zweite Erinnerung am 25. Januar, falls noch Punkte offen sind
if (setting('remind_year') === '1' && $m === 1 && $d === 25 && $adminMail) {
    require_once __DIR__ . '/../app/yearclose.php';
    $ly = $y - 1;
    $openItems = array_values(array_filter(year_close_items($ly), fn($i) => !$i[3]));
    if ($openItems) once("year2_$ly", fn() => send_admin_mail($adminMail, "Jahresabschluss Lohn $ly: noch " . count($openItems) . ' Punkt(e) offen', [
        'paras' => ['Bis Ende Januar noch zu erledigen:'],
        'rows' => array_map(fn($i) => [$i[1], $i[2]], $openItems),
        'button' => ['Checkliste öffnen', base_url() . "/index.php?p=year&y=$ly#abschluss"],
    ]));
}

// 3c) Eigene Erinnerungen (Einstellungen → Erinnerungen)
require_once __DIR__ . '/../app/reminders.php';
foreach (reminders_run() as $line) echo "$line\n";
cron_track_hour();

// 4) Backup per Mail und/oder WebDAV (getrennte Merker: scheitert eines, wird nur dieses wiederholt)
require_once __DIR__ . '/../app/backup.php';
if (backup_due($today)) {
    if (backup_uses('Mail')) once('backup_' . $today->format('Y-m-d'), fn() => backup_send());
    if (backup_uses('WebDAV')) {
        require_once __DIR__ . '/../app/webdav.php';
        once('backup_dav_' . $today->format('Y-m-d'), function () use ($today) {
            $r = backup_webdav();
            // Meldung höchstens einmal pro Woche
            if ($r !== true && (int)setting('_backup_dav_fails') >= 3) once('backup_dav_err_' . $today->format('o-W'), fn() => backup_webdav_alert((string)$r));
            return $r;
        });
    }
}

// 5) Aufräumen: Protokoll nach 5 Jahren, erledigte Merker nach gut einem Jahr, abgelaufene Anmeldesperren
db()->prepare('DELETE FROM log WHERE at < ?')->execute([date('c', strtotime('-5 years'))]);
db()->prepare("DELETE FROM settings WHERE key LIKE '\_sent\_%' ESCAPE '\' AND value < ?")->execute([date('c', strtotime('-400 days'))]);
db()->exec("DELETE FROM settings WHERE key LIKE '\_fail\_%' ESCAPE '\' AND (value = '0|0' OR CAST(substr(value, instr(value, '|') + 1) AS INTEGER) BETWEEN 1 AND " . time() . ")");
setting('__reset');

set_setting('_cron_last', date('c'));
set_setting('_cron_error', '');
set_setting('_cron_via', $viaWeb ? 'URL' : 'Skript (' . PHP_SAPI . ', PHP ' . PHP_VERSION . ')');
echo "ok " . date('c') . "\n";
