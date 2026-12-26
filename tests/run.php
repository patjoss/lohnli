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

echo "Ordentliches Verfahren\n";
$po = compute_payslip(2026, 3, [['hours' => 10, 'expense' => 0, 'date' => '2026-03-02', 'time_from' => null, 'time_to' => null, 'pause_min' => 0, 'note' => '']], [], array_merge($s, ['sva_procedure' => 'ordentlich']));
$ok($po['tax'] == 0.0 && $po['proc'] === 'o' && abs($po['net'] - (307.15 + 17.35)) < 0.001, 'kein Steuerabzug, Netto ohne Steuer');
$ok(!array_filter($po['lines'], fn($l) => $l[0] === '5060') && (float)$po['rates']['pct_tax'] === 0.0, 'keine Steuerzeile auf der Abrechnung');
$pv = compute_payslip(2026, 3, [['hours' => 10, 'expense' => 0, 'date' => '2026-03-02', 'time_from' => null, 'time_to' => null, 'pause_min' => 0, 'note' => '']], [], $s);
$ok($pv['proc'] === 'v' && $pv['tax'] == 17.35, 'vereinfachtes Verfahren unverändert');
$ok(!sva_ordinary(2027), 'Standard: vereinfacht');
db()->prepare('INSERT INTO rate_periods (employee_id, valid_from, data, created_at) VALUES (NULL, ?, ?, ?)')->execute(['2027-01-01', json_encode(['sva_procedure' => 'ordentlich']), date('c')]);
rate_periods_reset();
$ok(sva_ordinary(2027) && !sva_ordinary(2026) && sva_ordinary(2027, 1), 'Wechsel auf den 1. Januar über Zeiträume');
db()->prepare('INSERT INTO sva_akonto (year, paid_on, amount, note, created_at) VALUES (?,?,?,?,?)')->execute([2027, '2027-03-31', 250.5, 'Q1', date('c')]);
db()->prepare('INSERT INTO sva_akonto (year, paid_on, amount, note, created_at) VALUES (?,?,?,?,?)')->execute([2027, '2027-06-30', 249.5, 'Q2', date('c')]);
$ok(sva_akonto_total(2027) === 500.0 && count(sva_akonto(2027)) === 2 && sva_akonto_total(2026) === 0.0, 'Akontobeiträge pro Jahr');
$ok(abs(sva_expected(['ahv' => 10, 'alv' => 2, 'tax' => 0, 'ag' => ['ahv' => 10, 'alv' => 2, 'vk' => 1, 'fak' => 3, 'uvg' => 9]]) - 28.0) < 0.001, 'erwartete SVA-Rechnung ohne UVG');
$ok(doc_words()['pt']['fuss_nr_o'] !== '' && dt('fuss_nr_o', ['nr' => '1']) !== 'fuss_nr_o', 'Fusszeile ordentliches Verfahren übersetzt');
db()->exec('DELETE FROM rate_periods'); db()->exec('DELETE FROM sva_akonto'); rate_periods_reset();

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

