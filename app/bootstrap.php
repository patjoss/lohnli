<?php
declare(strict_types=1);

define('APP_DIR', __DIR__);
define('DATA_DIR', getenv('LOHN_DATA_DIR') ?: dirname(__DIR__) . '/data');   // Tests: eigenes Verzeichnis

$CONFIG = require APP_DIR . '/config.php';
define('PUBLIC_DIR', dirname(__DIR__) . '/' . basename((string)$CONFIG['public_dir']));
date_default_timezone_set($CONFIG['timezone'] ?? 'Europe/Zurich');

// Keine Fehlermeldungen mit Pfaden an Besucher; neue Dateien nur für den Webserver-Benutzer lesbar
ini_set('display_errors', '0');
ini_set('log_errors', '1');
umask(0027);

require_once APP_DIR . '/calc.php';
require_once APP_DIR . '/i18n.php';
require_once APP_DIR . '/rules.php';

// ================================================================ Datenbank
function db(bool $reopen = false): PDO
{
    static $pdo = null;
    if ($pdo && !$reopen) return $pdo;      // $reopen: nach dem Einspielen eines Backups
    if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0750, true);
    $pdo = new PDO('sqlite:' . DATA_DIR . '/lohn.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    migrate($pdo);
    return $pdo;
}

const SCHEMA_VERSION = 17;
const SCHEMA_MIN = 15;      // ältere Datenbanken (und Backups) werden nicht mehr unterstützt

/** Datenbankschema anlegen bzw. aktualisieren (künftige Änderungen als «if ($v < 16) …» anhängen) */
function migrate(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT)");
    $v = (int)($pdo->query("SELECT value FROM settings WHERE key='_schema'")->fetchColumn() ?: 0);
    if ($v === 0) { schema_create($pdo); return; }
    if ($v < SCHEMA_MIN) throw new RuntimeException('Datenbank-Version ' . $v . ' wird nicht mehr unterstützt.');
    if ($v < 16) {   // Zwei-Faktor (TOTP) und Ablaufdatum der Mitarbeiter-Links
        $pdo->exec('ALTER TABLE users ADD COLUMN totp_secret TEXT');
        $pdo->exec('ALTER TABLE users ADD COLUMN totp_last INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('ALTER TABLE users ADD COLUMN totp_recovery TEXT');
        $pdo->exec('ALTER TABLE employees ADD COLUMN token_until TEXT');
    }
    if ($v < 17) {   // Akontobeiträge SVA (ordentliches Verfahren)
        $pdo->exec('CREATE TABLE IF NOT EXISTS sva_akonto (id INTEGER PRIMARY KEY AUTOINCREMENT, year INTEGER NOT NULL, paid_on TEXT NOT NULL, amount REAL NOT NULL, note TEXT, created_at TEXT)');
    }
    if ($v < SCHEMA_VERSION) $pdo->exec("INSERT OR REPLACE INTO settings VALUES ('_schema','" . SCHEMA_VERSION . "')");
}

function schema_create(PDO $pdo): void
{
    $pdo->beginTransaction();
    $pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE COLLATE NOCASE, pw_hash TEXT,
        invite_token TEXT, invite_until TEXT, created_at TEXT, last_login TEXT, oidc_sub TEXT, lang TEXT NOT NULL DEFAULT 'de',
        totp_secret TEXT, totp_last INTEGER NOT NULL DEFAULT 0, totp_recovery TEXT);
    CREATE TABLE IF NOT EXISTS passkeys (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        cred_id TEXT UNIQUE NOT NULL, public_key TEXT NOT NULL, sign_count INTEGER DEFAULT 0, name TEXT, created_at TEXT, last_used TEXT);
    CREATE TABLE IF NOT EXISTS log (id INTEGER PRIMARY KEY AUTOINCREMENT, at TEXT, who TEXT, what TEXT);
    CREATE TABLE IF NOT EXISTS employees (id INTEGER PRIMARY KEY AUTOINCREMENT, token TEXT UNIQUE, token_until TEXT, active INTEGER DEFAULT 1, color TEXT, data TEXT, created_at TEXT);
    CREATE TABLE IF NOT EXISTS entries (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER NOT NULL, date TEXT NOT NULL, time_from TEXT, time_to TEXT,
        pause_min INTEGER DEFAULT 0, hours REAL NOT NULL, expense REAL DEFAULT 0, expense_note TEXT, note TEXT, source TEXT DEFAULT 'admin',
        created_at TEXT, updated_at TEXT, receipt TEXT, receipt_name TEXT, exp_status TEXT, exp_reason TEXT, exp_by TEXT, exp_at TEXT);
    CREATE INDEX IF NOT EXISTS idx_entries ON entries(employee_id, date);
    CREATE TABLE IF NOT EXISTS extras (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER NOT NULL, year INTEGER, month INTEGER, kind TEXT, label TEXT, amount REAL);
    CREATE TABLE IF NOT EXISTS payslips (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER NOT NULL, year INTEGER NOT NULL, month INTEGER NOT NULL,
        hours REAL, gross REAL, net REAL, payout REAL, ahv REAL, alv REAL, nbu REAL, tax REAL, spesen REAL, ag_total REAL, pay_date TEXT, data TEXT,
        imported INTEGER DEFAULT 0, created_at TEXT, emailed_at TEXT, pain_at TEXT, paid_at TEXT, UNIQUE(employee_id, year, month));
    CREATE TABLE IF NOT EXISTS documents (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER, category TEXT, title TEXT, year INTEGER, doc_date TEXT,
        file TEXT, file_name TEXT, mime TEXT, size INTEGER, note TEXT, uploaded_by TEXT, created_at TEXT, visible_emp INTEGER NOT NULL DEFAULT 0);
    CREATE INDEX IF NOT EXISTS idx_docs ON documents(employee_id, category, year);
    CREATE TABLE IF NOT EXISTS rate_periods (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER, valid_from TEXT NOT NULL, data TEXT NOT NULL, note TEXT, created_at TEXT);
    CREATE INDEX IF NOT EXISTS idx_rp ON rate_periods(employee_id, valid_from);
    CREATE TABLE IF NOT EXISTS recurring (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER NOT NULL, kind TEXT NOT NULL, label TEXT, amount REAL NOT NULL,
        valid_from TEXT NOT NULL, valid_to TEXT, created_at TEXT);
    CREATE TABLE IF NOT EXISTS absences (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER NOT NULL, date TEXT NOT NULL, kind TEXT NOT NULL,
        hours REAL NOT NULL DEFAULT 0, pct REAL NOT NULL DEFAULT 100, note TEXT, source TEXT DEFAULT 'admin', created_at TEXT);
    CREATE INDEX IF NOT EXISTS idx_abs ON absences(employee_id, date);
    CREATE TABLE IF NOT EXISTS emp_keys (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER NOT NULL, key_no TEXT NOT NULL, system TEXT, label TEXT,
        qty INTEGER NOT NULL DEFAULT 1, issued_at TEXT NOT NULL, returned_at TEXT, note TEXT, created_at TEXT);
    CREATE TABLE IF NOT EXISTS sva_akonto (id INTEGER PRIMARY KEY AUTOINCREMENT, year INTEGER NOT NULL, paid_on TEXT NOT NULL, amount REAL NOT NULL, note TEXT, created_at TEXT);
    SQL);
    $pdo->exec("INSERT OR REPLACE INTO settings VALUES ('_schema','" . SCHEMA_VERSION . "')");
    $pdo->commit();
}

