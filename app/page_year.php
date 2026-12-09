<?php
$y = $Y;
$s = all_settings();
$all = year_totals($y);
$ord = sva_ordinary($y);
$people = [];
foreach ($EMPS as $x) { $t = year_totals($y, $x['id']); if ($t['count'] || $x['active']) $people[] = [$x, $t]; }
page_head("Jahr $y", 'year');
?>
<div class="page-head">
  <div class="grow"><h1>Jahr <?= $y ?></h1><p class="sub">Lohndeklaration SVA, UVG-Meldung und Lohnausweise</p></div>
  <div class="mnav"><a href="?p=year&y=<?= $y - 1 ?>"><?= icon('left') ?></a><b><?= $y ?></b><a href="?p=year&y=<?= $y + 1 ?>"><?= icon('right') ?></a></div>
  <a class="btn pri" href="?a=yearpdf&y=<?= $y ?>" target="_blank"><?= icon('doc') ?> PDF Jahresübersicht</a>
</div>

<?php require_once __DIR__ . '/yearclose.php'; $items = year_close_items($y); $nOpen = count(array_filter($items, fn($i) => !$i[3]));
  $showClose = $y < (int)date('Y') || (int)date('n') === 12; ?>
<div class="kpis">
  <div class="kpi"><span class="k-ic"><?= icon('clock', 20) ?></span><div><b><?= hrs($all['hours']) ?></b><span>Stunden</span></div></div>
  <div class="kpi"><span class="k-ic"><?= icon('coins', 20) ?></span><div><b><?= chf($all['gross']) ?></b><span>AHV-Lohnsumme</span></div></div>
  <div class="kpi"><span class="k-ic"><?= icon('bank', 20) ?></span><div><b><?= chf($all['payout']) ?></b><span>Ausbezahlt</span></div></div>
  <div class="kpi"><span class="k-ic"><?= icon('shield', 20) ?></span><div><b><?= chf($all['gross'] + $all['spesen'] + $all['ag_total']) ?></b><span>Kosten total (ca.)</span></div></div>
</div>
<?php $defTab = ($showClose && $nOpen && $all['count']) ? 'close' : 'over'; ?>
<nav class="ptabs" data-tabs data-default="<?= $defTab ?>">
  <button type="button" data-tab="over"><?= icon('chart', 17) ?><span>Übersicht</span></button>
  <button type="button" data-tab="close"><?= icon('check', 17) ?><span>Jahresabschluss</span><?= $showClose && $nOpen && $all['count'] ? ' <span class="chip warn" style="font-size:11px">' . $nOpen . '</span>' : '' ?></button>
  <button type="button" data-tab="ahv"><?= icon('shield', 17) ?><span>AHVeasy</span></button>
</nav>
<div data-panel="over">