echo "Wiederherstellung auf leerem Hosting\n";
$host = DATA_DIR . '/host'; mkdir("$host/web", 0750, true);
db()->exec("DELETE FROM users"); db()->prepare('INSERT INTO users (name, email, pw_hash, created_at) VALUES (?,?,?,?)')->execute(['Test', 't@example.com', 'x', date('c')]);
set_setting('employer_name', 'Umzug'); file_put_contents(DATA_DIR . '/docs/umzug.pdf', 'U');
[$zp] = backup_build(true, 'geheim123'); rename($zp, "$host/web/Lohn-Backup_2026-12-26.zip");
[$zp] = backup_build(true, ''); rename($zp, "$host/web/offen.zip");
$z = new ZipArchive(); $z->open("$host/web/Lohn-Backup_2026-12-26.zip"); $z->setPassword('geheim123');
file_put_contents("$host/web/recovery.php", (string)$z->getFromName('recovery.php')); $z->close();
file_put_contents("$host/web/index.html", 'Platzhalter'); file_put_contents("$host/web/.htaccess", "# Hosting\n");
$sock = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr((string)stream_socket_get_name($sock, false), ':'), 1); fclose($sock);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$host/web"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, array_diff_key(getenv(), ['LOHN_DATA_DIR' => 1]));
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
$rec = fn(?array $post = null) => (string)@file_get_contents("http://127.0.0.1:$port/recovery.php", false, stream_context_create(['http' => $post === null ? [] : ['method' => 'POST', 'header' => 'Content-Type: application/x-www-form-urlencoded', 'content' => http_build_query($post)]]));
$ok(str_contains($rec(), 'Lohn-Backup_2026-12-26.zip'), 'recovery.php findet das Backup');
$ok(str_contains($rec(['zip' => 'Lohn-Backup_2026-12-26.zip', 'pw' => 'falsch']), 'Passwort falsch') && !is_dir("$host/app"), 'falsches Passwort: nichts installiert');
$ok(str_contains($rec(['zip' => 'offen.zip', 'pw' => '']), 'nicht verschlüsselt') && !is_dir("$host/app"), 'unverschlüsseltes Backup abgelehnt');
$ok(str_contains($rec(['zip' => '../web/offen.zip', 'pw' => '']), 'Bitte das Backup'), 'nur ZIP im eigenen Ordner');
mkdir("$host/data"); $ok(str_contains($rec(['zip' => 'Lohn-Backup_2026-12-26.zip', 'pw' => 'geheim123']), 'nichts überschrieben') && !is_dir("$host/app"), 'bestehende Daten werden nie überschrieben'); rmdir("$host/data");
$ok(str_contains($rec(['zip' => 'Lohn-Backup_2026-12-26.zip', 'pw' => 'geheim123']), 'sind wiederhergestellt'), 'Programm und Daten eingespielt');
$q = new PDO("sqlite:$host/data/lohn.sqlite");
$ok($q->query("SELECT value FROM settings WHERE key='employer_name'")->fetchColumn() === 'Umzug' && is_file("$host/data/docs/umzug.pdf"), 'Daten vollständig');
$q = null;
$ok(!is_file("$host/web/recovery.php") && !is_file("$host/web/Lohn-Backup_2026-12-26.zip") && !is_file("$host/web/index.html"), 'recovery.php und ZIP danach gelöscht');
$ht = (string)file_get_contents("$host/web/.htaccess"); $ok(str_starts_with($ht, '# Hosting') && str_contains($ht, 'ErrorDocument'), 'vorhandene .htaccess bleibt erhalten');
$c = require "$host/data/config.php";
$ok($c['base_url'] === "http://127.0.0.1:$port" && $c['public_dir'] === 'web', 'neue Adresse und Ordner eingetragen');
$ok(str_contains((string)@file_get_contents("http://127.0.0.1:$port/index.php"), 'type="password"') && (string)@file_get_contents("http://127.0.0.1:$port/assets/style.css") !== '', 'Anmeldeseite läuft');
exec('env -u LOHN_DATA_DIR ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require $argv[1] . "/app/bootstrap.php"; require APP_DIR . "/backup.php"; echo count(backup_program());') . ' ' . escapeshellarg($host), $o);
$ok((int)($o[0] ?? 0) === count(backup_program()), 'auch das nächste Backup enthält das Programm');
proc_terminate($srv); proc_close($srv);