/** Zählt die Auslage eines Eintrags für die Abrechnung? (offene und abgelehnte Spesen nicht) */
function exp_counts(array $e): bool
{
    return (float)($e['expense'] ?? 0) != 0.0 && in_array($e['exp_status'] ?? null, [null, '', 'approved'], true);
}

/** Offene Spesen (zur Genehmigung), optional nur einer Person */
function exp_pending(?int $eid = null): array
{
    $sql = "SELECT * FROM entries WHERE exp_status='pending' AND expense <> 0" . ($eid ? ' AND employee_id=' . (int)$eid : '') . ' ORDER BY date';
    return db()->query($sql)->fetchAll();
}

/** Beleg einer genehmigten Auslage als Dokument «Quittung / Beleg» ablegen; gibt die Dokument-ID zurück */
function exp_file_receipt(array $en, string $by): ?int
{
    $src = receipt_dir() . '/' . $en['receipt'];
    if (!$en['receipt'] || !preg_match('/^[\w.-]+$/', $en['receipt']) || !is_file($src)) return null;
    $ext = strtolower(pathinfo($src, PATHINFO_EXTENSION));
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!copy($src, doc_dir() . '/' . $name)) return null;
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($src) ?: 'application/octet-stream';
    $title = 'Spesenbeleg ' . fmt_date($en['date']) . ' – CHF ' . number_format((float)$en['expense'], 2, '.', '’') . ($en['expense_note'] ? ' ' . $en['expense_note'] : '');
    db()->prepare('INSERT INTO documents (employee_id, category, title, year, doc_date, file, file_name, mime, size, note, uploaded_by, created_at, visible_emp) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1)')
        ->execute([(int)$en['employee_id'], 'quittung', mb_substr($title, 0, 150), (int)substr($en['date'], 0, 4), $en['date'], $name,
                   'Beleg_' . $en['date'] . '.' . $ext, $mime, (int)filesize($src), 'genehmigt', $by, date('c')]);
    return (int)db()->lastInsertId();
}

// ================================================================ Dokumentenablage
const DOC_CATEGORIES = [
    'vertrag' => 'Arbeitsvertrag', 'schluessel' => 'Schlüsselquittung', 'police' => 'Versicherungspolice', 'rechnung' => 'Rechnung Versicherung',
    'sva' => 'SVA (Meldung, Rechnung, Verfügung)', 'abrechnung' => 'Lohnabrechnung', 'lohnausweis' => 'Lohnausweis',
    'arzt' => 'Arztzeugnis', 'quittung' => 'Quittung / Beleg', 'ausweis' => 'Ausweis / Bewilligung', 'korrespondenz' => 'Korrespondenz', 'sonstiges' => 'Sonstiges',
];
const DOC_TYPES = [
    'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic' => 'heic', 'image/heif' => 'heic', 'application/pdf' => 'pdf',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    'application/msword' => 'doc', 'application/vnd.ms-excel' => 'xls', 'text/plain' => 'txt',
    'application/zip' => 'zip',
];

function doc_dir(): string
{
    $d = DATA_DIR . '/docs';
    if (!is_dir($d)) mkdir($d, 0750, true);
    return $d;
}

/** Eine hochgeladene Datei (aus $_FILES mit Index) ablegen */
function store_document(array $f, array $meta): int
{
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload fehlgeschlagen: ' . $f['name']);
    if ($f['size'] > 25 * 1024 * 1024) throw new RuntimeException('Datei grösser als 25 MB: ' . $f['name']);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: '';
    $ext = DOC_TYPES[$mime] ?? null;
    if (!$ext && $mime === 'application/octet-stream' && preg_match('/\.(docx|xlsx)$/i', $f['name'], $m)) $ext = strtolower($m[1]);
    if (!$ext) throw new RuntimeException('Dateityp nicht erlaubt: ' . $f['name'] . ' (PDF, Bilder, Word, Excel, Text, ZIP)');
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], doc_dir() . '/' . $name)) throw new RuntimeException('Datei konnte nicht gespeichert werden.');
    $orig = mb_substr(basename((string)$f['name']), 0, 150);
    db()->prepare('INSERT INTO documents (employee_id, category, title, year, doc_date, file, file_name, mime, size, note, uploaded_by, created_at, visible_emp) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$meta['employee_id'] ?: null, $meta['category'], $meta['title'] ?: pathinfo($orig, PATHINFO_FILENAME), $meta['year'] ?: null, $meta['doc_date'] ?: null,
                   $name, $orig, $mime, (int)$f['size'], $meta['note'] ?? '', current_user()['name'] ?? '', date('c'), !empty($meta['employee_id']) && !empty($meta['visible_emp']) ? 1 : 0]);
    return (int)db()->lastInsertId();
}

function document(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM documents WHERE id=?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** ?dl=1: Ausgabe als Download statt im Browser (Content-Disposition inline → attachment) */
function force_download_if_requested(): void
{
    if (empty($_GET['dl'])) return;
    header_register_callback(function () {
        foreach (headers_list() as $hd) {
            if (stripos($hd, 'Content-Disposition: inline') === 0) header('Content-Disposition: attachment' . substr($hd, strlen('Content-Disposition: inline')));
        }
    });
}

/** Datei ausliefern: nur PDF und Bilder im Browser, alles andere als Download; fremde Inhalte ohne Skripte */
function send_file(string $file, string $mime, string $name, bool $download = false): never
{
    $inline = !$download && preg_match('#^(application/pdf|image/(jpeg|png|webp))$#', $mime);
    $name = trim((string)preg_replace('#[\x00-\x1f"\\\\/]+#', '', $name)) ?: 'Datei';
    $ascii = preg_replace('/[^\x20-\x7e]/', '_', $name);
    header('Content-Type: ' . ($mime ?: 'application/octet-stream'));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    header('Content-Length: ' . filesize($file));
    header('X-Content-Type-Options: nosniff');
    if ($mime !== 'application/pdf') header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
    readfile($file);
    exit;
}

function send_document(array $d, bool $download = false): never
{
    $file = doc_dir() . '/' . $d['file'];
    if (!preg_match('/^[\w.-]+$/', (string)$d['file']) || !is_file($file)) error_page(404, 'notfound');
    send_file($file, (string)$d['mime'], (string)$d['file_name'], $download);
}

function delete_document(int $id): void
{
    $d = document($id);
    if (!$d) return;
    if (preg_match('/^[\w.-]+$/', (string)$d['file']) && is_file(doc_dir() . '/' . $d['file'])) @unlink(doc_dir() . '/' . $d['file']);
    foreach (glob(DATA_DIR . '/thumbs/doc-' . $id . '-*') ?: [] as $t) @unlink($t);
    db()->prepare('DELETE FROM documents WHERE id=?')->execute([$id]);
}

/**
 * Vorschaubild (JPEG, 480×360, oberer Ausschnitt) eines Dokuments; zwischengespeichert.
 * Bilder über GD, PDFs über Imagick oder pdftoppm/Ghostscript, sonst null.
 */
function doc_thumb(array $d): ?string
{
    if (!function_exists('imagecreatetruecolor')) return null;
    $file = doc_dir() . '/' . $d['file'];
    if (!preg_match('/^[\w.-]+$/', (string)$d['file']) || !is_file($file)) return null;
    $dir = DATA_DIR . '/thumbs';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $out = $dir . '/doc-' . (int)$d['id'] . '-' . substr(md5($d['file'] . filesize($file)), 0, 10) . '.jpg';
    if (is_file($out)) return $out;
    if (is_file($out . '.none')) return null;
    $src = null;
    $mime = (string)$d['mime'];
    if (str_starts_with($mime, 'image/') && $mime !== 'image/heic' && $mime !== 'image/heif') {
        $src = @imagecreatefromstring((string)file_get_contents($file)) ?: null;
    } elseif ($mime === 'application/pdf' || str_ends_with(strtolower((string)$d['file']), '.pdf')) {
        $tmp = $dir . '/tmp-' . bin2hex(random_bytes(4));
        if (extension_loaded('imagick')) {
            try { $im = new Imagick(); $im->setResolution(60, 60); $im->readImage($file . '[0]'); $im->setImageBackgroundColor('white'); $im = $im->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN); $im->setImageFormat('jpeg'); $im->writeImage($tmp . '.jpg'); } catch (Throwable $e) {}
        }
        $can = function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true);
        if (!is_file($tmp . '.jpg') && $can) {
            foreach (['pdftoppm', '/usr/bin/pdftoppm', '/usr/local/bin/pdftoppm'] as $bin) {
                @exec(escapeshellcmd($bin) . ' -f 1 -l 1 -singlefile -scale-to 520 -jpeg ' . escapeshellarg($file) . ' ' . escapeshellarg($tmp) . ' 2>/dev/null', $o, $rc);
                if (is_file($tmp . '.jpg')) break;
            }
            if (!is_file($tmp . '.jpg')) @exec('gs -q -dSAFER -dBATCH -dNOPAUSE -sDEVICE=jpeg -dFirstPage=1 -dLastPage=1 -r50 -sOutputFile=' . escapeshellarg($tmp . '.jpg') . ' ' . escapeshellarg($file) . ' 2>/dev/null');
        }
        if (is_file($tmp . '.jpg')) { $src = @imagecreatefromjpeg($tmp . '.jpg') ?: null; @unlink($tmp . '.jpg'); }
    }
    if (!$src) { @touch($out . '.none'); return null; }
    $W = 480; $H = 360;
    $sw = imagesx($src); $sh = imagesy($src);
    $dst = imagecreatetruecolor($W, $H);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    $scale = max($W / $sw, $H / $sh);
    $cw = (int)round($W / $scale); $ch = (int)round($H / $scale);
    $sx = (int)max(0, ($sw - $cw) / 2);
    imagecopyresampled($dst, $src, 0, 0, $sx, 0, $W, $H, min($cw, $sw), min($ch, $sh));
    imagejpeg($dst, $out, 78);
    return is_file($out) ? $out : null;
}

