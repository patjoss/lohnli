<?php
$y = (int)date('Y'); $m = (int)date('n');
$pm = $m === 1 ? 12 : $m - 1; $py = $m === 1 ? $y - 1 : $y;
$active = array_values(array_filter($EMPS, fn($e) => $e['active']));
$yt = year_totals($y);

// Hinweise
$todo = [];
if (!iban_valid(setting('employer_iban'))) $todo[] = ['IBAN des Belastungskontos fehlt – ohne sie gibt es keine Zahlungsdatei.', '?p=settings&tab=Arbeitgeber'];
if (setting('employer_email') === '') $todo[] = ['E-Mail für Kopien und Erinnerungen fehlt.', '?p=settings&tab=Arbeitgeber'];
$openPrev = []; $unpaid = [];
foreach ($active as $e) {
    $st = month_status($e, $py, $pm);
    if ($st['state'] === 'open') $openPrev[] = $e;
    if (!iban_valid($e['emp_iban'])) $todo[] = ['IBAN fehlt bei ' . emp_first($e) . '.', '?p=person&id=' . $e['id']];
}
foreach (db()->query("SELECT p.*, e.data FROM payslips p JOIN employees e ON e.id=p.employee_id WHERE p.imported=0 AND p.pain_at IS NULL ORDER BY year, month")->fetchAll() as $r) $unpaid[] = $r['id'];
if ($openPrev) $todo[] = [MONTHS_DE[$pm] . " $py ist noch nicht abgerechnet: " . implode(', ', array_map('emp_first', $openPrev)) . '.', '?p=month&e=' . $openPrev[0]['id'] . "&y=$py&m=$pm"];
if ($unpaid) $todo[] = [count($unpaid) . ' Abrechnung(en) ohne Zahlungsdatei.', '?a=pain&ids=' . implode(',', $unpaid)];
$limit = (float)sv_reference($y)['va_total'];
if (!sva_ordinary($y) && $yt['gross'] > 0.8 * $limit) $todo[] = ['Lohnsumme ' . $y . ' nähert sich der Grenze des vereinfachten Verfahrens (CHF ' . chf($limit) . ').', '?p=settings&tab=Sozialversicherungen#richtwerte'];

page_head('Übersicht', 'home');
?>
<div class="page-head">
  <div class="grow"><h1><?= greeting() ?>, <?= h(explode(' ', $ME['name'])[0]) ?></h1><p class="sub"><?= MONTHS_DE[$m] . ' ' . $y ?> · <?= count($active) ?> aktive Mitarbeitende</p></div>
  <a class="btn" href="?p=person&id=0"><?= icon('plus') ?> Person hinzufügen</a>
</div>

<?php foreach ($todo as [$t, $l]): ?>
  <a class="notice" href="<?= h($l) ?>" style="text-decoration:none"><?= icon('alert') ?><span style="flex:1"><?= h($t) ?></span><?= icon('right') ?></a>
<?php endforeach; ?>

