<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/actions.php';
require __DIR__ . '/../app/layout.php';
require __DIR__ . '/../app/webauthn.php';
require __DIR__ . '/../app/oidc.php';
require __DIR__ . '/../app/periods.php';
require __DIR__ . '/../app/totp.php';

if (($_GET['a'] ?? '') === 'logo') logo_serve();
if (($_GET['a'] ?? '') === 'error') { $c = (int)($_GET['c'] ?? 404); error_page(in_array($c, [403, 404, 500], true) ? $c : 404, $c === 500 ? 'error' : 'notfound'); }
session_start_safe();
$a = $_REQUEST['a'] ?? '';
$p = $_GET['p'] ?? 'home';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
// Upload grösser als post_max_size: PHP verwirft das ganze Formular – verständlich melden statt «Formular abgelaufen»
if ($isPost && !$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
    && str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'multipart/form-data')) {
    require_once __DIR__ . '/../app/backup.php';
    flash('Die Datei ist grösser als der Server erlaubt (' . backup_upload_limit() . ').', 'err');
    $q = (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_QUERY);
    redirect(safe_back($q !== '' ? '?' . $q : '', './'));
}

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
/** Passwort-Login erlaubt? Nie ganz ohne Anmeldeart, falls alles ausgeschaltet wurde. */
function login_password_allowed(): bool
{
    return setting('login_password') !== '0' || (!oidc_enabled() && setting('login_passkey') === '0');
}
function json_in(): array { return json_decode((string)file_get_contents('php://input'), true) ?: []; }

function auth_page(string $title, callable $body): never
{
    page_head($title, '', false, 'auth-body');
    echo '<div class="auth"><div class="card">' . brand_mark(48);
    $body();
    echo '</div></div>';
    page_foot();
    exit;
}

// ================================================================ Ersteinrichtung
if ((int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
    require_once __DIR__ . '/../app/backup.php';
    $err = '';
    if ($isPost && ($_POST['a'] ?? '') === 'setup_restore') {
        check_csrf();
        try {
            if ($CONFIG['setup_key'] === '' || !hash_equals((string)$CONFIG['setup_key'], trim((string)($_POST['key'] ?? '')))) throw new RuntimeException('Setup-Schlüssel falsch. Er steht in data/config.php.');
            [$n] = backup_restore(backup_upload(), (string)($_POST['backup_pw'] ?? ''));
            config_save_base_url();
            app_log('Backup bei der Ersteinrichtung eingespielt (' . $n . ' Dateien)', 'Ersteinrichtung');
            flash('Backup eingespielt. Bitte mit den Zugangsdaten aus dem Backup anmelden.');
            redirect('./');
        } catch (RuntimeException $e) { $err = $e->getMessage(); }
    } elseif ($isPost) {
        check_csrf();
        if ($CONFIG['setup_key'] === '' || !hash_equals((string)$CONFIG['setup_key'], trim((string)($_POST['key'] ?? '')))) $err = 'Setup-Schlüssel falsch. Er steht im File Manager in data/config.php.';
        elseif (!filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL)) $err = 'Bitte gültige E-Mail angeben.';
        elseif (strlen($_POST['pw'] ?? '') < 10) $err = 'Passwort mindestens 10 Zeichen.';
        elseif ($_POST['pw'] !== ($_POST['pw2'] ?? '')) $err = 'Passwörter stimmen nicht überein.';
        else {
            db()->prepare('INSERT INTO users (name, email, pw_hash, created_at) VALUES (?,?,?,?)')
                ->execute([trim($_POST['name'] ?: 'Admin'), trim($_POST['email']), password_hash($_POST['pw'], PASSWORD_DEFAULT), date('c')]);
            $uid = (int)db()->lastInsertId();
            if (setting('employer_email') === '') set_setting('employer_email', trim($_POST['email']));
            login_user($uid);
            config_save_base_url();
            app_log('Ersteinrichtung abgeschlossen');
            flash('Willkommen! Bitte zuerst die Einstellungen prüfen – vor allem IBAN und Mail.');
            redirect('?p=settings');
        }
    }
    auth_page('Ersteinrichtung', function () use ($err) { ?>
        <h1>Ersteinrichtung</h1><p class="sub">Erstes Admin-Konto anlegen.</p>
        <?php if ($err): ?><div class="flash err"><?= icon('alert') ?><span><?= h($err) ?></span></div><?php endif; ?>
        <form method="post"><?= csrf_field() ?>
          <div class="field"><label>Setup-Schlüssel</label><input name="key" required autocomplete="off"><div class="hint">Steht im File Manager in <code>data/config.php</code>.</div></div>
          <div class="field"><label>Dein Name</label><input name="name" required autocomplete="name"></div>
          <div class="field"><label>E-Mail (Login)</label><input name="email" type="email" required autocomplete="username"></div>
          <div class="field"><label>Passwort (mind. 10 Zeichen)</label><input name="pw" type="password" required autocomplete="new-password"></div>
          <div class="field"><label>Passwort wiederholen</label><input name="pw2" type="password" required autocomplete="new-password"></div>
          <button class="btn pri block lg">Einrichten</button>
        </form>
        <details class="restore-setup"><summary>Oder ein Backup einspielen</summary>
          <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="a" value="setup_restore">
            <div class="field"><label>Setup-Schlüssel</label><input name="key" required autocomplete="off"></div>
            <div class="field"><label>Backup-Datei (ZIP)</label><input type="file" name="backup" accept=".zip,application/zip" required><div class="hint">Höchstens <?= h(backup_upload_limit()) ?>. Grössere Backups auf dem Server: <code style="white-space:nowrap">php cli/restore.php &lt;Datei&gt;</code></div></div>
            <div class="field"><label>Backup-Passwort</label><input name="backup_pw" type="password" autocomplete="off"></div>
            <button class="btn block lg"><?= icon('upload') ?> Backup einspielen</button>
          </form>
        </details>
    <?php });
}

// ================================================================ Einladung annehmen
if ($a === 'invite') {
    $t = (string)($_GET['t'] ?? $_POST['t'] ?? '');
    $st = db()->prepare('SELECT * FROM users WHERE invite_token=? AND invite_until > ?');
    $st->execute([$t, date('c')]);
    $inv = $t !== '' ? $st->fetch() : null;
    $err = '';
    if ($inv && $isPost) {
        check_csrf();
        if (strlen($_POST['pw'] ?? '') < 10) $err = 'Passwort mindestens 10 Zeichen.';
        elseif ($_POST['pw'] !== ($_POST['pw2'] ?? '')) $err = 'Passwörter stimmen nicht überein.';
        else {
            db()->prepare('UPDATE users SET pw_hash=?, invite_token=NULL, invite_until=NULL WHERE id=?')->execute([password_hash($_POST['pw'], PASSWORD_DEFAULT), $inv['id']]);
            app_log('Einladung angenommen', $inv['name']);
            if (totp_required()) mfa_begin($inv, '?p=account');
            login_user((int)$inv['id']);
            flash('Willkommen! Tipp: Unter «Einstellungen → Mein Konto» kannst du einen Passkey einrichten.');
            redirect('?p=account');
        }
    }
    auth_page('Einladung', function () use ($inv, $err, $t) {
        if (!$inv) { echo '<h1>Link ungültig</h1><p class="sub">Die Einladung ist abgelaufen oder wurde bereits verwendet.</p><a class="btn" href="./">Zur Anmeldung</a>'; return; } ?>
        <h1>Hallo <?= h($inv['name']) ?></h1><p class="sub">Lege dein Passwort für <?= h($inv['email']) ?> fest.</p>
        <?php if ($err): ?><div class="flash err"><?= icon('alert') ?><span><?= h($err) ?></span></div><?php endif; ?>
        <form method="post"><?= hidden(['a' => 'invite', 't' => $t]) ?>
          <input type="hidden" name="email" value="<?= h($inv['email']) ?>" autocomplete="username">
          <div class="field"><label>Passwort (mind. 10 Zeichen)</label><input name="pw" type="password" required autocomplete="new-password"></div>
          <div class="field"><label>Passwort wiederholen</label><input name="pw2" type="password" required autocomplete="new-password"></div>
          <button class="btn pri block lg">Speichern und anmelden</button>
        </form>
    <?php });
}

// ================================================================ Passkey-Login (JSON)
if (in_array($a, ['pk_login_options', 'pk_login_finish'], true) && setting('login_passkey') === '0') json_out(['error' => 'Anmeldung mit Passkey ist ausgeschaltet.'], 403);
if ($a === 'pk_login_options' && $isPost) { check_csrf(); json_out(wa_login_options()); }
if ($a === 'pk_login_finish' && $isPost) {
    check_csrf();
    try {
        $uid = wa_login_finish(json_in());
        login_user($uid, true);
        app_log('Anmeldung mit Passkey', current_user()['name'] ?? '');
        json_out(['ok' => true]);
    } catch (Throwable $e) { json_out(['error' => err_msg($e)], 400); }
}

// ================================================================ OIDC
if ($a === 'oidc_start' && oidc_enabled()) {
    try { oidc_start(); } catch (Throwable $e) { flash(err_msg($e), 'err'); redirect('./'); }
}
if ($a === 'oidc_cb') {
    try {
        session_start_safe();
        $next = (string)($_SESSION['oidc']['next'] ?? '');
        $uid = oidc_callback();
        login_user($uid, true);
        app_log('Anmeldung über OIDC', current_user()['name'] ?? '');
        redirect('./' . ($next !== '' && !str_contains($next, 'a=') ? '?' . preg_replace('/[^\w=&%.-]/', '', $next) : ''));
    } catch (Throwable $e) {
        app_log('OIDC-Anmeldung fehlgeschlagen: ' . $e->getMessage(), 'System');
        flash(err_msg($e), 'err');
        redirect('./');
    }
}