function fmt_size(int $b): string
{
    return $b >= 1048576 ? number_format($b / 1048576, 1, '.', '') . ' MB' : max(1, (int)round($b / 1024)) . ' KB';
}

// ================================================================ Quittungen
const RECEIPT_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic' => 'heic', 'image/heif' => 'heic', 'application/pdf' => 'pdf'];

function receipt_dir(): string
{
    $d = DATA_DIR . '/receipts';
    if (!is_dir($d)) mkdir($d, 0750, true);
    return $d;
}

/** Hochgeladene Quittung prüfen und speichern; gibt [Dateiname, Originalname] oder null zurück */
function store_receipt(?array $f): ?array
{
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload fehlgeschlagen (Datei zu gross?)');
    if ($f['size'] > 12 * 1024 * 1024) throw new RuntimeException('Datei ist grösser als 12 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: '';
    if (!isset(RECEIPT_TYPES[$mime])) throw new RuntimeException('Nur Fotos (JPG, PNG, HEIC) oder PDF.');
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . RECEIPT_TYPES[$mime];
    if (!move_uploaded_file($f['tmp_name'], receipt_dir() . '/' . $name)) throw new RuntimeException('Datei konnte nicht gespeichert werden.');
    return [$name, mb_substr(basename((string)$f['name']), 0, 120)];
}

function delete_receipt_file(?string $name): void
{
    if ($name && preg_match('/^[\w.-]+$/', $name) && is_file(receipt_dir() . '/' . $name)) @unlink(receipt_dir() . '/' . $name);
}

function send_receipt(array $entry): never
{
    $file = receipt_dir() . '/' . $entry['receipt'];
    if (!$entry['receipt'] || !preg_match('/^[\w.-]+$/', $entry['receipt']) || !is_file($file)) error_page(404, 'notfound');
    $ext = pathinfo($file, PATHINFO_EXTENSION);
    send_file($file, array_search($ext, RECEIPT_TYPES, true) ?: 'application/octet-stream', 'Quittung_' . $entry['date'] . '.' . $ext, !empty($_GET['dl']));
}

// ================================================================ Einstellungen
function settings_def(): array
{
    static $d = null;
    return $d ??= require APP_DIR . '/settings_def.php';
}

function employee_def(): array
{
    static $d = null;
    return $d ??= require APP_DIR . '/employee_def.php';
}

/** Gespeicherter Wert (Stammwert ohne Zeiträume) */
function setting_raw(string $key, bool $reset = false): string
{
    static $cache = null;
    if ($reset) { $cache = null; return ''; }
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT key, value FROM settings') as $r) $cache[$r['key']] = $r['value'];
    }
    if (array_key_exists($key, $cache)) return (string)$cache[$key];
    return (string)(settings_def()[$key][0] ?? '');
}

/** Alle Einstellungen als Stammwerte (ohne Zeiträume) */
function settings_raw(): array
{
    $out = [];
    foreach (settings_def() as $k => $_) $out[$k] = setting_raw($k);
    return $out;
}

/** Heute gültiger Wert: bei Arbeitgeber-Anschrift und Sätzen gilt der aktuelle Zeitraum */
function setting(string $key): string
{
    static $cur = null;
    if ($key === '__reset') { $cur = null; setting_raw('', true); return ''; }
    if ($cur === null) {
        $cur = [];
        try {
            $rows = rate_periods(null);
            $month = date('Y-m-01');
            foreach ($rows as $r) {
                if ($r['valid_from'] > $month) break;
                foreach ($r['values'] as $k => $v) if (in_array($k, pz_global_fields(), true)) $cur[$k] = (string)$v;
            }
        } catch (Throwable $e) { $cur = null; return setting_raw($key); }
    }
    if (array_key_exists($key, $cur)) return $cur[$key];
    return setting_raw($key);
}

function set_setting(string $key, string $value): void
{
    db()->prepare('INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)')->execute([$key, $value]);
    setting('__reset');
}

function all_settings(): array
{
    $out = [];
    foreach (settings_def() as $k => $_) $out[$k] = setting($k);
    return $out;
}

function app_log(string $what, ?string $who = null): void
{
    $who ??= current_user()['name'] ?? '';
    db()->prepare('INSERT INTO log (at, who, what) VALUES (?, ?, ?)')->execute([date('c'), $who, $what]);
}

// ================================================================ Mitarbeitende
const EMP_COLORS = ['#0f766e', '#7c3aed', '#c2410c', '#0369a1', '#be185d', '#4d7c0f', '#a16207', '#4338ca'];

