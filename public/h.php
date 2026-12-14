<?php
/**
 * Erfassungsseite für Mitarbeitende (alle Sprachen der App), Zugang über persönlichen QR-Code-Link.
 */
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/actions.php';
require __DIR__ . '/../app/icons.php';

$tok = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$E = employee_by_token($tok);
security_headers(false, 'no-referrer');   // der persönliche Link darf nicht als Referer weitergegeben werden
if (!$E) error_page(403, 'link', array_keys(LANGS), null);

session_start_safe();
if (isset($_GET['lang']) && isset(LANGS[$_GET['lang']])) $_SESSION['emp_lang'] = $_GET['lang'];
$L = lang_ok($_SESSION['emp_lang'] ?? $E['emp_lang']);
pdf_lang($L);   // Dokumente in der gewählten Sprache (Deutsch plus Sprache der Person)
$T = tr($L);
$WD = WEEKDAYS[$L];
$self = 'h.php?t=' . urlencode($tok);
$ERR_LANG = $L; $ERR_HOME = $self;   // Fehlerseite in ihrer Sprache, zurück auf ihre Seite
$s = all_settings();
$maxBack = max(0, (int)$E['emp_edit_days']);
$minDate = date('Y-m-d', strtotime("-$maxBack days"));
$employer = explode(' ', $s['employer_name'])[0] ?: $s['employer_name'];
$expAllowed = $E['spesen_emp_allowed'] === '1';

force_download_if_requested();
// PDF der eigenen Abrechnungen
if (isset($_GET['pdf'])) {
    $row = payslip_by_id((int)$_GET['pdf']);
    if (!$row || (int)$row['employee_id'] !== $E['id']) error_page(404, 'notfound', $L, $self);
    header('Content-Type: application/pdf');
    header(sprintf('Content-Disposition: inline; filename="Lohnabrechnung_%04d-%02d.pdf"', $row['year'], $row['month']));
    echo payslip_pdf(payslip_data_full($row), $row);
    exit;
}

if (isset($_GET['receipt'])) {
    $en = entry_by_id((int)$_GET['receipt']);
    if (!$en || (int)$en['employee_id'] !== $E['id']) error_page(404, 'notfound', $L, $self);
    send_receipt($en);
}
if (isset($_GET['la'])) {
    $ly = (int)$_GET['la'];
    if (!year_totals($ly, $E['id'])['count'] || $ly >= (int)date('Y') && !($E['emp_exit'] && substr($E['emp_exit'], 0, 4) == $ly)) error_page(404, 'notfound', $L, $self);
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Lohnausweis_' . $ly . '.pdf"');
    echo la_pdf($E, $ly);
    exit;
}
if (isset($_GET['doc'])) {
    $doc = document((int)$_GET['doc']);
    if (!$doc || (int)$doc['employee_id'] !== $E['id'] || !$doc['visible_emp']) error_page(404, 'notfound', $L, $self);
    send_document($doc);
}
if (isset($_GET['spesen'])) {
    $ry = (int)($_GET['y'] ?? date('Y')); $rm = isset($_GET['m']) ? (int)$_GET['m'] : null;
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Spesen_' . $ry . ($rm ? sprintf('-%02d', $rm) : '') . '.pdf"');
    echo spesen_pdf($E, $ry, $rm);
    exit;
}
if (isset($_GET['report'])) {
    $ry = (int)($_GET['y'] ?? date('Y')); $rm = isset($_GET['m']) ? (int)$_GET['m'] : null;
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Arbeitszeiten_' . $ry . ($rm ? sprintf('-%02d', $rm) : '') . '.pdf"');
    echo hours_pdf($E, $ry, $rm);
    exit;
}