echo "Backup auf WebDAV\n";
require_once APP_DIR . '/webdav.php';
$days = array_map(fn($i) => 'Lohn-Backup_' . date('Y-m-d', strtotime("2026-12-26 -$i days")) . '.zip', range(0, 119));
$del = backup_rotate([...$days, 'Ferien.zip', 'Lohn-Backup_alt.zip', 'Lohn-Backup_2026-13-01.zip'], 14, 3);
$left = array_values(array_diff($days, $del));
$ok(count($left) === 16 && $left[13] === 'Lohn-Backup_2026-12-13.zip' && array_slice($left, 14) === ['Lohn-Backup_2026-11-30.zip', 'Lohn-Backup_2026-10-31.zip'], 'Rotation: letzte 14 und Monatsenden');
$ok(!array_diff($del, $days), 'Rotation: fremde Dateien bleiben');
$ok(backup_rotate($days, 0, 0) === [] && count(backup_rotate($days, 5, 0)) === 115, 'Rotation: 0 = nie löschen');
$root = DATA_DIR . '/dav'; mkdir($root);
$sock = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr((string)stream_socket_get_name($sock, false), ':'), 1); fclose($sock);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/dav_server.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['DAV_ROOT' => $root] + getenv());
for ($i = 0; $i < 50 && !($c = @fsockopen('127.0.0.1', $port)); $i++) usleep(100000);
foreach (['backup_dav_url' => "http://127.0.0.1:$port/dav", 'backup_dav_user' => 'anna', 'backup_dav_pass' => 'falsch', 'backup_dav_dir' => 'Meine Backups/Lohn', 'backup_password' => '', 'backup_keep' => '2', 'backup_keep_months' => '0'] as $k => $v) set_setting($k, $v);
$ok(str_contains((string)backup_webdav(), 'Backup-Passwort'), 'ohne Backup-Passwort kein Upload');
set_setting('backup_password', 'geheim123');
$ok(str_contains((string)backup_webdav(), 'Anmeldung abgelehnt') && setting('_backup_dav_fails') === '2', 'falsche Zugangsdaten werden gemeldet');
set_setting('backup_dav_pass', 'app-pw');
$ok(backup_webdav() === true && setting('_backup_dav_fails') === '0', 'Upload, Ordner wird angelegt');
$dd = $root . '/Meine Backups/Lohn/'; $up = $dd . backup_filename();
$ok(is_file($up) && backup_restore($up, 'geheim123')[0] > 0, 'hochgeladenes Backup lässt sich einspielen');
setting('__reset');
set_setting('backup_dav_pass', 'app-pw');
foreach (['Lohn-Backup_2026-01-01.zip', 'Lohn-Backup_2026-01-02.zip', 'Lohn-Backup_2026-01-03.zip', 'Notiz.txt'] as $f) file_put_contents($dd . $f, 'x');
$ok(backup_webdav() === true && array_values(array_diff(scandir($dd), ['.', '..'])) === ['Lohn-Backup_2026-01-03.zip', basename($up), 'Notiz.txt'], 'alte Backups aufgeräumt, fremde Datei bleibt');
file_put_contents($dd . 'Lohn-Backup_2026-01-01.zip', 'x'); touch($root . '/kaputt');
$ok(str_contains((string)backup_webdav(), 'nicht vollständig') && is_file($dd . 'Lohn-Backup_2026-01-01.zip'), 'unvollständiger Upload: Fehler, nichts gelöscht');
proc_terminate($srv); proc_close($srv);
$ok(str_contains((string)backup_webdav(), 'nicht erreichbar'), 'Server nicht erreichbar');
set_setting('backup_dav_url', 'http://cloud.example.ch/');
$ok(str_contains($err(fn() => dav_base()), 'https://'), 'nur https');
set_setting('backup_dav_url', 'https://cloud.example.ch/');
$ok(dav_base() === 'https://cloud.example.ch/remote.php/dav/files/anna/', 'Nextcloud-Pfad wird ergänzt');
foreach (['backup_dav_url', 'backup_password'] as $k) set_setting($k, '');

echo "Cronjob-Überwachung\n";
$now = time();
set_setting('_cron_last', ''); set_setting('_cron_error', '');
db()->exec('DELETE FROM users');
$ok(cron_problem($now) === null, 'ohne Konten (Ersteinrichtung) kein Hinweis');
db()->prepare('INSERT INTO users (name, email, created_at) VALUES (?,?,?)')->execute(['T', 't@example.ch', date('c', $now - 3600)]);
$ok(cron_problem($now) === null, 'frische Installation: noch kein Hinweis');
db()->exec("UPDATE users SET created_at='" . date('c', $now - 13 * 3600) . "'");
$ok(cron_problem($now) !== null && cron_problem($now)['last'] === '', 'nie gelaufen nach 12 Std. gemeldet');
set_setting('_cron_last', date('c', $now - 11 * 3600));
$ok(cron_problem($now) === null, 'Lauf vor 11 Std.: in Ordnung');
set_setting('_cron_last', date('c', $now - 13 * 3600));
$ok(cron_problem($now) !== null, 'Lauf vor 13 Std.: Hinweis');
set_setting('_cron_error', date('c', $now - 600) . '|RuntimeException: SMTP');
$ok((cron_problem($now)['error'] ?? '') === 'RuntimeException: SMTP', 'Fehler des letzten Versuchs angezeigt');
set_setting('_cron_error', date('c', $now - 20 * 3600) . '|alt');
$ok((cron_problem($now)['error'] ?? 'x') === '', 'Fehler vor dem letzten Lauf wird nicht angezeigt');
set_setting('_cron_last', ''); set_setting('_cron_error', '');