function hydrate_emp(array $r): array
{
    $d = json_decode($r['data'] ?: '{}', true) ?: [];
    foreach (employee_def() as $k => $def) {
        // fehlende oder leere Zahlen-/Schalterfelder erhalten den Standardwert
        if (!array_key_exists($k, $d) || ($d[$k] === '' && in_array($def[3], ['bool', 'number', 'pct', 'money', 'weekdays'], true))) $d[$k] = $def[0];
    }
    $meta = ['id' => (int)$r['id'], 'token' => $r['token'], 'token_until' => (string)($r['token_until'] ?? ''), 'active' => (int)$r['active'], 'color' => $r['color'] ?: EMP_COLORS[0]];
    $base = $d + $meta;
    // Angezeigt und verwendet werden die heute gültigen Werte; die Stammwerte bleiben in «_base»
    $cur = apply_periods($base, rate_periods((int)$r['id']), date('Y-m-01'), emp_mutable_fields());
    $cur['_base'] = $base;
    return $cur;
}

/** Alle Personenfelder, die ab einem Datum ändern können */
function emp_mutable_fields(): array
{
    static $f = null;
    return $f ??= array_keys(employee_def());
}

/**
 * Änderungen an einer Person speichern.
 * $from = null: Korrektur – ändert den heute gültigen Wert (Stammwert oder die gerade gültige Änderung).
 * $from = 'YYYY-MM-01': Änderung ab diesem Monat (wird mit einer bestehenden Änderung am selben Datum zusammengeführt).
 */
function save_employee_changes(int $id, array $changes, ?string $from = null, string $note = ''): int
{
    $e = employee($id);
    if (!$e || !$changes) return 0;
    $base = $e['_base'];
    $periods = rate_periods($id);
    if ($from === null) {
        $today = date('Y-m-01');
        $toBase = [];
        foreach ($changes as $k => $v) {
            $hit = null;
            foreach ($periods as $p) if ($p['valid_from'] <= $today && array_key_exists($k, $p['values'])) $hit = $p;
            if ($hit) {
                $vals = $hit['values']; $vals[$k] = (string)$v;
                db()->prepare('UPDATE rate_periods SET data=? WHERE id=?')->execute([json_encode($vals, JSON_UNESCAPED_UNICODE), $hit['id']]);
            } else $toBase[$k] = (string)$v;
        }
        if ($toBase) save_employee($id, array_merge($base, $toBase));
    } else {
        $st = db()->prepare('SELECT * FROM rate_periods WHERE employee_id=? AND valid_from=?');
        $st->execute([$id, $from]);
        if ($row = $st->fetch()) {
            $vals = array_merge(json_decode($row['data'], true) ?: [], array_map('strval', $changes));
            db()->prepare("UPDATE rate_periods SET data=?, note=COALESCE(NULLIF(?, ''), note) WHERE id=?")->execute([json_encode($vals, JSON_UNESCAPED_UNICODE), $note, $row['id']]);
        } else {
            db()->prepare('INSERT INTO rate_periods (employee_id, valid_from, data, note, created_at) VALUES (?,?,?,?,?)')
                ->execute([$id, $from, json_encode(array_map('strval', $changes), JSON_UNESCAPED_UNICODE), $note, date('c')]);
        }
    }
    rate_periods_reset();
    return count($changes);
}

function employees(bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM employees' . ($activeOnly ? ' WHERE active=1' : '') . ' ORDER BY active DESC, id';
    return array_map('hydrate_emp', db()->query($sql)->fetchAll());
}

function employee(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM employees WHERE id=?');
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ? hydrate_emp($r) : null;
}

function employee_by_token(string $t): ?array
{
    if ($t === '') return null;
    $st = db()->prepare("SELECT * FROM employees WHERE token=? AND active=1 AND (token_until IS NULL OR token_until='' OR token_until >= ?)");
    $st->execute([$t, date('Y-m-d')]);
    $r = $st->fetch();
    return $r ? hydrate_emp($r) : null;
}

function save_employee(?int $id, array $data, ?bool $active = null): int
{
    $clean = [];
    foreach (employee_def() as $k => $def) $clean[$k] = (string)($data[$k] ?? $def[0]);
    $json = json_encode($clean, JSON_UNESCAPED_UNICODE);
    if ($id) {
        db()->prepare('UPDATE employees SET data=?' . ($active !== null ? ', active=' . (int)$active : '') . ' WHERE id=?')->execute([$json, $id]);
        return $id;
    }
    $n = (int)db()->query('SELECT COUNT(*) FROM employees')->fetchColumn();
    db()->prepare('INSERT INTO employees (token, active, color, data, created_at) VALUES (?, 1, ?, ?, ?)')
        ->execute([bin2hex(random_bytes(12)), EMP_COLORS[$n % count(EMP_COLORS)], $json, date('c')]);
    return (int)db()->lastInsertId();
}

function emp_last(array $e): string
{
    if (trim($e['emp_last'] ?? '') !== '') return trim($e['emp_last']);
    $p = preg_split('/\s+/', trim($e['emp_name']));
    return (string)end($p);
}
function emp_firstnames(array $e): string
{
    $last = emp_last($e);
    $n = trim($e['emp_name']);
    return str_ends_with($n, $last) ? trim(substr($n, 0, -strlen($last))) : $n;
}

function emp_first(array $e): string { return $e['emp_short'] ?: (explode(' ', $e['emp_name'])[0] ?? ''); }
function emp_initials(array $e): string
{
    $p = preg_split('/\s+/', trim($e['emp_short'] ?: $e['emp_name']));
    return mb_strtoupper(mb_substr($p[0] ?? '?', 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : mb_substr($p[0] ?? '', 1, 1)));
}
function emp_url(array $e, ?string $lang = null): string
{
    return base_url() . '/h.php?t=' . $e['token'] . ($lang && $lang !== $e['emp_lang'] ? '&lang=' . $lang : '');
}
/** Einstellungen + Werte der Person für die Lohnberechnung */
// ================================================================ Lohnperioden
const RECURRING_KINDS = ['zulage' => 'Zulage', 'abzug' => 'Abzug', 'spesen' => 'Spesen'];

/** Perioden einer Person (oder global mit null), älteste zuerst */
function rate_periods(?int $eid, bool $reset = false): array
{
    static $cache = [];
    if ($reset) { $cache = []; return []; }
    $k = $eid ?? 0;
    if (!isset($cache[$k])) {
        $st = $eid ? db()->prepare('SELECT * FROM rate_periods WHERE employee_id=? ORDER BY valid_from, id') : db()->prepare('SELECT * FROM rate_periods WHERE employee_id IS NULL ORDER BY valid_from, id');
        $st->execute($eid ? [$eid] : []);
        $cache[$k] = array_map(fn($r) => $r + ['values' => json_decode($r['data'], true) ?: []], $st->fetchAll());
    }
    return $cache[$k];
}

function rate_periods_reset(): void { rate_periods(null, true); setting('__reset'); }

function ym_first(int $y, int $m): string { return sprintf('%04d-%02d-01', $y, $m); }

/** Werte anwenden, die am Monatsersten gelten */
function apply_periods(array $base, array $periods, string $date, array $fields): array
{
    foreach ($periods as $p) {
        if ($p['valid_from'] > $date) break;
        foreach ($fields as $f) if (array_key_exists($f, $p['values'])) $base[$f] = (string)$p['values'][$f];
    }
    return $base;
}

/** Person mit den Werten, die im Monat gelten (ohne Angabe: heute) */
function emp_at(array $e, ?int $y = null, ?int $m = null): array
{
    $d = $y ? ym_first($y, $m ?: 1) : date('Y-m-01');
    $base = $e['_base'] ?? $e;
    $r = apply_periods($base, rate_periods((int)$e['id']), $d, emp_mutable_fields());
    $r['_base'] = $base;
    return $r;
}