$editable = fn(array $e): bool => (int)$e['employee_id'] === $E['id'] && $e['source'] === 'emp' && $e['date'] >= $minDate && !month_locked($E['id'], $e['date']);
$err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $act = $_POST['act'] ?? '';
    try {
        if ($act === 'save' || $act === 'quick') {
            if ($act === 'quick') {
                $date = date('Y-m-d');
                $st = db()->prepare('SELECT COUNT(*) FROM entries WHERE employee_id=? AND date=?');
                $st->execute([$E['id'], $date]);
                if ((int)$st->fetchColumn() > 0) throw new RuntimeException($T['already']);
                $from = $E['work_start']; $to = add_hours($from, (float)$E['work_hours']); $pause = 0; $exp = 0.0;
                $_POST['note'] = $_POST['expense_note'] = '';
            } else {
                $date = (string)($_POST['date'] ?? '');
                $from = trim($_POST['time_from'] ?? ''); $to = trim($_POST['time_to'] ?? ''); $pause = max(0, (int)($_POST['pause_min'] ?? 0));
                $exp = $expAllowed ? round((float)str_replace(',', '.', $_POST['expense'] ?? '0'), 2) : 0.0;
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new RuntimeException($T['missing']);
            if ($date > date('Y-m-d')) throw new RuntimeException($T['future']);
            if ($date < $minDate) throw new RuntimeException($T['tooold'] . ' ' . $employer . '.');
            if (month_locked($E['id'], $date)) throw new RuntimeException($T['locked']);
            $hours = ($from && $to) ? hours_from_times($from, $to, $pause) : round((float)str_replace(',', '.', $_POST['hours'] ?? '0'), 2);
            $hours = min($hours, 14);
            if ($hours <= 0 && $exp == 0.0) throw new RuntimeException($T['missing']);
            $id = (int)($_POST['id'] ?? 0);
            if ($from && $to && ($ov = entry_overlap($E['id'], $date, $from, $to, $id))) throw new RuntimeException(fill($T['overlap'], ['zeit' => $ov['time_from'] . '–' . $ov['time_to']]));
            $old = $id ? entry_by_id($id) : null;
            $hasUpload = ($_FILES['receipt']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if ($exp > 0 && !$hasUpload && empty($old['receipt'])) throw new RuntimeException($T['receipt_req']);
            if ($id && (!$old || !$editable($old))) throw new RuntimeException($T['locked']);
            try { $rc = $hasUpload ? store_receipt($_FILES['receipt']) : null; }   // vor dem Speichern prüfen
            catch (RuntimeException $ex) { throw new RuntimeException($T['receipt_type']); }
            $vals = [$date, $from ?: null, $to ?: null, $pause, $hours, $exp, trim($_POST['expense_note'] ?? ''), trim($_POST['note'] ?? ''), date('c')];
            if ($id) {
                if (!$old || !$editable($old)) throw new RuntimeException($T['locked']);
                db()->prepare('UPDATE entries SET date=?, time_from=?, time_to=?, pause_min=?, hours=?, expense=?, expense_note=?, note=?, updated_at=? WHERE id=?')->execute([...$vals, $id]);
                app_log(emp_first($E) . " ändert Eintrag " . fmt_date($date) . ": " . hrs($hours) . " Std.", emp_first($E));
            } else {
                db()->prepare("INSERT INTO entries (date, time_from, time_to, pause_min, hours, expense, expense_note, note, created_at, employee_id, source) VALUES (?,?,?,?,?,?,?,?,?,?,'emp')")->execute([...$vals, $E['id']]);
                $id = (int)db()->lastInsertId();
                app_log(emp_first($E) . ' erfasst ' . fmt_date($date) . ': ' . hrs($hours) . ' Std.' . ($exp ? ' + Auslagen CHF ' . chf($exp) : ''), emp_first($E));
            }
            if ($rc) {
                delete_receipt_file($old['receipt'] ?? null);
                db()->prepare('UPDATE entries SET receipt=?, receipt_name=? WHERE id=?')->execute([$rc[0], $rc[1], $id]);
            }
            // Spesen: neu oder geändert → zur Genehmigung; ohne Betrag → kein Status
            $expNote = trim($_POST['expense_note'] ?? '');
            $expNew = $exp != 0.0 && (!$old || (float)$old['expense'] != $exp || $rc || (string)($old['expense_note'] ?? '') !== $expNote || ($old['exp_status'] ?? '') !== 'approved');
            if ($exp == 0.0) db()->prepare('UPDATE entries SET exp_status=NULL, exp_reason=NULL, exp_by=NULL, exp_at=NULL WHERE id=?')->execute([$id]);
            elseif ($expNew) {
                db()->prepare("UPDATE entries SET exp_status='pending', exp_reason=NULL, exp_by=NULL, exp_at=NULL WHERE id=?")->execute([$id]);
                foreach (emp_notify_emails($E) as $to => $first) {
                    send_admin_mail($to, emp_first($E) . ': Spesen CHF ' . chf($exp) . ' zur Genehmigung', [
                        'accent' => $E['color'], 'hello' => "Hallo $first",
                        'paras' => [emp_first($E) . ' hat Spesen mit Beleg eingereicht. Bitte prüfen und genehmigen oder ablehnen – erst genehmigte Spesen werden ausbezahlt.'],
                        'rows' => array_values(array_filter([['Datum', fmt_date($date)], ['Betrag', 'CHF ' . chf($exp)], $expNote !== '' ? ['Wofür', $expNote] : null])),
                        'button' => ['Spesen prüfen', base_url() . '/index.php?p=home#spesen'],
                    ]);
                }
            }
            if ($s['notify_on_entry'] === '1' && !$expNew) {
                $rows = [['Datum', fmt_date($date)], ['Zeit', $from ? "{$from}–{$to}" : '–'], ['Stunden', hrs($hours)]];
                if ($exp) $rows[] = ['Auslagen', 'CHF ' . chf($exp) . ' ' . ($_POST['expense_note'] ?? '')];
                if (!empty($_POST['note'])) $rows[] = ['Bemerkung', (string)$_POST['note']];
                foreach (emp_notify_emails($E) as $to => $first) {
                    send_admin_mail($to, emp_first($E) . ': ' . fmt_date($date) . ' – ' . hrs($hours) . ' Std.', [
                        'accent' => $E['color'], 'hello' => "Hallo $first", 'paras' => [emp_first($E) . ' hat Stunden erfasst:'], 'rows' => $rows,
                        'button' => ['Monat öffnen', base_url() . '/index.php?p=month&e=' . $E['id'] . '&y=' . substr($date, 0, 4) . '&m=' . (int)substr($date, 5, 2)],
                    ]);
                }
            }
            $_SESSION['emp_msg'] = $T['saved'];
            header('Location: ' . $self . '&y=' . substr($date, 0, 4) . '&m=' . (int)substr($date, 5, 2) . '#t-month');
            exit;
        }
        if ($act === 'vac' || $act === 'abs') {
            $kind = $act === 'vac' ? 'ferien' : (string)($_POST['kind'] ?? 'ferien');
            if (!isset(ABSENCE_KINDS[$kind])) $kind = 'ferien';
            $kl = $T['k_' . $kind];
            $vf = (string)($_POST['vac_from'] ?? ''); $vt = (string)($_POST['vac_to'] ?? '');
            $oldest = $kind === 'ferien' ? $minDate : date('Y-m-d', strtotime('-60 days'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $vf) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $vt) || $vt < $vf
                || (strtotime($vt) - strtotime($vf)) > 60 * 86400 || $vf < $oldest) throw new RuntimeException($T[$kind === 'ferien' ? 'vac_range' : 'abs_range']);
            $note = trim((string)($_POST['vac_note'] ?? ''));
            // Arztzeugnis (nur bei Krankheit/Unfall): zuerst prüfen, dann ablegen
            $file = $_FILES['doc'] ?? null;
            $hasDoc = $kind !== 'ferien' && $file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if ($hasDoc) {
                $mime = ($file['error'] === UPLOAD_ERR_OK) ? ((new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '') : '';
                if (!preg_match('#^(image/(jpeg|png|webp|heic|heif)|application/pdf)$#', $mime)) throw new RuntimeException($T['abs_doctype']);
            }
            $avg = avg_hours_per_visit($E, $vf);
            $n = 0; $days = [];
            for ($d = strtotime($vf); $d <= strtotime($vt); $d += 86400) {
                $ds = date('Y-m-d', $d);
                $ea = emp_at($E, (int)date('Y', $d), (int)date('n', $d));
                if (!in_array(date('N', $d), array_filter(explode(',', (string)$ea['work_days'])), true)) continue;
                if (month_locked($E['id'], $ds)) continue;
                $st = db()->prepare('SELECT (SELECT COUNT(*) FROM entries WHERE employee_id=? AND date=?) + (SELECT COUNT(*) FROM absences WHERE employee_id=? AND date=?)');
                $st->execute([$E['id'], $ds, $E['id'], $ds]);
                if ((int)$st->fetchColumn() > 0) continue;
                [$pct] = abs_suggest($E, $kind, $ds);
                db()->prepare("INSERT INTO absences (employee_id, date, kind, hours, pct, note, source, created_at) VALUES (?,?,?,?,?,?,'emp',?)")
                    ->execute([$E['id'], $ds, $kind, $avg, $pct, $note, date('c')]);
                $n++; $days[] = fmt_date($ds);
            }
            if (!$n && !$hasDoc) throw new RuntimeException($T['vac_none']);
            $att = [];
            if ($hasDoc) {
                $docId = store_document($file, ['employee_id' => $E['id'], 'category' => 'arzt', 'title' => 'Arztzeugnis ' . fmt_date($vf) . ($vt !== $vf ? '–' . fmt_date($vt) : ''),
                    'year' => (int)substr($vf, 0, 4), 'doc_date' => $vf, 'note' => ABSENCE_KINDS[$kind] . ($note !== '' ? ': ' . $note : ''), 'visible_emp' => 1]);
                db()->prepare('UPDATE documents SET uploaded_by=? WHERE id=?')->execute([emp_first($E), $docId]);
                $dd = document($docId);
                if ($dd && is_file(doc_dir() . '/' . $dd['file']) && $dd['size'] < 10 * 1024 * 1024) $att[] = [$dd['file_name'], (string)file_get_contents(doc_dir() . '/' . $dd['file']), $dd['mime']];
            }
            $what = ABSENCE_KINDS[$kind];
            app_log(emp_first($E) . ' meldet ' . $what . ' ' . fmt_date($vf) . '–' . fmt_date($vt) . " ($n Arbeitstage)" . ($hasDoc ? ' mit Arztzeugnis' : ''), emp_first($E));
            foreach (emp_notify_emails($E) as $to => $first) {
                send_admin_mail($to, emp_first($E) . ($n ? ' meldet ' . $what . ': ' . fmt_date($vf) . ' – ' . fmt_date($vt) : ' reicht ein Arztzeugnis nach'), [
                    'accent' => $E['color'], 'hello' => "Hallo $first",
                    'paras' => [$n ? emp_first($E) . " hat $what eingetragen. Die Arbeitstage sind als Absenz «{$what}» erfasst" . ($kind !== 'ferien' ? ' (Lohn-% nach euren Regeln vorgeschlagen – bitte im Monat prüfen).' : '.') : emp_first($E) . ' hat ein Arztzeugnis hochgeladen.'],
                    'rows' => array_values(array_filter([['Zeitraum', fmt_date($vf) . ' – ' . fmt_date($vt)], $days ? ['Arbeitstage', implode(', ', $days)] : null,
                        $note !== '' ? ['Bemerkung', $note] : null, $hasDoc ? ['Arztzeugnis', 'im Anhang und unter Dokumente abgelegt'] : null])),
                    'button' => ['Monat öffnen', base_url() . '/index.php?p=month&e=' . $E['id'] . '&y=' . substr($vf, 0, 4) . '&m=' . (int)substr($vf, 5, 2) . '#abs'],
                ], $att);
            }
            if ($kind === 'ferien') $_SESSION['emp_msg'] = fill($T['vac_saved'], ['n' => $n]);
            else $_SESSION['emp_msg'] = ($n ? fill($T['abs_saved'], ['kind' => $kl, 'n' => $n]) . ' ' : '') . ($hasDoc ? $T['abs_doc_saved'] . ' ' : '') . $T['abs_well'];
            header('Location: ' . $self . '#t-vac');
            exit;
        }
        if ($act === 'vacdel') {
            $st = db()->prepare("SELECT * FROM absences WHERE id=? AND employee_id=? AND source='emp'");
            $st->execute([(int)$_POST['id'], $E['id']]);
            $old = $st->fetch();
            if (!$old || month_locked($E['id'], $old['date'])) throw new RuntimeException($T['locked']);
            db()->prepare('DELETE FROM absences WHERE id=?')->execute([$old['id']]);
            app_log(emp_first($E) . ' löscht ' . (ABSENCE_KINDS[$old['kind']] ?? 'Absenz') . ' ' . fmt_date($old['date']), emp_first($E));
            $_SESSION['emp_msg'] = $T['deleted'];
            header('Location: ' . $self . '#t-vac');
            exit;
        }
        if ($act === 'del') {
            $old = entry_by_id((int)$_POST['id']);
            if (!$old || !$editable($old)) throw new RuntimeException($T['locked']);
            db()->prepare('DELETE FROM entries WHERE id=?')->execute([(int)$_POST['id']]);
            delete_receipt_file($old['receipt']);
            app_log(emp_first($E) . ' löscht Eintrag ' . fmt_date($old['date']), emp_first($E));
            $_SESSION['emp_msg'] = $T['deleted'];
            header('Location: ' . $self . '#t-month');
            exit;
        }
    } catch (Throwable $ex) {
        $err = err_msg($ex);
    }
}
$msg = $_SESSION['emp_msg'] ?? null; unset($_SESSION['emp_msg']);

$y = (int)($_GET['y'] ?? date('Y'));
$m = (int)($_GET['m'] ?? date('n'));
if ($m < 1 || $m > 12) $m = (int)date('n');
$entries = entries_for($E['id'], $y, $m);
$slip = payslip_for($E['id'], $y, $m);
$calc = $slip ? json_decode($slip['data'], true) : preview_month($E, $y, $m);
$prev = $m === 1 ? [$y - 1, 12] : [$y, $m - 1];
$next = $m === 12 ? [$y + 1, 1] : [$y, $m + 1];
$isFuture = sprintf('%04d-%02d', $next[0], $next[1]) > date('Y-m');

$edit = null;
$fv = $err && ($_POST['act'] ?? '') === 'save' ? $_POST : null;   // nach einem Fehler Eingaben stehen lassen
if (!empty($fv['id'])) $_GET['edit'] = (int)$fv['id'];
if (isset($_GET['edit'])) foreach ($entries as $en) if ((int)$en['id'] === (int)$_GET['edit'] && $editable($en)) $edit = $en;

$defStart = $E['work_start'];
$defEnd = add_hours($defStart, (float)$E['work_hours']);
$st = db()->prepare('SELECT (SELECT COUNT(*) FROM entries WHERE employee_id=? AND date=?) + (SELECT COUNT(*) FROM absences WHERE employee_id=? AND date=?)');
$st->execute([$E['id'], date('Y-m-d'), $E['id'], date('Y-m-d')]);
$hasToday = (int)$st->fetchColumn() > 0;   // auch an Ferien-/Krankheitstagen kein «Heute wie immer»
$isWorkday = in_array((int)date('N'), array_map('intval', explode(',', $E['work_days'])), true);
$slips = db()->prepare('SELECT * FROM payslips WHERE employee_id=? ORDER BY year DESC, month DESC');
$slips->execute([$E['id']]);
$slips = $slips->fetchAll();
security_headers(true, 'no-referrer');
?><!doctype html>
<html lang="<?= $L ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="<?= h($E['color']) ?>">
<meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="<?= h($T['title']) ?>">
<title><?= h($T['title']) ?></title>
<?php if ($lu = logo_url()): ?><link rel="icon" href="<?= h($lu) ?>"><link rel="apple-touch-icon" href="<?= h($lu) ?>"><?php endif; ?>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__ . '/assets/style.css') ?>">
<script src="assets/app.js?v=<?= filemtime(__DIR__ . '/assets/app.js') ?>" defer></script>
</head><body class="emp" style="--c:<?= h($E['color']) ?>"><div class="emp-wrap">

