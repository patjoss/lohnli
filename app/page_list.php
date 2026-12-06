<?php
page_head('Abrechnungen', 'list');
$rows = db()->query('SELECT * FROM payslips ORDER BY year DESC, month DESC, employee_id')->fetchAll();
$byId = [];
foreach ($EMPS as $x) $byId[$x['id']] = $x;
$curY = (int)date('Y');
$years = [];
foreach ($rows as $r) $years[(int)$r['year']][] = $r;
$openY = $years ? (isset($years[$curY]) ? $curY : max(array_keys($years))) : $curY;
$selectable = count(array_filter($rows, fn($r) => !$r['imported']));
$statusText = fn($r) => $r['imported'] ? 'extern bezahlt' : ($r['paid_at'] ? 'bezahlt' : ($r['pain_at'] ? 'Zahlungsdatei' : 'abgerechnet'));

// Daten für den Vergleich: [Jahr, Monat, Person, Brutto, Auszahlung, Stunden]
$chart = array_map(fn($r) => [(int)$r['year'], (int)$r['month'], (int)$r['employee_id'], round((float)$r['gross'], 2), round((float)$r['payout'], 2), round((float)$r['hours'], 2)], $rows);
$chartEmps = [];
foreach ($rows as $r) if (isset($byId[(int)$r['employee_id']])) $chartEmps[(int)$r['employee_id']] = emp_first($byId[(int)$r['employee_id']]);
?>
<div class="page-head">
  <div class="grow"><h1>Abrechnungen</h1><p class="sub">Abrechnungen markieren und gemeinsam in eine Zahlungsdatei fürs E-Banking packen.</p></div>
  <a class="btn" href="?p=month"><?= icon('plus') ?> Neue Abrechnung (Monat)</a>
</div>
<?php if (!$selectable && $rows): ?>
<div class="notice info"><?= icon('alert') ?><div>Bisher gibt es nur übernommene Monate – diese sind bereits bezahlt. Neue Abrechnungen erstellst du unter <a href="?p=month">Monat</a>, sobald Stunden erfasst sind; danach kannst du sie hier markieren.</div></div>
<?php endif; ?>

<?php $hasCmp = count($years) > 1 || count($rows) > 2; if ($hasCmp): ?>
<nav class="ptabs" data-tabs data-default="list">
  <button type="button" data-tab="cmp"><?= icon('chart', 17) ?><span>Vergleich</span></button>
  <button type="button" data-tab="list"><?= icon('doc', 17) ?><span>Abrechnungen</span><span class="chip" style="font-size:11px"><?= count($rows) ?></span></button>
</nav>
<?php endif; ?>

<?php if ($hasCmp): ?>
<div class="card cmp" id="cmp" data-panel="cmp">
  <div class="cmp-head">
    <h2 style="margin:0">Vergleich</h2>
    <div class="tabs pills cmp-mode">
      <a href="#" data-mode="years" class="on">Jahre übereinander</a>
      <a href="#" data-mode="months">Monate vergleichen</a>
      <a href="#" data-mode="totals">Jahressummen</a>
    </div>
  </div>
  <div class="cmp-ctl">
    <label>Wert <select id="cmpMetric"><option value="3">Brutto</option><option value="4">Auszahlung</option><option value="5">Stunden</option></select></label>
    <?php if (count($chartEmps) > 1): ?><label>Person <select id="cmpEmp"><option value="0">Alle</option><?php foreach ($chartEmps as $id => $n): ?><option value="<?= $id ?>"><?= h($n) ?></option><?php endforeach; ?></select></label><?php endif; ?>
  </div>
  <div class="cmp-chips" id="cmpYears" aria-label="Jahre"></div>
  <div class="cmp-chips" id="cmpMonths" aria-label="Monate" hidden></div>
  <div id="cmpChart" class="cmp-chart"></div>
  <div id="cmpSum" class="cmp-sum"></div>