<?php foreach ($people as [$e, $t]): $z9 = $t['ahv'] + $t['alv'] + $t['nbu']; ?>
<div class="card">
  <div class="card-head" style="flex-wrap:wrap">
    <span class="person" style="flex:1"><?= avatar($e, 36) ?><span><b><?= h($e['emp_name']) ?></b><span class="mut small" style="display:block">AHV <?= h($e['emp_ahv']) ?> · <?= h($e['uvg_code']) ?></span></span></span>
    <?php if ($t['count']): $sent = setting("_la_sent_{$e['id']}_$y"); ?>
      <?= $sent ? '<span class="chip ok">Lohnausweis versendet ' . date('d.m.Y', strtotime($sent)) . '</span>' : '' ?>
      <a class="btn sm ghost" href="?a=hourspdf&e=<?= $e['id'] ?>&y=<?= $y ?>" target="_blank"><?= icon('clock', 16) ?> Arbeitszeiten</a>
      <?php if ($t['spesen'] != 0): ?><a class="btn sm ghost" href="?a=spesenpdf&e=<?= $e['id'] ?>&y=<?= $y ?>" target="_blank"><?= icon('coins', 16) ?> Spesen</a><?php endif; ?>
      <a class="btn sm" href="?a=lapdf&e=<?= $e['id'] ?>&y=<?= $y ?>" target="_blank"><?= icon('doc', 16) ?> Lohnausweis <?= $y ?></a>
      <?php if ($e['emp_email']): ?><form class="inline" method="post" data-confirm="Lohnausweis <?= $y ?> an <?= h($e['emp_email']) ?> senden?"><?= hidden(['a' => 'la_mail', 'e' => $e['id'], 'y' => $y]) ?><button class="btn sm pri"><?= icon('mail', 16) ?> <?= $sent ? 'Erneut senden' : 'Per Mail senden' ?></button></form><?php endif; ?>
    <?php endif; ?>
  </div>
  <?php if (!$t['count']): ?><p class="mut small">Keine Abrechnungen in <?= $y ?>.</p><?php else: ?>
  <div class="grid-2">
    <div class="table-wrap"><table>
      <tr><th>Monat</th><th class="r">Std.</th><th class="r">Brutto</th><th class="r hide-sm">Abzüge</th><th class="r">Auszahlung</th></tr>
      <?php foreach ($t['months'] as $mm => $r): ?>
      <tr><td><a href="?p=month&e=<?= $e['id'] ?>&y=<?= $y ?>&m=<?= $mm ?>"><?= MONTHS_DE[$mm] ?></a> <?= $r['imported'] ? '<span class="chip hide-sm">übernommen</span>' : '' ?>
        <?php foreach ($r['rows'] as $rr): ?><a class="btn sm ghost" style="padding:2px 4px" href="?a=pdf&id=<?= $rr['id'] ?>" target="_blank" title="Lohnabrechnung"><?= icon('doc', 14) ?></a><?php endforeach; ?></td>
        <td class="r"><?= hrs($r['hours']) ?></td><td class="r"><?= chf($r['gross']) ?></td><td class="r hide-sm"><?= chf($r['ahv'] + $r['alv'] + $r['nbu'] + $r['tax']) ?></td><td class="r"><?= chf($r['payout']) ?></td></tr>
      <?php endforeach; ?>
      <tr class="tot"><td>Total</td><td class="r"><?= hrs($t['hours']) ?></td><td class="r"><?= chf($t['gross']) ?></td><td class="r hide-sm"><?= chf($z9 + $t['tax']) ?></td><td class="r"><?= chf($t['payout']) ?></td></tr>
    </table></div>
    <div>
      <h3 style="margin-top:0">Lohnausweis <?= $y ?></h3>
      <table class="small">
        <tr><td>Zeitraum</td><td class="r"><?= $t['from'] ? sprintf('01.%02d. – %02d.%02d.%d', $t['from'], last_day($y, $t['to']), $t['to'], $y) : '–' ?></td></tr>
        <tr><td>Ziff. 1 / 8 Bruttolohn</td><td class="r"><b><?= chf($t['gross']) ?></b></td></tr>
        <tr><td>Ziff. 9 AHV/IV/EO/ALV/NBUV</td><td class="r"><b><?= chf($z9) ?></b></td></tr>
        <tr><td>Ziff. 11 Nettolohn</td><td class="r"><b><?= chf($t['gross'] - $z9) ?></b></td></tr>
        <?php if ($t['spesen'] > 0): ?><tr><td>Ziff. 13.1.2 Spesen</td><td class="r"><?= chf($t['spesen']) ?></td></tr><?php endif; ?>
        <tr><td>Ziff. 15 Bemerkung</td><td class="r"><?= $e['emp_grade'] ? h($e['emp_grade']) . '%-Stelle.' : '' ?></td></tr>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php endforeach; ?>