<div class="emp-head">
<div class="emp-top">
  <?= avatar($E, 44) ?>
  <h1><?= h(greeting(isset(LANGS[$L]) ? $L : 'de') . ' ' . emp_first($E)) ?></h1>
  <label class="lang-sel" title="Sprache · Language"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 3 2.5 15 0 18M12 3c-2.5 3-2.5 15 0 18"/></svg>
    <select data-lang-nav aria-label="Sprache · Language"><?php foreach (LANGS as $l => $n): ?><option value="<?= h($self . '&lang=' . $l . '&y=' . $y . '&m=' . $m) ?>" <?= $l === $L ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
</div>

<?php if ($msg): ?><div class="flash"><?= icon('check') ?><span><?= h($msg) ?></span></div><?php endif; ?>
<?php if ($err): ?><div class="flash err"><?= icon('alert') ?><span><?= h($err) ?></span></div><?php endif; ?>
<?php
$st = db()->prepare("SELECT MIN(date) FROM absences WHERE employee_id=? AND kind='ferien' AND date>=?");
$st->execute([$E['id'], date('Y-m-d')]);
$nextVac = $st->fetchColumn() ?: null;
if ($y === (int)date('Y') && $m === (int)date('n')) $curCalc = $calc;
else { $cs = payslip_for($E['id'], (int)date('Y'), (int)date('n')); $curCalc = $cs ? json_decode($cs['data'], true) : preview_month($E, (int)date('Y'), (int)date('n')); }
?>
<div class="emp-kpis">
  <div><span><?= h($T['k_month']) ?></span><b><?= hrs((float)$curCalc['hours']) ?> <small><?= h($T['h']) ?></small></b></div>
  <div><span><?= h($T['k_pay']) ?></span><b><small>CHF</small> <?= chf((float)$curCalc['payout']) ?></b></div>
  <?php if ($nextVac): ?><div><span><?= h($T['k_next']) ?></span><b><?= date('j.n.', strtotime($nextVac)) ?></b></div>
  <?php elseif ($slips): ?><div><span><?= h($T['k_last']) ?></span><b><small>CHF</small> <?= chf((float)$slips[0]['payout']) ?></b></div><?php endif; ?>
