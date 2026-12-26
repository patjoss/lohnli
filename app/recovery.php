<?php
/**
 * Lohnli auf einem leeren Hosting aus einem Backup wiederherstellen (Programm und Daten).
 *
 * Diese Datei liegt in jedem Backup. Sie wird zusammen mit dem ZIP in den Dokumentstamm der
 * Domain gelegt und im Browser geöffnet. app/ und data/ kommen eine Ebene darüber zu liegen,
 * damit sie vom Web aus nicht erreichbar sind. Bestehende Installationen werden nie überschrieben.
 */
if (!isset($_SERVER['REQUEST_METHOD'])) { echo "Diese Datei im Browser öffnen.\n"; exit(1); }
if (basename(__DIR__) === 'app' && is_file(__DIR__ . '/bootstrap.php')) { http_response_code(404); exit; }
ini_set('display_errors', '0');
umask(0027);

function rec_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function rec_rmdir($dir)
{
    if (!is_dir($dir)) return;
    foreach (scandir($dir) ?: array() as $f) {
        if ($f === '.' || $f === '..') continue;
        is_dir("$dir/$f") && !is_link("$dir/$f") ? rec_rmdir("$dir/$f") : @unlink("$dir/$f");
    }
    @rmdir($dir);
}

/** Was fehlt, bevor es losgehen kann? */
function rec_problems($pub, $root)
{
    $p = array();
    if (PHP_VERSION_ID < 80100) $p[] = 'PHP 8.1 oder neuer nötig (hier läuft ' . PHP_VERSION . ') – im Hosting umstellen.';
    foreach (array('pdo_sqlite', 'zip', 'gd', 'fileinfo', 'openssl', 'mbstring') as $x) if (!extension_loaded($x)) $p[] = "PHP-Erweiterung «{$x}» fehlt – im Hosting einschalten.";
    $hint = ' Lege im Hosting einen Unterordner «public» an, setze den Dokumentstamm der Domain darauf und lege recovery.php und das ZIP dort hinein.';
    if (rtrim(str_replace('\\', '/', dirname((string)$_SERVER['SCRIPT_NAME'])), '/') !== '') $p[] = 'recovery.php liegt in einem Unterordner der Website.' . $hint;
    elseif (!@is_writable($root)) $p[] = 'Der Ordner über dem Dokumentstamm ist nicht beschreibbar – dort gehören Programm und Daten hin, damit sie nicht öffentlich sind.' . $hint;
    elseif (is_file("$root/index.php") || is_file("$root/index.html") || is_file("$root/.htaccess")) $p[] = 'Der Ordner über dem Dokumentstamm gehört offenbar selbst zu einer Website – die Lohndaten wären öffentlich.' . $hint;
    if (!is_writable($pub)) $p[] = 'Der Dokumentstamm ist nicht beschreibbar.';
    foreach (array("$root/app", "$root/cli", "$root/data", "$pub/index.php", "$pub/assets") as $x) {
        if (file_exists($x)) $p[] = 'Hier ist schon etwas installiert («' . basename(dirname($x)) . '/' . basename($x) . '») – es wird nichts überschrieben. In einer laufenden App: Einstellungen → Backup → «Backup einspielen».';
    }
    return $p;
}