<div class="grid">
  <div class="card">
    <div class="card-head"><h2>SVA Zürich – Lohndeklaration</h2><span class="chip"><?= $ord ? 'ordentliches Verfahren' : 'vereinfachtes Verfahren' ?></span></div>
    <div class="doc-tiles" style="margin-bottom:14px">
      <a class="doc-tile" href="?a=ahveasypdf&y=<?= $y ?>" target="_blank"><?= icon('doc', 22) ?><b>Werte für AHVeasy</b><span>nur die einzutragenden Werte</span></a>
      <?php if ($ord): ?><a class="doc-tile" href="?a=svapdf&y=<?= $y ?>" target="_blank"><?= icon('doc', 22) ?><b>Lohnbescheinigung</b><span>Löhne, Akonto und Saldo</span></a>
      <?php else: ?><a class="doc-tile" href="?a=svapdf&y=<?= $y ?>" target="_blank"><?= icon('doc', 22) ?><b>Formular ausgefüllt</b><span>«Lohndeklaration mit Steuerabzug»</span></a><?php endif; ?>
    </div>
    <table class="small">
      <tr><td>Abrechnungs-Nr.</td><td class="r"><?= h($s['sva_member_no']) ?></td></tr>
      <?php foreach ($people as [$e, $t]) if ($t['count']): ?><tr><td><?= h(emp_last($e) . ' ' . emp_firstnames($e)) ?><div class="mut"><?= h($e['emp_ahv']) ?> · <?= $t['from'] ? sprintf('%02d–%02d', $t['from'], $t['to']) : '' ?></div></td><td class="r"><?= chf($t['gross']) ?></td></tr><?php endif; ?>
      <?php if ($ord): $exp = sva_expected($all); $ak = sva_akonto_total($y); ?>
      <tr class="tot"><td>AHV-/FAK-/ALV-pflichtig</td><td class="r"><?= chf($all['gross']) ?></td></tr>
      <tr><td>Beiträge gemäss Abrechnungen ca.</td><td class="r"><?= chf($exp) ?></td></tr>
      <tr><td>Akontobeiträge bezahlt</td><td class="r"><?= chf($ak) ?></td></tr>
      <tr class="tot"><td><?= $exp >= $ak ? 'Nachzahlung ca.' : 'Gutschrift ca.' ?></td><td class="r"><?= chf(abs($exp - $ak)) ?></td></tr>
      <?php else: ?>
      <tr class="tot"><td>AHV-/FAK-/ALV-/steuerpflichtig</td><td class="r"><?= chf($all['gross']) ?></td></tr>
      <tr><td>Steuerabzug total</td><td class="r"><?= chf($all['tax']) ?></td></tr>
      <tr><td>Erwartete Rechnung ca.</td><td class="r"><?= chf(sva_expected($all)) ?></td></tr>
      <?php endif; ?>
    </table>
    <?php if ($ord): ?>
    <h3 id="akonto">Akontobeiträge <?= $y ?></h3>
    <p class="small mut">Bezahlte Akontorechnungen der SVA erfassen – daraus ergibt sich die erwartete Nachzahlung oder Gutschrift nach der Lohndeklaration.</p>
    <?php $akRows = sva_akonto($y); if ($akRows): ?>
    <table class="small">
      <?php foreach ($akRows as $r): ?><tr><td><?= fmt_date($r['paid_on']) ?> <span class="mut"><?= h((string)$r['note']) ?></span></td><td class="r"><?= chf((float)$r['amount']) ?>
        <form class="inline" method="post" data-confirm="Akontobeitrag löschen?"><?= hidden(['a' => 'akonto_del', 'id' => $r['id'], 'y' => $y]) ?><button class="btn sm ghost" title="Löschen"><?= icon('x', 14) ?></button></form></td></tr><?php endforeach; ?>
    </table>
    <?php endif; ?>
    <form method="post" class="row" style="flex-wrap:wrap;gap:8px;margin-top:8px"><?= hidden(['a' => 'akonto_add', 'y' => $y]) ?>
      <div class="field" style="flex:0 1 150px"><label>Bezahlt am</label><input type="date" name="paid_on" required value="<?= date('Y') == $y ? date('Y-m-d') : "$y-12-31" ?>"></div>
      <div class="field" style="flex:0 1 120px"><label>Betrag CHF</label><input type="number" name="amount" step="0.05" min="0" required></div>
      <div class="field" style="flex:1 1 140px"><label>Bemerkung</label><input name="note" placeholder="z. B. 1. Quartal"></div>
      <div class="field" style="flex:0 0 auto;align-self:flex-end"><button class="btn"><?= icon('plus') ?> Erfassen</button></div>
    </form>
    <?php endif; ?>
  </div>
  <div class="card">
    <div class="card-head"><h2>UVG <?= h($s['uvg_insurer']) ?></h2></div>
    <table class="small">
      <tr><td>Vertrag</td><td class="r"><?= h($s['uvg_contract']) ?></td></tr>
      <tr><td>UVG-Lohnsumme</td><td class="r"><b><?= chf($all['gross']) ?></b></td></tr>
      <tr><td>Prämie BU (Schätzung)</td><td class="r"><?= chf($all['ag']['uvg']) ?></td></tr>
    </table>
  </div>