<?php
// Kennzahlen: laufendes Jahr, Vergleich mit denselben Monaten des Vorjahres
$pyt = year_totals($y - 1);
$billed = array_keys($yt['months']);
$sumPrev = fn(string $k) => array_sum(array_map(fn($mm) => (float)($pyt['months'][$mm][$k] ?? 0), $billed));
$delta = function (float $now, float $prev): string {
    if ($prev <= 0) return '';
    $d = ($now - $prev) / $prev * 100;
    return '<span class="dl ' . ($d >= 0 ? 'up' : 'down') . '">' . ($d >= 0 ? '▲ +' : '▼ ') . number_format($d, 1, '.', '') . ' %</span>';
};
$cost = $yt['gross'] + $yt['spesen'] + $yt['ag_total'];
$nMonths = count($billed);
$fc = $nMonths ? $yt['gross'] / $nMonths * 12 : 0;
$abq = db()->prepare("SELECT kind, COUNT(*) n FROM absences WHERE date BETWEEN ? AND ? GROUP BY kind"); $abq->execute(["$y-01-01", "$y-12-31"]);
$abs = array_column($abq->fetchAll(), 'n', 'kind');
$kpis = [
    ['coins', chf($yt['gross']), 'Bruttolöhne ' . $y, $delta($yt['gross'], $sumPrev('gross')) . ' <span class="kn">vs. ' . ($y - 1) . '</span>'],
    ['bank', chf($cost), 'Kosten Arbeitgeber ' . $y, $yt['gross'] > 0 ? '<span class="kn">Lohnnebenkosten ' . number_format(($yt['ag_total']) / $yt['gross'] * 100, 1, '.', '') . ' %</span>' : ''],
    ['check', chf($yt['payout']), 'Ausbezahlt ' . $y, '<span class="kn">' . $yt['count'] . ' Abrechnungen</span>'],
    ['clock', hrs($yt['hours']), 'Stunden ' . $y, $delta($yt['hours'], $sumPrev('hours')) . ' <span class="kn">vs. ' . ($y - 1) . '</span>'],
    ['chart', $yt['hours'] > 0 ? chf($cost / $yt['hours']) : '–', 'Ø Kosten pro Stunde', '<span class="kn">inkl. Ferien &amp; Sozialabgaben</span>'],
    ['calendar', $nMonths ? hrs($yt['hours'] / $nMonths) : '–', 'Ø Stunden pro Monat', '<span class="kn">' . $nMonths . ' Monate abgerechnet</span>'],
    ['doc', chf($fc), 'Hochrechnung Jahreslohn', '<span class="kn">' . number_format($fc / $limit * 100, 0) . ' % der Grenze (vereinf. Verfahren)</span>'],
    ['users', (int)($abs['ferien'] ?? 0) . ' / ' . ((int)($abs['krank'] ?? 0) + (int)($abs['unfall'] ?? 0)), 'Ferien- / Krankheitstage ' . $y, '<span class="kn">erfasste Absenztage</span>'],
];
// Termine: [Zeitpunkt, Titel, Unterzeile]
require_once __DIR__ . '/reminders.php';
$terms = [];
$pd = max(1, min(28, (int)setting('pay_day') ?: 25));
$next = mktime(0, 0, 0, $m, $pd, $y); if ($next < strtotime('today')) $next = mktime(0, 0, 0, $m + 1, $pd, $y);
$terms[] = [$next, 'Zahltag', 'Lohn ' . MONTHS_DE[(int)date('n', $next)]];
foreach (reminders() as $r) if (!empty($r['on'])) { $rt = reminder_next($r); $terms[] = [$rt->getTimestamp(), 'Erinnerung: ' . ($r['month'] === 'prev' ? 'Vormonat' : 'Monat') . ' abrechnen', $rt->format('H:i') . ' Uhr · per Mail']; break; }
$yc = $m >= 11 ? $y : $y - 1;
$terms[] = [mktime(0, 0, 0, 1, 31, $yc + 1), 'Lohnausweise ' . $yc, 'abgeben an Mitarbeitende'];
$terms[] = [mktime(0, 0, 0, 1, 30, $yc + 1), 'Lohndeklaration AHVeasy ' . $yc, 'SVA Zürich'];
foreach ($EMPS as $x) if ($x['token_until'] !== '' && $x['token_until'] <= date('Y-m-d', strtotime('+30 days')))
    $terms[] = [strtotime($x['token_until']), 'Erfassungslink ' . emp_first($x), $x['token_until'] < date('Y-m-d') ? 'abgelaufen' : 'läuft ab'];
usort($terms, fn($a, $b) => $a[0] <=> $b[0]);
$inDays = function (int $ts): string {
    $d = (int)round((strtotime(date('Y-m-d', $ts)) - strtotime('today')) / 86400);
    return $d < 0 ? ($d === -1 ? 'gestern' : 'vor ' . -$d . ' Tagen') : ($d === 0 ? 'heute' : ($d === 1 ? 'morgen' : 'in ' . $d . ' Tagen'));
};
// Diagramm: Brutto pro Monat, laufendes Jahr gegen Vorjahr
$mx = 1.0;
foreach (range(1, 12) as $mm) $mx = max($mx, (float)($yt['months'][$mm]['gross'] ?? 0), (float)($pyt['months'][$mm]['gross'] ?? 0));
?>
<div class="kpis kpis-4">
  <?php foreach ($kpis as [$ic, $v, $l, $sub]): ?>
  <div class="kpi"><span class="k-ic"><?= icon($ic, 20) ?></span><div style="min-width:0"><b><?= $v ?></b><span><?= h($l) ?></span><?php if ($sub): ?><small class="ks"><?= $sub ?></small><?php endif; ?></div></div>
  <?php endforeach; ?>