/** Programm auspacken, Konfiguration schreiben, Daten einspielen */
function rec_install($zipFile, $pw, $pub, $root)
{
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) throw new RuntimeException('Die Datei ist kein gültiges ZIP.');
    $code = array(); $plain = false;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $st = $zip->statIndex($i);
        if (empty($st['encryption_method'])) $plain = true;
        if (preg_match('#^programm/(app|cli|public)/([A-Za-z0-9._/-]+)$#', $st['name'], $m) && strpos('/' . $m[2], '/..') === false) {
            $code[$i] = ($m[1] === 'public' ? $pub : "$root/{$m[1]}") . '/' . $m[2];
        }
    }
    if ($plain) throw new RuntimeException('Das Backup ist nicht verschlüsselt und gehört nicht in einen öffentlichen Ordner – bitte sofort löschen und ein Backup mit Passwort verwenden.');
    if (!in_array("$root/app/bootstrap.php", $code, true)) throw new RuntimeException('In diesem Backup fehlt das Programm (älteres Backup). Lohnli normal installieren und das Backup bei der Ersteinrichtung einspielen.');
    $zip->setPassword($pw);
    if (@$zip->getFromName('LIESMICH.txt') === false) { sleep(2); throw new RuntimeException('Backup-Passwort falsch.'); }

    $made = array(); $before = array();
    try {
        foreach (array('app', 'cli', 'data') as $d) { if (!mkdir("$root/$d", 0750)) throw new RuntimeException("Ordner «{$d}» konnte nicht angelegt werden."); $made[] = "$root/$d"; }
        file_put_contents("$root/data/.htaccess", "Require all denied\n");      // zweite Absicherung (Apache)
        foreach ($code as $i => $target) {
            $dir = dirname($target);
            $inPub = strpos($target, "$pub/") === 0;
            if (!is_dir($dir)) { if (!mkdir($dir, $inPub ? 0755 : 0750, true)) throw new RuntimeException('Ordner konnte nicht angelegt werden.'); }
            $data = $zip->getFromIndex($i);
            // vorhandene .htaccess/.user.ini des Hostings (z. B. PHP-Version) behalten, eigene Zeilen anhängen
            if ($inPub && is_file($target)) { $before[$target] = (string)file_get_contents($target); if ($data !== false) $data = rtrim($before[$target]) . "\n\n" . $data; }
            elseif ($inPub) $made[] = $target;
            if ($data === false || file_put_contents($target, $data) !== strlen($data)) throw new RuntimeException('Datei konnte nicht geschrieben werden: ' . basename($target));
            if ($inPub) { @chmod($target, 0644); for ($x = $dir; $x !== $pub; $x = dirname($x)) @chmod($x, 0755); }
        }
        $old = $zip->getFromName('config.php');
        $zip->close();
        $cfg = array();
        if ($old !== false) {      // eigene Werte übernehmen, Adresse und Ordner neu setzen
            file_put_contents("$root/data/config.php", $old);
            $c = require "$root/data/config.php";
            if (is_array($c)) $cfg = $c;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $host = (string)$_SERVER['HTTP_HOST'];
        if (preg_match('/^[A-Za-z0-9.-]+(:\d{1,5})?$/', $host)) $cfg['base_url'] = ($https ? 'https' : 'http') . '://' . $host;
        $cfg['setup_key'] = bin2hex(random_bytes(8));
        $cfg['public_dir'] = basename($pub);
        // zuerst daneben schreiben: die alte Fassung kann im OPcache liegen
        file_put_contents("$root/data/config.tmp", "<?php\n// Lokale Konfiguration – nicht im Repository.\nreturn " . var_export($cfg, true) . ";\n");
        rename("$root/data/config.tmp", "$root/data/config.php");
        if (function_exists('opcache_invalidate')) @opcache_invalidate("$root/data/config.php", true);

        rec_restore($root, $zipFile, $pw);
    } catch (Throwable $e) {
        foreach ($made as $x) is_dir($x) ? rec_rmdir($x) : @unlink($x);
        rec_rmdir("$pub/assets");
        foreach ($before as $x => $old) @file_put_contents($x, $old);
        throw $e;
    }
    if (is_file("$pub/index.html")) @rename("$pub/index.html", "$pub/index.html.alt");      // Platzhalter des Hostings
}

function rec_restore($root, $zipFile, $pw)
{
    global $CONFIG;
    require "$root/app/bootstrap.php";
    require_once "$root/app/backup.php";
    backup_restore($zipFile, $pw);
    setting('__reset');
    app_log('Aus dem Backup ' . basename($zipFile) . ' auf neuem Hosting wiederhergestellt', 'recovery.php');
}