echo "OIDC\n";
require_once APP_DIR . '/oidc.php';
$sign = function (array $claims, $key, string $kid) {
    $h = b64u_enc(json_encode(['alg' => 'RS256', 'kid' => $kid])) . '.' . b64u_enc(json_encode($claims));
    openssl_sign($h, $sig, $key, OPENSSL_ALGO_SHA256);
    return $h . '.' . b64u_enc($sig);
};
$jwk = function ($key, string $kid) { $d = openssl_pkey_get_details($key)['rsa']; return ['kty' => 'RSA', 'kid' => $kid, 'use' => 'sig', 'n' => b64u_enc($d['n']), 'e' => b64u_enc($d['e'])]; };
$k1 = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
set_setting('oidc_client_id', 'lohn');
$disc = ['issuer' => 'https://auth.example.ch/application/o/lohn/', 'jwks_uri' => 'http://127.0.0.1:9/jwks'];
$claims = ['iss' => $disc['issuer'], 'aud' => 'lohn', 'sub' => 'abc', 'exp' => time() + 300, 'nonce' => 'n'];
set_setting('_oidc_jwks', json_encode(['_uri' => $disc['jwks_uri'], 'keys' => [$jwk($k1, 'k1')]]));
$ok((oidc_verify_jwt($sign($claims, $k1, 'k1'), $disc)['sub'] ?? '') === 'abc', 'ID-Token mit zwischengespeichertem Schlüssel geprüft');
set_setting('_oidc_jwks', json_encode(['keys' => [$jwk($k1, 'k1')]]));
$ok(oidc_jwks_cached($disc['jwks_uri']) === null, 'alter Zwischenspeicher (ohne Herkunft) wird nicht verwendet');
set_setting('_oidc_jwks', json_encode(['_uri' => 'https://alt.example.ch/jwks', 'keys' => [$jwk($k1, 'k1')]]));
$ok(oidc_jwks_cached($disc['jwks_uri']) === null, 'Schlüssel eines früheren Anbieters werden nicht verwendet');
$k2 = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
set_setting('_oidc_jwks', json_encode(['_uri' => $disc['jwks_uri'], 'keys' => [$jwk($k2, 'k1')]]));
$ok(str_contains($err(fn() => oidc_verify_jwt($sign($claims, $k1, 'k1'), $disc)), 'Verbindung zum Anmeldedienst'), 'falscher Schlüssel im Zwischenspeicher: neu laden statt ablehnen');
set_setting('_oidc_jwks', '');