</div>
</div>
<?php $etabs = ['add' => [$T['tab_add'], 'clock'], 'month' => [$T['tab_month'], 'calendar'], 'vac' => [$T['tab_vac'], 'sun'], 'docs' => [$T['tab_docs'], 'folder']]; ?>
<?php $forceTab = $err ? (in_array($_POST['act'] ?? '', ['vac', 'abs', 'vacdel'], true) ? 'vac' : 'add') : ''; ?>
<nav class="emp-tabs" data-tabs<?= $forceTab ? ' data-force="' . $forceTab . '"' : '' ?>>
  <?php foreach ($etabs as $k => [$l, $ic]): ?><button type="button" data-tab="<?= $k ?>"><?= icon($ic, 22) ?><span><?= h($l) ?></span></button><?php endforeach; ?>
</nav>

<div class="card" id="form" data-panel="add">
  <?php if (!$edit && !$hasToday && !month_locked($E['id'], date('Y-m-d'))): ?>
  <form method="post" action="<?= h($self) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="quick">
    <button class="quick"><?= icon('check', 26) ?><span><?= h($T['quick']) ?><small><?= $WD[(int)date('N')] ?> <?= date('d.m.') ?> · <?= h($defStart) ?>–<?= h($defEnd) ?> · <?= hrs((float)$E['work_hours']) ?> <?= h($T['h']) ?></small></span></button>
  </form>
  <?php endif; ?>
  <h2><?= h($edit ? $T['edit'] : $T['new']) ?></h2>
  <form method="post" action="<?= h($self) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
    <input type="hidden" name="act" value="save">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><?php endif; ?>
    <div class="field"><label><?= h($T['date']) ?></label>
      <input type="date" name="date" required min="<?= $minDate ?>" max="<?= date('Y-m-d') ?>" value="<?= h($fv['date'] ?? $edit['date'] ?? date('Y-m-d')) ?>"></div>
    <div class="row">
      <div class="field"><label><?= h($T['from']) ?></label><input type="time" name="time_from" value="<?= h($fv ? (string)($fv['time_from'] ?? '') : ($edit ? (string)$edit['time_from'] : $defStart)) ?>"></div>
      <div class="field"><label><?= h($T['to']) ?></label><input type="time" name="time_to" value="<?= h($fv ? (string)($fv['time_to'] ?? '') : ($edit ? (string)$edit['time_to'] : $defEnd)) ?>"></div>
    </div>
    <details <?= $edit && ($edit['pause_min'] || !$edit['time_from'] || (float)$edit['expense'] || $edit['note']) ? 'open' : '' ?>>
      <summary><?= h($T['more']) ?></summary>
      <div class="row">
        <div class="field"><label><?= h($T['pause']) ?></label><input type="number" name="pause_min" min="0" step="5" value="<?= h((string)($edit['pause_min'] ?? 0)) ?>"></div>
        <div class="field"><label><?= h($T['hours']) ?></label><input name="hours" inputmode="decimal" placeholder="<?= h($E['work_hours']) ?>" value="<?= $edit && !$edit['time_from'] ? h((string)$edit['hours']) : '' ?>"></div>
      </div>
      <?php if ($expAllowed): ?>
      <div class="row">
        <div class="field" style="flex:0 0 130px"><label><?= h($T['exp']) ?></label><input name="expense" inputmode="decimal" value="<?= $edit && (float)$edit['expense'] ? h((string)$edit['expense']) : '' ?>"></div>
        <div class="field"><label><?= h($T['expnote']) ?></label><input name="expense_note" value="<?= h($edit['expense_note'] ?? '') ?>"></div>
      </div>
      <div class="field"><label><?= h($T['receipt']) ?></label><input type="file" name="receipt" accept="image/*,application/pdf" data-drop data-title="<?= h($T['drop_title']) ?>" data-sub="<?= h($T['drop_sub']) ?>" data-pick="<?= h($T['drop_pick']) ?>" data-cam="<?= h($T['drop_cam']) ?>">
        <?php if (!empty($edit['receipt'])): ?><div class="hint"><?= h($T['receipt_keep']) ?></div><?php endif; ?></div>
      <?php endif; ?>
      <div class="field"><label><?= h($T['note']) ?></label><input name="note" value="<?= h($edit['note'] ?? '') ?>"></div>
    </details>
    <button class="btn pri lg"><?= icon('check') ?> <?= h($T['save']) ?></button>
    <?php if ($edit): ?><p style="text-align:center;margin:12px 0 0"><a href="<?= h($self) ?>"><?= h($T['cancel']) ?></a></p><?php endif; ?>
  </form>