// ================================================================ Zweiter Faktor (Authenticator-App oder Passkey)
if (in_array($a, ['mfa', 'mfa_pk_options', 'mfa_pk_finish'], true)) {
    $m = $_SESSION['mfa'] ?? null;
    $u = null;
    if ($m && time() - (int)$m['at'] < 600) {
        $st = db()->prepare('SELECT * FROM users WHERE id=?');
        $st->execute([(int)$m['uid']]);
        $u = $st->fetch() ?: null;
    }
    // Passkey neu einrichten statt App (nur solange das Konto noch keinen zweiten Faktor hat)
    if ($a !== 'mfa') {
        if (!$isPost) json_out(['error' => 'Ungültige Anfrage.'], 405);
        check_csrf();
        if (!$u || ($m['mode'] ?? '') !== 'enroll') json_out(['error' => 'Bitte erneut anmelden.'], 403);
        try {
            if ($a === 'mfa_pk_options') json_out(wa_register_options($u));
            wa_register_finish($u, json_in());
            login_user((int)$u['id'], true);
            app_log('Passkey bei der Anmeldung eingerichtet', $u['name']);
            json_out(['ok' => true, 'next' => (string)$m['next']]);
        } catch (Throwable $e) { json_out(['error' => err_msg($e)], 400); }
    }
    if (!$u) { unset($_SESSION['mfa']); flash('Bitte erneut anmelden.', 'err'); redirect('./?stay'); }
    $mode = $m['mode'] ?? ($m['enroll'] ? 'enroll' : 'code');
    $err = ''; $codes = null;
    if ($isPost && $mode !== 'passkey') {
        check_csrf();
        $code = (string)($_POST['code'] ?? '');
        if (login_locked()) $err = 'Zu viele Fehlversuche – bitte in 15 Minuten erneut versuchen.';
        elseif ($mode === 'enroll') {
            $step = totp_verify($m['enroll'], $code);
            if ($step === false) { login_failed(); $err = 'Code stimmt nicht. Uhrzeit des Handys prüfen und den aktuellen Code eingeben.'; }
            else {
                [$codes, $hashes] = totp_recovery_new();
                db()->prepare('UPDATE users SET totp_secret=?, totp_last=?, totp_recovery=? WHERE id=?')->execute([$m['enroll'], $step, json_encode($hashes), $u['id']]);
                login_ok();
                login_user((int)$u['id'], true);
                app_log('Zwei-Faktor-Anmeldung eingerichtet', $u['name']);
            }
        } elseif (totp_check_user($u, $code)) {
            login_ok();
            login_user((int)$u['id'], true);
            app_log('Anmeldung mit Passwort und Code', $u['name']);
            redirect('./' . $m['next']);
        } else {
            login_failed();
            app_log('Falscher Zwei-Faktor-Code (' . $u['name'] . ', IP ' . ($_SERVER['REMOTE_ADDR'] ?? '?') . ')', 'System');
            $err = 'Code stimmt nicht.';
            usleep(600000);
        }
    }
    auth_page('Zwei-Faktor-Anmeldung', function () use ($m, $u, $err, $codes, $mode) {
        if ($codes !== null) { ?>
            <h1>Eingerichtet</h1><p class="sub">Bewahre diese Wiederherstellungscodes sicher auf. Jeder funktioniert einmal, falls du dein Handy nicht zur Hand hast.</p>
            <div class="recovery-codes"><?php foreach ($codes as $c): ?><code><?= h($c) ?></code><?php endforeach; ?></div>
            <a class="btn pri block lg" href="./<?= h((string)$m['next']) ?>">Weiter</a>
        <?php return; }
        if ($mode === 'passkey'): ?>
            <h1>Mit Passkey anmelden</h1><p class="sub">Für dein Konto ist ein Passkey eingerichtet. Das Passwort allein genügt nicht – bitte melde dich mit dem Passkey an.</p>
            <button type="button" class="btn pri block lg" data-pk-login data-next="<?= h(ltrim((string)$m['next'], '?')) ?>"><?= icon('key') ?> Mit Passkey anmelden</button>
            <div id="pkmsg" class="pk-msg" hidden></div>
            <p class="small mut" style="margin-top:14px">Kein Zugriff auf den Passkey? Ein anderer Admin kann deinen zweiten Faktor unter Einstellungen → Admins zurücksetzen.</p>
        <?php elseif ($mode === 'enroll'): ?>
            <h1>Zweiten Faktor einrichten</h1><p class="sub">Für Admins ist ein zweiter Faktor Pflicht. Wähle einen Passkey (Fingerabdruck, Face ID, Windows Hello) oder eine Authenticator-App.</p>
            <div data-pk-only>
              <button type="button" class="btn pri block lg" data-pk-register="mfa_pk"><?= icon('key') ?> Passkey einrichten</button>
              <div id="pkmsg" class="pk-msg" hidden></div>
              <div class="or">oder mit Authenticator-App</div>
            </div>
            <p class="small">Code mit der App scannen (z. B. Google Authenticator, Microsoft Authenticator, 1Password, Bitwarden) und den angezeigten Code eingeben.</p>
            <div class="mfa-qr" data-qr="<?= h(totp_uri($m['enroll'], (string)$u['email'])) ?>" data-size="170"></div>
            <p class="small mut" style="text-align:center">Manuell: <code class="mfa-secret"><?= h(trim(chunk_split($m['enroll'], 4, ' '))) ?></code></p>
        <?php else: ?>
            <h1>Code eingeben</h1><p class="sub">Den 6-stelligen Code aus deiner Authenticator-App – oder einen Wiederherstellungscode.</p>
        <?php endif; ?>
        <?php if ($err): ?><div class="flash err"><?= icon('alert') ?><span><?= h($err) ?></span></div><?php endif; ?>
        <?php if ($mode !== 'passkey'): ?>
        <form method="post"><?= hidden(['a' => 'mfa']) ?>
          <div class="field"><label>Code</label><input name="code" inputmode="numeric" autocomplete="one-time-code" required <?= $mode === 'code' ? 'autofocus' : '' ?> maxlength="12" class="mfa-code"></div>
          <button class="btn <?= $mode === 'code' ? 'pri' : '' ?> block lg">Bestätigen</button>
        </form>
        <?php endif; ?>
        <p class="small" style="text-align:center;margin-top:14px"><a href="./?stay">Abbrechen</a></p>
        <?php if ($mode === 'enroll'): ?><script src="assets/qrcode.min.js?v=1"></script><?php endif;
    });
}

// ================================================================ Login / Logout
if ($a === 'logout' && $isPost) {
    check_csrf();
    $_SESSION = []; session_destroy();
    session_start_safe();
    $_SESSION['no_auto'] = 1;        // nach dem Abmelden nicht gleich wieder automatisch anmelden
    flash('Du bist abgemeldet.');
    redirect('./');
}
if (!current_user()) {
    $err = '';
    if ($isPost && isset($_POST['pw']) && !login_password_allowed()) { $err = 'Anmeldung mit Passwort ist deaktiviert.'; }
    elseif ($isPost && isset($_POST['pw'])) {
        check_csrf();
        if (login_locked()) $err = 'Zu viele Fehlversuche – bitte in 15 Minuten erneut versuchen.';
        else {
            $st = db()->prepare('SELECT * FROM users WHERE lower(email)=lower(?)');
            $st->execute([trim((string)($_POST['email'] ?? ''))]);
            $u = $st->fetch();
            if ($u && $u['pw_hash'] && password_verify((string)$_POST['pw'], $u['pw_hash'])) {
                login_ok();
                if (password_needs_rehash($u['pw_hash'], PASSWORD_DEFAULT)) db()->prepare('UPDATE users SET pw_hash=? WHERE id=?')->execute([password_hash((string)$_POST['pw'], PASSWORD_DEFAULT), $u['id']]);
                $nx = !empty($_POST['next']) ? '?' . preg_replace('/[^\w=&%.-]/', '', $_POST['next']) : '';
                if (!empty($u['totp_secret']) || totp_required()) mfa_begin($u, $nx);
                login_user((int)$u['id']);
                app_log('Anmeldung mit Passwort', $u['name']);
                redirect('./' . $nx);
            }
            login_failed();
            app_log('Fehlgeschlagene Anmeldung (' . mb_substr(trim((string)($_POST['email'] ?? '')), 0, 80) . ', IP ' . ($_SERVER['REMOTE_ADDR'] ?? '?') . ')', 'System');
            $err = 'E-Mail oder Passwort falsch.';
            usleep(600000);
        }
    }
    $next = $_POST['next'] ?? ($_SERVER['QUERY_STRING'] ?? '');
    // Nur Authentik aktiv: direkt weiterleiten (nicht nach Abmelden, bei Fehlern oder mit ?stay)
    // Die Sperre nach dem Abmelden gilt nur für die eine Seite direkt danach.
    $justOut = !empty($_SESSION['no_auto']);
    unset($_SESSION['no_auto']);
    if (!$isPost && $err === '' && !$justOut && oidc_enabled() && setting('login_passkey') === '0' && !login_password_allowed()
        && empty($_SESSION['flash']) && !isset($_GET['stay'])) {
        redirect('?a=oidc_start' . ($next !== '' ? '&next=' . urlencode($next) : ''));
    }
    auth_page('Anmelden', function () use ($err, $next) { ?>
        <h1>Anmelden</h1><p class="sub"><?= h(app_name()) ?> · <?= h(setting('employer_name')) ?></p>
        <?php if ($err): ?><div class="flash err"><?= icon('alert') ?><span><?= h($err) ?></span></div><?php endif; ?>
        <?php if ($f = flash()): ?><div class="flash <?= $f[1] === 'err' ? 'err' : '' ?>"><?= icon($f[1] === 'err' ? 'alert' : 'check') ?><span><?= h($f[0]) ?></span></div><?php endif; ?>
        <?php $showPk = setting('login_passkey') !== '0'; $showPw = login_password_allowed(); ?>
        <?php if (oidc_enabled()): ?>
          <a class="btn pri block lg" href="?a=oidc_start"><?= icon('shield') ?> <?= h(setting('oidc_label') ?: 'Mit OIDC anmelden') ?></a>
          <?php if ($showPk || $showPw): ?><div class="or"<?= !$showPw ? ' data-pk-only' : '' ?>>oder</div><?php endif; ?>
        <?php endif; ?>
        <?php if ($showPk): ?>
        <div data-pk-only>
          <button type="button" class="btn pri block lg" data-pk-login data-next="<?= h($next) ?>"><?= icon('key') ?> Mit Passkey anmelden</button>
          <div id="pkmsg" class="pk-msg" hidden></div>
          <?php if ($showPw): ?><div class="or">oder mit Passwort</div><?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if ($showPw): ?>
        <form method="post"><?= hidden(['next' => $next]) ?>
          <div class="field"><label>E-Mail</label><input name="email" type="email" required autocomplete="username<?= $showPk ? ' webauthn' : '' ?>"></div>
          <div class="field"><label>Passwort</label><input name="pw" type="password" required autocomplete="current-password"></div>
          <button class="btn block lg">Anmelden</button>
        </form>
        <?php endif; ?>
    <?php });
}
$ME = current_user();
// Zwei-Faktor-Pflicht: Sitzungen ohne zweiten Faktor (z. B. von vor dem Einschalten) müssen ihn nachholen
if (totp_required() && empty($_SESSION['strong'])) mfa_begin($ME, '');

