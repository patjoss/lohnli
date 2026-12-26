<?php
declare(strict_types=1);

/**
 * Backup auf einen WebDAV-Speicher (z. B. Nextcloud): hochladen, Grösse prüfen, alte Backups aufräumen.
 * Aufgeräumt wird erst nach einem geprüften Upload, und nur Dateien mit dem Namen eines Backups dieser App.
 */
require_once __DIR__ . '/backup.php';

const DAV_BACKUP_RE = '/^Lohn-Backup_(\d{4})-(\d{2})-(\d{2})\.zip$/';

/** Adresse des Speichers ohne Backup-Ordner, mit / am Schluss */
function dav_base(): string
{
    $url = trim(setting('backup_dav_url'));
    if ($url === '') throw new RuntimeException('Keine WebDAV-Adresse eingetragen.');
    $p = parse_url($url);
    $host = strtolower((string)($p['host'] ?? ''));
    $scheme = strtolower((string)($p['scheme'] ?? ''));
    if ($host === '') throw new RuntimeException('Die WebDAV-Adresse ist ungültig.');
    if ($scheme !== 'https' && !($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1'], true))) throw new RuntimeException('Die WebDAV-Adresse muss mit https:// beginnen.');
    if (isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment'])) throw new RuntimeException('Die WebDAV-Adresse darf keine Zugangsdaten und keine Zusätze (? oder #) enthalten.');
    // Nur die Adresse der Nextcloud angegeben: Pfad ergänzen
    if (trim((string)($p['path'] ?? ''), '/') === '') $url = rtrim($url, '/') . '/remote.php/dav/files/' . rawurlencode(setting('backup_dav_user'));
    return rtrim($url, '/') . '/';
}

/** Teile des Backup-Ordners, z. B. «Backups/Lohn» → [Backups, Lohn] */
function dav_folder(): array
{
    $parts = array_values(array_filter(array_map('trim', explode('/', setting('backup_dav_dir'))), fn($s) => $s !== ''));
    if (array_intersect($parts, ['.', '..'])) throw new RuntimeException('Der WebDAV-Ordner ist ungültig.');
    return $parts;
}

/** Anfrage senden; gibt [Statuscode, Antwort] zurück. $file = Datei zum Hochladen */
function dav_req(string $method, string $url, array $headers = [], string $body = '', ?string $file = null): array
{
    if (!function_exists('curl_init')) throw new RuntimeException('PHP-Erweiterung «curl» fehlt auf dem Server.');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => $file !== null ? 900 : 60,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC, CURLOPT_USERPWD => setting('backup_dav_user') . ':' . setting('backup_dav_pass'),
    ]);
    $fh = null;
    if ($file !== null) {
        $fh = fopen($file, 'rb');
        if (!$fh) throw new RuntimeException('Backup-Datei nicht lesbar.');
        curl_setopt_array($ch, [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $fh, CURLOPT_INFILESIZE => filesize($file)]);
        $headers[] = 'Content-Type: application/zip';
        $headers[] = 'Expect:';
    } elseif ($body !== '') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $headers[] = 'Content-Type: application/xml; charset=utf-8';
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($fh) fclose($fh);
    if ($res === false) throw new RuntimeException('WebDAV-Server nicht erreichbar: ' . $err);
    return [$code, (string)$res];
}

/** Verständliche Meldung zu einem unerwarteten Statuscode */
function dav_error(int $code, string $what): RuntimeException
{
    return new RuntimeException($what . ': ' . match (true) {
        $code === 401 => 'Anmeldung abgelehnt – Benutzer und App-Passwort prüfen.',
        $code === 403 => 'keine Berechtigung für diesen Ordner.',
        $code === 404, $code === 405, $code === 409 => 'Adresse nicht gefunden – WebDAV-Adresse und Benutzername prüfen.',
        $code === 413 => 'Datei zu gross für den Server (oder einen Proxy davor).',
        $code === 423 => 'Datei oder Ordner ist gesperrt.',
        $code === 503 => 'Server im Wartungsmodus oder überlastet.',
        $code === 507 => 'kein Speicherplatz mehr frei.',
        $code >= 300 && $code < 400 => 'der Server leitet weiter – direkte WebDAV-Adresse eintragen (und keine Anmeldeseite davor).',
        default => 'unerwartete Antwort.',
    } . " (HTTP $code)");
}

/** Dateien im Ordner als [Name => Grösse]; null, wenn es den Ordner nicht gibt */
function dav_list(string $dirUrl): ?array
{
    [$code, $xml] = dav_req('PROPFIND', $dirUrl, ['Depth: 1'],
        '<?xml version="1.0" encoding="utf-8"?><d:propfind xmlns:d="DAV:"><d:prop><d:getcontentlength/></d:prop></d:propfind>');
    if ($code === 404) return null;
    if ($code !== 207) throw dav_error($code, 'WebDAV-Ordner öffnen');
    if (!class_exists('DOMDocument')) throw new RuntimeException('PHP-Erweiterung «dom» fehlt auf dem Server.');
    $doc = new DOMDocument();
    if ($xml === '' || !@$doc->loadXML($xml, LIBXML_NONET)) throw new RuntimeException('Der WebDAV-Server hat eine ungültige Antwort geschickt.');
    $out = [];
    foreach ($doc->getElementsByTagNameNS('DAV:', 'response') as $r) {
        $href = trim((string)$r->getElementsByTagNameNS('DAV:', 'href')->item(0)?->textContent);
        if ($href === '' || str_ends_with($href, '/')) continue;      // Ordner
        $len = $r->getElementsByTagNameNS('DAV:', 'getcontentlength')->item(0)?->textContent;
        $out[rawurldecode(substr($href, (int)strrpos('/' . $href, '/')))] = $len === null || $len === '' ? -1 : (int)$len;
    }
    return $out;
}

/** Adresse des Backup-Ordners; fehlende Ordner werden angelegt */
function dav_prepare(): string
{
    $url = dav_base();
    $parts = dav_folder();
    $dir = $url . implode('', array_map(fn($s) => rawurlencode($s) . '/', $parts));
    if (dav_list($dir) !== null) return $dir;
    foreach ($parts as $s) {
        $url .= rawurlencode($s) . '/';
        [$code] = dav_req('MKCOL', $url);
        if ($code !== 201 && $code !== 405) throw dav_error($code, 'WebDAV-Ordner anlegen');      // 405 = gibt es schon
    }
    if (dav_list($dir) === null) throw dav_error(404, 'WebDAV-Ordner öffnen');
    return $dir;
}

/**
 * Welche Backups dürfen weg? Behalten werden die neusten $keep und zusätzlich
 * das letzte Backup der neusten $months Monate. $keep < 1: nichts löschen.
 */
function backup_rotate(array $names, int $keep, int $months): array
{
    if ($keep < 1) return [];
    $names = array_values(array_filter($names, fn($n) => preg_match(DAV_BACKUP_RE, (string)$n, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])));
    rsort($names);
    $stay = array_slice($names, 0, $keep);
    $byMonth = [];
    foreach ($names as $n) $byMonth[substr($n, 0, 19)] ??= $n;      // Lohn-Backup_JJJJ-MM
    $stay = array_merge($stay, array_slice(array_values($byMonth), 0, max(0, $months)));
    return array_values(array_diff($names, $stay));
}

/** Backup auf den WebDAV-Speicher legen; true oder Fehlermeldung */
function backup_webdav(): bool|string
{
    $path = '';
    try {
        $pw = setting('backup_password');
        if (strlen($pw) < 8) throw new RuntimeException('Bitte zuerst ein Backup-Passwort (mind. 8 Zeichen) festlegen – ohne Verschlüsselung werden keine Lohndaten hochgeladen.');
        if (setting('backup_dav_user') === '' || setting('backup_dav_pass') === '') throw new RuntimeException('WebDAV-Benutzer oder App-Passwort fehlt.');
        @set_time_limit(0);
        $dir = dav_prepare();
        [$path] = backup_build(setting('backup_files') !== '0', $pw);
        $size = (int)filesize($path);
        $name = backup_filename();
        [$code] = dav_req('PUT', $dir . rawurlencode($name), [], '', $path);
        if (!in_array($code, [200, 201, 204], true)) throw dav_error($code, 'Backup hochladen');
        $files = dav_list($dir) ?? [];
        if (($files[$name] ?? null) !== $size) throw new RuntimeException('Das Backup ist auf dem WebDAV-Server nicht vollständig angekommen. Alte Backups bleiben erhalten.');

        $failed = 0; $gone = 0;
        foreach (array_diff(backup_rotate(array_keys($files), (int)setting('backup_keep'), (int)setting('backup_keep_months')), [$name]) as $old) {
            try { [$c] = dav_req('DELETE', $dir . rawurlencode($old)); } catch (RuntimeException) { $c = 0; }
            in_array($c, [200, 204, 404], true) ? $gone++ : $failed++;
        }
        $count = count(preg_grep(DAV_BACKUP_RE, array_keys($files))) - $gone;
        set_setting('_backup_dav_last', implode('|', [date('c'), 'ok', $size, $count, $failed]));
        set_setting('_backup_dav_fails', '0');
        return true;
    } catch (Throwable $e) {
        $msg = str_replace('|', '/', $e->getMessage());
        set_setting('_backup_dav_last', date('c') . '|' . $msg . '|0|0|0');
        set_setting('_backup_dav_fails', (string)((int)setting('_backup_dav_fails') + 1));
        return $msg;
    } finally {
        if ($path !== '') @unlink($path);
    }
}

/** Nach drei Fehlversuchen in Folge eine Mail (der Cronjob versucht es stündlich); true oder Fehlermeldung */
function backup_webdav_alert(string $error): bool|string
{
    $to = setting('backup_email') ?: setting('employer_email');
    if ($to === '') return 'Keine Empfängeradresse.';
    return send_admin_mail($to, 'Backup auf WebDAV fehlgeschlagen', [
        'paras' => ['Das automatische Backup der Lohn-App konnte mehrmals nacheinander nicht auf den WebDAV-Speicher gelegt werden.', $error],
        'note' => 'Am Tag, an dem ein Backup fällig ist, versucht es die App bei jedem Lauf des Cronjobs erneut.',
        'button' => ['Einstellungen öffnen', base_url() . '/index.php?p=settings&tab=Backup'],
    ]);
}