$jwkK1 = $jwk($k1, 'k1');
set_setting('_oidc_jwks', json_encode(['_uri' => $disc['jwks_uri'], 'keys' => [$jwkK1]]));
$forge = function (string $alg) use ($claims) { return b64u_enc(json_encode(['alg' => $alg, 'kid' => 'k1'])) . '.' . b64u_enc(json_encode($claims)) . '.' . b64u_enc(random_bytes(64)); };
$rej = function (string $t) use ($disc) { try { oidc_verify_jwt($t, $disc); return false; } catch (Throwable) { return true; } };
$ok($rej($forge('none')) && $rej($forge('HS256')) && $rej($forge('ES256')), 'Token mit «none», HS256 oder unpassendem Schlüsseltyp abgelehnt');
$ok($rej($sign(array_merge($claims, ['aud' => 'andere-app']), $k1, 'k1')) && $rej($sign(array_merge($claims, ['iss' => 'https://evil.example/']), $k1, 'k1')) && $rej($sign(array_merge($claims, ['exp' => time() - 3600]), $k1, 'k1')), 'falsche App, falscher Aussteller oder abgelaufen abgelehnt');
set_setting('oidc_issuer', 'http://auth.example.ch/'); set_setting('_oidc_disc', '');
$m = ''; try { oidc_discovery(); } catch (Throwable $e) { $m = $e->getMessage(); }
$ok(str_contains($m, 'https://'), 'Issuer ohne HTTPS abgelehnt');
set_setting('oidc_issuer', '');
echo "Zeiterfassung\n";
$oid = save_employee(null, ['emp_name' => 'Overlap Test']);
db()->prepare("INSERT INTO entries (date, time_from, time_to, pause_min, hours, expense, expense_note, note, created_at, employee_id, source) VALUES ('2026-12-14','09:00','12:00',0,3,0,'','',?,?,'emp')")->execute([date('c'), $oid]);
$first = (int)db()->lastInsertId();
$ok(entry_overlap($oid, '2026-12-14', '11:00', '13:00') !== null && entry_overlap($oid, '2026-12-14', '08:00', '14:00') !== null, 'überschneidende Zeit wird erkannt');
$ok(entry_overlap($oid, '2026-12-14', '12:00', '14:00') === null && entry_overlap($oid, '2026-12-14', '07:00', '09:00') === null, 'anschliessende Zeit ist erlaubt');
$ok(entry_overlap($oid, '2026-12-15', '09:00', '12:00') === null && entry_overlap($eid, '2026-12-14', '09:00', '12:00') === null, 'anderer Tag oder andere Person zählt nicht');
$ok(entry_overlap($oid, '2026-12-14', '10:00', '11:30', $first) === null, 'eigener Eintrag beim Ändern ausgenommen');