// ================================================================ Passkey registrieren (JSON)
if ($a === 'pk_reg_options' && $isPost) { check_csrf(); json_out(wa_register_options($ME)); }
if ($a === 'pk_reg_finish' && $isPost) {
    check_csrf();
    try { wa_register_finish($ME, json_in()); app_log('Passkey hinzugefügt'); json_out(['ok' => true]); }
    catch (Throwable $e) { json_out(['error' => err_msg($e)], 400); }
}

// ================================================================ PDF per Mail (aus dem PDF-Fenster)
// Die PDF-Route wird ganz normal ausgeführt; ihre Ausgabe wird abgefangen und als Anhang versendet.
$PDF_MAIL = null;
if ($a === 'pdf_mail' && $isPost) {
    check_csrf();
    $back = safe_back($_POST['back'] ?? null, '?p=home');
    parse_str((string)parse_url((string)($_POST['url'] ?? ''), PHP_URL_QUERY), $qq);
    $to = trim((string)($_POST['to'] ?? ''));
    $okRoutes = ['keypdf', 'pdf', 'spesenpdf', 'draftpdf', 'hourspdf', 'lapdf', 'pz_notice', 'contractpdf', 'certpdf', 'ahveasypdf', 'svapdf', 'yearpdf', 'doc'];
    if (!in_array($qq['a'] ?? '', $okRoutes, true)) { flash('Dieses Dokument kann nicht gemailt werden.', 'err'); redirect($back); }
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { flash('Bitte eine gültige E-Mail-Adresse angeben.', 'err'); redirect($back); }
    unset($qq['dl']);
    $_GET = $qq; $_REQUEST = $qq; $_SERVER['REQUEST_METHOD'] = 'GET';
    $a = (string)$qq['a']; $isPost = false;
    $PDF_MAIL = ['to' => $to, 'note' => trim((string)($_POST['note'] ?? '')), 'title' => trim((string)($_POST['title'] ?? '')), 'back' => $back];
    ob_start();
    register_shutdown_function(function () use (&$PDF_MAIL) {
        $data = (string)ob_get_clean();
        $name = 'Dokument.pdf'; $mime = 'application/pdf';
        foreach (headers_list() as $hd) {
            if (preg_match('/^Content-Disposition:.*filename="([^"]+)"/i', $hd, $mm)) $name = $mm[1];
            if (preg_match('/^Content-Type:\s*([^;]+)/i', $hd, $mm)) $mime = trim($mm[1]);
        }
        header_remove('Content-Disposition'); header_remove('Content-Type'); http_response_code(302);
        $isFile = $data !== '' && !str_starts_with($mime, 'text/');
        if (!$isFile) { flash('Das Dokument konnte nicht erstellt werden.', 'err'); header('Location: ' . $PDF_MAIL['back']); return; }
                $title = $PDF_MAIL['title'] !== '' ? $PDF_MAIL['title'] : pathinfo($name, PATHINFO_FILENAME);
        $paras = [];
        if ($PDF_MAIL['note'] !== '') $paras[] = $PDF_MAIL['note'];
        $paras[] = 'Im Anhang findest du: ' . $name;
        $r = send_admin_mail($PDF_MAIL['to'], $title, ['paras' => $paras, 'regards' => 'Freundliche Grüsse', 'signature' => mail_signature('de')], [[$name, $data, $mime]]);
        if ($r === true) { app_log("«{$name}» an {$PDF_MAIL['to']} gemailt"); flash("«{$name}» wurde an {$PDF_MAIL['to']} gesendet."); }
        else flash('Mail konnte nicht gesendet werden: ' . (is_string($r) ? $r : 'unbekannter Fehler'), 'err');
        header('Location: ' . $PDF_MAIL['back']);
    });
}

// ================================================================ Kontext
$EMPS = employees();
$eid = (int)($_REQUEST['e'] ?? 0);
$E = $eid ? employee($eid) : null;
if (!$E) { foreach ($EMPS as $x) if ($x['active']) { $E = $x; break; } }
if (!$E && $EMPS) $E = $EMPS[0];
$Y = (int)($_REQUEST['y'] ?? date('Y'));
$M = (int)($_REQUEST['m'] ?? date('n'));
if ($M < 1 || $M > 12) $M = (int)date('n');
$q = fn(array $over = []) => '?' . http_build_query(array_merge(['p' => 'month', 'e' => $E['id'] ?? 0, 'y' => $Y, 'm' => $M], $over));

// ================================================================ Downloads
// Dokumente: gewählte Sprache (PDF-Fenster) oder die Sprache des Admins; Deutsch ist immer dabei
if (!$isPost) pdf_lang(isset(LANGS[$_GET['lang'] ?? '']) ? $_GET['lang'] : lang_ok($ME['lang'] ?? 'de'));
force_download_if_requested();
if ($a === 'pdf') {
    $row = payslip_by_id((int)($_GET['id'] ?? 0));
    if (!$row) error_page(404, 'notfound');
    $emp = employee((int)$row['employee_id']);
    header('Content-Type: application/pdf');
    header(sprintf('Content-Disposition: inline; filename="Lohnabrechnung_%04d-%02d_%s.pdf"', $row['year'], $row['month'], preg_replace('/[^A-Za-z0-9]+/', '', $emp ? emp_first($emp) : '')));
    echo payslip_pdf(payslip_data_full($row), $row);
    exit;
}
if ($a === 'pain') {
    $ids = array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? $_GET['id'] ?? ''))));
    $rows = array_values(array_filter(array_map('payslip_by_id', $ids), fn($r) => $r && !$r['imported']));
    if (!$rows) { flash('Keine Abrechnung gewählt.', 'err'); redirect('?p=list'); }
    if (!iban_valid(setting('employer_iban'))) { flash('Bitte zuerst in den Einstellungen die IBAN des Belastungskontos erfassen.', 'err'); redirect('?p=settings'); }
    foreach ($rows as $r) if (!iban_valid(json_decode($r['data'], true)['employee']['emp_iban'] ?? '')) { flash('Ungültige IBAN bei einer Person – bitte prüfen.', 'err'); redirect('?p=people'); }
    $up = db()->prepare('UPDATE payslips SET pain_at=COALESCE(pain_at, ?) WHERE id=?');
    foreach ($rows as $r) $up->execute([date('c'), $r['id']]);
    $again = count(array_filter($rows, fn($r) => $r['pain_at']));
    app_log('Zahlungsdatei mit ' . count($rows) . ' Zahlung(en) ' . ($again ? 'erneut heruntergeladen' : 'erstellt'));
    header('Content-Type: application/xml');
    header('Content-Disposition: attachment; filename="Lohnzahlung_' . date('Y-m-d_His') . '.xml"');
    echo pain_for($rows);
    exit;
}
if ($a === 'oidc_test') {
    try {
        set_setting('_oidc_disc', '');
        set_setting('_oidc_jwks', '');
        $d = oidc_discovery();
        [$c, $k] = http_req('GET', $d['jwks_uri']);
        flash('Verbindung OK: ' . $d['issuer'] . ' · ' . count($k['keys'] ?? []) . ' Signaturschlüssel gefunden. Jetzt abmelden und «' . setting('oidc_label') . '» testen.');
    } catch (Throwable $e) { flash('OIDC: ' . $e->getMessage(), 'err'); }
    redirect('?p=settings&tab=Anmeldung');
}
if ($a === 'thumb') {
    $d = document((int)($_GET['id'] ?? 0));
    $t = $d ? doc_thumb($d) : null;
    if (!$t) { http_response_code(404); exit; }
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, max-age=604800');
    header('X-Content-Type-Options: nosniff');
    readfile($t);
    exit;
}
if ($a === 'doc') {
    $d = document((int)($_GET['id'] ?? 0));
    if (!$d) error_page(404, 'notfound');
    send_document($d, !empty($_GET['dl']));
}
if ($a === 'receipt') {
    $en = entry_by_id((int)($_GET['id'] ?? 0));
    if (!$en) error_page(404, 'notfound');
    send_receipt($en);
}
if ($a === 'spesenpdf' || $a === 'draftpdf') {
    if (!$E) error_page(404, 'missing');
    $rm = isset($_GET['m']) && $_GET['m'] !== '' ? (int)$_GET['m'] : null;
    header('Content-Type: application/pdf');
    if ($a === 'spesenpdf') {
        header('Content-Disposition: inline; filename="Spesen_' . preg_replace('/[^A-Za-z0-9]+/', '', emp_first($E)) . '_' . $Y . ($rm ? sprintf('-%02d', $rm) : '') . '.pdf"');
        echo spesen_pdf($E, $Y, $rm);
    } else {
        header('Content-Disposition: inline; filename="Lohnabrechnung_Entwurf_' . $Y . '-' . sprintf('%02d', $M) . '.pdf"');
        echo payslip_pdf(preview_month($E, $Y, $M), ['pay_date' => default_pay_date($Y, $M), 'draft' => 1]);
    }
    exit;
}
if ($a === 'hourspdf') {
    if (!$E) error_page(404, 'missing');
    $rm = isset($_GET['m']) && $_GET['m'] !== '' ? (int)$_GET['m'] : null;
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Arbeitszeiten_' . preg_replace('/[^A-Za-z0-9]+/', '', emp_first($E)) . '_' . $Y . ($rm ? sprintf('-%02d', $rm) : '') . '.pdf"');
    echo hours_pdf($E, $Y, $rm);
    exit;
}
if ($a === 'lapdf') {
    if (!$E) error_page(404, 'missing');
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Lohnausweis_' . $Y . '_' . preg_replace('/[^A-Za-z0-9]+/', '', emp_first($E)) . '.pdf"');
    echo la_pdf($E, $Y);
    exit;
}
if ($a === 'pz_notice') {
    if (!$E) error_page(404, 'missing');
    $from = preg_match('/^\d{4}-\d{2}-01$/', $_GET['from'] ?? '') ? $_GET['from'] : error_page(404, 'missing');
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Mitteilung_' . preg_replace('/[^A-Za-z0-9]+/', '', emp_first($E)) . '_' . substr($from, 0, 7) . '.pdf"');
    echo pz_notice_pdf($E, $from);
    exit;
}
if ($a === 'keypdf') {
    if (!$E) error_page(404, 'missing');
    require_once __DIR__ . '/../app/keys.php';
    $kd = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : error_page(404, 'missing');
    $kk = ($_GET['k'] ?? '') === 'return' ? 'return' : 'issue';
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Schluesselquittung_' . ($kk === 'return' ? 'Rueckgabe' : 'Abgabe') . '_' . preg_replace('/[^A-Za-z0-9]+/', '', emp_first($E)) . '_' . $kd . '.pdf"');
    echo key_receipt_pdf($E, $kk, $kd);
    exit;
}
if ($a === 'contractpdf') {
    if (!$E) error_page(404, 'missing');
    require_once __DIR__ . '/../app/contract.php';
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Arbeitsvertrag_' . preg_replace('/[^A-Za-z0-9]+/', '', emp_first($E)) . '.pdf"');
    echo contract_pdf($E);
    exit;
}
if ($a === 'certpdf') {
    if (!$E) error_page(404, 'missing');
    require_once __DIR__ . '/../app/contract.php';
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Arbeitsbestaetigung_' . preg_replace('/[^A-Za-z0-9]+/', '', emp_first($E)) . '.pdf"');
    echo certificate_pdf($E);
    exit;
}
if ($a === 'ahveasypdf') {
    require_once __DIR__ . '/../app/ahveasy.php';
    header('Content-Type: application/pdf');
    header("Content-Disposition: inline; filename=\"AHVeasy_Werte_$Y.pdf\"");
    echo ahveasy_pdf($Y);
    exit;
}
if ($a === 'mail_preview') {
    // Vorschau der Mails im Browser (nichts wird versendet)
    $type = $_GET['type'] ?? 'slip';
    $o = null;
    if ($E && isset($_GET['lang']) && isset(LANGS[$_GET['lang']])) $E['emp_lang'] = $_GET['lang'];   // nur für die Vorschau
    if ($E && $type === 'slip') {
        $row = db()->prepare('SELECT * FROM payslips WHERE employee_id=? AND imported=0 ORDER BY year DESC, month DESC LIMIT 1');
        $row->execute([$E['id']]);
        $row = $row->fetch() ?: ['year' => $Y, 'month' => $M, 'hours' => 12.25, 'payout' => 420.30, 'pay_date' => default_pay_date($Y, $M), 'data' => json_encode(['visits' => 4])];
        $o = payslip_mail_content($E, $row)[1];
    } elseif ($E && $type === 'la') {
        $o = la_mail_content($E, $Y)[1];
    } elseif ($E && $type === 'reminder') {
        $T = tr($E['emp_lang']); $v = ['name' => emp_first($E), 'monat' => month_name($M, $E['emp_lang']), 'jahr' => $Y];
        $o = ['lang' => $E['emp_lang'], 'accent' => $E['color'], 'title' => fill($T['m_rem_subj'], $v), 'hello' => fill($T['m_hello'], $v), 'paras' => [fill($T['m_rem_intro'], $v)],
              'total' => [$T['m_rem_sofar'], hrs(preview_month($E, $Y, $M)['hours']) . ' ' . $T['h']], 'button' => [$T['m_rem_btn'], emp_url($E)], 'regards' => $T['m_regards'], 'signature' => mail_signature($E['emp_lang'])];
    }
    if ($E && in_array($type, ['report', 'pain'], true)) {
        require_once __DIR__ . '/../app/documents.php';
        $row = db()->prepare('SELECT * FROM payslips WHERE employee_id=? AND imported=0 ORDER BY year DESC, month DESC LIMIT 1');
        $row->execute([$E['id']]);
        $row = $row->fetch() ?: ['employee_id' => $E['id'], 'year' => $Y, 'month' => $M, 'hours' => 12.25, 'gross' => 464.70, 'ahv' => 24.65, 'alv' => 5.10, 'nbu' => 0, 'tax' => 23.25,
                                  'net' => 411.70, 'spesen' => 0, 'payout' => 411.70, 'ag_total' => 40.10, 'pay_date' => default_pay_date($Y, $M), 'pain_at' => null, 'data' => json_encode(['visits' => 4])];
        $first = explode(' ', (string)($ME['name'] ?? ''))[0];
        [$subj, $o] = $type === 'report' ? admin_report_content($row, $E, $first, setting('mail_pain_admins') !== '0') : pain_mail_content($row, $E, $first);
        $o += ['lang' => 'de', 'title' => $subj, 'preheader' => $subj];
    }
    if (!$o) error_page(404, 'missing');
    echo mail_build($o)[0];
    exit;
}
if ($a === 'svapdf') {
    require_once __DIR__ . '/../app/pdf_form.php';
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="SVA_' . (sva_ordinary($Y) ? 'Lohnbescheinigung' : 'Lohndeklaration') . "_$Y.pdf\"");
    echo sva_pdf($Y);
    exit;
}
if ($a === 'yearpdf') {
    header('Content-Type: application/pdf');
    header("Content-Disposition: inline; filename=\"Jahresuebersicht_Lohn_$Y.pdf\"");
    echo year_pdf($Y);
    exit;
}