</div>
<script type="application/json" id="cmp-data"><?= json_encode(['rows' => $chart, 'months' => array_values(MONTHS_DE), 'cur' => $curY], JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>

<div class="card" data-panel="list">
<?php if (!$rows): ?><div class="empty">Noch keine Abrechnungen.</div><?php else: ?>
<div class="list-search">
  <?= icon('search', 18) ?><input type="search" id="listSearch" placeholder="Suchen: Person, Monat, Jahr, Betrag, Status …" autocomplete="off">
  <span class="small mut" id="listCount"></span>
</div>
<form method="get" id="painform"><input type="hidden" name="a" value="pain"><input type="hidden" name="ids" id="ids">
<?php foreach ($years as $y => $list):
  $sumG = array_sum(array_map(fn($r) => (float)$r['gross'], $list));
  $sumP = array_sum(array_map(fn($r) => (float)$r['payout'], $list));
  $open = array_filter($list, fn($r) => !$r['imported'] && !$r['paid_at']); ?>
<details class="yr" data-year="<?= $y ?>" <?= $y === $openY ? 'open' : '' ?>>
  <summary>
    <span class="yr-t"><?= $y ?></span>
    <span class="yr-m"><?= count($list) ?> Abrechnung<?= count($list) === 1 ? '' : 'en' ?><?= $open ? ' · <b class="warn-t">' . count($open) . ' offen</b>' : '' ?></span>
    <span class="yr-s">Brutto <?= chf($sumG) ?> · Auszahlung <b><?= chf($sumP) ?></b></span>
  </summary>
  <div class="table-wrap"><table class="wide">
    <tr><th style="width:30px"></th><th>Person</th><th>Monat</th><th class="r">Std.</th><th class="r">Brutto</th><th class="r">Auszahlung</th><th>Zahltag</th><th>Status</th><th></th></tr>
    <?php foreach ($list as $r): $e = $byId[(int)$r['employee_id']] ?? null;
      $s = mb_strtolower(implode(' ', [$e ? $e['emp_name'] : '', MONTHS_DE[(int)$r['month']], $r['year'], sprintf('%02d.%d', $r['month'], $r['year']), chf((float)$r['gross']), chf((float)$r['payout']), number_format((float)$r['payout'], 2, '.', ''), fmt_date($r['pay_date']), $statusText($r)])); ?>
    <tr class="lrow" data-s="<?= h($s) ?>">
      <td><?php if (!$r['imported']): ?><input type="checkbox" class="sel" value="<?= $r['id'] ?>" <?= !$r['pain_at'] ? 'checked' : '' ?>><?php endif; ?></td>
      <td><?php if ($e): ?><span class="person"><?= avatar($e, 26) ?><?= h(emp_first($e)) ?></span><?php endif; ?></td>
      <td><a href="?p=month&e=<?= $r['employee_id'] ?>&y=<?= $r['year'] ?>&m=<?= $r['month'] ?>"><?= MONTHS_DE[(int)$r['month']] ?></a></td>
      <td class="r"><?= hrs((float)$r['hours']) ?></td>
      <td class="r"><?= chf((float)$r['gross']) ?></td>
      <td class="r"><b><?= chf((float)$r['payout']) ?></b></td>
      <td class="nowrap"><?= fmt_date($r['pay_date']) ?></td>
      <td><?= $r['imported'] ? '<span class="chip" title="extern abgerechnet und bezahlt">übernommen · bezahlt</span>' : state_chip($r['paid_at'] ? 'paid' : ($r['pain_at'] ? 'file' : 'billed')) ?><?= $r['emailed_at'] ? ' <span class="chip ok" title="gemailt">' . icon('mail', 13) . '</span>' : '' ?></td>
      <td class="r nowrap">
        <a class="btn sm ghost" target="_blank" href="?a=pdf&id=<?= $r['id'] ?>" title="Lohnabrechnung"><?= icon('doc', 16) ?></a>
        <?php if (!$r['imported']): ?><a class="btn sm ghost" target="_blank" href="?a=hourspdf&e=<?= $r['employee_id'] ?>&y=<?= $r['year'] ?>&m=<?= $r['month'] ?>" title="Arbeitszeiten"><?= icon('clock', 16) ?></a><?php endif; ?>
        <?php if ((float)$r['spesen'] != 0): ?><a class="btn sm ghost" target="_blank" href="?a=spesenpdf&e=<?= $r['employee_id'] ?>&y=<?= $r['year'] ?>&m=<?= $r['month'] ?>" title="Spesen"><?= icon('coins', 16) ?></a><?php endif; ?>
        <?php if (!$r['imported']): ?><a class="btn sm ghost" href="?a=pain&id=<?= $r['id'] ?>" title="Zahlungsdatei"><?= icon('download', 16) ?></a><?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table></div>
</details>
<?php endforeach; ?>
<div class="empty small" id="listNone" hidden>Keine Abrechnung passt zur Suche.</div>
<?php if ($selectable): ?><div class="btn-row" style="margin-top:14px"><button class="btn pri" data-pain-submit><?= icon('download') ?> Zahlungsdatei für markierte</button></div><?php endif; ?>
</form>
<?php endif; ?>
</div>
<?php page_foot();
