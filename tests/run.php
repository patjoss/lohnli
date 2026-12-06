<?php
/**
 * Schnelltests ohne Bibliotheken: php tests/run.php
 * Läuft gegen eine temporäre Datenbank (DATA_DIR wird nicht verändert).
 */
declare(strict_types=1);
$tmp = sys_get_temp_dir() . '/lohn_test_' . bin2hex(random_bytes(4));
mkdir($tmp);
putenv('LOHN_DATA_DIR=' . $tmp);
register_shutdown_function(function () use ($tmp) { require_once APP_DIR . '/backup.php'; backup_rrmdir($tmp); });
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = function (bool $c, string $what) use (&$fails) { echo ($c ? '  ok   ' : '  FEHLER ') . $what . "\n"; if (!$c) $fails++; };

echo "Lohnberechnung (Referenzwerte, von Hand nachgerechnet)\n";
$s = array_merge(all_settings(), ['rate_hour' => '32', 'pct_vac' => '8.33', 'pct_tax' => '5', 'pct_nbu' => '0', 'pct_hol' => '0', 'ahv_exempt' => '0', 'spesen_per_visit' => '0', 'spesen_per_month' => '0',
    'pct_ahv' => '5.30', 'pct_alv' => '1.10', 'pct_ag_ahv' => '5.30', 'pct_ag_alv' => '1.10', 'pct_vk' => '5.00', 'pct_fak' => '1.20', 'pct_uvg' => '0.80', 'rounding' => '0.05']);
// Stunden → Stundenlohn, Ferien, AHV, ALV, VK, FAK, UVG, Steuer, Netto (Rundung auf 5 Rappen)
$ref = [[4, 128.00, 10.65, 7.35, 1.55, 0.75, 1.65, 1.10, 6.95, 122.80], [6.5, 208.00, 17.35, 11.95, 2.50, 1.20, 2.70, 1.80, 11.25, 199.65],
        [8.25, 264.00, 22.00, 15.15, 3.15, 1.50, 3.45, 2.30, 14.30, 253.40], [10, 320.00, 26.65, 18.35, 3.80, 1.85, 4.15, 2.75, 17.35, 307.15],
        [12.75, 408.00, 34.00, 23.45, 4.85, 2.35, 5.30, 3.55, 22.10, 391.60], [15, 480.00, 40.00, 27.55, 5.70, 2.75, 6.25, 4.15, 26.00, 460.75],
        [3.5, 112.00, 9.35, 6.45, 1.35, 0.65, 1.45, 0.95, 6.05, 107.50], [20, 640.00, 53.30, 36.75, 7.65, 3.65, 8.30, 5.55, 34.65, 614.25]];
$dev = 0;
foreach ($ref as $k) {
    $p = compute_payslip(2026, 3, [['hours' => $k[0], 'expense' => 0, 'date' => '2026-03-02', 'time_from' => null, 'time_to' => null, 'pause_min' => 0, 'note' => '']], [], $s);
    foreach ([$p['base'], $p['vac'], $p['ahv'], $p['alv'], $p['ag']['vk'], $p['ag']['fak'], $p['ag']['uvg'], $p['tax'], $p['net']] as $j => $g) if (abs($g - $k[$j + 1]) > 0.001) $dev++;
}
$ok($dev === 0, count($ref) . " Beispiele auf den Rappen ($dev Abweichungen)");

echo "Spesen\n";
$p = compute_payslip(2026, 1, [['hours' => 3, 'expense' => 20, 'exp_status' => 'pending', 'date' => '2026-01-05', 'time_from' => null, 'time_to' => null, 'pause_min' => 0, 'note' => '', 'expense_note' => '']], [], $s);
$ok($p['spesen'] == 0.0, 'offene Spesen werden nicht ausbezahlt');
$p = compute_payslip(2026, 1, [['hours' => 3, 'expense' => 20, 'exp_status' => 'approved', 'date' => '2026-01-05', 'time_from' => null, 'time_to' => null, 'pause_min' => 0, 'note' => '', 'expense_note' => '']], [], $s);
$ok($p['spesen'] == 20.0, 'genehmigte Spesen werden ausbezahlt');

echo "Regeln\n";
$ok(abs_scale_weeks('zh', 1) === 3 && abs_scale_weeks('zh', 2) === 8 && abs_scale_weeks('zh', 3) === 9 && abs_scale_weeks('zh', 30) === 26, 'Zürcher Skala');
$ok(abs_scale_weeks('be', 2) === 4 && abs_scale_weeks('be', 5) === 13 && abs_scale_weeks('bs', 2) === 9, 'Berner und Basler Skala');
$ok(sv_reference(2027)['va_single'] === 23040 && sv_reference(2026)['va_total'] === 60480, 'Richtwerte 2026/2027');
$ok(nav_min_wage(2026) === 20.35, 'Mindestlohn NAV 2026');