</div>

<div class="card" id="month" data-panel="month">
  <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px">
    <a class="icon-btn" href="<?= h($self . '&y=' . $prev[0] . '&m=' . $prev[1]) ?>#t-month"><?= icon('left') ?></a>
    <h2 style="margin:0;flex:1;text-align:center"><?= h(ucfirst(month_name($m, $L)) . ' ' . $y) ?></h2>
    <?php if (!$isFuture): ?><a class="icon-btn" href="<?= h($self . '&y=' . $next[0] . '&m=' . $next[1]) ?>#t-month"><?= icon('right') ?></a><?php else: ?><span style="width:34px"></span><?php endif; ?>
  </div>
  <?php if (!$entries): ?><div class="empty"><?= h($T['none']) ?></div><?php endif; ?>
  <?php foreach ($entries as $en): $t = strtotime($en['date']); ?>
    <div class="entry">
      <div class="d">
        <div class="dbox"><b><?= date('j', $t) ?></b><span><?= $WD[(int)date('N', $t)] ?></span></div>
        <div>
          <?php if ($en['time_from']): ?><b><?= h($en['time_from'] . '–' . $en['time_to']) ?></b><?php endif; ?>
          <?php if ($en['note']): ?><div class="small mut"><?= h($en['note']) ?></div><?php endif; ?>
          <?php if ((float)$en['expense']): ?><div class="small"><?= h($T['exp']) ?> <?= chf((float)$en['expense']) ?> <?= h($en['expense_note']) ?>
            <?php if ($en['receipt']): ?> · <a href="<?= h($self . '&receipt=' . $en['id']) ?>" target="_blank"><?= icon('doc', 13) ?> <?= h($T['receipt_have']) ?></a><?php endif; ?>
            <?php $es = $en['exp_status'] ?: ($en['source'] === 'emp' ? 'approved' : ''); if ($es): ?> <span class="exp-st st-<?= h($es) ?>"><?= h($T['exp_st_' . $es] ?? $es) ?></span><?php endif; ?>
            <?php if ($es === 'rejected' && $en['exp_reason']): ?><div class="small" style="color:var(--err)"><?= h($en['exp_reason']) ?></div><?php endif; ?></div><?php endif; ?>
          <?php if ($editable($en)): ?>
            <div class="small" style="margin-top:3px">
              <a href="<?= h($self . '&y=' . $y . '&m=' . $m . '&edit=' . $en['id']) ?>#form"><?= h($T['edit']) ?></a> ·
              <form class="inline" method="post" action="<?= h($self) ?>" data-confirm="<?= h($T['delq']) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="del"><input type="hidden" name="id" value="<?= $en['id'] ?>"><button class="link-btn small" style="color:var(--err)"><?= h($T['del']) ?></button></form>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <div class="nowrap"><b style="font-size:17px"><?= hrs((float)$en['hours']) ?></b> <span class="mut small"><?= h($T['h']) ?></span></div>
    </div>
  <?php endforeach; ?>
  <div class="totals">
    <div><span><?= h($T['total']) ?></span><b><?= hrs((float)$calc['hours']) ?></b><span><?= h($T['h']) ?> · <?= (int)($calc['visits'] ?? count($entries)) ?> <?= h($T['visits']) ?></span></div>
    <div><span><?= h($T['est']) ?></span><b>CHF <?= chf((float)$calc['payout']) ?></b>
      <?php if ($slip): ?><span class="chip ok"><?= h($slip['paid_at'] ? $T['paid'] : $T['payon']) ?> <?= fmt_date((string)$slip['pay_date']) ?></span><?php endif; ?></div>
  </div>
  <?php $hasExp = array_sum(array_map(fn($x) => (float)$x['expense'], $entries)) != 0 || (float)($calc['spesen'] ?? 0) != 0; ?>
  <?php if ($entries || $slip): ?><p class="btn-row" style="justify-content:center;margin:14px 0 0">
    <?php if ($slip): ?><a class="btn sm" href="<?= h($self . '&pdf=' . $slip['id']) ?>" target="_blank"><?= icon('doc', 16) ?> <?= h($T['slips']) ?></a><?php endif; ?>
    <?php if ($entries): ?><a class="btn sm" href="<?= h($self . '&report=1&y=' . $y . '&m=' . $m) ?>" target="_blank"><?= icon('print', 16) ?> <?= h($T['report']) ?></a><?php endif; ?>
    <?php if ($hasExp): ?><a class="btn sm" href="<?= h($self . '&spesen=1&y=' . $y . '&m=' . $m) ?>" target="_blank"><?= icon('coins', 16) ?> <?= h($T['exp_report']) ?></a><?php endif; ?>
  </p><?php endif; ?>