/** Globale Einstellungen mit den Sätzen, die im Monat gelten */
function settings_at(?int $y = null, ?int $m = null): array
{
    $d = $y ? ym_first($y, $m ?: 1) : date('Y-m-01');
    return apply_periods(settings_raw(), rate_periods(null), $d, pz_global_fields());
}

function calc_settings(array $e, ?int $y = null, ?int $m = null): array
{
    return array_merge(settings_at($y, $m), isset($e['id']) ? emp_at($e, $y, $m) : $e);
}

/** Wiederkehrende Zulagen/Abzüge/Spesen, die im Monat gelten – im Format der Extras */
function recurring_for(int $eid, int $y, int $m): array
{
    $d = ym_first($y, $m);
    $st = db()->prepare("SELECT * FROM recurring WHERE employee_id=? AND valid_from<=? AND (valid_to IS NULL OR valid_to='' OR valid_to>=?) ORDER BY valid_from, id");
    $st->execute([$eid, $d, $d]);
    return array_map(fn($r) => ['kind' => $r['kind'], 'label' => $r['label'], 'amount' => (float)$r['amount'], 'recurring' => (int)$r['id']], $st->fetchAll());
}

// ================================================================ Admin-Benutzer
function current_user(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    session_start_safe();
    if (empty($_SESSION['uid'])) return $u = null;
    $st = db()->prepare('SELECT * FROM users WHERE id=?');
    $st->execute([(int)$_SESSION['uid']]);
    return $u = ($st->fetch() ?: null);
}

function users(): array { return db()->query('SELECT * FROM users ORDER BY id')->fetchAll(); }

/** $strong: Anmeldung mit zwei Faktoren (Passwort + Code, Passkey oder OIDC) */
function login_user(int $uid, bool $strong = false): void
{
    session_start_safe();
    session_regenerate_id(true);
    unset($_SESSION['mfa']);
    $_SESSION['uid'] = $uid;
    $_SESSION['strong'] = $strong;
    $_SESSION['since'] = $_SESSION['seen'] = time();
    unset($_SESSION['no_auto']);
    db()->prepare('UPDATE users SET last_login=? WHERE id=?')->execute([date('c'), $uid]);
}

// ================================================================ Fehlerseite
/** Texte der Fehlerseite: [Titel, Text] pro Sprache und Fehlerart */
function error_texts(string $lang, string $kind): array
{
    $T = [
        'de' => ['notfound' => ['Seite nicht gefunden', 'Diese Seite oder dieses Dokument gibt es nicht (mehr). Vielleicht wurde es gelöscht oder der Link ist unvollständig.'],
                 'link' => ['Link ungültig', 'Dieser persönliche Link funktioniert nicht mehr. Bitte melde dich bei deinem Arbeitgeber für einen neuen Link oder QR-Code.'],
                 'expired' => ['Formular abgelaufen', 'Die Seite war zu lange offen. Bitte zurückgehen, neu laden und nochmals versuchen.'],
                 'error' => ['Da ist etwas schiefgelaufen', 'Ein technischer Fehler ist aufgetreten. Er wurde protokolliert. Bitte versuche es in ein paar Minuten nochmals.'],
                 'missing' => ['Angaben fehlen', 'Für diese Seite fehlen Angaben. Bitte über die App öffnen.'], 'home' => 'Zur Startseite'],
        'en' => ['notfound' => ['Page not found', 'This page or document does not exist (any more). It may have been deleted or the link is incomplete.'],
                 'link' => ['Invalid link', 'This personal link no longer works. Please ask your employer for a new link or QR code.'],
                 'expired' => ['Form expired', 'The page was open for too long. Please go back, reload and try again.'],
                 'error' => ['Something went wrong', 'A technical error occurred and has been logged. Please try again in a few minutes.'],
                 'missing' => ['Information missing', 'Information for this page is missing. Please open it from the app.'], 'home' => 'Go to start page'],
        'fr' => ['notfound' => ['Page introuvable', 'Cette page ou ce document n’existe pas (ou plus). Il a peut-être été supprimé ou le lien est incomplet.'],
                 'link' => ['Lien non valable', 'Ce lien personnel ne fonctionne plus. Demande un nouveau lien ou code QR à ton employeur.'],
                 'expired' => ['Formulaire expiré', 'La page est restée ouverte trop longtemps. Reviens en arrière, recharge et réessaie.'],
                 'error' => ['Un problème est survenu', 'Une erreur technique s’est produite et a été enregistrée. Réessaie dans quelques minutes.'],
                 'missing' => ['Informations manquantes', 'Il manque des informations pour cette page. Ouvre-la depuis l’application.'], 'home' => 'Page d’accueil'],
        'it' => ['notfound' => ['Pagina non trovata', 'Questa pagina o questo documento non esiste (più). Forse è stato eliminato o il link è incompleto.'],
                 'link' => ['Link non valido', 'Questo link personale non funziona più. Chiedi al tuo datore di lavoro un nuovo link o codice QR.'],
                 'expired' => ['Modulo scaduto', 'La pagina è rimasta aperta troppo a lungo. Torna indietro, ricarica e riprova.'],
                 'error' => ['Qualcosa è andato storto', 'Si è verificato un errore tecnico, che è stato registrato. Riprova tra qualche minuto.'],
                 'missing' => ['Dati mancanti', 'Mancano dati per questa pagina. Aprila dall’app.'], 'home' => 'Pagina iniziale'],
        'es' => ['notfound' => ['Página no encontrada', 'Esta página o este documento no existe (ya). Puede que se haya eliminado o que el enlace esté incompleto.'],
                 'link' => ['Enlace no válido', 'Este enlace personal ya no funciona. Pide a tu empleador un enlace o código QR nuevo.'],
                 'expired' => ['Formulario caducado', 'La página estuvo abierta demasiado tiempo. Vuelve atrás, recarga e inténtalo de nuevo.'],
                 'error' => ['Algo ha salido mal', 'Se ha producido un error técnico y ha quedado registrado. Inténtalo de nuevo en unos minutos.'],
                 'missing' => ['Faltan datos', 'Faltan datos para esta página. Ábrela desde la aplicación.'], 'home' => 'Página de inicio'],
        'pt' => ['notfound' => ['Página não encontrada', 'Esta página ou documento não existe (ou já não existe). Pode ter sido apagado ou o link está incompleto.'],
                 'link' => ['Link inválido', 'Este link pessoal já não funciona. Pede ao teu empregador um novo link ou código QR.'],
                 'expired' => ['Formulário expirado', 'A página esteve aberta demasiado tempo. Volta atrás, recarrega e tenta de novo.'],
                 'error' => ['Algo correu mal', 'Ocorreu um erro técnico, que foi registado. Tenta de novo dentro de alguns minutos.'],
                 'missing' => ['Faltam dados', 'Faltam dados para esta página. Abre-a a partir da aplicação.'], 'home' => 'Página inicial'],
    ];
    $L = $T[lang_ok($lang)];
    return [$L[$kind][0] ?? $L['error'][0], $L[$kind][1] ?? $L['error'][1], $L['home']];
}

/**
 * Eigene Fehlerseite (eigenständig, ohne Navigation). $kind: notfound | link | expired | error | missing
 * $langs: Sprache(n) – bei mehreren (z. B. ungültiger Link ohne bekannte Sprache) erscheinen alle untereinander.
 */
