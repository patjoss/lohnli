<?php
declare(strict_types=1);

/**
 * Backup: konsistente Kopie der Datenbank (VACUUM INTO) plus Dokumente und Quittungen
 * als ZIP, mit dem Backup-Passwort AES-256-verschlüsselt. Dazu das Programm und recovery.php,
 * damit sich alles auf einem leeren Hosting wiederherstellen lässt.
 */
const BACKUP_MAIL_MAX = 18 * 1024 * 1024;   // grössere Anhänge lehnen viele Mailserver ab
const BACKUP_DIRS = ['docs', 'receipts', 'branding'];
const BACKUP_RESTORE_MAX = 2 * 1024 * 1024 * 1024;   // Schutz vor ZIP-Bomben (entpackt)

/**
 * Konsistente Kopie der Datenbank. VACUUM INTO gibt es erst ab SQLite 3.27; auf älteren
 * Servern wird die Datei unter einer Schreibsperre kopiert (Leser stören nicht).
 */
function backup_db_copy(string $target): void
{
    $pdo = db();
    try {
        $pdo->exec('VACUUM INTO ' . $pdo->quote($target));
        return;
    } catch (Throwable) {
        @unlink($target);
    }
    try { $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)'); } catch (Throwable) {}
    $pdo->exec('BEGIN IMMEDIATE');            // keine Schreibzugriffe während des Kopierens
    try {
        if (!copy(DATA_DIR . '/lohn.sqlite', $target)) throw new RuntimeException('Datenbank konnte nicht kopiert werden.');
    } finally {
        $pdo->exec('COMMIT');
    }
}

/** Programmdateien für die Wiederherstellung auf einem leeren Hosting: [Name im ZIP => Pfad] */
function backup_program(): array
{
    $out = [];
    $dirs = ['app' => APP_DIR, 'cli' => dirname(APP_DIR) . '/cli', 'public/assets' => PUBLIC_DIR . '/assets'];
    foreach ($dirs as $name => $dir) {
        if (!is_dir($dir)) continue;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) $out["programm/$name/" . str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1))] = $f->getPathname();
    }
    // im Dokumentstamm nur die eigenen Dateien – dort kann beim Hosting auch anderes liegen
    foreach (['index.php', 'h.php', 'cron.php', '.htaccess', '.user.ini'] as $f) if (is_file(PUBLIC_DIR . "/$f")) $out["programm/public/$f"] = PUBLIC_DIR . "/$f";
    if (is_file(APP_DIR . '/recovery.php')) $out['recovery.php'] = APP_DIR . '/recovery.php';
    return $out;
}

/** Erstellt das ZIP und gibt [Pfad, Anzahl Dateien (ohne Programm), mit Dateien?] zurück */
function backup_build(bool $withFiles, string $password): array
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('PHP-Erweiterung «zip» fehlt auf dem Server.');
    $tmp = sys_get_temp_dir() . '/lohn_backup_' . bin2hex(random_bytes(6));
    $db = $tmp . '.sqlite';
    backup_db_copy($db);
    $zipPath = $tmp . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('ZIP konnte nicht erstellt werden.');
    $files = ['lohn.sqlite' => $db];
    if (is_file(DATA_DIR . '/config.php')) $files['config.php'] = DATA_DIR . '/config.php';
    if ($withFiles) {
        foreach (BACKUP_DIRS as $dir) {
            foreach (glob(DATA_DIR . "/$dir/*") ?: [] as $f) if (is_file($f)) $files["$dir/" . basename($f)] = $f;
        }
    }
    $files['LIESMICH.txt'] = null;
    $n = count($files);
    $files += backup_program();
    foreach ($files as $name => $path) {
        if ($path === null) {
            $zip->addFromString($name, "Backup der Lohn-App " . base_url() . " vom " . date('d.m.Y H:i') . "\r\n\r\n"
                . "Wiederherstellen: in der App unter Einstellungen → Backup → «Backup einspielen»\r\n"
                . "(bei einer neuen Installation direkt auf der Seite «Ersteinrichtung»)\r\n"
                . "oder auf dem Server: php cli/restore.php " . backup_filename() . "\r\n\r\n"
                . "Auf einem leeren Hosting (die App muss nicht installiert sein):\r\n"
                . "1. Im Hosting einen Ordner «public» anlegen und den Dokumentstamm der Domain darauf setzen, https einrichten.\r\n"
                . "2. recovery.php aus diesem ZIP entpacken und zusammen mit dem ganzen ZIP in «public» legen.\r\n"
                . "3. https://<Domain>/recovery.php öffnen und das Backup-Passwort eingeben.\r\n"
                . "Danach löscht recovery.php sich selbst und das ZIP. Der Cronjob muss neu eingerichtet werden.\r\n");
        } else {
            $zip->addFile($path, $name);
        }
        if ($password !== '') $zip->setEncryptionName($name, ZipArchive::EM_AES_256, $password);
    }
    if (!$zip->close()) throw new RuntimeException('ZIP konnte nicht geschrieben werden.');
    @unlink($db);
    return [$zipPath, $n, $withFiles];
}