</div>

<?php
$st = db()->prepare("SELECT * FROM absences WHERE employee_id=? AND date>=? ORDER BY date");
$st->execute([$E['id'], date('Y-m-d', strtotime('-31 days'))]);
$vacs = $st->fetchAll();
$absMin = date('Y-m-d', strtotime('-60 days'));
$kIcon = ['ferien' => 'sun', 'krank' => 'alert', 'unfall' => 'shield'];
?>
<div class="card" id="vac" data-panel="vac">
  <h2><?= h($T['abs_title']) ?></h2>
  <p class="small mut" style="margin-top:-4px"><?= h($T['abs_intro']) ?></p>
  <form method="post" action="<?= h($self) ?>" enctype="multipart/form-data" id="absform"><?= csrf_field() ?><input type="hidden" name="act" value="abs">
    <div class="abs-kinds" role="radiogroup">
      <?php foreach (['ferien', 'krank', 'unfall'] as $i => $k): ?>
      <label class="abs-kind k-<?= $k ?>"><input type="radio" name="kind" value="<?= $k ?>" <?= $i === 0 ? 'checked' : '' ?>><span><?= icon($kIcon[$k], 20) ?><?= h($T['k_' . $k]) ?></span></label>
      <?php endforeach; ?>
    </div>
    <div class="row2">
      <div class="field"><label><?= h($T['vac_from']) ?></label><input type="date" name="vac_from" required min="<?= h($minDate) ?>" data-min-vac="<?= h($minDate) ?>" data-min-abs="<?= h($absMin) ?>"></div>
      <div class="field"><label><?= h($T['vac_to']) ?></label><input type="date" name="vac_to" required min="<?= h($minDate) ?>" data-min-vac="<?= h($minDate) ?>" data-min-abs="<?= h($absMin) ?>"></div>
    </div>
    <div class="field abs-doc" hidden><label><?= h($T['abs_doc']) ?></label>
      <input type="file" name="doc" accept="image/*,application/pdf" data-drop data-title="<?= h($T['abs_drop']) ?>" data-sub="<?= h($T['drop_sub']) ?>" data-pick="<?= h($T['drop_pick']) ?>" data-cam="<?= h($T['drop_cam']) ?>">
      <div class="hint"><?= h($T['abs_doc_hint']) ?></div></div>
    <div class="field"><label><?= h($T['note']) ?></label><input name="vac_note" maxlength="200"></div>
    <button class="btn pri block"><?= icon('check') ?> <?= h($T['abs_btn']) ?></button>
  </form>
  <?php if ($vacs): ?>
    <h3 style="font-size:14px;margin:18px 0 6px"><?= h($T['abs_list']) ?></h3>
    <?php foreach ($vacs as $v): $t = strtotime($v['date']); ?>
      <div class="entry"><div class="d"><div class="dbox"><b><?= date('j', $t) ?></b><span><?= $WD[(int)date('N', $t)] ?></span></div>
        <div><b><?= h(ucfirst(month_name((int)date('n', $t), $L)) . ' ' . date('Y', $t)) ?></b> <span class="abs-chip k-<?= h($v['kind']) ?>"><?= icon($kIcon[$v['kind']] ?? 'calendar', 13) ?><?= h($T['k_' . $v['kind']] ?? $v['kind']) ?></span><?= $v['note'] ? '<div class="small mut">' . h($v['note']) . '</div>' : '' ?></div></div>
        <?php if ($v['source'] === 'emp' && !month_locked($E['id'], $v['date'])): ?>
          <form class="inline" method="post" action="<?= h($self) ?>" data-confirm="<?= h($T['abs_delq']) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="vacdel"><input type="hidden" name="id" value="<?= $v['id'] ?>"><button class="link-btn small" style="color:var(--err)"><?= h($T['del']) ?></button></form>
        <?php endif; ?></div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php