function error_page(int $code, string $kind = 'error', array|string $langs = 'de', ?string $homeUrl = './'): never
{
    while (ob_get_level() > 0) ob_end_clean();
    if (!headers_sent()) {
        http_response_code($code);
        header_remove('Content-Disposition');
        header('Content-Type: text/html; charset=utf-8');
        security_headers(true, 'no-referrer');
    }
    if (PHP_SAPI === 'cli') { echo error_texts(is_array($langs) ? $langs[0] : $langs, $kind)[0] . "\n"; exit(1); }
    $langs = (array)$langs;
    [$title, $text, $homeTxt] = error_texts($langs[0], $kind);
    $icons = ['notfound' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3M8.5 8.5l5 5M13.5 8.5l-5 5"/>', 'link' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/><path d="M4 4l16 16"/>',
              'expired' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>', 'missing' => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M12 11v4M12 18v.01"/>',
              'error' => '<path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18v.01"/>'];
    $css = 'assets/style.css?v=' . @filemtime(PUBLIC_DIR . '/assets/style.css');
    $logo = logo_url();
    ?><!doctype html>
<html lang="<?= h($langs[0]) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= h($title) ?> · <?= h(app_name()) ?></title><?php if ($logo): ?><link rel="icon" href="<?= h($logo) ?>"><?php endif; ?><link rel="stylesheet" href="<?= h($css) ?>">
</head><body class="err-body"><main class="err-wrap">
  <div class="err-card">
    <div class="err-ic"><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $icons[$kind] ?? $icons['error'] ?></svg></div>
    <div class="err-code"><?= $code ?></div>
    <h1><?= h($title) ?></h1>
    <p><?= h($text) ?></p>
    <?php foreach (array_slice($langs, 1) as $l): [$t2, $x2] = error_texts($l, $kind); ?>
      <p class="err-alt" lang="<?= h($l) ?>"><b><?= h($t2) ?></b> – <?= h($x2) ?></p>
    <?php endforeach; ?>
    <?php if ($homeUrl !== null): ?><div class="err-btns"><a class="btn pri" href="<?= h($homeUrl) ?>"><?= h($homeTxt) ?></a></div><?php endif; ?>
  </div>
  <div class="err-foot"><?= $logo ? '<img src="' . h($logo) . '" alt="" width="20" height="20">' : '' ?><?= h(app_name()) ?></div>
</main></body></html>
<?php
    exit;
}

// Unerwartete Fehler: protokollieren und Fehlerseite statt leerer Seite
if (PHP_SAPI !== 'cli') {
    set_exception_handler(function (Throwable $e) {
        error_log('[lohn] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        error_page(500, 'error');
    });
    register_shutdown_function(function () {
        $err = error_get_last();
        if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true) && !headers_sent()) error_page(500, 'error');
    });
}

// ================================================================ Helfer
/** Meldung für Benutzer: fachliche Fehler (RuntimeException) im Klartext, technische nur protokolliert */
function err_msg(Throwable $e): string
{
    if ($e instanceof RuntimeException && !($e instanceof PDOException) && !($e instanceof JsonException)) return $e->getMessage();
    error_log('[lohn] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    return 'Technischer Fehler – bitte später erneut versuchen.';
}

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function chf(float $v): string
{
    $s = number_format(abs($v), 2, '.', '’');
    return ($v < -0.004 ? '-' : '') . $s;
}

function hrs(float $v): string { return number_format($v, 2, '.', '’'); }

function base_url(): string
{
    global $CONFIG;
    $u = rtrim((string)$CONFIG['base_url'], '/');
    return $u !== '' ? $u : detected_base_url();
}

/** Adresse aus der aktuellen Anfrage (nur bis sie in data/config.php steht) */
function detected_base_url(): string
{
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^[A-Za-z0-9.-]+(:\d{1,5})?$/', $host)) return '';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

/** Bei der Ersteinrichtung die Adresse in data/config.php eintragen (für Cronjob und Mails) */
function config_save_base_url(): void
{
    global $CONFIG;
    if (trim((string)$CONFIG['base_url']) !== '' || ($u = detected_base_url()) === '') return;
    $f = DATA_DIR . '/config.php';
    $s = (string)@file_get_contents($f);
    if ($s === '' || preg_match("/^\s*'base_url'/m", $s)) return;
    $s = (string)preg_replace('/\];\s*$/', "    'base_url' => " . var_export($u, true) . ",\n];\n", $s, 1);
    if (@file_put_contents($f, $s) !== false) $CONFIG['base_url'] = $u;
}

/**
 * Läuft der Cronjob noch? null = alles in Ordnung (oder frische Installation),
 * sonst ['last' => letzter erfolgreicher Lauf oder '', 'error' => letzte Fehlermeldung oder ''].
 */
const CRON_MAX_GAP = 12 * 3600;
function cron_problem(?int $now = null): ?array
{
    $now ??= time();
    $last = setting('_cron_last');
    $lastTs = $last !== '' ? (int)strtotime($last) : 0;
    if ($lastTs > $now - CRON_MAX_GAP) return null;
    if ($lastTs === 0) {
        // Noch nie gelaufen: erst melden, wenn die Installation älter als 12 Stunden ist
        $since = (string)db()->query('SELECT MIN(created_at) FROM users')->fetchColumn();
        if ($since === '' || (int)strtotime($since) > $now - CRON_MAX_GAP) return null;
    }
    [$errAt, $err] = array_pad(explode('|', setting('_cron_error'), 2), 2, '');
    if ($err !== '' && (int)strtotime($errAt) < $lastTs) $err = '';
    return ['last' => $last, 'error' => $err];
}

function cron_key(): string
{
    $k = setting('_cron_key');
    if ($k === '') { $k = bin2hex(random_bytes(10)); set_setting('_cron_key', $k); }
    return $k;
}

function fmt_date(?string $ymd): string
{
    if (!$ymd) return '';
    $t = strtotime($ymd);
    return $t ? date('d.m.Y', $t) : '';
}

function last_day(int $y, int $m): int { return (int)date('t', mktime(0, 0, 0, $m, 1, $y)); }

function hours_from_times(string $from, string $to, int $pause = 0): float
{
    if (!preg_match('/^(\d{1,2}):(\d{2})$/', $from, $a) || !preg_match('/^(\d{1,2}):(\d{2})$/', $to, $b)) return 0.0;
    $min = ((int)$b[1] * 60 + (int)$b[2]) - ((int)$a[1] * 60 + (int)$a[2]);
    if ($min < 0) $min += 1440;   // über Mitternacht (z. B. 22:00–01:00)
    $min -= $pause;
    if ($min <= 0) return 0.0;
    $r = max(1, (int)setting('hours_rounding'));
    $min = (int)(round($min / $r) * $r);
    return round($min / 60, 2);
}

/**
 * Bestehender Eintrag derselben Person, dessen Von–Bis sich mit $from–$to am Tag $date überschneidet.
 * Bis vor Von heisst «über Mitternacht»; deshalb werden auch der Vor- und der Folgetag geprüft.
 * Einträge ohne Zeiten zählen nicht; direkt anschliessende Zeiten (10:00–12:00 / 12:00–14:00) sind erlaubt.
 */
function entry_overlap(int $empId, string $date, string $from, string $to, int $exceptId = 0): ?array
{
    $span = function (string $f, string $t, int $dayOffset): ?array {
        if (!preg_match('/^(\d{1,2}):(\d{2})/', $f, $a) || !preg_match('/^(\d{1,2}):(\d{2})/', $t, $b)) return null;
        $s = (int)$a[1] * 60 + (int)$a[2]; $e = (int)$b[1] * 60 + (int)$b[2];
        if ($e === $s) return null;
        if ($e < $s) $e += 1440;
        return [$s + $dayOffset * 1440, $e + $dayOffset * 1440];
    };
    $new = $span($from, $to, 0);
    if (!$new) return null;
    $d0 = strtotime($date);
    $st = db()->prepare("SELECT * FROM entries WHERE employee_id=? AND date BETWEEN ? AND ? AND id<>? AND time_from IS NOT NULL AND time_from<>'' AND time_to IS NOT NULL AND time_to<>'' ORDER BY date, time_from");
    $st->execute([$empId, date('Y-m-d', $d0 - 86400), date('Y-m-d', $d0 + 86400), $exceptId]);
    foreach ($st->fetchAll() as $e) {
        $old = $span((string)$e['time_from'], (string)$e['time_to'], (int)round((strtotime($e['date']) - $d0) / 86400));
        if ($old && $new[0] < $old[1] && $old[0] < $new[1]) return $e;
    }
    return null;
}

function add_hours(string $start, float $h): string
{
    if (!preg_match('/^(\d{1,2}):(\d{2})$/', $start, $m)) return '';
    $mins = (int)$m[1] * 60 + (int)$m[2] + (int)round($h * 60);
    return sprintf('%02d:%02d', intdiv($mins, 60) % 24, $mins % 60);
}

function next_workday(string $ymd): string
{
    $t = strtotime($ymd);
    while ((int)date('N', $t) >= 6) $t = strtotime('+1 day', $t);
    return date('Y-m-d', $t);
}

function default_pay_date(int $y, int $m): string
{
    $d = min(max(1, (int)setting('pay_day')), last_day($y, $m));
    $want = sprintf('%04d-%02d-%02d', $y, $m, $d);
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    if ($want < $tomorrow) $want = $tomorrow;
    return next_workday($want);
}

// ================================================================ Session / CSRF
function is_https(): bool
{
    return str_starts_with(base_url(), 'https://') || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
}

/** Sicherheits-Header für jede Antwort (CSP nur für HTML-Seiten) */
function security_headers(bool $html = false, string $referrer = 'same-origin'): void
{
    if (headers_sent() || PHP_SAPI === 'cli') return;
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: ' . ($html ? 'DENY' : 'SAMEORIGIN'));   // PDFs dürfen im eigenen PDF-Fenster (iframe) erscheinen
    header('Referrer-Policy: ' . $referrer);
    header('Permissions-Policy: geolocation=(), microphone=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Cache-Control: no-store, private');
    if (is_https()) header('Strict-Transport-Security: max-age=31536000');
    if ($html) header("Content-Security-Policy: default-src 'self'; script-src 'self'; "
        . "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; connect-src 'self'; font-src 'self' data:; "
        . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
}

const SESSION_IDLE = 4 * 3600;        // Admin-Sitzung endet nach 4 Std. ohne Aktivität
const SESSION_MAX  = 7 * 86400;       // … und spätestens nach 7 Tagen

function session_start_safe(): void
{
    if (PHP_SAPI === 'cli') { $_SESSION ??= []; return; }   // Cronjob: keine Sitzung
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('lohn_sess');
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => is_https(), 'lifetime' => 0, 'path' => '/']);
        session_start();
        if (!empty($_SESSION['uid'])) {
            $now = time();
            if ($now - (int)($_SESSION['seen'] ?? 0) > SESSION_IDLE || $now - (int)($_SESSION['since'] ?? 0) > SESSION_MAX) {
                unset($_SESSION['uid'], $_SESSION['seen'], $_SESSION['since']);
            } else $_SESSION['seen'] = $now;
        }
    }
}