function backup_filename(): string { return 'Lohn-Backup_' . date('Y-m-d') . '.zip'; }

/** Backup per Mail senden; true oder Fehlermeldung */
function backup_send(): bool|string
{
    $to = setting('backup_email') ?: setting('employer_email');
    $pw = setting('backup_password');
    if ($to === '') return 'Keine Empfängeradresse für das Backup.';
    if (strlen($pw) < 8) return 'Bitte zuerst ein Backup-Passwort (mind. 8 Zeichen) festlegen – ohne Verschlüsselung werden keine Lohndaten per Mail verschickt.';
    try {
        $withFiles = setting('backup_files') !== '0';
        [$path, $n, $withFiles] = backup_build($withFiles, $pw);
        $note = '';
        if ($withFiles && filesize($path) > BACKUP_MAIL_MAX) {
            @unlink($path);
            [$path, $n, $withFiles] = backup_build(false, $pw);
            $note = 'Mit allen Dokumenten wäre das Backup zu gross für eine Mail. Dieses Backup enthält nur die Datenbank – die Dokumente kannst du in den Einstellungen → System als ZIP herunterladen.';
        }
        $size = filesize($path);
        $data = (string)file_get_contents($path);
        @unlink($path);
        $r = send_admin_mail($to, 'Backup Lohn-App ' . date('d.m.Y'), [
            'paras' => ['Im Anhang das automatische Backup der Lohn-App (' . fmt_size($size) . ', ' . $n . ' Dateien' . ($withFiles ? ', inkl. Dokumente und Quittungen' : ', nur Datenbank') . ').',
                        'Das ZIP ist mit deinem Backup-Passwort verschlüsselt (AES-256). Öffnen z. B. mit 7-Zip, Keka oder dem Windows-Explorer ab Windows 11.'],
            'note' => $note ?: 'Bewahre diese Mail gut auf – sie enthält Personendaten (AHV-Nummern, IBAN).',
            'button' => ['Lohn-App öffnen', base_url()],
        ], [[backup_filename(), $data, 'application/zip']]);
        set_setting('_backup_last', date('c') . '|' . ($r === true ? 'ok' : (string)$r) . '|' . $size);
        return $r;
    } catch (Throwable $e) {
        set_setting('_backup_last', date('c') . '|' . $e->getMessage() . '|0');
        return $e->getMessage();
    }
}

/** Geht das automatische Backup per 'Mail' bzw. auf 'WebDAV'? */
function backup_uses(string $target): bool { return str_contains(setting('backup_via'), $target); }

/** Ist heute ein Backup fällig? */
function backup_due(DateTimeImmutable $today): bool
{
    if (setting('backup_enabled') !== '1') return false;
    return setting('backup_interval') === 'wöchentlich' ? $today->format('N') === '1' : true;
}

function backup_rrmdir(string $dir): void
{
    if (!is_dir($dir)) return;
    foreach (scandir($dir) ?: [] as $f) {
        if ($f === '.' || $f === '..') continue;
        is_dir("$dir/$f") && !is_link("$dir/$f") ? backup_rrmdir("$dir/$f") : @unlink("$dir/$f");
    }
    @rmdir($dir);
}

/**
 * Spielt ein Backup-ZIP ein und ersetzt Datenbank, Dokumente, Quittungen und Logos.
 * Die bisherigen Daten werden vorher als ZIP unter data/restore/ gesichert.
 * data/config.php bleibt unverändert (Setup-Schlüssel und Adresse gehören zur Installation).
 * Gibt [Anzahl Dateien, Pfad der Sicherung oder ''] zurück.
 */