// Meine Dokumente: Arbeitsvertrag und freigegebene Dokumente, neuester Lohnausweis; frühere Lohnausweise eingeklappt
$myDocs = []; $myLa = [];
$st = db()->prepare("SELECT id, title, category FROM documents WHERE employee_id=? AND visible_emp=1 ORDER BY COALESCE(doc_date, created_at) DESC");
$st->execute([$E['id']]);
foreach ($st->fetchAll() as $dd) $myDocs[] = [$dd['category'] === 'vertrag' ? $T['ct_doc'] : ($dd['category'] === 'arzt' ? $T['doc_arzt'] . ' ' . preg_replace('/^Arztzeugnis\s*/', '', $dd['title']) : $dd['title']), $self . '&doc=' . $dd['id']];
$st = db()->prepare('SELECT DISTINCT year FROM payslips WHERE employee_id=? ORDER BY year DESC');
$st->execute([$E['id']]);
foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $ly) {
    if ((int)$ly < (int)date('Y') || ($E['emp_exit'] && substr($E['emp_exit'], 0, 4) == $ly)) $myLa[] = [$T['la_doc'] . ' ' . $ly, $self . '&la=' . $ly];
}
$docLink = fn($label, $href) => '<a class="entry" href="' . h($href) . '" target="_blank" style="color:inherit;text-decoration:none">'
    . '<span class="d"><span class="dbox" style="color:var(--acc)">' . icon('doc', 22) . '</span><b>' . h($label) . '</b></span>'
    . '<span class="nowrap">' . icon('right', 16) . '</span></a>';
