<?php
$fe = $_GET['fe'] ?? '';            // '' = alle, '0' = allgemein, sonst Person-ID
$fc = $_GET['fc'] ?? '';
$fy = $_GET['fy'] ?? '';
$fq = trim($_GET['q'] ?? '');
$byId = [];
foreach ($EMPS as $x) $byId[$x['id']] = $x;

$where = []; $args = [];
if ($fe === '0') $where[] = 'employee_id IS NULL';
elseif ($fe !== '') { $where[] = 'employee_id = ?'; $args[] = (int)$fe; }
if ($fc !== '') { $where[] = 'category = ?'; $args[] = $fc; }
if ($fy !== '') { $where[] = 'year = ?'; $args[] = (int)$fy; }
if ($fq !== '') { $where[] = '(title LIKE ? OR file_name LIKE ? OR note LIKE ?)'; array_push($args, "%$fq%", "%$fq%", "%$fq%"); }
$st = db()->prepare('SELECT * FROM documents' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY COALESCE(doc_date, created_at) DESC, id DESC');
$st->execute($args);
$docs = $st->fetchAll();
$years = db()->query("SELECT DISTINCT year FROM documents WHERE year IS NOT NULL UNION SELECT DISTINCT year FROM payslips ORDER BY 1 DESC")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array((int)date('Y'), array_map('intval', $years), true)) array_unshift($years, (int)date('Y'));

// Automatisch erzeugte Dokumente (Abrechnungen, Lohnausweise, Quittungen)
$auto = [];
if ($fe !== '0' && in_array($fc, ['', 'abrechnung', 'lohnausweis', 'quittung'], true) && $fq === '') {
    $pw = ['imported=0']; $pa = [];
    if ($fe !== '') { $pw[] = 'employee_id=?'; $pa[] = (int)$fe; }
    if ($fy !== '') { $pw[] = 'year=?'; $pa[] = (int)$fy; }
    if ($fc === '' || $fc === 'abrechnung') {
        $q2 = db()->prepare('SELECT * FROM payslips WHERE ' . implode(' AND ', $pw) . ' ORDER BY year DESC, month DESC');
        $q2->execute($pa);
        foreach ($q2 as $r) $auto[] = ['Lohnabrechnung ' . MONTHS_DE[(int)$r['month']] . ' ' . $r['year'], 'abrechnung', (int)$r['employee_id'], '?a=pdf&id=' . $r['id'], sprintf('%04d-%02d-28', $r['year'], $r['month'])];
    }
    if ($fc === '' || $fc === 'lohnausweis') {
        $q2 = db()->prepare('SELECT DISTINCT employee_id, year FROM payslips WHERE ' . str_replace('imported=0', '1=1', implode(' AND ', $pw)) . ' ORDER BY year DESC');
        $q2->execute($pa);
        foreach ($q2 as $r) if ((int)$r['year'] < (int)date('Y') || (int)date('n') === 12)
            $auto[] = ['Lohnausweis ' . $r['year'], 'lohnausweis', (int)$r['employee_id'], '?a=lapdf&e=' . $r['employee_id'] . '&y=' . $r['year'], $r['year'] . '-12-31'];
    }
    if ($fc === '' || $fc === 'quittung') {
        $rw = ['receipt IS NOT NULL']; $ra = [];
        if ($fe !== '') { $rw[] = 'employee_id=?'; $ra[] = (int)$fe; }
        if ($fy !== '') { $rw[] = "substr(date,1,4)=?"; $ra[] = (string)$fy; }
        $q2 = db()->prepare('SELECT * FROM entries WHERE ' . implode(' AND ', $rw) . ' ORDER BY date DESC');
        $q2->execute($ra);
        foreach ($q2 as $r) $auto[] = ['Quittung ' . fmt_date($r['date']) . ($r['expense_note'] ? ' – ' . $r['expense_note'] : '') . ' (CHF ' . chf((float)$r['expense']) . ')', 'quittung', (int)$r['employee_id'], '?a=receipt&id=' . $r['id'], $r['date']];
    }
    usort($auto, fn($a, $b) => strcmp($b[4], $a[4]));
}
$qs = fn(array $o) => '?' . http_build_query(array_merge(['p' => 'docs', 'fe' => $fe, 'fc' => $fc, 'fy' => $fy, 'q' => $fq], $o));