function backup_restore(string $zipFile, string $password): array
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('PHP-Erweiterung «zip» fehlt auf dem Server.');
    $zip = new ZipArchive();
    if ($zip->open($zipFile, ZipArchive::RDONLY) !== true) throw new RuntimeException('Die Datei ist kein gültiges ZIP.');
    $names = []; $total = 0; $encrypted = false;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $st = $zip->statIndex($i);
        $n = (string)$st['name'];
        // nur bekannte Einträge, keine Pfade mit .. oder Unterordnern
        if ($n !== 'lohn.sqlite' && !preg_match('#^(' . implode('|', BACKUP_DIRS) . ')/[A-Za-z0-9][A-Za-z0-9._-]*$#', $n)) continue;
        $names[] = $n;
        $total += (int)$st['size'];
        $encrypted = $encrypted || !empty($st['encryption_method']);
    }
    if (!in_array('lohn.sqlite', $names, true)) throw new RuntimeException('Im ZIP fehlt die Datenbank (lohn.sqlite) – ist das ein Backup dieser App?');
    if ($total > BACKUP_RESTORE_MAX) throw new RuntimeException('Das Backup ist entpackt zu gross.');
    if ($encrypted && $password === '') throw new RuntimeException('Das Backup ist verschlüsselt – bitte das Backup-Passwort angeben.');
    if ($password !== '') $zip->setPassword($password);

    // Entpacken in einen Ordner innerhalb von data, damit das Umbenennen atomar ist
    $tmp = DATA_DIR . '/.restore_' . bin2hex(random_bytes(6));
    mkdir($tmp, 0750, true);
    try {
        if (!@$zip->extractTo($tmp, $names)) throw new RuntimeException($encrypted ? 'Backup-Passwort falsch.' : 'Das ZIP ist beschädigt.');
        $zip->close();

        $chk = new PDO('sqlite:' . $tmp . '/lohn.sqlite');
        $chk->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        try {
            $ok = (string)$chk->query('PRAGMA integrity_check')->fetchColumn();
            $v = (int)$chk->query("SELECT value FROM settings WHERE key='_schema'")->fetchColumn();
            $users = (int)$chk->query('SELECT COUNT(*) FROM users')->fetchColumn();
        } catch (PDOException) {
            throw new RuntimeException('Die Datenbank im Backup ist nicht lesbar – ist das ein Backup dieser App?');
        }
        $chk = null;
        if ($ok !== 'ok') throw new RuntimeException('Die Datenbank im Backup ist beschädigt.');
        if ($v > SCHEMA_VERSION) throw new RuntimeException('Das Backup stammt aus einer neueren Version der App – bitte zuerst die App aktualisieren.');
        if ($v < SCHEMA_MIN) throw new RuntimeException("Das Backup ist zu alt für diese Version (Datenbank-Version $v).");
        if ($users === 0) throw new RuntimeException('Das Backup enthält kein Benutzerkonto.');

        // Bisherigen Stand sichern (nicht bei einer leeren Neuinstallation)
        $safety = '';
        if ((int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
            [$path] = backup_build(true, setting('backup_password'));
            if (!is_dir(DATA_DIR . '/restore')) mkdir(DATA_DIR . '/restore', 0750, true);
            $safety = DATA_DIR . '/restore/vor-wiederherstellung_' . date('Y-m-d_His') . '.zip';
            if (!@rename($path, $safety) && !(copy($path, $safety) && @unlink($path))) throw new RuntimeException('Die bisherigen Daten konnten nicht gesichert werden – nichts geändert.');
            $old = glob(DATA_DIR . '/restore/vor-wiederherstellung_*.zip') ?: [];
            rsort($old);
            foreach (array_slice($old, 3) as $f) @unlink($f);      // die letzten drei behalten
        }

        // Austauschen: Datenbank, dann die Ordner; Vorschaubilder werden neu erzeugt
        if (!rename($tmp . '/lohn.sqlite', DATA_DIR . '/lohn.sqlite')) throw new RuntimeException('Die Datenbank konnte nicht ersetzt werden.');
        foreach (['-journal', '-wal', '-shm'] as $x) @unlink(DATA_DIR . '/lohn.sqlite' . $x);
        foreach (BACKUP_DIRS as $dir) {
            if (is_dir(DATA_DIR . "/$dir")) rename(DATA_DIR . "/$dir", "$tmp/old_$dir");
            is_dir("$tmp/$dir") ? rename("$tmp/$dir", DATA_DIR . "/$dir") : mkdir(DATA_DIR . "/$dir", 0750);
        }
        foreach (glob(DATA_DIR . '/thumbs/*') ?: [] as $f) @unlink($f);
        db(true);
        return [count($names), $safety];
    } finally {
        backup_rrmdir($tmp);
    }
}

/** Pfad des hochgeladenen Backups; verständliche Fehler bei fehlender oder zu grosser Datei */
function backup_upload(): string
{
    $f = $_FILES['backup'] ?? null;
    $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Bitte die Backup-Datei (ZIP) wählen.');
    if (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new RuntimeException('Die Datei ist grösser als der Server erlaubt (' . backup_upload_limit() . '). Grosse Backups auf dem Server einspielen: php cli/restore.php <Datei>');
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Upload fehlgeschlagen.');
    return $f['tmp_name'];
}

/** Grösstes erlaubtes Upload als Text, z. B. «64 MB» */
function backup_upload_limit(): string
{
    $b = fn(string $v) => (int)$v * (['g' => 1 << 30, 'm' => 1 << 20, 'k' => 1 << 10][strtolower(substr(trim($v), -1))] ?? 1);
    $lim = min(array_filter([$b((string)ini_get('upload_max_filesize')), $b((string)ini_get('post_max_size'))]) ?: [0]);
    return $lim ? fmt_size($lim) : 'unbegrenzt';
}