/** Nur relative Rücksprungziele innerhalb der App zulassen */
function safe_back(?string $u, string $fallback): string
{
    $u = (string)$u;
    return preg_match('/^\?[^\r\n\\\\]*$/', $u) ? $u : $fallback;
}

/** Fehlversuche pro IP-Adresse (Passwort-Anmeldung) */
function login_throttle_key(): string { return '_fail_' . substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . cron_key()), 0, 20); }
function login_locked(): bool
{
    [, $until] = array_map('intval', explode('|', setting(login_throttle_key()) ?: '0|0') + [0, 0]);
    return $until > time();
}
function login_failed(): void
{
    [$n] = array_map('intval', explode('|', setting(login_throttle_key()) ?: '0|0') + [0, 0]);
    $n++;
    set_setting(login_throttle_key(), $n >= 5 ? '0|' . (time() + 900) : "$n|0");
}
function login_ok(): void { set_setting(login_throttle_key(), '0|0'); }

function csrf(): string { session_start_safe(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf() . '">'; }
function check_csrf(): void
{
    session_start_safe();
    $t = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)$t)) {
        error_page(400, 'expired', $GLOBALS['ERR_LANG'] ?? 'de', $GLOBALS['ERR_HOME'] ?? './');
    }
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    session_start_safe();
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return null; }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $url): never { header('Location: ' . $url); exit; }

// ================================================================ Daten-Zugriffe
function entries_for(int $eid, int $y, int $m): array
{
    $st = db()->prepare("SELECT * FROM entries WHERE employee_id=? AND date BETWEEN ? AND ? ORDER BY date, time_from");
    $st->execute([$eid, sprintf('%04d-%02d-01', $y, $m), sprintf('%04d-%02d-%02d', $y, $m, last_day($y, $m))]);
    return $st->fetchAll();
}

function extras_for(int $eid, int $y, int $m): array
{
    $st = db()->prepare("SELECT * FROM extras WHERE employee_id=? AND year=? AND month=? ORDER BY id");
    $st->execute([$eid, $y, $m]);
    return $st->fetchAll();
}

// ================================================================ Mindestlohn
/** Mindestlohn NAV Hauswirtschaft (ungelernt, ohne Ferien-/Feiertagszuschlag), CHF pro Stunde */
function nav_min_wage(?int $y = null, string $cat = 'ungelernt'): float
{
    $k = array_search($cat, NAV_CATS, true) ?: 'ungelernt';
    return (float)sv_reference($y)['min'][$k];
}

/** Hinweistext, falls der Stundenlohn unter dem Mindestlohn liegt */
function min_wage_warning(float $rate, ?int $y = null, string $cat = 'ungelernt'): string
{
    $min = nav_min_wage($y, $cat ?: 'ungelernt');
    return $rate > 0 && $min > 0 && $rate < $min ? sprintf('Achtung: Der Stundenlohn von CHF %.2f liegt unter dem Mindestlohn des NAV Hauswirtschaft (CHF %.2f für «%s», gilt ab durchschnittlich 5 Std./Woche).', $rate, $min, $cat ?: 'ungelernt') : '';
}

// ================================================================ Absenzen
const ABSENCE_KINDS = ['krank' => 'Krankheit', 'unfall' => 'Unfall', 'ferien' => 'Ferien'];

function absences_for(int $eid, int $y, int $m): array
{
    $st = db()->prepare('SELECT * FROM absences WHERE employee_id=? AND date BETWEEN ? AND ? ORDER BY date, id');
    $st->execute([$eid, ym_first($y, $m), sprintf('%04d-%02d-%02d', $y, $m, last_day($y, $m))]);
    return $st->fetchAll();
}