echo "Sicherheit\n";
$ok(safe_back('?p=home', 'x') === '?p=home' && safe_back('https://evil.example', 'x') === 'x' && safe_back("?p=a\r\nX: y", 'x') === 'x', 'Rücksprung nur relativ');
$ok(h('<script>"\'') === '&lt;script&gt;&quot;&#039;', 'HTML-Escaping');

echo "Zwei-Faktor und Links\n";
require_once APP_DIR . '/totp.php';
$rfc = b32_encode('12345678901234567890');
$ok(totp_code($rfc, 1) === '287082' && totp_code($rfc, 37037036) === '081804', 'TOTP nach RFC 6238');
$ok(b32_decode(b32_encode("\x00\xffabc")) === "\x00\xffabc", 'Base32 hin und zurück');
$ok(totp_verify($rfc, '287082', 0, 59) === 1 && totp_verify($rfc, '287082', 1, 59) === false, 'Code gilt nur einmal');
$ok(totp_verify($rfc, '000000', 0, 59) === false, 'falscher Code abgelehnt');
[$plain, $hashes] = totp_recovery_new();
$ok(count($plain) === 8 && password_verify($plain[0], $hashes[0]), 'Wiederherstellungscodes');
$eid = save_employee(null, ['emp_name' => 'Test Person']);
$tok = (string)db()->query("SELECT token FROM employees WHERE id=$eid")->fetchColumn();
$ok(employee_by_token($tok) !== null, 'Link ohne Ablaufdatum gültig');
db()->prepare('UPDATE employees SET token_until=? WHERE id=?')->execute([date('Y-m-d', strtotime('-1 day')), $eid]);
$ok(employee_by_token($tok) === null, 'abgelaufener Link gesperrt');
db()->prepare('UPDATE employees SET token_until=? WHERE id=?')->execute([date('Y-m-d'), $eid]);
$ok(employee_by_token($tok) !== null, 'Link gilt bis und mit Ablaufdatum');

echo "Backup\n";
require_once APP_DIR . '/backup.php';
db()->prepare('INSERT INTO users (name, email, pw_hash, created_at) VALUES (?,?,?,?)')->execute(['Test', 't@example.com', 'x', date('c')]);
set_setting('employer_name', 'Vorher');
@mkdir(DATA_DIR . '/docs', 0750, true);
file_put_contents(DATA_DIR . '/docs/a.pdf', 'A');
[$zipPath] = backup_build(true, 'geheim123');
set_setting('employer_name', 'Nachher');
file_put_contents(DATA_DIR . '/docs/b.pdf', 'B');
$err = function (callable $f) { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };
$ok(str_contains($err(fn() => backup_restore($zipPath, 'falsch')), 'Passwort'), 'falsches Passwort wird erkannt');
$ok(str_contains($err(fn() => backup_restore($zipPath, '')), 'verschlüsselt'), 'fehlendes Passwort wird erkannt');
$ok(setting('employer_name') === 'Nachher', 'bei Fehler bleiben die Daten unverändert');
file_put_contents(DATA_DIR . '/x.zip', 'kein zip');
$ok($err(fn() => backup_restore(DATA_DIR . '/x.zip', '')) !== '', 'ungültige Datei wird abgelehnt');
[$n, $safety] = backup_restore($zipPath, 'geheim123');
$ok((string)db()->query("SELECT value FROM settings WHERE key='employer_name'")->fetchColumn() === 'Vorher', 'Datenbank wiederhergestellt');
$ok(is_file(DATA_DIR . '/docs/a.pdf') && !is_file(DATA_DIR . '/docs/b.pdf'), 'Dokumente wiederhergestellt');
$ok($safety !== '' && is_file($safety), 'bisheriger Stand gesichert');
$evil = DATA_DIR . '/evil.zip'; $z = new ZipArchive(); $z->open($evil, ZipArchive::CREATE); $z->addFromString('lohn.sqlite', (string)file_get_contents(DATA_DIR . '/lohn.sqlite')); $z->addFromString('../boese.php', 'x'); $z->addFromString('docs/../../boese2.php', 'x'); $z->close();
backup_restore($evil, '');
$ok(!is_file(dirname(DATA_DIR) . '/boese.php') && !is_file(dirname(DATA_DIR) . '/boese2.php') && !is_file(DATA_DIR . '/boese2.php'), 'keine Dateien ausserhalb von data');
@unlink($zipPath);

echo "Übersetzungen\n";
$de = array_keys(tr('de'));
foreach (array_keys(LANGS) as $l) $ok(array_keys(tr($l)) == $de || !array_diff($de, array_keys(tr($l))), "Texte vollständig: $l");

echo $fails ? "\n$fails Test(s) fehlgeschlagen\n" : "\nAlle Tests bestanden\n";
exit($fails ? 1 : 0);