</div>

<?php $pend = exp_pending(); if ($pend): $byE = []; foreach ($EMPS as $x) $byE[$x['id']] = $x; ?>
<div class="card exp-card" id="spesen">
  <div class="card-head"><h2>Spesen zur Genehmigung</h2><span class="chip warn"><?= count($pend) ?> offen · CHF <?= chf(array_sum(array_map(fn($r) => (float)$r['expense'], $pend))) ?></span></div>
  <p class="small mut" style="margin-top:-6px">Erst genehmigte Spesen werden mit dem Lohn ausbezahlt. «Genehmigen» legt den Beleg unter Dokumente ab und informiert die Person per Mail.</p>
  <div class="exp-list">
  <?php foreach ($pend as $en): $pe = $byE[(int)$en['employee_id']] ?? null; $locked = month_locked((int)$en['employee_id'], $en['date']);
    $isImg = $en['receipt'] && preg_match('/\.(jpe?g|png|webp)$/i', $en['receipt']); ?>
    <div class="exp-item">
      <?php if ($en['receipt']): ?><a class="exp-thumb" href="?a=receipt&id=<?= $en['id'] ?>" target="_blank" title="Beleg <?= h(fmt_date($en['date'])) ?>"><?= $isImg ? '<img src="?a=receipt&id=' . $en['id'] . '" alt="" loading="lazy">' : icon('doc', 24) ?></a>
      <?php else: ?><span class="exp-thumb" title="ohne Beleg"><?= icon('alert', 22) ?></span><?php endif; ?>
      <div class="exp-main">
        <b><?= $pe ? '<span class="person" style="display:inline-flex;gap:6px">' . avatar($pe, 20) . h(emp_first($pe)) . '</span> · ' : '' ?><?= h($en['expense_note'] ?: 'Auslagen') ?></b>
        <span class="small mut"><?= WD_DE[(int)date('N', strtotime($en['date']))] ?> <?= fmt_date($en['date']) ?><?= $en['note'] ? ' · ' . h($en['note']) : '' ?> · <a href="?p=month&e=<?= $en['employee_id'] ?>&y=<?= substr($en['date'], 0, 4) ?>&m=<?= (int)substr($en['date'], 5, 2) ?>">im Monat</a></span>
      </div>
      <span class="exp-amt">CHF <?= chf((float)$en['expense']) ?></span>
      <div class="exp-act"><?= $locked ? '<span class="chip">Monat abgerechnet</span>' : exp_buttons($en, '?p=home#spesen', $pe ? emp_first($pe) : '') ?></div>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<?= exp_reject_dialog() ?>
<?php endif; ?>