/** Durchschnittliche Stunden pro Einsatz der letzten 6 Monate (Vorschlag für Absenzen) */
function avg_hours_per_visit(array $e, string $before): float
{
    $st = db()->prepare("SELECT AVG(hours) FROM entries WHERE employee_id=? AND hours>0 AND date<? AND date>=?");
    $st->execute([$e['id'], $before, date('Y-m-d', strtotime($before . ' -6 months'))]);
    $avg = (float)$st->fetchColumn();
    return round($avg > 0 ? $avg : (float)$e['work_hours'], 2);
}

/**
 * Anspruch auf Lohnfortzahlung bei Krankheit nach Zürcher Skala (Wochen pro Dienstjahr):
 * 1. Jahr 3, 2. Jahr 8, 3. Jahr 9, danach +1 Woche pro Jahr. Erst nach 3 Monaten Anstellung.
 */
function sick_pay_weeks(array $e, string $date): array
{
    $ent = abs_entitlement($e, $date);
    if (!$ent) return [null, null, null];
    return [$ent[0], $ent[3] === 0 ? 0 : $ent[1], $ent[2]];
}

function payslip_for(int $eid, int $y, int $m): ?array
{
    $st = db()->prepare("SELECT * FROM payslips WHERE employee_id=? AND year=? AND month=?");
    $st->execute([$eid, $y, $m]);
    return $st->fetch() ?: null;
}

function payslip_by_id(int $id): ?array
{
    $st = db()->prepare("SELECT * FROM payslips WHERE id=?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function entry_by_id(int $id): ?array
{
    $st = db()->prepare("SELECT * FROM entries WHERE id=?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function month_locked(int $eid, string $ymd): bool
{
    [$y, $m] = array_map('intval', explode('-', $ymd));
    return payslip_for($eid, $y, $m) !== null;
}

security_headers();

/** Begrüssung nach Tageszeit (Zeitzone der App), in allen Sprachen der App */
function greeting(string $lang = 'de', ?int $hour = null): string
{
    $h = $hour ?? (int)date('G');
    $i = match (true) { $h >= 5 && $h < 11 => 0, $h >= 11 && $h < 18 => 1, $h >= 18 && $h < 23 => 2, default => 3 };
    return [
        'de' => ['Guten Morgen', 'Guten Tag', 'Guten Abend', 'Guten Abend'],
        'en' => ['Good morning', 'Good afternoon', 'Good evening', 'Good evening'],
        'fr' => ['Bonjour', 'Bonjour', 'Bonsoir', 'Bonsoir'],
        'it' => ['Buongiorno', 'Buon pomeriggio', 'Buonasera', 'Buonasera'],
        'es' => ['Buenos días', 'Buenas tardes', 'Buenas noches', 'Buenas noches'],
        'pt' => ['Bom dia', 'Boa tarde', 'Boa noite', 'Boa noite'],
    ][$lang][$i] ?? 'Hallo';
}

// ---------------------------------------------------------------- Name und Logo der Anwendung

/** Anzeigename der Anwendung (Einstellungen → System), Standard «Lohn» */
function app_name(): string
{
    $n = trim((string)setting('app_name'));
    return $n !== '' ? $n : 'Lohnli';
}

const LOGO_TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];

/** Logo-Arten: Anwendung (Seitenleiste, Browser) und Arbeitgeber (PDFs) */
const LOGO_KINDS = ['app' => 'logo', 'employer' => 'employer'];

/** Pfad der Logo-Datei oder null */
function logo_file(string $kind = 'app'): ?string
{
    $ext = (string)setting($kind === 'app' ? '_logo_ext' : '_logo_ext_' . $kind);
    if (!isset(LOGO_TYPES[$ext], LOGO_KINDS[$kind])) return null;
    $f = DATA_DIR . '/branding/' . LOGO_KINDS[$kind] . '.' . $ext;
    return is_file($f) ? $f : null;
}

/** URL des Logos (mit Version gegen Browser-Cache) oder null */
function logo_url(string $kind = 'app'): ?string
{
    $f = logo_file($kind);
    return $f ? 'index.php?a=logo' . ($kind === 'app' ? '' : '&k=' . $kind) . '&v=' . substr(md5((string)filemtime($f) . (string)filesize($f)), 0, 8) : null;
}

/** Logo als <img> oder das Standard-Symbol, für Seitenleiste, Anmeldung und Mitarbeiterseite */
function brand_mark(int $size = 36, string $class = 'logo'): string
{
    $u = logo_url();
    if ($u) return '<img class="' . $class . ' has-img" src="' . h($u) . '" alt="" width="' . $size . '" height="' . $size . '">';
    return '<span class="' . $class . '">' . icon('coins', (int)round($size * 0.56)) . '</span>';
}

/** Hochgeladenes Logo prüfen und speichern; SVG nur ohne Skripte, Ereignisse und externe Verweise */
function logo_store(string $tmp, string $origName, string $kind = 'app'): void
{
    if (!isset(LOGO_KINDS[$kind])) throw new RuntimeException('Unbekannte Logo-Art.');
    $data = (string)@file_get_contents($tmp);
    if ($data === '' || strlen($data) > 2 * 1024 * 1024) throw new RuntimeException('Logo leer oder grösser als 2 MB.');
    $ext = null;
    $info = @getimagesizefromstring($data);
    if ($info) $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null;
    if (!$ext && $kind === 'app' && preg_match('/<svg[\s>]/i', substr($data, 0, 4096))) {
        $bad = '/<script|<foreignObject|<iframe|<embed|<object|\son[a-z]+\s*=|javascript:|(?:href|src)\s*=\s*["\'](?!data:image\/|#)|@import|url\(\s*["\']?(?!data:image\/|#)/i';
        if (preg_match($bad, $data)) throw new RuntimeException('Dieses SVG enthält Skripte oder externe Verweise und wird aus Sicherheitsgründen nicht übernommen. Bitte als PNG hochladen.');
        $ext = 'svg';
    }
    if (!$ext) throw new RuntimeException($kind === 'app' ? 'Bitte ein Bild im Format PNG, JPG, WebP oder SVG hochladen.' : 'Bitte ein Bild im Format PNG, JPG oder WebP hochladen (für PDFs).');
    $dir = DATA_DIR . '/branding';
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    foreach (glob($dir . '/' . LOGO_KINDS[$kind] . '.*') ?: [] as $old) @unlink($old);
    file_put_contents($dir . '/' . LOGO_KINDS[$kind] . '.' . $ext, $data);
    set_setting($kind === 'app' ? '_logo_ext' : '_logo_ext_' . $kind, $ext);
}

function logo_remove(string $kind = 'app'): void
{
    if (!isset(LOGO_KINDS[$kind])) return;
    foreach (glob(DATA_DIR . '/branding/' . LOGO_KINDS[$kind] . '.*') ?: [] as $old) @unlink($old);
    set_setting($kind === 'app' ? '_logo_ext' : '_logo_ext_' . $kind, '');
}

/** Logo ausliefern (öffentlich: Anmeldeseite, Mitarbeiterseite, Mails) */
function logo_serve(): never
{
    $kind = ($_GET['k'] ?? '') === 'employer' ? 'employer' : 'app';
    $f = logo_file($kind);
    if (!$f) { http_response_code(404); exit; }
    $ext = pathinfo($f, PATHINFO_EXTENSION);
    header('Content-Type: ' . LOGO_TYPES[$ext]);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=31536000, immutable');
    header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox");
    header('Content-Length: ' . filesize($f));
    readfile($f);
    exit;
}

require_once __DIR__ . '/zeitraum.php';