// ================================================================ Aktionen (POST)
if ($isPost && $a !== '') {
    check_csrf();
    $back = safe_back($_POST['back'] ?? null, $q());
    try {
        switch ($a) {
            // ---- Arbeitszeiten
            case 'entry_save':
                $date = (string)($_POST['date'] ?? '');
                if (!$E || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new RuntimeException('Datum fehlt.');
                if (month_locked($E['id'], $date)) throw new RuntimeException('Dieser Monat ist bereits abgerechnet.');
                $from = trim($_POST['time_from'] ?? ''); $to = trim($_POST['time_to'] ?? ''); $pause = max(0, (int)($_POST['pause_min'] ?? 0));
                $hours = ($from && $to) ? hours_from_times($from, $to, $pause) : round((float)str_replace(',', '.', $_POST['hours'] ?? '0'), 2);
                $exp = round((float)str_replace(',', '.', $_POST['expense'] ?? '0'), 2);
                if ($hours <= 0 && $exp == 0.0) throw new RuntimeException('Bitte Zeiten oder Stunden angeben.');
                if ($from && $to && ($ov = entry_overlap($E['id'], $date, $from, $to, (int)($_POST['id'] ?? 0))))
                    throw new RuntimeException('Diese Zeit überschneidet sich mit dem bestehenden Eintrag ' . $ov['time_from'] . '–' . $ov['time_to'] . ' am ' . fmt_date($date) . '.');
                $vals = [$date, $from ?: null, $to ?: null, $pause, $hours, $exp, trim($_POST['expense_note'] ?? ''), trim($_POST['note'] ?? ''), date('c')];
                $old = !empty($_POST['id']) ? entry_by_id((int)$_POST['id']) : null;
                if (!empty($_POST['id']) && (!$old || (int)$old['employee_id'] !== $E['id'] || month_locked($E['id'], $old['date']))) throw new RuntimeException('Eintrag kann nicht geändert werden.');
                $rc = store_receipt($_FILES['receipt'] ?? null);
                if ($old) {
                    db()->prepare('UPDATE entries SET date=?, time_from=?, time_to=?, pause_min=?, hours=?, expense=?, expense_note=?, note=?, updated_at=? WHERE id=?')->execute([...$vals, $old['id']]);
                    $eidNew = (int)$old['id'];
                } else {
                    db()->prepare("INSERT INTO entries (date, time_from, time_to, pause_min, hours, expense, expense_note, note, created_at, employee_id, source) VALUES (?,?,?,?,?,?,?,?,?,?,'admin')")->execute([...$vals, $E['id']]);
                    $eidNew = (int)db()->lastInsertId();
                }
                if ($rc) {
                    delete_receipt_file($old['receipt'] ?? null);
                    db()->prepare('UPDATE entries SET receipt=?, receipt_name=? WHERE id=?')->execute([$rc[0], $rc[1], $eidNew]);
                }
                [$yy, $mm] = array_map('intval', explode('-', $date));
                flash('Eintrag gespeichert (' . hrs($hours) . ' Std.).');
                redirect($q(['y' => $yy, 'm' => $mm]));
            case 'entry_del':
                $old = entry_by_id((int)$_POST['id']);
                if ($old && month_locked((int)$old['employee_id'], $old['date'])) throw new RuntimeException('Monat ist abgerechnet.');
                db()->prepare('DELETE FROM entries WHERE id=?')->execute([(int)$_POST['id']]);
                if ($old) delete_receipt_file($old['receipt']);
                flash('Eintrag gelöscht.');
                redirect($back);
            // ---- Absenzen
            case 'key_add':
                require_once __DIR__ . '/../app/keys.php';
                if (!$E) throw new RuntimeException('Person fehlt.');
                $kd = (string)($_POST['issued_at'] ?? '');
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $kd)) throw new RuntimeException('Abgabedatum fehlt.');
                $nos = array_values(array_filter(array_map('trim', (array)($_POST['key_no'] ?? [])), fn($x) => $x !== ''));
                if (!$nos) throw new RuntimeException('Bitte mindestens eine Schlüssel-Nr. angeben.');
                $ins = db()->prepare('INSERT INTO emp_keys (employee_id, key_no, system, label, qty, issued_at, note, created_at) VALUES (?,?,?,?,?,?,?,?)');
                foreach ((array)$_POST['key_no'] as $i => $no) {
                    if (trim((string)$no) === '') continue;
                    $ins->execute([$E['id'], trim((string)$no), trim((string)($_POST['system'][$i] ?? '')), trim((string)($_POST['label'][$i] ?? '')), max(1, (int)($_POST['qty'][$i] ?? 1)), $kd, trim((string)($_POST['note'] ?? '')), date('c')]);
                }
                app_log(count($nos) . ' Schlüssel an ' . emp_first($E) . ' abgegeben (' . fmt_date($kd) . '): ' . implode(', ', $nos));
                $msg = count($nos) . ' Schlüssel erfasst.';
                if (!empty($_POST['file'])) { key_receipt_file($E, 'issue', $kd, (string)($ME['name'] ?? '')); $msg .= ' Quittung unter Dokumente abgelegt.'; }
                flash($msg);
                redirect('?p=person&id=' . $E['id'] . '&kq=issue&kd=' . $kd . '#keys');
            case 'key_return':
                require_once __DIR__ . '/../app/keys.php';
                if (!$E) throw new RuntimeException('Person fehlt.');
                $kd = (string)($_POST['returned_at'] ?? '');
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $kd)) throw new RuntimeException('Rückgabedatum fehlt.');
                $ids = array_map('intval', (array)($_POST['ids'] ?? []));
                if (!$ids) throw new RuntimeException('Bitte die zurückgegebenen Schlüssel ankreuzen.');
                $up = db()->prepare('UPDATE emp_keys SET returned_at=? WHERE id=? AND employee_id=? AND returned_at IS NULL AND issued_at<=?');
                $n = 0;
                foreach ($ids as $kid) { $up->execute([$kd, $kid, $E['id'], $kd]); $n += $up->rowCount(); }
                if (!$n) throw new RuntimeException('Keine Schlüssel zurückgenommen (Rückgabe vor dem Abgabedatum?).');
                app_log("$n Schlüssel von " . emp_first($E) . ' zurückgenommen (' . fmt_date($kd) . ')');
                $msg = "$n Schlüssel als zurückgegeben erfasst.";
                if (!empty($_POST['file'])) { key_receipt_file($E, 'return', $kd, (string)($ME['name'] ?? '')); $msg .= ' Quittung unter Dokumente abgelegt.'; }
                flash($msg);
                redirect('?p=person&id=' . $E['id'] . '&kq=return&kd=' . $kd . '#keys');
            case 'key_del':
                if (!$E) throw new RuntimeException('Person fehlt.');
                db()->prepare('DELETE FROM emp_keys WHERE id=? AND employee_id=?')->execute([(int)$_POST['kid'], $E['id']]);
                app_log('Schlüssel-Eintrag bei ' . emp_first($E) . ' gelöscht');
                flash('Schlüssel-Eintrag gelöscht.');
                redirect('?p=person&id=' . $E['id'] . '#keys');
            case 'abs_preset':
                foreach (['abs_sick_wait' => '30', 'abs_sick_wait_pct' => '80', 'abs_sick_scale' => 'Zürcher Skala', 'abs_sick_pct' => '100', 'abs_sick_start' => 'ab Beginn (unbefristet, NAV Zürich)',
                          'abs_acc_wait_pct' => '80', 'abs_acc_after' => 'Versicherung zahlt Taggeld direkt', 'abs_acc_after_pct' => '80'] as $k => $v) set_setting($k, $v);
                app_log('Absenzen: Empfehlung Kanton Zürich übernommen');
                flash('Empfohlene Werte für den Kanton Zürich übernommen.');
                redirect('?p=settings&tab=Absenzen');
            case 'exp_approve':
            case 'exp_reject':
                $en = entry_by_id((int)($_POST['id'] ?? 0));
                if (!$en || (float)$en['expense'] == 0.0) throw new RuntimeException('Eintrag nicht gefunden.');
                if (month_locked((int)$en['employee_id'], $en['date'])) throw new RuntimeException('Der Monat ist bereits abgerechnet.');
                $ee = employee((int)$en['employee_id']);
                $by = (string)($ME['name'] ?? '');
                $ok = $a === 'exp_approve';
                $reason = trim((string)($_POST['reason'] ?? ''));
                if (!$ok && $reason === '') throw new RuntimeException('Bitte eine kurze Begründung angeben – sie geht an ' . ($ee ? emp_first($ee) : 'die Person') . '.');
                db()->prepare('UPDATE entries SET exp_status=?, exp_reason=?, exp_by=?, exp_at=? WHERE id=?')->execute([$ok ? 'approved' : 'rejected', $ok ? null : $reason, $by, date('c'), $en['id']]);
                $msg = 'Spesen ' . ($ee ? emp_first($ee) . ' ' : '') . fmt_date($en['date']) . ' (CHF ' . chf((float)$en['expense']) . ') ' . ($ok ? 'genehmigt' : 'abgelehnt');
                if ($ok && !empty($_POST['file']) && exp_file_receipt($en, $by)) $msg .= ', Beleg unter Dokumente abgelegt';
                app_log($msg . ($ok ? '' : ": $reason"));
                if ($ee && !empty($_POST['notify'])) { $r = mail_exp_decision($ee, $en, $ok, $reason); $msg .= $r === true ? ', ' . emp_first($ee) . ' per Mail informiert' : ''; }
                flash($msg . '.');
                redirect($back);
            case 'absence_add':
                $date = (string)($_POST['date'] ?? '');
                if (!$E || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new RuntimeException('Datum fehlt.');
                if (month_locked($E['id'], $date)) throw new RuntimeException('Dieser Monat ist bereits abgerechnet.');
                $kind = isset(ABSENCE_KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : throw new RuntimeException('Art wählen.');
                $h = round((float)str_replace(',', '.', $_POST['hours'] ?? '0'), 2);
                $pctIn = trim((string)($_POST['pct'] ?? ''));
                $why = '';
                if ($pctIn === '') { [$pct, $why] = abs_suggest($E, $kind, $date); } else $pct = (float)str_replace(',', '.', $pctIn);
                $pct = max(0, min(100, $pct));
                if ($h <= 0 || $h > 14) throw new RuntimeException('Stunden angeben (max. 14).');
                db()->prepare("INSERT INTO absences (employee_id, date, kind, hours, pct, note, source, created_at) VALUES (?,?,?,?,?,?,'admin',?)")
                    ->execute([$E['id'], $date, $kind, $h, $pct, trim($_POST['note'] ?? ''), date('c')]);
                app_log('Absenz ' . ABSENCE_KINDS[$kind] . ' ' . emp_first($E) . ' ' . fmt_date($date) . ': ' . hrs($h) . " Std. ($pct %)");
                [$yy, $mm] = array_map('intval', explode('-', $date));
                flash(ABSENCE_KINDS[$kind] . ' am ' . fmt_date($date) . ' erfasst' . ($why !== '' ? ' – Lohn ' . rtrim(rtrim(number_format($pct, 1, '.', ''), '0'), '.') . ' %: ' . $why : '') . '.');
                redirect($q(['y' => $yy, 'm' => $mm]) . '#abs');
            case 'absence_del':
                $st = db()->prepare('SELECT * FROM absences WHERE id=?'); $st->execute([(int)$_POST['id']]);
                $old = $st->fetch();
                if ($old && month_locked((int)$old['employee_id'], $old['date'])) throw new RuntimeException('Monat ist abgerechnet.');
                db()->prepare('DELETE FROM absences WHERE id=?')->execute([(int)$_POST['id']]);
                flash('Absenz gelöscht.');
                redirect($back);
            // ---- Zusätzliche Positionen
            case 'extra_add':
                if (payslip_for($E['id'], $Y, $M)) throw new RuntimeException('Monat ist abgerechnet.');
                $amt = (float)str_replace(',', '.', $_POST['amount'] ?? '0');
                if (!in_array($_POST['kind'] ?? '', ['spesen', 'zulage', 'abzug'], true) || $amt == 0.0) throw new RuntimeException('Art und Betrag angeben.');
                db()->prepare('INSERT INTO extras (employee_id, year, month, kind, label, amount) VALUES (?,?,?,?,?,?)')->execute([$E['id'], $Y, $M, $_POST['kind'], trim($_POST['label'] ?? ''), $amt]);
                flash('Position hinzugefügt.');
                redirect($back);
            case 'extra_del':
                if (payslip_for($E['id'], $Y, $M)) throw new RuntimeException('Monat ist abgerechnet.');
                db()->prepare('DELETE FROM extras WHERE id=? AND employee_id=?')->execute([(int)$_POST['id'], $E['id']]);
                redirect($back);
            // ---- Abrechnungen
            case 'payslip_create':
                $pd = (string)($_POST['pay_date'] ?? '');
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pd)) throw new RuntimeException('Zahltag fehlt.');
                $row = create_payslip($E, $Y, $M, $pd);
                $msg = 'Abrechnung erstellt.';
                $painAtt = setting('mail_pain_admins') !== '0' ? pain_attachment($row) : null;
                $viaReport = false;
                if (!empty($_POST['send'])) {
                    $r = mail_payslip($row, $painAtt);
                    $viaReport = $r === true && setting('mail_admin_report') !== '0' && isset(admin_emails()[(string)creator_email()]);
                    $msg .= $r === true ? ' Mail an ' . emp_first($E) . ' versendet.' : ' Mail NICHT versendet: ' . $r;
                }
                if ($painAtt && ($viaReport || mail_pain_admins($row, $painAtt))) {
                    db()->prepare('UPDATE payslips SET pain_at=? WHERE id=?')->execute([date('c'), $row['id']]);
                    $msg .= ' Die Zahlungsdatei ist per Mail an dich unterwegs (' . creator_email() . ') – im E-Banking hochladen.';
                } else {
                    $msg .= ' Jetzt die Zahlungsdatei herunterladen und im E-Banking hochladen.';
                }
                flash($msg);
                redirect($back);
            case 'payslip_mail':
                $r = mail_payslip(payslip_by_id((int)$_POST['id']));
                flash($r === true ? 'Mail versendet.' : 'Fehler: ' . $r, $r === true ? 'ok' : 'err');
                redirect($back);
            case 'payslip_paid':
                db()->prepare('UPDATE payslips SET paid_at=? WHERE id=?')->execute([empty($_POST['undo']) ? date('c') : null, (int)$_POST['id']]);
                redirect($back);
            case 'payslip_del':
                delete_payslip((int)$_POST['id']);
                flash('Abrechnung gelöscht – der Monat ist wieder offen.');
                redirect($back);
            case 'exit_toggle':
                $key = (string)($_POST['key'] ?? '');
                $pid = (int)($_POST['id'] ?? 0);
                if (!in_array($key, ['la', 'sva', 'keys', 'cert'], true) || !employee($pid)) throw new RuntimeException('Unbekannter Punkt.');
                $k = "_exit_{$pid}_$key";
                set_setting($k, setting($k) === '' ? date('c') : '');
                redirect("?p=person&id=$pid#austritt");
            case 'akonto_add':
                $yy = (int)($_POST['y'] ?? $Y);
                $on = (string)($_POST['paid_on'] ?? '');
                $amt = round((float)str_replace(["'", '’', ','], ['', '', '.'], (string)($_POST['amount'] ?? '0')), 2);
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $on) || $amt <= 0) throw new RuntimeException('Datum und Betrag angeben.');
                db()->prepare('INSERT INTO sva_akonto (year, paid_on, amount, note, created_at) VALUES (?,?,?,?,?)')->execute([$yy, $on, $amt, trim((string)($_POST['note'] ?? '')), date('c')]);
                app_log("SVA-Akonto $yy: CHF " . chf($amt) . ' erfasst');
                redirect("?p=year&y=$yy#akonto");
            case 'akonto_del':
                $yy = (int)($_POST['y'] ?? $Y);
                db()->prepare('DELETE FROM sva_akonto WHERE id=? AND year=?')->execute([(int)($_POST['id'] ?? 0), $yy]);
                app_log("SVA-Akonto $yy: Eintrag gelöscht");
                redirect("?p=year&y=$yy#akonto");
            case 'close_toggle':
                $key = (string)($_POST['key'] ?? '');
                if (!in_array($key, ['sva', 'uvg', 'rates', 'backup', 'la_all', 'akonto'], true)) throw new RuntimeException('Unbekannter Punkt.');
                $yy = (int)($_POST['y'] ?? $Y);
                $keys = $key === 'la_all' ? array_map(fn($e) => 'la_' . $e['id'], employees()) : [$key];
                $on = setting("_close_{$yy}_{$keys[0]}") === '';
                foreach ($keys as $k) set_setting("_close_{$yy}_$k", $on ? date('c') : '');
                app_log("Jahresabschluss $yy: $key " . ($on ? 'erledigt' : 'wieder offen'));
                redirect("?p=year&y=$yy#abschluss");
            case 'emp_save':
                $id = (int)($_POST['id'] ?? 0);
                $cur = $id ? employee($id) : [];
                $vals = def_values(employee_def(), $_POST['emp'] ?? [], $cur ?: []);
                if ($vals['emp_name'] === '') throw new RuntimeException('Name fehlt.');
                $mutMsg = '';
                if (!$id) {
                    $id = save_employee(null, $vals);
                } else {
                    // Gültig ab: leer = Korrektur (heute gültiger Wert), sonst Änderung ab Monat
                    $from = preg_match('/^(\d{4})-(\d{2})$/', (string)($_POST['valid_from'] ?? ''), $vm) && ($_POST['mode'] ?? '') === 'from' ? "$vm[1]-$vm[2]-01" : null;
                    // Verglichen wird mit den heute gültigen Werten, die im Formular angezeigt wurden:
                    // nur tatsächlich geänderte Felder werden gespeichert
                    $changes = [];
                    // nur Felder, die im Formular waren (Lohn, Zeiten und Adresse laufen über Zeiträume)
                    $keys = array_filter(explode(',', (string)($_POST['emp_keys'] ?? '')));
                    foreach (employee_def() as $k => $def) if ((!$keys || in_array($k, $keys, true)) && (string)$vals[$k] !== (string)($cur[$k] ?? '')) $changes[$k] = $vals[$k];
                    save_employee_changes($id, $changes, $from, trim((string)($_POST['mut_note'] ?? '')));
                    if ($changes && $from) $mutMsg = ' ' . count($changes) . ' Änderung(en) gelten ab ' . fmt_date($from) . '.';
                    elseif (!$changes) $mutMsg = ' Keine Änderungen.';
                }
                if (!empty($_POST['color']) && preg_match('/^#[0-9a-f]{6}$/i', $_POST['color'])) db()->prepare('UPDATE employees SET color=? WHERE id=?')->execute([$_POST['color'], $id]);
                app_log('Person gespeichert: ' . $vals['emp_name']);
                $ew = emp_at(employee($id)); $warn = min_wage_warning((float)$ew['rate_hour'], null, (string)($ew['emp_nav_cat'] ?? 'ungelernt'));
                flash('Gespeichert.' . $mutMsg . ($warn ? ' ' . $warn : ''), $warn ? 'warn' : 'ok');
                redirect('?p=person&id=' . $id);
            case 'emp_notify':
                $ne = employee((int)($_POST['id'] ?? 0));
                if (!$ne) throw new RuntimeException('Person nicht gefunden.');
                $all = admin_recipients();
                $sel = array_values(array_intersect(array_map('intval', (array)($_POST['admins'] ?? [])), array_keys($all)));
                if (!$sel) throw new RuntimeException('Bitte mindestens einen Admin wählen.');
                sort($sel);
                $keys = array_keys($all); sort($keys);
                save_employee((int)$ne['id'], array_merge($ne['_base'], ['notify_admins' => $sel === $keys ? '' : implode(',', $sel)]));
                app_log('Mail-Empfänger für ' . emp_first($ne) . ': ' . implode(', ', array_map(fn($i) => $all[$i][1], $sel)));
                flash('Gespeichert.');
                redirect('?p=person&id=' . $ne['id'] . '#t-stamm');
            case 'emp_color':
                $ce = employee((int)($_POST['id'] ?? 0));
                if (!$ce || !preg_match('/^#[0-9a-f]{6}$/i', (string)($_POST['color'] ?? ''))) throw new RuntimeException('Farbe wählen.');
                db()->prepare('UPDATE employees SET color=? WHERE id=?')->execute([$_POST['color'], $ce['id']]);
                flash('Farbe gespeichert.');
                redirect('?p=person&id=' . $ce['id'] . '#farbe');
            case 'contract_save':
                $cur = employee((int)($_POST['id'] ?? 0));
                if (!$cur) throw new RuntimeException('Person fehlt.');
                $ct = def_values(array_filter(employee_def(), fn($k) => str_starts_with($k, 'ct_'), ARRAY_FILTER_USE_KEY), $_POST['ct'] ?? [], $cur);
                save_employee_changes((int)$cur['id'], array_filter($ct, fn($v, $k) => (string)$v !== (string)$cur[$k], ARRAY_FILTER_USE_BOTH));
                if (!empty($_POST['open'])) redirect('?a=contractpdf&e=' . $cur['id']);
                flash('Vertragsangaben gespeichert.');
                redirect('?p=person&id=' . $cur['id'] . '#vertrag');
            case 'pz_save':
            case 'pz_create':
            case 'pz_delete':
                $g = (string)($_POST['g'] ?? '');
                if (!isset(pz_groups()[$g])) throw new RuntimeException('Unbekannter Bereich.');
                $pzE = pz_groups()[$g][0] === 'emp' ? employee((int)($_POST['eid'] ?? 0)) : null;
                if (pz_groups()[$g][0] === 'emp' && !$pzE) throw new RuntimeException('Person fehlt.');
                $pzId = $pzE ? (int)$pzE['id'] : null;
                $who = $pzE ? emp_first($pzE) . ': ' : '';
                if ($a === 'pz_save') {
                    $from = (string)($_POST['from'] ?? '');
                    $vals = def_values(array_intersect_key(pz_defs($g), array_flip(pz_fields($g))), $_POST['pz'] ?? [], []);
                    if ($g === 'stamm' && trim($vals['emp_name']) === '') throw new RuntimeException('Name fehlt.');
                    pz_save($g, $pzId, $from, $vals);
                    app_log($who . pz_groups()[$g][1] . ' gespeichert (Zeitraum ' . ($from ? 'ab ' . fmt_date($from) : 'seit Beginn') . ')');
                    $mw = $g === 'lohn' ? min_wage_warning((float)$vals['rate_hour'], $from ? (int)substr($from, 0, 4) : null, (string)($vals['emp_nav_cat'] ?? 'ungelernt')) : '';
                    $done = $from ? (int)db()->query('SELECT COUNT(*) FROM payslips WHERE imported=0 AND (year*100+month)>=' . ((int)substr($from, 0, 4) * 100 + (int)substr($from, 5, 2)) . ($pzId ? " AND employee_id=$pzId" : ''))->fetchColumn() : 0;
                    flash('Zeitraum gespeichert.' . ($mw ? " $mw" : '') . ($done ? " Hinweis: $done bereits erstellte Abrechnung(en) in diesem Zeitraum bleiben unverändert – bei Bedarf löschen und neu erstellen." : ''), $mw || $done ? 'warn' : 'ok');
                } elseif ($a === 'pz_create') {
                    if (!preg_match('/^(\d{4})-(\d{2})$/', (string)($_POST['valid_from'] ?? ''), $mm)) throw new RuntimeException('Bitte Monat wählen.');
                    $from = "$mm[1]-$mm[2]-01";
                    pz_create($g, $pzId, $from, trim((string)($_POST['note'] ?? '')));
                    app_log($who . 'neuer Zeitraum ' . pz_groups()[$g][1] . ' ab ' . fmt_date($from));
                    flash('Neuer Zeitraum ab ' . fmt_date($from) . ' erstellt – jetzt die neuen Werte erfassen und speichern.');
                    $back = preg_replace('/#.*$/', '', $back) . '&pz_' . $g . '=' . $from . (str_contains($back, '#') ? substr($back, strpos($back, '#')) : '');
                } else {
                    $from = (string)($_POST['from'] ?? '');
                    pz_delete($g, $pzId, $from);
                    app_log($who . 'Zeitraum ' . pz_groups()[$g][1] . ' ab ' . fmt_date($from) . ' gelöscht');
                    flash('Zeitraum gelöscht.');
                }
                redirect($back);
            case 'pz_notice_mail':
                $pe = employee((int)($_POST['e'] ?? 0));
                if (!$pe) throw new RuntimeException('Person fehlt.');
                $from = preg_match('/^\d{4}-\d{2}-01$/', $_POST['from'] ?? '') ? $_POST['from'] : throw new RuntimeException('Zeitraum fehlt.');
                $lang = lang_ok($pe['emp_lang']);
                $M = [
                    'de' => ['Anpassung deiner Anstellungsbedingungen ab %s', 'Hallo %s', 'ab dem %s gelten für deine Anstellung neue Bedingungen. Die Einzelheiten findest du in der Mitteilung im Anhang.', 'Herzliche Grüsse'],
                    'en' => ['Change to your terms of employment from %s', 'Hello %s', 'From %s, new terms apply to your employment. You will find the details in the attached notice.', 'Kind regards'],
                    'fr' => ['Modification de tes conditions de travail dès le %s', 'Bonjour %s', 'Dès le %s, de nouvelles conditions s’appliquent à ton emploi. Tu trouves les détails dans la communication en annexe.', 'Meilleures salutations'],
                    'it' => ['Modifica delle tue condizioni di lavoro dal %s', 'Ciao %s', 'dal %s valgono nuove condizioni per il tuo impiego. Trovi i dettagli nella comunicazione allegata.', 'Cordiali saluti'],
                    'es' => ['Cambio de tus condiciones de trabajo a partir del %s', 'Hola %s', 'A partir del %s se aplican nuevas condiciones a tu empleo. Encontrarás los detalles en la comunicación adjunta.', 'Un saludo cordial'],
                    'pt' => ['Alteração das tuas condições de trabalho a partir de %s', 'Olá %s', 'A partir de %s aplicam-se novas condições ao teu contrato. Encontras os detalhes na comunicação em anexo.', 'Com os melhores cumprimentos'],
                ][$lang];
                [$html, $text] = mail_build(['lang' => $lang, 'accent' => $pe['color'], 'title' => sprintf($M[0], fmt_date($from)), 'hello' => sprintf($M[1], emp_first($pe)),
                    'paras' => [sprintf($M[2], fmt_date($from))], 'regards' => $M[3], 'signature' => mail_signature($lang)]);
                $r = send_mail($pe['emp_email'], sprintf($M[0], fmt_date($from)), $text, [['Mitteilung_' . substr($from, 0, 7) . '.pdf', pz_notice_pdf($pe, $from), 'application/pdf']], null, $html);
                app_log('Mitteilung Anstellungsbedingungen ab ' . fmt_date($from) . ' an ' . emp_first($pe) . ': ' . ($r === true ? 'gesendet' : $r));
                flash($r === true ? 'Mitteilung an ' . $pe['emp_email'] . ' gesendet.' : 'Mail nicht gesendet: ' . $r, $r === true ? 'ok' : 'err');
                redirect($back);
            case 'recurring_add':
                $eid = (int)($_POST['employee_id'] ?? 0);
                if (!employee($eid)) throw new RuntimeException('Person fehlt.');
                $kind = isset(RECURRING_KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : throw new RuntimeException('Art wählen.');
                $amt = abs((float)str_replace([',', "'", '’'], ['.', '', ''], $_POST['amount'] ?? ''));
                if ($amt <= 0) throw new RuntimeException('Betrag fehlt.');
                if (!preg_match('/^\d{4}-\d{2}$/', $_POST['valid_from'] ?? '')) throw new RuntimeException('Bitte Monat wählen.');
                $to = preg_match('/^\d{4}-\d{2}$/', $_POST['valid_to'] ?? '') ? $_POST['valid_to'] . '-01' : null;
                if ($to && $to < $_POST['valid_from'] . '-01') throw new RuntimeException('«Bis» liegt vor «Ab».');
                db()->prepare('INSERT INTO recurring (employee_id, kind, label, amount, valid_from, valid_to, created_at) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$eid, $kind, trim($_POST['label'] ?? ''), $amt, $_POST['valid_from'] . '-01', $to, date('c')]);
                flash('Wiederkehrende Position gespeichert.');
                redirect($back);
            case 'recurring_del':
                db()->prepare('DELETE FROM recurring WHERE id=?')->execute([(int)$_POST['id']]);
                flash('Position gelöscht.');
                redirect($back);
            case 'emp_active':
                db()->prepare('UPDATE employees SET active=? WHERE id=?')->execute([(int)!empty($_POST['active']), (int)$_POST['id']]);
                flash(!empty($_POST['active']) ? 'Person aktiviert.' : 'Person deaktiviert – der Erfassungslink funktioniert nicht mehr.');
                redirect('?p=person&id=' . (int)$_POST['id']);
            case 'emp_link_mail':
                $le = employee((int)$_POST['id']);
                if (!$le) throw new RuntimeException('Person nicht gefunden.');
                $to = trim((string)($_POST['to'] ?? ''));
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Bitte eine gültige E-Mail-Adresse angeben.');
                $r = mail_emp_link($le, $to, $_POST['lang'] ?? null);
                if ($r !== true) throw new RuntimeException('Mail konnte nicht gesendet werden: ' . (is_string($r) ? $r : 'unbekannter Fehler'));
                app_log('Link zur Erfassungsseite von ' . emp_first($le) . " an $to gemailt");
                flash('Link zur Erfassungsseite an ' . $to . ' gesendet.');
                redirect('?p=person&id=' . $le['id'] . '#qrsec');
            case 'emp_link_until':
                $until = trim((string)($_POST['until'] ?? ''));
                if ($until !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) || !strtotime($until))) throw new RuntimeException('Ungültiges Datum.');
                $id = (int)$_POST['id'];
                if (!($le = employee($id))) throw new RuntimeException('Person nicht gefunden.');
                db()->prepare('UPDATE employees SET token_until=? WHERE id=?')->execute([$until !== '' ? $until : null, $id]);
                app_log('Erfassungslink ' . emp_first($le) . ': ' . ($until !== '' ? 'gültig bis ' . fmt_date($until) : 'unbegrenzt'));
                flash($until !== '' ? 'Der Link gilt bis ' . fmt_date($until) . '.' : 'Der Link gilt unbegrenzt.');
                redirect('?p=person&id=' . $id . '#qrsec');
            case 'emp_token':
                db()->prepare('UPDATE employees SET token=? WHERE id=?')->execute([bin2hex(random_bytes(12)), (int)$_POST['id']]);
                flash('Neuer Link erstellt – der alte QR-Code funktioniert nicht mehr. Bitte neue Karte drucken.');
                redirect('?p=person&id=' . (int)$_POST['id'] . '#qrsec');
            // ---- Einstellungen
            case 'settings_save':
                // Felder mit Zeiträumen (Anschrift, Sätze) werden nur im Zeitraum-Editor geändert
                $vals = def_values(array_filter(settings_def(), fn($d, $k) => $d[2] === ($_POST['group'] ?? '') && !in_array($k, pz_global_fields(), true), ARRAY_FILTER_USE_BOTH), $_POST, settings_raw());
                foreach ($vals as $k => $v) set_setting($k, $v);
                flash('Einstellungen gespeichert.');
                redirect('?p=settings&tab=' . urlencode($_POST['tab'] ?? ''));
            case 'doc_upload':
                $f = $_FILES['files'] ?? null;
                if (!$f || !is_array($f['name']) || ($f['error'][0] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Bitte Datei wählen.');
                $cat = isset(DOC_CATEGORIES[$_POST['category'] ?? '']) ? $_POST['category'] : 'sonstiges';
                $n = count($f['name']);
                $meta = ['employee_id' => (int)($_POST['employee_id'] ?? 0), 'category' => $cat, 'year' => (int)($_POST['year'] ?? 0),
                         'doc_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['doc_date'] ?? '') ? $_POST['doc_date'] : null,
                         'title' => $n === 1 ? trim($_POST['title'] ?? '') : '', 'note' => trim($_POST['note'] ?? ''), 'visible_emp' => !empty($_POST['visible_emp'])];
                $ok = 0; $errs = [];
                for ($i = 0; $i < $n; $i++) {
                    if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                    try { store_document(['name' => $f['name'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]], $meta); $ok++; }
                    catch (RuntimeException $ex) { $errs[] = $ex->getMessage(); }
                }
                app_log("$ok Dokument(e) abgelegt (" . DOC_CATEGORIES[$cat] . ')');
                flash("$ok Dokument(e) abgelegt." . ($errs ? ' Fehler: ' . implode('; ', $errs) : ''), $errs && !$ok ? 'err' : 'ok');
                redirect($back);
            case 'doc_visible':
                $d = document((int)$_POST['id']);
                if (!$d || !$d['employee_id']) throw new RuntimeException('Nur Dokumente einer Person können freigegeben werden.');
                db()->prepare('UPDATE documents SET visible_emp=? WHERE id=?')->execute([$d['visible_emp'] ? 0 : 1, $d['id']]);
                app_log('Dokument «' . $d['title'] . '» ' . ($d['visible_emp'] ? 'nicht mehr' : 'jetzt') . ' für Mitarbeitende sichtbar');
                redirect($back);
            case 'doc_del':
                $d = document((int)$_POST['id']);
                delete_document((int)$_POST['id']);
                if ($d) app_log('Dokument gelöscht: ' . $d['title']);
                flash('Dokument gelöscht.');
                redirect($back);
            case 'la_mail':
                $target = employee((int)($_POST['e'] ?? 0));
                if (!$target) throw new RuntimeException('Person fehlt.');
                $r = mail_lohnausweis($target, $Y);
                flash($r === true ? "Lohnausweis $Y an " . emp_first($target) . ' versendet.' : 'Fehler: ' . $r, $r === true ? 'ok' : 'err');
                redirect('?p=year&y=' . $Y);
            case 'mail_test':
                $to = trim($_POST['to'] ?? '') ?: ($ME['email'] ?? '');
                $r = send_admin_mail($to, 'Testmail ' . app_name(), ['hello' => 'Hallo ' . $ME['name'], 'paras' => ['Der Mailversand funktioniert. Diese Testmail wurde am ' . date('d.m.Y') . ' um ' . date('H:i') . ' versendet.'], 'button' => [app_name() . ' öffnen', base_url()], 'regards' => 'Herzliche Grüsse', 'signature' => mail_signature('de')]);
                flash($r === true ? "Testmail an $to versendet." : 'Fehler: ' . $r, $r === true ? 'ok' : 'err');
                redirect('?p=settings&tab=Mail');
            // ---- Admins
            case 'user_invite':
                $name = trim($_POST['name'] ?? ''); $email = trim($_POST['email'] ?? '');
                if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Name und gültige E-Mail angeben.');
                $tok = bin2hex(random_bytes(20));
                db()->prepare('INSERT INTO users (name, email, invite_token, invite_until, created_at) VALUES (?,?,?,?,?)')
                    ->execute([$name, $email, $tok, date('c', strtotime('+7 days')), date('c')]);
                $r = mail_invite(['name' => $name, 'email' => $email], $tok, $ME['name']);
                app_log("Admin eingeladen: $name");
                flash($r === true ? "Einladung an $email versendet." : "Konto angelegt, aber Mail fehlgeschlagen ($r). Einladungslink: " . base_url() . "/index.php?a=invite&t=$tok", $r === true ? 'ok' : 'err');
                redirect('?p=settings&tab=admins');
            case 'user_reinvite':
                $tok = bin2hex(random_bytes(20));
                db()->prepare('UPDATE users SET invite_token=?, invite_until=? WHERE id=?')->execute([$tok, date('c', strtotime('+7 days')), (int)$_POST['id']]);
                $st = db()->prepare('SELECT * FROM users WHERE id=?'); $st->execute([(int)$_POST['id']]);
                $u = $st->fetch();
                $r = mail_invite($u, $tok, $ME['name']);
                flash($r === true ? 'Einladung erneut versendet.' : "Mail fehlgeschlagen. Link: " . base_url() . "/index.php?a=invite&t=$tok", $r === true ? 'ok' : 'err');
                redirect('?p=settings&tab=admins');
            case 'user_del':
                if ((int)$_POST['id'] === (int)$ME['id']) throw new RuntimeException('Du kannst dich nicht selbst entfernen.');
                db()->prepare('DELETE FROM users WHERE id=?')->execute([(int)$_POST['id']]);
                app_log('Admin entfernt');
                flash('Admin entfernt.');
                redirect('?p=settings&tab=admins');
            case 'pw_change':
                if ($ME['pw_hash'] && !password_verify($_POST['old'] ?? '', $ME['pw_hash'])) throw new RuntimeException('Bisheriges Passwort falsch.');
                if (strlen($_POST['new'] ?? '') < 10) throw new RuntimeException('Neues Passwort mindestens 10 Zeichen.');
                db()->prepare('UPDATE users SET pw_hash=? WHERE id=?')->execute([password_hash($_POST['new'], PASSWORD_DEFAULT), $ME['id']]);
                session_regenerate_id(true);
                app_log('Passwort geändert');
                flash('Passwort geändert.');
                redirect('?p=account');
            case 'profile_save':
                $email = trim($_POST['email'] ?? '');
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('E-Mail ungültig.');
                db()->prepare('UPDATE users SET name=?, email=?, lang=? WHERE id=?')->execute([trim($_POST['name'] ?? '') ?: $ME['name'], $email, lang_ok($_POST['lang'] ?? 'de'), $ME['id']]);
                flash('Profil gespeichert.');
                redirect('?p=account');
            case 'rem_add':
                require_once __DIR__ . '/../app/reminders.php';
                $list = reminders();
                $list[] = $nr = reminder_from_post($_POST);
                reminders_save($list);
                app_log('Erinnerung angelegt: ' . reminder_describe($nr));
                flash('Erinnerung gespeichert. Nächste: ' . reminder_next($nr)->format('d.m.Y H:i') . ' Uhr.');
                redirect('?p=settings&tab=Erinnerungen#eigene');
            case 'rem_del':
            case 'rem_toggle':
            case 'rem_test':
                require_once __DIR__ . '/../app/reminders.php';
                $rid = (string)($_POST['id'] ?? '');
                $list = reminders();
                $hit = null;
                foreach ($list as $i => $r) if ($r['id'] === $rid) $hit = $i;
                if ($hit === null) throw new RuntimeException('Erinnerung nicht gefunden.');
                if ($a === 'rem_del') { app_log('Erinnerung gelöscht: ' . reminder_describe($list[$hit])); array_splice($list, $hit, 1); reminders_save($list); flash('Erinnerung gelöscht.'); }
                elseif ($a === 'rem_toggle') { $list[$hit]['on'] = empty($list[$hit]['on']); reminders_save($list); flash($list[$hit]['on'] ? 'Erinnerung eingeschaltet.' : 'Erinnerung pausiert.'); }
                else { $r = reminder_send($list[$hit], new DateTimeImmutable()); flash($r === true ? 'Testmail an ' . reminder_user($list[$hit])['email'] . ' gesendet.' : 'Fehler: ' . $r, $r === true ? 'ok' : 'err'); }
                redirect('?p=settings&tab=Erinnerungen#eigene');
            case 'employer_logo_save':
                if (!empty($_POST['logo_remove'])) { logo_remove('employer'); app_log('Arbeitgeberlogo entfernt'); flash('Logo entfernt.'); }
                elseif (($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) { logo_store($_FILES['logo']['tmp_name'], (string)$_FILES['logo']['name'], 'employer'); app_log('Arbeitgeberlogo hochgeladen'); flash('Logo gespeichert – es erscheint ab sofort auf den PDFs.'); }
                else throw new RuntimeException('Bitte eine Bilddatei wählen.');
                redirect('?p=settings&tab=Arbeitgeber#elogo');
            case 'branding_save':
                $nm = trim((string)($_POST['app_name'] ?? ''));
                if (mb_strlen($nm) > 40) throw new RuntimeException('Der Name darf höchstens 40 Zeichen lang sein.');
                set_setting('app_name', $nm);
                if (!empty($_POST['logo_remove'])) { logo_remove(); app_log('Logo entfernt'); }
                if (($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) { logo_store($_FILES['logo']['tmp_name'], (string)$_FILES['logo']['name']); app_log('Logo hochgeladen'); }
                elseif (($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) throw new RuntimeException('Logo konnte nicht hochgeladen werden (zu gross?).');
                app_log('Name der Anwendung: ' . app_name());
                flash('Name und Logo gespeichert.');
                redirect('?p=settings&tab=system');
            case 'backup_send':
                require_once __DIR__ . '/../app/backup.php';
                $r = backup_send();
                app_log('Backup per Mail ' . ($r === true ? 'versendet' : 'fehlgeschlagen'));
                flash($r === true ? 'Backup an ' . (setting('backup_email') ?: setting('employer_email')) . ' versendet.' : 'Backup: ' . $r, $r === true ? 'ok' : 'err');
                redirect('?p=settings&tab=Backup');
            case 'backup_webdav':
                require_once __DIR__ . '/../app/webdav.php';
                $r = backup_webdav();
                app_log('Backup auf WebDAV ' . ($r === true ? 'gesichert' : 'fehlgeschlagen'));
                flash($r === true ? 'Backup auf dem WebDAV-Speicher gesichert.' : 'Backup: ' . $r, $r === true ? 'ok' : 'err');
                redirect('?p=settings&tab=Backup');
            case 'backup_download':
                require_once __DIR__ . '/../app/backup.php';
                [$path] = backup_build(true, setting('backup_password'));
                app_log('Backup heruntergeladen');
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="' . backup_filename() . '"');
                header('Content-Length: ' . filesize($path));
                readfile($path);
                @unlink($path);
                exit;
            case 'backup_restore':
                require_once __DIR__ . '/../app/backup.php';
                if (empty($_POST['confirm'])) throw new RuntimeException('Bitte bestätigen, dass die Daten ersetzt werden.');
                [$n, $safety] = backup_restore(backup_upload(), (string)($_POST['backup_pw'] ?? ''));
                $who = $ME['name'];
                app_log('Backup eingespielt (' . $n . ' Dateien' . ($safety ? ', vorheriger Stand: data/restore/' . basename($safety) : '') . ')', $who);
                $_SESSION = []; session_destroy(); session_start_safe();
                flash('Backup eingespielt. Bitte mit den Zugangsdaten aus dem Backup anmelden.');
                redirect('./');
            case 'totp_start':
                $_SESSION['totp_pending'] = totp_new_secret();
                redirect('?p=account#mfa');
            case 'totp_cancel':
                unset($_SESSION['totp_pending']);
                redirect('?p=account#mfa');
            case 'totp_confirm':
                $sec = (string)($_SESSION['totp_pending'] ?? '');
                $step = $sec !== '' ? totp_verify($sec, (string)($_POST['code'] ?? '')) : false;
                if ($step === false) throw new RuntimeException('Code stimmt nicht. Uhrzeit des Handys prüfen und den aktuellen Code eingeben.');
                [$codes, $hashes] = totp_recovery_new();
                db()->prepare('UPDATE users SET totp_secret=?, totp_last=?, totp_recovery=? WHERE id=?')->execute([$sec, $step, json_encode($hashes), $ME['id']]);
                unset($_SESSION['totp_pending']);
                $_SESSION['totp_codes'] = $codes;
                $_SESSION['strong'] = true;
                app_log('Zwei-Faktor-Anmeldung eingerichtet');
                flash('Zwei-Faktor-Anmeldung eingerichtet.');
                redirect('?p=account#mfa');
            case 'totp_codes':
                if (!totp_check_user($ME, (string)($_POST['code'] ?? ''))) throw new RuntimeException('Code stimmt nicht.');
                if (!empty($_POST['remove'])) {
                    if (totp_required() && !user_passkeys((int)$ME['id'])) throw new RuntimeException('Ein zweiter Faktor ist für Admins Pflicht – zuerst einen Passkey einrichten.');
                    db()->prepare('UPDATE users SET totp_secret=NULL, totp_last=0, totp_recovery=NULL WHERE id=?')->execute([$ME['id']]);
                    app_log('Zwei-Faktor-Anmeldung entfernt');
                    flash('Zwei-Faktor-Anmeldung entfernt.');
                    redirect('?p=account#mfa');
                }
                [$codes, $hashes] = totp_recovery_new();
                db()->prepare('UPDATE users SET totp_recovery=? WHERE id=?')->execute([json_encode($hashes), $ME['id']]);
                $_SESSION['totp_codes'] = $codes;
                app_log('Neue Wiederherstellungscodes erstellt');
                redirect('?p=account#mfa');
            case 'totp_reset':
                $id = (int)($_POST['id'] ?? 0);
                if ($id === (int)$ME['id']) throw new RuntimeException('Die eigene Zwei-Faktor-Anmeldung änderst du unter «Mein Konto».');
                $st = db()->prepare('SELECT name FROM users WHERE id=?'); $st->execute([$id]);
                $nm = (string)$st->fetchColumn();
                db()->prepare('UPDATE users SET totp_secret=NULL, totp_last=0, totp_recovery=NULL WHERE id=?')->execute([$id]);
                db()->prepare('DELETE FROM passkeys WHERE user_id=?')->execute([$id]);
                app_log('Zweiter Faktor zurückgesetzt (App und Passkeys): ' . $nm);
                flash('Zweiter Faktor von ' . $nm . ' zurückgesetzt.');
                redirect('?p=settings&tab=admins');
            case 'oidc_unlink':
                db()->prepare('UPDATE users SET oidc_sub=NULL WHERE id=?')->execute([$ME['id']]);
                app_log('Verknüpfung mit dem Anmeldedienst gelöst');
                flash('Verknüpfung gelöst.');
                redirect('?p=account');
            case 'pk_del':
                if (totp_required() && !$ME['totp_secret'] && user_passkeys((int)$ME['id']) <= 1) throw new RuntimeException('Das ist dein einziger zweiter Faktor – zuerst einen weiteren Passkey oder eine Authenticator-App einrichten.');
                db()->prepare('DELETE FROM passkeys WHERE id=? AND user_id=?')->execute([(int)$_POST['id'], $ME['id']]);
                app_log('Passkey entfernt');
                flash('Passkey entfernt.');
                redirect('?p=account');
        }
    } catch (Throwable $e) {
        flash(err_msg($e), 'err');
        redirect($back);
    }
}

// ================================================================ Seiten
$pages = ['home', 'month', 'list', 'year', 'people', 'person', 'docs', 'settings', 'account', 'qrcard', 'poster', 'log', 'help'];
if ($p === 'account') { $_GET['tab'] = 'konto'; $p = 'settings'; $ACCOUNT = true; }
if (!in_array($p, $pages, true)) $p = 'home';
require __DIR__ . '/../app/page_' . $p . '.php';