<div class="dash-row">
  <div class="card">
    <div class="card-head"><h2>Bruttolohn pro Monat</h2><span class="legend"><i class="lg-now"></i><?= $y ?> <i class="lg-prev"></i><?= $y - 1 ?></span></div>
    <svg class="mchart" viewBox="0 0 600 190" role="img" aria-label="Bruttolohn pro Monat <?= $y ?> und <?= $y - 1 ?>">
      <?php for ($g = 0; $g <= 3; $g++): $gy = 160 - 140 * $g / 3; ?><line x1="40" x2="596" y1="<?= $gy ?>" y2="<?= $gy ?>" class="gl"/><text x="34" y="<?= $gy + 4 ?>" text-anchor="end" class="ax"><?= number_format($mx * $g / 3, 0, '.', '’') ?></text><?php endfor; ?>
      <?php foreach (range(1, 12) as $mm): $x = 40 + ($mm - 1) * 46.3; $vp = (float)($pyt['months'][$mm]['gross'] ?? 0); $vn = (float)($yt['months'][$mm]['gross'] ?? 0); $hp = 140 * $vp / $mx; $hn = 140 * $vn / $mx; ?>
        <?php if ($vp > 0): ?><rect x="<?= $x + 8 ?>" y="<?= 160 - $hp ?>" width="14" height="<?= $hp ?>" rx="3" class="b-prev"><title><?= MONTHS_DE[$mm] . ' ' . ($y - 1) ?>: CHF <?= chf($vp) ?></title></rect><?php endif; ?>
        <?php if ($vn > 0): ?><rect x="<?= $x + 24 ?>" y="<?= 160 - $hn ?>" width="14" height="<?= $hn ?>" rx="3" class="b-now"><title><?= MONTHS_DE[$mm] . ' ' . $y ?>: CHF <?= chf($vn) ?></title></rect><?php endif; ?>
        <text x="<?= $x + 23 ?>" y="178" text-anchor="middle" class="ax"><?= mb_substr(MONTHS_DE[$mm], 0, 3) ?></text>
      <?php endforeach; ?>
    </svg>
  </div>
  <div class="card">
    <div class="card-head"><h2>Termine</h2></div>
    <div class="terms">
      <?php foreach ($terms as [$ts, $t, $sub]): $soon = $ts - time() < 7 * 86400; ?>
      <div class="term">
        <span class="cal<?= $soon ? ' soon' : '' ?>"><b><?= date('j', $ts) ?></b><span><?= mb_substr(MONTHS_DE[(int)date('n', $ts)], 0, 3) ?></span></span>
        <div class="tt"><b><?= h($t) ?></b><span><span class="rel<?= $soon ? ' soon' : '' ?>"><?= $inDays($ts) ?></span> · <?= h($sub) ?></span></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<h2><?= MONTHS_DE[$m] . ' ' . $y ?></h2>
<div class="people-cards">
<?php foreach ($active as $e): $st = month_status($e, $y, $m); $d = $st['d']; ?>
  <div class="pcard" style="--c:<?= h($e['color']) ?>">
    <span class="corner"><?= state_chip($st['state']) ?></span>
    <div class="person"><?= avatar($e, 42) ?><div style="flex:1;padding-right:110px"><b><?= h(emp_first($e)) ?></b><span class="mut"><?= h($e['emp_job']) ?> · CHF <?= chf((float)emp_at($e)['rate_hour']) ?>/Std.</span></div></div>
    <div class="nums">
      <div><b><?= hrs((float)$d['hours']) ?></b><span>Stunden</span></div>
      <div><b><?= chf((float)$d['payout']) ?></b><span>Auszahlung<?= $st['slip'] ? '' : ' (bisher)' ?></span></div>
    </div>
    <div class="actions">
      <a class="btn sm" href="?p=month&e=<?= $e['id'] ?>&y=<?= $y ?>&m=<?= $m ?>"><?= icon('calendar') ?> Monat öffnen</a>
      <a class="btn sm ghost" href="<?= h(emp_url($e)) ?>" target="_blank"><?= icon('link') ?> Erfassungsseite</a>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$active): ?><div class="card empty">Noch keine Mitarbeitenden. <a href="?p=person&id=0">Jetzt erfassen</a></div><?php endif; ?>
</div>

<?php
$recent = db()->query("SELECT l.* FROM log l ORDER BY id DESC LIMIT 8")->fetchAll();
if ($recent): ?>
<div class="card">
  <div class="card-head"><h2>Letzte Aktivitäten</h2><a class="small" href="?p=log">Alle</a></div>
  <table>
  <?php foreach ($recent as $r): ?>
    <tr><td class="small mut nowrap" style="width:130px"><?= date('d.m. H:i', strtotime($r['at'])) ?></td><td class="small"><?= h($r['what']) ?></td><td class="small mut r"><?= h($r['who']) ?></td></tr>
  <?php endforeach; ?>
  </table>
</div>
<?php endif;
page_foot();