$ok(hours_from_times('22:00', '01:00') == 3.0 && hours_from_times('23:30', '00:15', 15) == 0.5 && hours_from_times('09:00', '09:00') == 0.0, 'Stunden über Mitternacht');
db()->prepare("INSERT INTO entries (date, time_from, time_to, pause_min, hours, expense, expense_note, note, created_at, employee_id, source) VALUES ('2026-12-20','22:00','01:00',0,3,0,'','',?,?,'emp')")->execute([date('c'), $oid]);
$ok(entry_overlap($oid, '2026-12-20', '23:00', '23:30') !== null && entry_overlap($oid, '2026-12-21', '00:30', '02:00') !== null, 'Nachtschicht überschneidet auch den Folgetag');
$ok(entry_overlap($oid, '2026-12-21', '01:00', '03:00') === null && entry_overlap($oid, '2026-12-19', '23:00', '22:30') !== null, 'Nachtschicht: Anschluss erlaubt, Vortag geprüft');
echo "Mail-Empfänger\n";
require_once APP_DIR . '/actions.php';
db()->exec("DELETE FROM users");
db()->prepare("INSERT INTO users (name, email, pw_hash) VALUES ('Patrick Muster','p@example.ch','x'),('Angela Muster','a@example.ch','x')")->execute();
[$u1, $u2] = array_map('intval', db()->query("SELECT id FROM users ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
$ne = employee($oid);
$ok(emp_notify_emails($ne) === ['p@example.ch' => 'Patrick', 'a@example.ch' => 'Angela'], 'ohne Auswahl: alle Admins');
save_employee($oid, array_merge($ne['_base'], ['notify_admins' => (string)$u2]));
$ok(emp_notify_emails(employee($oid)) === ['a@example.ch' => 'Angela'], 'nur gewählte Admins');
save_employee($oid, array_merge($ne['_base'], ['notify_admins' => '999']));
$ok(count(emp_notify_emails(employee($oid))) === 2, 'gelöschter Admin gewählt: wieder alle');
echo "Passkeys\n";
require_once APP_DIR . '/webauthn.php';
$GLOBALS['CONFIG']['base_url'] = 'https://lohn.example.ch';
// minimaler CBOR-Encoder für den Test
$cb = function ($v) use (&$cb): string {
    $h = function (int $maj, int $n): string { return $n < 24 ? chr($maj << 5 | $n) : ($n < 256 ? chr($maj << 5 | 24) . chr($n) : chr($maj << 5 | 25) . pack('n', $n)); };
    if (is_int($v)) return $v >= 0 ? $h(0, $v) : $h(1, -1 - $v);
    if ($v instanceof CborBytes) return $h(2, strlen($v->b)) . $v->b;
    if (is_string($v)) return $h(3, strlen($v)) . $v;
    $o = $h(5, count($v)); foreach ($v as $k => $x) $o .= $cb($k) . $cb($x); return $o;
};
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
$ec = openssl_pkey_get_details($key)['ec'];
$cose = [1 => 2, 3 => -7, -1 => 1, -2 => new CborBytes($ec['x']), -3 => new CborBytes($ec['y'])];
$credId = random_bytes(32);
$rpHash = hash('sha256', 'lohn.example.ch', true);
$regPayload = function (int $flags, array $coseKey) use ($cb, $rpHash, $credId): array {
    $ch = wa_new_challenge();
    $ad = $rpHash . chr($flags | 0x40) . pack('N', 0) . str_repeat("\0", 16) . pack('n', strlen($credId)) . $credId . $cb($coseKey);
    return ['clientDataJSON' => b64u_enc(json_encode(['type' => 'webauthn.create', 'challenge' => $ch, 'origin' => 'https://lohn.example.ch'])),
            'attestationObject' => b64u_enc($cb(['fmt' => 'none', 'attStmt' => [], 'authData' => new CborBytes($ad)])), 'name' => 'Test'];
};
$tryEx = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$pu = ['id' => $u1, 'email' => 'p@example.ch', 'name' => 'Patrick'];
$ok(str_contains($tryEx(fn() => wa_register_finish($pu, $regPayload(0x01, $cose))), 'Face ID'), 'Einrichten ohne Entsperrung abgelehnt');
$ok(str_contains($tryEx(fn() => wa_register_finish($pu, $regPayload(0x05, [1 => 2, 3 => -257, -1 => 1, -2 => $cose[-2], -3 => $cose[-3]]))), 'ES256'), 'falscher Algorithmus abgelehnt');
$ok($tryEx(fn() => wa_register_finish($pu, $regPayload(0x05, $cose))) === '', 'Passkey mit Entsperrung eingerichtet');
$login = function (int $flags, string $extra = '', int $cnt = 1) use ($key, $rpHash, $credId): array {
    $ch = wa_new_challenge();
    $cdj = json_encode(['type' => 'webauthn.get', 'challenge' => $ch, 'origin' => 'https://lohn.example.ch']);
    $ad = $rpHash . chr($flags) . pack('N', $cnt) . $extra;
    openssl_sign($ad . hash('sha256', $cdj, true), $sig, $key, OPENSSL_ALGO_SHA256);
    return ['id' => b64u_enc($credId), 'clientDataJSON' => b64u_enc($cdj), 'authenticatorData' => b64u_enc($ad), 'signature' => b64u_enc($sig)];
};
$ok(wa_login_finish($login(0x05)) === $u1, 'Anmeldung mit Entsperrung klappt');
$ok(str_contains($tryEx(fn() => wa_login_finish($login(0x01, '', 2))), 'Face ID'), 'Anmeldung ohne Entsperrung abgelehnt');
$ok($tryEx(fn() => wa_login_finish($login(0x45, str_repeat("\0", 18) . "\x9b\xff\xff\xff\xff\xff\xff\xff\xff", 3))) === 'Antwort ungültig', 'Anmeldung mit Schlüsseldaten abgelehnt');
$ok(str_contains($tryEx(fn() => wa_login_finish($login(0x05, '', 1))), 'Zähler'), 'wiederholter Zähler abgelehnt');
$bad = ["\x9b\xff\xff\xff\xff\xff\xff\xff\xff", "\x9a\x7f\xff\xff\xff", "\x5a\x7f\xff\xff\xff", str_repeat("\xc1", 40) . "\x00", "\x81", ''];
$all = true; foreach ($bad as $b) { $t = microtime(true); $m = $tryEx(fn() => Cbor::decode($b)); $all = $all && str_starts_with($m, 'CBOR') && microtime(true) - $t < 0.1; }
$ok($all, 'manipulierte CBOR-Daten werden sofort abgewiesen');
echo "Übersetzungen\n";
$de = array_keys(tr('de'));
foreach (array_keys(LANGS) as $l) $ok(array_keys(tr($l)) == $de || !array_diff($de, array_keys(tr($l))), "Texte vollständig: $l");

echo $fails ? "\n$fails Test(s) fehlgeschlagen\n" : "\nAlle Tests bestanden\n";
exit($fails ? 1 : 0);