</div>
</div>
<div data-panel="close">
<?php if ($all['count']): ?>
<div class="card" id="abschluss">
  <?php if (!$showClose): ?><div class="notice info"><?= icon('alert') ?><div>Der Jahresabschluss steht ab Dezember an. Die Liste zeigt schon jetzt, was dann zu tun ist.</div></div><?php endif; ?>
  <div class="card-head"><h2>Jahresabschluss <?= $y ?></h2><?= $nOpen ? '<span class="chip warn">' . $nOpen . ' offen</span>' : '<span class="chip ok">' . icon('check', 14) . ' erledigt</span>' ?></div>
  <div class="checklist">
  <?php foreach ($items as [$key, $title, $detail, $done, $manual, $link]): ?>
    <div class="ck <?= $done ? 'done' : '' ?>">
      <?php if ($manual || ($done && setting("_close_{$y}_$key") !== '')): ?>
        <form method="post" class="inline"><?= hidden(['a' => 'close_toggle', 'y' => $y, 'key' => $key === 'la' ? 'la_all' : $key]) ?><button class="ck-box" title="<?= $done ? 'Wieder öffnen' : 'Erledigt' ?>"><?= $done ? icon('check', 16) : '' ?></button></form>
      <?php else: ?><span class="ck-box auto" title="automatisch geprüft"><?= $done ? icon('check', 16) : '' ?></span><?php endif; ?>
      <div style="flex:1"><b><?= h($title) ?></b><div class="small mut"><?= h($detail) ?></div></div>
      <a class="btn sm ghost" href="<?= h($link) ?>"><?= icon('right', 16) ?></a>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<?php else: ?><div class="card"><div class="empty">Für <?= $y ?> gibt es noch keine Abrechnungen.</div></div><?php endif; ?>
</div>

<?php require_once __DIR__ . '/ahveasy.php'; $av = ahveasy_data($y);
$avStep = function (int $n, string $title, string $where, array $rows, string $hint = '') { ?>
  <div class="av-step">
    <div class="av-step-h"><span class="av-n"><?= $n ?></span><div><b><?= h($title) ?></b><span><?= h($where) ?></span></div></div>
    <table class="av"><?php foreach ($rows as [$k, $v]): ?><tr><td><?= h($k) ?></td><td class="r"><?php if ($v !== '' && $v !== '–'): ?><button type="button" class="copy" data-copy="<?= h($v) ?>" title="Kopieren"><?= h($v) ?></button><?php elseif ($v === '–'): ?><span class="mut">–</span><?php else: ?><span class="chip warn">fehlt</span><?php endif; ?></td></tr><?php endforeach; ?></table>
    <?php if ($hint !== ''): ?><p class="small mut av-hint"><?= h($hint) ?></p><?php endif; ?>
  </div>
<?php }; ?>
<div class="card" id="ahveasy" data-panel="ahv">
  <div class="card-head"><h2>AHVeasy – Lohndeklaration <?= $y ?></h2><a class="btn sm" href="?a=ahveasypdf&y=<?= $y ?>" target="_blank"><?= icon('print', 16) ?> PDF</a></div>
  <p class="small mut">In der Reihenfolge der AHVeasy-Masken. Ein Klick auf einen Wert kopiert ihn – danach in AHVeasy einfügen. Im Kanton Zürich ist nur die manuelle Erfassung möglich.</p>
  <?php if ($av['warn']): ?><div class="notice warn"><?= icon('alert') ?><div><b>Noch nicht vollständig:</b> <?= h(implode(' · ', $av['warn'])) ?>. Die Werte sind erst nach der letzten Abrechnung des Jahres definitiv.</div></div><?php endif; ?>
  <?php if (!$av['people']): ?><p class="mut">Für <?= $y ?> gibt es noch keine Lohnabrechnungen.</p><?php else: ?>
  <div class="av-steps">
    <?php $avStep(1, 'Übersicht', 'Lohndeklaration → Übersicht', $av['start'], 'Danach «Weiter».');
    $n = 2;
    foreach ($av['people'] as $pp) {
        $avStep($n, 'Mitarbeiterstamm – ' . $pp['name'], 'Mitarbeiter → Person öffnen', $pp['stamm'], 'Weicht etwas ab: in AHVeasy mit dem Stift bzw. «Aktionen» korrigieren.');
        $avStep($n + 1, 'Erfassung – Lohndaten ' . $y, 'Lohndeklaration → Erfassung', $pp['lohn'], $pp['tax'] > 0 ? 'Abgezogene Steuer zur Kontrolle: CHF ' . number_format($pp['tax'], 2, '.', '’') . ' – berechnet die SVA selbst.' : '');
        $n += 2;
    }
    $avStep($n, 'Rekapitulation – Lohnsummen', 'Lohndeklaration → Rekapitulation', $av['recap'], 'Diese Summen zeigt AHVeasy zur Kontrolle – sie müssen übereinstimmen.');
    $avStep($n + 1, 'Kontaktdaten', 'Lohndeklaration → Kontaktdaten', $av['contact'], 'Absenden und die Bestätigung unter Dokumente ablegen.'); ?>
  </div>
  <?php endif; ?>
</div>
<?php page_foot();