$pub = __DIR__;
$root = dirname($pub);
$zips = array_map('basename', glob($pub . '/*.zip') ?: array());
rsort($zips);
$problems = rec_problems($pub, $root);
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
$err = ''; $done = false; $left = array();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$problems) {
    $f = isset($_POST['zip']) ? (string)$_POST['zip'] : '';
    try {
        if (!in_array($f, $zips, true)) throw new RuntimeException('Bitte das Backup wählen.');
        @set_time_limit(0);
        rec_install("$pub/$f", isset($_POST['pw']) ? (string)$_POST['pw'] : '', $pub, $root);
        $done = true;
        foreach (array($f, basename(__FILE__)) as $x) if (!@unlink("$pub/$x")) $left[] = $x;
    } catch (Throwable $e) {
        error_log('[lohn] recovery: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        $err = $e instanceof RuntimeException && !($e instanceof PDOException) ? $e->getMessage() : 'Unerwarteter Fehler – Einzelheiten stehen im Fehlerprotokoll des Hostings.';
    }
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
?>
<!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Lohnli wiederherstellen</title>
<style>
body{margin:0;background:#f4f5f7;color:#0f172a;font:16px/1.5 system-ui,sans-serif}
main{max-width:520px;margin:6vh auto;padding:28px;background:#fff;border:1px solid #dfe3e8;border-radius:14px}
h1{font-size:24px;margin:0 0 8px}label{display:block;font-weight:600;margin:18px 0 6px}
input,select,button,.btn{box-sizing:border-box;width:100%;font:inherit;padding:11px 12px;border:1px solid #c9d0d8;border-radius:9px;background:#fff}
button,.btn{display:block;margin-top:22px;background:#0f766e;border-color:#0f766e;color:#fff;font-weight:600;text-align:center;text-decoration:none;cursor:pointer}
.box{padding:12px 14px;border-radius:9px;margin:14px 0}.err{background:#fee2e2;color:#7f1d1d}.warn{background:#fef3c7;color:#713f12}.ok{background:#dcfce7;color:#14532d}
li{margin:8px 0}ul{padding-left:20px}
</style></head><body><main>
<h1>Lohnli wiederherstellen</h1>
<?php if ($done): ?>
<div class="box ok">Programm und Daten sind wiederhergestellt.</div>
<?php if ($left): ?><div class="box err">Bitte sofort vom Hosting löschen: <?= rec_h(implode(', ', $left)) ?></div>
<?php else: ?><p>recovery.php und das Backup-ZIP wurden vom Hosting gelöscht.</p><?php endif; ?>
<p>Noch zu tun:</p>
<ul><li>Mit den bisherigen Zugangsdaten anmelden. Passkeys gelten nur unter der bisherigen Adresse.</li>
<li>Cronjob neu einrichten (Einstellungen → System).</li>
<li>Bei einer neuen Adresse: QR-Codes neu drucken und die Mail-Einstellungen prüfen.</li></ul>
<a class="btn" href="./index.php">Zur Anmeldung</a>
<?php elseif ($problems): ?>
<p>Hier kann das Backup noch nicht eingespielt werden:</p>
<ul><?php foreach ($problems as $x): ?><li><?= rec_h($x) ?></li><?php endforeach; ?></ul>
<?php else: ?>
<p>Installiert Programm und Daten aus einem Backup auf diesem leeren Hosting.</p>
<?php if ($err !== ''): ?><div class="box err"><?= rec_h($err) ?></div><?php endif; ?>
<?php if (!$secure): ?><div class="box warn">Die Seite ist nicht über https geöffnet. Richte zuerst das Zertifikat ein, sonst geht das Passwort unverschlüsselt über die Leitung.</div><?php endif; ?>
<?php if (!$zips): ?><div class="box warn">Kein ZIP gefunden. Lege das Backup neben recovery.php und lade die Seite neu.</div>
<?php else: ?>
<form method="post">
<label for="zip">Backup</label><select id="zip" name="zip"><?php foreach ($zips as $z): ?><option><?= rec_h($z) ?></option><?php endforeach; ?></select>
<label for="pw">Backup-Passwort</label><input id="pw" type="password" name="pw" required autocomplete="off">
<button>Wiederherstellen</button>
</form>
<?php endif; endif; ?>
</main></body></html>