// Anzahl pro Kategorie (mit Personen-/Jahresfilter, ohne Kategorie)
$cw = []; $ca = [];
if ($fe === '0') $cw[] = 'employee_id IS NULL'; elseif ($fe !== '') { $cw[] = 'employee_id = ?'; $ca[] = (int)$fe; }
if ($fy !== '') { $cw[] = 'year = ?'; $ca[] = (int)$fy; }
$cc = db()->prepare('SELECT category, COUNT(*) n FROM documents' . ($cw ? ' WHERE ' . implode(' AND ', $cw) : '') . ' GROUP BY category');
$cc->execute($ca);
$catCount = array_column($cc->fetchAll(), 'n', 'category');

page_head('Dokumente', 'docs');
?>
<div class="page-head">
  <div class="grow"><h1>Dokumente</h1><p class="sub">Verträge, Policen, Rechnungen, SVA-Unterlagen – alles an einem Ort</p></div>
</div>

<form method="get" class="doc-toolbar">
  <input type="hidden" name="p" value="docs">
  <select name="fe" data-autosubmit aria-label="Person">
    <option value="">Alle Personen</option><option value="0" <?= $fe === '0' ? 'selected' : '' ?>>Allgemein (Arbeitgeber)</option>
    <?php foreach ($EMPS as $x): ?><option value="<?= $x['id'] ?>" <?= $fe === (string)$x['id'] ? 'selected' : '' ?>><?= h(emp_first($x)) ?></option><?php endforeach; ?>
  </select>
  <select name="fy" data-autosubmit aria-label="Jahr">
    <option value="">Alle Jahre</option><?php foreach ($years as $yy): ?><option <?= $fy === (string)$yy ? 'selected' : '' ?>><?= (int)$yy ?></option><?php endforeach; ?>
  </select>
  <select name="fc" data-autosubmit aria-label="Art">
    <option value="">Alle Arten</option><?php foreach (DOC_CATEGORIES as $k => $l): if (in_array($k, ['abrechnung', 'lohnausweis', 'quittung'], true) && empty($catCount[$k])) continue; ?><option value="<?= $k ?>" <?= $fc === $k ? 'selected' : '' ?>><?= h($l) ?><?= !empty($catCount[$k]) ? ' (' . (int)$catCount[$k] . ')' : '' ?></option><?php endforeach; ?>
  </select>
  <?php if (($fe . $fc . $fy . $fq) !== ''): ?><a class="btn ghost sm" href="?p=docs">Filter zurücksetzen</a><?php endif; ?>
</form>

<?= doc_tiles($docs, $byId, $qs([]), true, 'dlg-upload') ?>

<?php if ($auto): ?>
<div class="card" style="margin-top:22px">
  <div class="card-head"><h2>Automatisch erstellt</h2><span class="mut small">Abrechnungen, Lohnausweise, Quittungen – immer aktuell</span></div>
  <?php $autoY = []; foreach ($auto as $a) $autoY[(int)substr($a[4], 0, 4)][] = $a; $firstY = array_key_first($autoY);
  foreach ($autoY as $ay => $alist): ?>
  <details class="yr" <?= $ay === $firstY ? 'open' : '' ?>>
  <summary><span class="yr-t"><?= $ay ?></span><span class="yr-m"><?= count($alist) ?> Dokument<?= count($alist) === 1 ? '' : 'e' ?></span></summary>
  <div class="table-wrap"><table>
    <?php foreach ($alist as [$t, $c, $eid, $url]): $e = $byId[$eid] ?? null; ?>
    <tr>
      <td style="width:44px"><span class="doc-ic <?= $c === 'quittung' ? 'img' : 'pdf' ?>" style="width:34px;height:34px;border-radius:9px"><?= $c === 'quittung' ? icon('coins', 16) : 'PDF' ?></span></td>
      <td><a href="<?= h($url) ?>" target="_blank"><?= h($t) ?></a><div class="small mut"><?= h(DOC_CATEGORIES[$c]) ?></div></td>
      <td class="nowrap"><?= $e ? '<span class="person">' . avatar($e, 24) . ' <span class="small">' . h(emp_first($e)) . '</span></span>' : '' ?></td>
      <td class="r"><a class="btn sm ghost" href="<?= h($url) ?>" target="_blank" title="Öffnen"><?= icon('right', 16) ?></a></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  </details>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?= doc_upload_dialog('dlg-upload', $EMPS, ['employee_id' => $fe !== '0' ? $fe : '', 'category' => $fc ?: 'sonstiges', 'year' => $fy ?: date('Y'), 'back' => $qs([])]) ?>
<?php page_foot();
