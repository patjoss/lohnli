<?php
/**
 * Backup auf dem Server einspielen – für grosse Backups oder ohne Browser.
 *
 *   php cli/restore.php Lohn-Backup_2026-12-06.zip
 *   LOHN_BACKUP_PW=geheim php cli/restore.php backup.zip      (ohne Rückfrage)
 *
 * Ersetzt Datenbank, Dokumente, Quittungen und Logos. Der bisherige Stand wird
 * vorher unter data/restore/ gesichert. data/config.php bleibt unverändert.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/bootstrap.php';
require APP_DIR . '/backup.php';

$file = $argv[1] ?? '';
if ($file === '' || !is_file($file)) { fwrite(STDERR, "Aufruf: php cli/restore.php <Backup.zip>\n"); exit(2); }

$pw = getenv('LOHN_BACKUP_PW');
if ($pw === false) {
    fwrite(STDOUT, 'Backup-Passwort (leer, falls unverschlüsselt): ');
    if (DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN)) shell_exec('stty -echo');
    $pw = trim((string)fgets(STDIN));
    if (DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN)) { shell_exec('stty echo'); fwrite(STDOUT, "\n"); }
}
if (!in_array('--yes', $argv, true)) {
    fwrite(STDOUT, 'Alle aktuellen Daten werden ersetzt. Fortfahren? [j/N] ');
    if (!in_array(strtolower(trim((string)fgets(STDIN))), ['j', 'ja', 'y', 'yes'], true)) { fwrite(STDOUT, "Abgebrochen.\n"); exit(1); }
}
try {
    [$n, $safety] = backup_restore($file, $pw);
    app_log('Backup über die Kommandozeile eingespielt (' . $n . ' Dateien)', 'Server');
    fwrite(STDOUT, "Backup eingespielt ($n Dateien)." . ($safety ? "\nBisheriger Stand gesichert: $safety" : '') . "\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'Fehler: ' . $e->getMessage() . "\n");
    exit(1);
}
