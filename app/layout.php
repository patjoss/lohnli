<?php
require_once __DIR__ . '/icons.php';

function page_head(string $title, string $active = '', bool $nav = true, string $bodyClass = ''): void
{
    $f = $nav ? flash() : null;
    $u = current_user();
    security_headers(true);
    ?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="csrf" content="<?= csrf() ?>">
<meta name="theme-color" content="#0f766e">
<title><?= h($title) ?> · <?= h(app_name()) ?></title>
<?php if ($lu = logo_url()): ?><link rel="icon" href="<?= h($lu) ?>"><link rel="apple-touch-icon" href="<?= h($lu) ?>"><?php endif; ?>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(dirname(__DIR__) . '/public/assets/style.css') ?>">
<script src="assets/app.js?v=<?= filemtime(dirname(__DIR__) . '/public/assets/app.js') ?>" defer></script>
<?php if ($u && $nav):   // Empfänger-Vorschläge für «PDF per Mail»
  $pm = ['me' => (string)($u['email'] ?? ''), 'emps' => [], 'list' => [], 'elang' => [], 'langs' => LANGS, 'lang' => lang_ok($u['lang'] ?? 'de')];
  foreach (employees() as $x) if ($x['emp_email']) { $pm['emps'][$x['id']] = $x['emp_email']; $pm['list'][] = [$x['emp_email'], $x['emp_name']]; $pm['elang'][strtolower($x['emp_email'])] = lang_ok($x['emp_lang']); }
  foreach (admin_emails() as $em => $fn) $pm['list'][] = [$em, $fn];
?><script type="application/json" id="pdfmail-data"><?= json_encode($pm, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>
</head><body class="<?= $nav ? 'has-nav' : 'no-nav' ?> <?= h($bodyClass) ?>">
<?php if ($nav): ?>
<aside class="side">
  <div class="brand"><?= brand_mark(36) ?><span><?= h(app_name()) ?><small><?= h(setting('employer_name')) ?></small></span></div>
  <nav>
    <?php foreach ([
        'home' => ['Übersicht', 'home'], 'month' => ['Monat', 'calendar'], 'list' => ['Abrechnungen', 'doc'],
        'year' => ['Jahr', 'chart'], 'people' => ['Mitarbeitende', 'users'], 'docs' => ['Dokumente', 'folder'], 'settings' => ['Einstellungen', 'settings'], 'log' => ['Protokoll', 'log'], 'help' => ['Anleitung', 'doc'],
    ] as $k => [$l, $i]): ?>
      <a href="?p=<?= $k ?>" class="<?= $active === $k ? 'on' : '' ?>"><?= icon($i) ?><span><?= $l ?></span></a>
    <?php endforeach; ?>
  </nav>
  <div class="me">
    <a class="me-link<?= $active === 'account' ? ' on' : '' ?>" href="?p=account" title="Mein Konto"><span class="avatar sm" style="--c:#475569"><?= h(mb_strtoupper(mb_substr($u['name'] ?? '?', 0, 1))) ?></span>
    <span class="who"><?= h($u['name'] ?? '') ?><small>Mein Konto</small></span></a>
    <form method="post" action="./" class="inline"><?= hidden(['a' => 'logout']) ?><button title="Abmelden" class="icon-btn"><?= icon('logout') ?></button></form>
  </div>
</aside>
<header class="mobile-top">
  <button class="nav-toggle icon-btn" aria-label="Menü"><?= icon('menu', 22) ?></button>
  <span class="brand-sm"><?= logo_url() ? brand_mark(24, 'logo-sm') : icon('coins', 18) ?> <?= h(app_name()) ?></span>
</header>
<?php endif; ?>
<main class="main">
<?php if ($u && $nav && ($cp = cron_problem())):
  $gap = $cp['last'] !== '' ? time() - (int)strtotime($cp['last']) : 0;
  $gapTxt = $gap >= 2 * 86400 ? floor($gap / 86400) . ' Tagen' : floor($gap / 3600) . ' Stunden'; ?>
<div class="flash err sys-alert" role="alert"><?= icon('alert') ?><span><b>Der Cronjob läuft nicht.</b>
  <?= $cp['last'] !== '' ? 'Letzter erfolgreicher Lauf vor ' . $gapTxt . ' (' . date('d.m.Y H:i', strtotime($cp['last'])) . ').' : 'Er ist noch nie gelaufen.' ?>
  Erinnerungen und Backups werden so nicht verschickt.
  <?php if ($cp['error'] !== ''): ?><br><span class="small">Letzter Versuch abgebrochen: <?= h($cp['error']) ?></span><?php endif; ?>
  <a href="?p=settings&amp;tab=system">Cronjob prüfen</a></span></div>
<?php endif; ?>
<?php if ($f && $nav): ?><div class="flash <?= h(in_array($f[1], ['err', 'warn'], true) ? $f[1] : '') ?>"><?= icon($f[1] === 'ok' ? 'check' : 'alert') ?><span><?= h($f[0]) ?></span></div><?php endif;
}

function page_foot(): void { echo "</main></body></html>"; }

/** Kleine Formular-Helfer */
function hidden(array $kv): string
{
    $o = csrf_field();
    foreach ($kv as $k => $v) $o .= '<input type="hidden" name="' . h($k) . '" value="' . h((string)$v) . '">';
    return $o;
}

/** Feld aus einer Definition (settings_def / employee_def) rendern */
function def_field(string $k, array $def, string $v, string $prefix = ''): string
{
    [$dflt, $label, , $type] = $def;
    $hint = $def[4] ?? '';
    $name = $prefix ? "{$prefix}[$k]" : $k;
    $o = '<div class="field">';
    if ($type === 'bool') {
        $o .= '<label class="switch"><input type="checkbox" name="' . h($name) . '" value="1" ' . ($v === '1' ? 'checked' : '') . '><span class="track"></span><span>' . h($label) . '</span></label>';
    } elseif ($type === 'weekdays') {
        $sel = array_map('intval', explode(',', $v));
        $o .= '<label>' . h($label) . '</label><div class="days">';
        foreach (WD_DE as $i => $n) $o .= '<label class="day"><input type="checkbox" name="' . h($name) . '[]" value="' . $i . '" ' . (in_array($i, $sel, true) ? 'checked' : '') . '><span>' . $n . '</span></label>';
        $o .= '</div>';
    } elseif (str_starts_with($type, 'select:')) {
        $o .= '<label>' . h($label) . '</label><select name="' . h($name) . '">';
        foreach (explode('|', substr($type, 7)) as $opt) $o .= '<option value="' . h($opt) . '" ' . ($opt === $v ? 'selected' : '') . '>' . h(LANGS[$opt] ?? $opt) . '</option>';
        $o .= '</select>';
    } else {
        $it = match ($type) { 'email' => 'email', 'date' => 'date', 'password' => 'password', default => 'text' };
        $val = $type === 'iban' ? iban_fmt($v) : $v;
        $num = in_array($type, ['pct', 'money', 'number'], true);
        $o .= '<label>' . h($label) . '</label><div class="inp' . ($type === 'pct' ? ' suf" data-suf="%' : ($type === 'money' ? ' pre" data-pre="CHF' : '')) . '">'
            . '<input type="' . $it . '" name="' . h($name) . '" value="' . ($type === 'password' ? '' : h($val)) . '"' . ($num ? ' inputmode="decimal"' : '')
            . ($type === 'password' && $v !== '' ? ' placeholder="•••••• (unverändert)"' : '') . '></div>';
    }
    if ($hint) $o .= '<div class="hint">' . h($hint) . '</div>';
    return $o . '</div>';
}

/** Werte aus POST gemäss Definition bereinigen */
function def_values(array $defs, array $src, array $current = []): array
{
    $out = [];
    foreach ($defs as $k => $def) {
        $type = $def[3];
        if ($type === 'bool') { $out[$k] = isset($src[$k]) ? '1' : '0'; continue; }
        if ($type === 'weekdays') { $out[$k] = implode(',', array_map('intval', (array)($src[$k] ?? []))); continue; }
        if (!array_key_exists($k, $src)) { $out[$k] = $current[$k] ?? $def[0]; continue; }
        $v = trim((string)$src[$k]);
        if ($type === 'password' && $v === '') { $out[$k] = $current[$k] ?? ''; continue; }
        if (in_array($type, ['pct', 'money', 'number'], true)) $v = str_replace([',', '’', "'"], ['.', '', ''], $v);
        if ($type === 'iban') {
            $v = strtoupper(preg_replace('/\s+/', '', $v));
            if ($v !== '' && !iban_valid($v)) throw new RuntimeException("IBAN ungültig: {$def[1]}");
        }
        $out[$k] = $v;
    }
    return $out;
}

/**
 * Formular-Abschnitte im 12-Spalten-Raster.
 * $sections = [[Titel, Beschreibung, Icon, [[key, span], …]], …]
 */
function render_sections(array $sections, array $defs, callable $value, string $prefix = ''): string
{
    $o = '';
    foreach ($sections as [$title, $desc, $ic, $fields]) {
        $o .= '<section class="fsec"><div class="fsec-head"><span class="fsec-ic">' . icon($ic, 18) . '</span><div><h2>' . h($title) . '</h2>'
            . ($desc ? '<p>' . h($desc) . '</p>' : '') . '</div></div><div class="g12">';
        foreach ($fields as [$k, $span]) {
            if (!isset($defs[$k])) continue;
            $o .= '<div class="span-' . (int)$span . '">' . def_field($k, $defs[$k], (string)$value($k), $prefix) . '</div>';
        }
        $o .= '</div></section>';
    }
    return $o;
}

function settings_layout(): array
{
    return [
        'Arbeitgeber' => [
            ['Kontakt', 'Für Kopien und Erinnerungen. Name, Anschrift und Telefon oben unter «Arbeitgeber – Anschrift» (mit Zeiträumen).', 'mail', [['employer_email', 12]]],
            ['Bank', 'Konto, ab dem die Löhne bezahlt werden (für die pain.001-Datei).', 'bank', [['employer_iban', 8], ['employer_bic', 4]]],
            ['Versicherungen', 'Angaben für Lohndeklaration und UVG-Meldung.', 'shield', [['sva_member_no', 4], ['uvg_insurer', 8], ['uvg_contract', 6], ['uvg_customer', 6]]],
        ],
        'Sozialversicherungen' => [
            ['Rundung', '', 'settings', [['rounding', 6], ['hours_rounding', 6]]],
        ],
        'Absenzen' => [
            ['Krankheit mit Krankentaggeldversicherung', 'Mit KTG zahlt ihr während der Wartefrist, danach die Versicherung.', 'shield', [['abs_sick_ktg', 12], ['abs_sick_wait', 6], ['abs_sick_wait_pct', 6]]],
            ['Krankheit ohne Krankentaggeldversicherung', 'Lohnfortzahlung nach Art. 324a OR und Skala (Dauer je Dienstjahr).', 'clock', [['abs_sick_scale', 6], ['abs_sick_pct', 6], ['abs_sick_start', 12]]],
            ['Unfall', 'Die obligatorische Unfallversicherung (UVG) zahlt ab dem 3. Tag 80 % Taggeld.', 'alert', [['abs_acc_wait_pct', 6], ['abs_acc_after', 6], ['abs_acc_after_pct', 6]]],
        ],
        'Zahlung' => [
            ['Lohnzahlung', 'Standardwerte für die Zahlungsdatei.', 'bank', [['pay_day', 4], ['pay_text', 8]]],
        ],
        'Mail' => [
            ['Absender & Gruss', 'So erscheinen die Mails bei den Empfängern.', 'mail', [['mail_from', 6], ['mail_from_name', 6], ['mail_signature', 12]]],
            ['Versand', '', 'check', [['mail_payslip', 12], ['mail_admin_report', 12], ['mail_pain_admins', 12], ['mail_bcc_admin', 12]]],
            ['SMTP-Server (optional)', 'Leer lassen, um den Mailversand von hosttech zu nutzen.', 'link', [['smtp_host', 8], ['smtp_port', 4], ['smtp_user', 6], ['smtp_pass', 6]]],
        ],
        'Anmeldung' => [
            ['OpenID Connect (Authentik)', 'Login über deinen eigenen Anmeldedienst. Mit «Erforderliche Gruppe» kommen alle Mitglieder dieser Gruppe hinein (Konto wird automatisch angelegt); ohne Gruppe nur eingeladene Admins mit derselben E-Mail.', 'shield', [['oidc_enabled', 12], ['oidc_label', 12], ['oidc_issuer', 12], ['oidc_client_id', 6], ['oidc_client_secret', 6], ['oidc_group', 12]]],
            ['Weitere Anmeldearten und Zwei-Faktor', 'Nicht benötigte Anmeldearten ausblenden – mindestens eine muss funktionieren. Optional Zwei-Faktor oder Passkey für alle Admins verlangen.', 'key', [['login_passkey', 12], ['login_password', 12], ['login_2fa_required', 12]]],
        ],
        'Backup' => [
            ['Automatisches Backup', 'Datenbank, Dokumente und Quittungen als verschlüsseltes ZIP – per Mail, auf einen WebDAV-Speicher oder beides. Sofort sichern oder herunterladen: unten unter «Backup jetzt».', 'shield', [['backup_enabled', 12], ['backup_via', 6], ['backup_interval', 6], ['backup_password', 12], ['backup_email', 12], ['backup_files', 12]]],
            ['WebDAV-Speicher', 'Zum Beispiel deine Nextcloud. Nach jedem geprüften Upload werden ältere Backups in diesem Ordner aufgeräumt; andere Dateien bleiben unberührt.', 'folder', [['backup_dav_url', 12], ['backup_dav_user', 6], ['backup_dav_pass', 6], ['backup_dav_dir', 4], ['backup_keep', 4], ['backup_keep_months', 4]]],
        ],
        'Erinnerungen' => [
            ['Mitarbeitende', 'Automatische Erinnerung, die Stunden zu kontrollieren.', 'users', [['remind_emp', 8], ['remind_emp_days', 4]]],
            ['Für dich', 'Hinweise per Mail, damit nichts vergessen geht.', 'alert', [['remind_admin', 8], ['remind_admin_day', 4], ['remind_year', 12], ['notify_on_entry', 12]]],
        ],
    ];
}

function employee_layout(): array
{
    return [
        ['Person', 'Name, Anschrift und Kontakt.', 'users', [['emp_name', 8], ['emp_short', 4], ['emp_last', 8], ['emp_canton', 4], ['emp_street', 6], ['emp_zip', 2], ['emp_city', 4], ['emp_email', 6], ['emp_phone', 3], ['emp_sex', 3], ['emp_lang', 6], ['emp_birth', 6], ['emp_nation', 6], ['emp_relation', 6]]],
        ['Lohnkonto & AHV', '', 'bank', [['emp_iban', 8], ['emp_ahv', 4]]],
        ['Anstellung', '', 'doc', [['emp_job', 6], ['emp_grade', 3], ['uvg_code', 3], ['emp_entry', 6], ['emp_exit', 6]]],
        ['Lohn & Abzüge', 'Werte seit Eintritt (Stundenlohn ohne Ferien). Spätere Änderungen, z. B. neuer Lohn ab 1. Januar, unten unter «Lohn über die Zeit».', 'coins', [['rate_hour', 4], ['pct_vac', 4], ['pct_hol', 4], ['pct_tax', 4], ['pct_nbu', 4], ['ahv_exempt', 12]]],
        ['Spesen', '', 'doc', [['spesen_per_visit', 4], ['spesen_per_month', 4], ['spesen_emp_allowed', 4]]],
        ['Arbeitszeiten', 'Vorschläge auf der Erfassungsseite und für «Heute wie immer».', 'clock', [['work_days', 12], ['work_start', 4], ['work_hours', 4], ['emp_edit_days', 4]]],
    ];
}

/**
 * Dialog zum Hochladen von Dokumenten (öffnet mit <button data-open="ID">).
 * $preset: employee_id, category, year, visible_emp, title, back
 */
function doc_upload_dialog(string $id, array $emps, array $preset = []): string
{
    $eid = (string)($preset['employee_id'] ?? '');
    $cat = (string)($preset['category'] ?? 'sonstiges');
    ob_start(); ?>
<dialog class="dlg" id="<?= h($id) ?>" aria-labelledby="<?= h($id) ?>-t">
  <form method="post" enctype="multipart/form-data" class="dlg-body"><?= hidden(['a' => 'doc_upload', 'back' => (string)($preset['back'] ?? '?p=docs')]) ?>
    <div class="dlg-head"><h2 id="<?= h($id) ?>-t"><?= icon('upload') ?> <?= h((string)($preset['heading'] ?? 'Dokument hochladen')) ?></h2><button type="button" class="icon-btn" data-close aria-label="Schliessen"><?= icon('x', 20) ?></button></div>
    <div class="field"><input type="file" name="files[]" multiple required data-drop data-sub="PDF, Fotos, Word, Excel – max. 25 MB pro Datei"></div>
    <div class="g12">
      <div class="span-6 field"><label>Zuordnung</label><select name="employee_id">
        <option value="">Allgemein (Arbeitgeber)</option>
        <?php foreach ($emps as $x): ?><option value="<?= $x['id'] ?>" <?= $eid === (string)$x['id'] ? 'selected' : '' ?>><?= h($x['emp_name']) ?></option><?php endforeach; ?>
      </select></div>
      <div class="span-6 field"><label>Kategorie</label><select name="category">
        <?php foreach (DOC_CATEGORIES as $k => $l): ?><option value="<?= $k ?>" <?= $cat === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?>
      </select></div>
      <div class="span-3 field"><label>Jahr</label><input name="year" inputmode="numeric" value="<?= h((string)($preset['year'] ?? date('Y'))) ?>"></div>
      <div class="span-4 field"><label>Datum (optional)</label><input type="date" name="doc_date"></div>
      <div class="span-5 field"><label>Titel (optional)</label><input name="title" value="<?= h((string)($preset['title'] ?? '')) ?>" placeholder="sonst Dateiname"></div>
      <div class="span-12 field"><label>Notiz (optional)</label><input name="note"></div>
    </div>
    <label class="check" style="margin:2px 0 14px"><input type="checkbox" name="visible_emp" value="1" <?= !empty($preset['visible_emp']) ? 'checked' : '' ?>> <span>Für die Person auf ihrer Erfassungsseite sichtbar</span></label>
    <div class="dlg-foot"><button type="button" class="btn ghost" data-close>Abbrechen</button><button class="btn pri"><?= icon('check') ?> Ablegen</button></div>
  </form>
</dialog>
<?php return (string)ob_get_clean();
}

/**
 * Dokumente als Kacheln mit Vorschau, gruppiert nach Art, mit Suchfeld (filtert sofort).
 * $byId: Personen nach ID; $back: Rücksprung nach Aktionen; $person: Person je Kachel anzeigen
 */
function doc_tiles(array $docs, array $byId, string $back, bool $person = true, string $uploadDlg = ''): string
{
    $groups = [];
    foreach ($docs as $d) $groups[$d['category']][] = $d;
    $order = array_keys(DOC_CATEGORIES);
    uksort($groups, fn($a, $b) => (array_search($a, $order, true) ?: 99) <=> (array_search($b, $order, true) ?: 99));
    $kind = function (array $d): array {
        $ext = strtolower(pathinfo((string)$d['file_name'], PATHINFO_EXTENSION));
        if ($ext === 'pdf' || $d['mime'] === 'application/pdf') return ['pdf', 'PDF'];
        if (str_starts_with((string)$d['mime'], 'image/')) return ['img', strtoupper($ext ?: 'BILD')];
        if (in_array($ext, ['doc', 'docx', 'xls', 'xlsx'], true)) return ['off', strtoupper($ext)];
        return ['oth', strtoupper($ext ?: 'DATEI')];
    };
    $sid = 'ds' . substr(md5($back . count($docs)), 0, 6);
    ob_start(); ?>
<div class="dt-wrap" id="<?= $sid ?>">
  <div class="dt-bar">
    <label class="list-search"><?= icon('search', 18) ?><input type="search" data-docsearch="<?= $sid ?>" placeholder="Dokumente durchsuchen …" autocomplete="off"></label>
    <?php if ($uploadDlg !== ''): ?><button type="button" class="btn pri" data-open="<?= h($uploadDlg) ?>"><?= icon('upload') ?> Hochladen</button><?php endif; ?>
  </div>
  <?php if (!$docs): ?><div class="empty"><?= icon('folder', 28) ?><p>Noch keine Dokumente.</p></div><?php endif; ?>
  <?php foreach ($groups as $cat => $list): ?>
  <section class="dt-group">
    <h3><?= h(DOC_CATEGORIES[$cat] ?? $cat) ?> <span><?= count($list) ?></span></h3>
    <div class="dt-grid">
      <?php foreach ($list as $d): $e = $d['employee_id'] ? ($byId[(int)$d['employee_id']] ?? null) : null; [$kc, $kl] = $kind($d);
        $s = mb_strtolower($d['title'] . ' ' . $d['file_name'] . ' ' . ($d['note'] ?? '') . ' ' . (DOC_CATEGORIES[$d['category']] ?? '') . ' ' . ($d['year'] ?? '') . ' ' . ($e ? $e['emp_name'] : 'allgemein')); ?>
      <div class="dtile" data-s="<?= h($s) ?>">
        <a class="dt-prev <?= $kc ?>" href="?a=doc&id=<?= $d['id'] ?>" target="_blank" title="Öffnen"<?= $kc === 'pdf' || $kc === 'img' ? '' : ' data-noview' ?>>
          <?php if ($kc === 'pdf' || $kc === 'img'): ?><img class="thumb" src="?a=thumb&id=<?= $d['id'] ?>" alt="" loading="lazy"><?php endif; ?>
          <span class="dt-type"><?= h(mb_substr($kl, 0, 4)) ?></span>
        </a>
        <div class="dt-body">
          <a class="t" href="?a=doc&id=<?= $d['id'] ?>" target="_blank"<?= $kc === 'pdf' || $kc === 'img' ? '' : ' data-noview' ?>><?= h($d['title']) ?></a>
          <div class="m"><?= $d['year'] ? (int)$d['year'] . ' · ' : '' ?><?= $d['doc_date'] ? fmt_date($d['doc_date']) . ' · ' : '' ?><?= fmt_size((int)$d['size']) ?></div>
          <?php if ($d['note']): ?><div class="m note"><?= h($d['note']) ?></div><?php endif; ?>
        </div>
        <div class="dt-foot">
          <span class="who"><?php if ($person): ?><?= $e ? avatar($e, 20) . ' <span>' . h(emp_first($e)) . '</span>' : '<span class="chip">Allgemein</span>' ?><?php endif; ?>
            <?= $e && $d['visible_emp'] ? '<span class="chip ok" title="Auf der Erfassungsseite sichtbar">' . icon('eye', 12) . ' sichtbar</span>' : '' ?></span>
          <span class="acts">
            <?php if ($e): ?><form class="inline" method="post"><?= hidden(['a' => 'doc_visible', 'id' => $d['id'], 'back' => $back]) ?><button class="btn sm ghost <?= $d['visible_emp'] ? 'vis-on' : '' ?>" title="<?= $d['visible_emp'] ? 'Für ' . h(emp_first($e)) . ' sichtbar – klicken zum Verbergen' : 'Nur für euch – klicken, um es ' . h(emp_first($e)) . ' zu zeigen' ?>"><?= icon($d['visible_emp'] ? 'users' : 'shield', 16) ?></button></form><?php endif; ?>
            <a class="btn sm ghost" href="?a=doc&id=<?= $d['id'] ?>&dl=1" title="Herunterladen"><?= icon('download', 16) ?></a>
            <form class="inline" method="post" data-confirm="«<?= h($d['title']) ?>» löschen?"><?= hidden(['a' => 'doc_del', 'id' => $d['id'], 'back' => $back]) ?><button class="btn sm ghost danger" title="Löschen"><?= icon('trash', 16) ?></button></form>
          </span>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>
  <div class="empty small dt-none" hidden>Kein Dokument passt zur Suche.</div>
</div>
<?php return (string)ob_get_clean();
}

/** Status einer Auslage als Chip (Admin) */
function exp_chip(array $en): string
{
    return match ($en['exp_status'] ?? '') {
        'pending'  => '<span class="chip warn">' . icon('clock', 13) . ' zu prüfen</span>',
        'approved' => '<span class="chip ok" title="' . h(trim('genehmigt ' . ($en['exp_by'] ?? '') . ' ' . ($en['exp_at'] ? fmt_date(substr($en['exp_at'], 0, 10)) : ''))) . '">' . icon('check', 13) . ' genehmigt</span>',
        'rejected' => '<span class="chip err" title="' . h((string)$en['exp_reason']) . '">' . icon('x', 13) . ' abgelehnt</span>',
        default    => '',
    };
}

/** Knöpfe «Genehmigen» / «Ablehnen» für eine offene Auslage */
function exp_buttons(array $en, string $back, string $who = ''): string
{
    if (($en['exp_status'] ?? '') !== 'pending') return '';
    $o = '<form class="inline" method="post">' . hidden(['a' => 'exp_approve', 'id' => $en['id'], 'file' => 1, 'notify' => 1, 'back' => $back])
       . '<button class="btn sm ok" title="Genehmigen, Beleg unter Dokumente ablegen und Person informieren">' . icon('check', 16) . ' Genehmigen</button></form>';
    $o .= '<button type="button" class="btn sm ghost danger" data-exprej="' . (int)$en['id'] . '" data-back="' . h($back) . '" data-info="' . h(trim($who . ' · ' . fmt_date($en['date']) . ' · CHF ' . chf((float)$en['expense']) . ' ' . ($en['expense_note'] ?? ''))) . '">' . icon('x', 16) . ' Ablehnen</button>';
    return $o;
}

/** Dialog zum Ablehnen (einmal pro Seite) */
function exp_reject_dialog(): string
{
    ob_start(); ?>
<dialog class="dlg" id="dlg-exprej">
  <form method="post" class="dlg-body"><?= hidden(['a' => 'exp_reject', 'id' => 0, 'notify' => 1, 'back' => '']) ?>
    <div class="dlg-head"><h2><?= icon('x') ?> Spesen ablehnen</h2><button type="button" class="icon-btn" data-close aria-label="Schliessen"><?= icon('x', 20) ?></button></div>
    <p class="small mut" data-exprej-info></p>
    <div class="field"><label>Begründung (geht per Mail an die Person, in ihrer Sprache)</label><textarea name="reason" rows="3" required maxlength="300" placeholder="z. B. Beleg unleserlich – bitte neues Foto hochladen"></textarea></div>
    <div class="btn-row"><button type="button" class="btn ghost" data-close>Abbrechen</button><button class="btn danger"><?= icon('x') ?> Ablehnen</button></div>
  </form>
</dialog>
<?php return ob_get_clean();
}