?>
<div data-panel="docs">
<?php if (!$myDocs && !$myLa && !$slips): ?><div class="card"><div class="empty"><?= h($T['no_docs']) ?></div></div><?php endif; ?>
<?php if ($myDocs || $myLa): ?>
<div class="card">
  <h2><?= h($T['mydocs']) ?></h2>
  <?php if ($myLa) echo $docLink(...$myLa[0]); ?>
  <?php foreach ($myDocs as [$label, $href]) echo $docLink($label, $href); ?>
  <?php if (count($myLa) > 1): ?>
  <details class="yr yr-emp">
    <summary><span class="yr-t" style="font-size:14px"><?= h($T['la_older']) ?></span><span class="yr-m"><?= count($myLa) - 1 ?> ×</span></summary>
    <?php foreach (array_slice($myLa, 1) as [$label, $href]) echo $docLink($label, $href); ?>
  </details>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($slips):
  $slipLink = fn($r) => '<a class="entry" href="' . h($self . '&pdf=' . $r['id']) . '" target="_blank" style="color:inherit;text-decoration:none">'
      . '<span class="d"><span class="dbox" style="color:var(--acc)">' . icon('doc', 22) . '</span><b>' . h(ucfirst(month_name((int)$r['month'], $L)) . ' ' . $r['year']) . '</b></span>'
      . '<span class="nowrap">CHF ' . chf((float)$r['payout']) . '</span></a>';
  // Neueste Abrechnung offen, alle übrigen nach Jahr eingeklappt
  $older = [];
  foreach (array_slice($slips, 1) as $r) $older[(int)$r['year']][] = $r; ?>
<div class="card">
  <h2><?= h($T['slips']) ?></h2>
  <?= $slipLink($slips[0]) ?>
  <?php foreach ($older as $oy => $list): ?>
  <details class="yr yr-emp">
    <summary><span class="yr-t"><?= $oy ?></span><span class="yr-m"><?= count($list) ?> ×</span><span class="yr-s">CHF <?= chf(array_sum(array_map(fn($r) => (float)$r['payout'], $list))) ?></span></summary>
    <?php foreach ($list as $r) echo $slipLink($r); ?>
  </details>
  <?php endforeach; ?>
</div>
<?php endif; ?>
</div>
<p class="small mut emp-help"><?= h($T['help'] . ' ' . $s['employer_name']) ?><?= $s['employer_phone'] ? ' · <a href="tel:' . h(preg_replace('/\s+/', '', $s['employer_phone'])) . '">' . h($s['employer_phone']) . '</a>' : '' ?></p>
</div></body></html>
