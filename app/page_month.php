<?php
if (!$E) { page_head('Monat', 'month'); echo '<div class="card empty">Noch keine Mitarbeitenden. <a href="?p=person&id=0">Jetzt erfassen</a></div>'; page_foot(); return; }
$y = $Y; $m = $M;
$prev = $m === 1 ? [$y - 1, 12] : [$y, $m - 1];
$next = $m === 12 ? [$y + 1, 1] : [$y, $m + 1];
$entries = entries_for($E['id'], $y, $m);
$extras = extras_for($E['id'], $y, $m);
$slip = payslip_for($E['id'], $y, $m);
$recur = $slip ? [] : recurring_for((int)$E['id'], $y, $m);
$d = $slip ? payslip_data_full($slip) : preview_month($E, $y, $m);
$locked = $slip !== null;
$imported = $slip && $slip['imported'];
$edit = null;
foreach ($entries as $en) if ((int)$en['id'] === (int)($_GET['edit'] ?? 0)) $edit = $en;
$showForm = $edit || isset($_GET['add']);
$suggest = date('Y-m') === sprintf('%04d-%02d', $y, $m) ? date('Y-m-d') : sprintf('%04d-%02d-01', $y, $m);
$back = $q();
$hours = (float)$d['hours'];
$absences = absences_for((int)$E['id'], $y, $m);
$hasPay = $hours > 0 || (float)($d['abs_pay'] ?? 0) > 0;
$hasExp = array_sum(array_map(fn($x) => (float)$x['expense'], $entries)) != 0 || (float)($d['spesen'] ?? 0) != 0;

// Schritt im Ablauf: 0 leer, 1 Stunden da, 2 abgerechnet, 3 Zahlungsdatei erstellt, 4 bezahlt
$step = $slip ? ($slip['paid_at'] || $imported ? 4 : ($slip['pain_at'] ? 3 : 2)) : ($hasPay ? 1 : 0);
$isPast = sprintf('%04d-%02d', $y, $m) < date('Y-m');

page_head(emp_first($E) . ' · ' . MONTHS_DE[$m] . " $y", 'month');
?>
<div class="month-top">
  <div class="emp-switch">
    <?php foreach ($EMPS as $x): if (!$x['active'] && $x['id'] !== $E['id']) continue; ?>
      <a href="<?= h($q(['e' => $x['id']])) ?>" class="<?= $x['id'] === $E['id'] ? 'on' : '' ?>"><?= avatar($x, 28) ?><?= h(emp_first($x)) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="mnav">
    <a href="<?= h($q(['y' => $prev[0], 'm' => $prev[1]])) ?>" title="Vormonat"><?= icon('left') ?></a>
    <b><?= MONTHS_DE[$m] . " $y" ?></b>
    <a href="<?= h($q(['y' => $next[0], 'm' => $next[1]])) ?>" title="Nächster Monat"><?= icon('right') ?></a>
  </div>
</div>

<ol class="steps">
  <?php foreach (['Stunden erfassen', 'Abrechnung erstellen', 'Zahlungsdatei an Bank', 'Bezahlt'] as $i => $label):
    $n = $i + 1;
    $state = $step >= $n ? 'done' : ($step === $n - 1 ? 'now' : ''); ?>
    <li class="<?= $state ?>"><span><?= $state === 'done' ? icon('check', 14) : $n ?></span><?= $label ?></li>
  <?php endforeach; ?>
</ol>

<div class="next card">
  <?php if ($imported): ?>
    <div class="next-ic ok"><?= icon('check', 22) ?></div>
    <div class="next-body"><h2>Extern abgerechnet und bezahlt</h2><p>Übernommen sind die Summen für Jahresübersicht und Lohnausweis.</p></div>
    <a class="btn" href="?a=pdf&id=<?= $slip['id'] ?>" target="_blank"><?= icon('doc') ?> Lohnabrechnung</a>

  <?php elseif ($step === 0): ?>
    <div class="next-ic"><?= icon('clock', 22) ?></div>
    <div class="next-body"><h2>Noch keine Stunden</h2><p><?= h(emp_first($E)) ?> erfasst sie per QR-Code – oder du trägst sie hier ein.</p></div>
    <a class="btn pri" href="<?= h($q(['add' => 1])) ?>#form"><?= icon('plus') ?> Stunden eintragen</a>

  <?php elseif ($step === 1): ?>
    <div class="next-ic"><?= icon('doc', 22) ?></div>
    <div class="next-body"><h2><?= $isPast ? 'Bereit zum Abrechnen' : 'Monat läuft noch' ?></h2>
      <p><?= hrs($hours) ?> Std. erfasst · Auszahlung <b>CHF <?= chf((float)$d['payout']) ?></b><?= $isPast ? '' : ' · abrechnen am Monatsende' ?></p>
      <?php $mp = array_filter($entries, fn($x) => ($x['exp_status'] ?? '') === 'pending'); if ($mp): ?><p class="small" style="color:var(--warn);margin-top:4px"><?= icon('alert', 14) ?> <?= count($mp) ?> Spesen (CHF <?= chf(array_sum(array_column($mp, 'expense'))) ?>) noch nicht genehmigt – sie sind in der Auszahlung nicht enthalten. Unten bei den Einträgen genehmigen.</p><?php endif; ?></div>
    <form method="post" class="next-form"><?= hidden(['a' => 'payslip_create', 'e' => $E['id'], 'y' => $y, 'm' => $m, 'back' => $back]) ?>
      <label class="mini">Zahltag<input type="date" name="pay_date" value="<?= default_pay_date($y, $m) ?>" required></label>
      <?php if ($E['emp_email']): ?><label class="switch sm"><input type="checkbox" name="send" value="1" <?= setting('mail_payslip') === '1' ? 'checked' : '' ?>><span class="track"></span><span>an <?= h(emp_first($E)) ?> mailen</span></label><?php endif; ?>
      <button class="btn pri"><?= icon('check') ?> Abrechnung erstellen</button>
    </form>

  <?php elseif ($step === 2): ?>
    <div class="next-ic"><?= icon('bank', 22) ?></div>
    <div class="next-body"><h2>Zahlungsdatei hochladen</h2><p>CHF <?= chf((float)$d['payout']) ?> am <?= fmt_date($slip['pay_date']) ?> – Datei im E-Banking unter «Zahlungen» hochladen.</p></div>
    <a class="btn pri" href="?a=pain&id=<?= $slip['id'] ?>"><?= icon('download') ?> Zahlungsdatei (pain.001)</a>

  <?php elseif ($step === 3): ?>
    <div class="next-ic"><?= icon('bank', 22) ?></div>
    <div class="next-body"><h2>Zahlung im E-Banking visieren</h2><p>Zahlungsdatei am <?= date('d.m.Y', strtotime($slip['pain_at'])) ?> erstellt · Zahltag <?= fmt_date($slip['pay_date']) ?></p></div>
    <div class="btn-row" style="margin:0">
      <a class="btn" href="?a=pain&id=<?= $slip['id'] ?>" title="Falls die Datei verloren ging oder fehlerhaft war"><?= icon('download') ?> Zahlungsdatei erneut</a>
      <form method="post" class="inline"><?= hidden(['a' => 'payslip_paid', 'id' => $slip['id'], 'back' => $back]) ?><button class="btn pri"><?= icon('check') ?> Als bezahlt markieren</button></form>
    </div>

  <?php else: ?>
    <div class="next-ic ok"><?= icon('check', 22) ?></div>
    <div class="next-body"><h2>Erledigt</h2><p>CHF <?= chf((float)$d['payout']) ?> bezahlt am <?= fmt_date($slip['pay_date']) ?><?= $slip['emailed_at'] ? ' · Abrechnung gemailt' : '' ?></p></div>
  <?php endif; ?>
</div>

<?php if ($step > 0): ?>
<div class="kpis three">
  <div class="kpi"><span class="k-ic"><?= icon('clock', 20) ?></span><div><b><?= hrs($hours) ?></b><span>Stunden<?= !$imported ? ' · ' . (int)($d['visits'] ?? count($entries)) . ' Einsätze' : '' ?></span></div></div>
  <div class="kpi"><span class="k-ic"><?= icon('coins', 20) ?></span><div><b><?= chf((float)$d['gross']) ?></b><span>Bruttolohn</span></div></div>
  <div class="kpi"><span class="k-ic"><?= icon('bank', 20) ?></span><div><b><?= chf((float)$d['payout']) ?></b><span>Auszahlung</span></div></div>
</div>
<?php endif; ?>

<div class="grid-2">
<div>
  <div class="card" id="form">
    <div class="card-head"><h2>Arbeitszeiten</h2>
      <?php if (!$locked && !$showForm): ?><a class="btn sm pri" href="<?= h($q(['add' => 1])) ?>#form"><?= icon('plus', 16) ?> Eintragen</a><?php endif; ?>
    </div>

    <?php if ($showForm && !$locked): ?>
    <form method="post" enctype="multipart/form-data" class="entry-form"><?= hidden(['a' => 'entry_save', 'e' => $E['id'], 'id' => $edit['id'] ?? '']) ?>
      <div class="row">
        <div class="field"><label>Datum</label><input type="date" name="date" required value="<?= h($edit['date'] ?? $suggest) ?>"></div>
        <div class="field"><label>Von</label><input type="time" name="time_from" value="<?= h($edit ? (string)$edit['time_from'] : $E['work_start']) ?>"></div>
        <div class="field"><label>Bis</label><input type="time" name="time_to" value="<?= h($edit ? (string)$edit['time_to'] : add_hours($E['work_start'], (float)$E['work_hours'])) ?>"></div>
      </div>
      <details <?= $edit && ($edit['pause_min'] || !$edit['time_from'] || (float)$edit['expense'] || $edit['note']) ? 'open' : '' ?>>
        <summary>Pause, Stunden direkt, Auslagen, Quittung, Notiz</summary>
        <div class="row">
          <div class="field"><label>Pause (Min.)</label><input type="number" name="pause_min" min="0" value="<?= h((string)($edit['pause_min'] ?? 0)) ?>"></div>
          <div class="field"><label>oder Stunden direkt</label><input name="hours" inputmode="decimal" placeholder="<?= h($E['work_hours']) ?>" value="<?= $edit && !$edit['time_from'] ? h((string)$edit['hours']) : '' ?>"></div>
        </div>
        <div class="row">
          <div class="field" style="flex:0 0 130px"><label>Auslagen CHF</label><input name="expense" inputmode="decimal" value="<?= $edit && (float)$edit['expense'] ? h((string)$edit['expense']) : '' ?>"></div>
          <div class="field"><label>wofür</label><input name="expense_note" value="<?= h($edit['expense_note'] ?? '') ?>"></div>
        </div>
        <div class="field"><input type="file" name="receipt" accept="image/*,application/pdf" data-drop data-title="Quittung hierher ziehen" data-sub="Foto oder PDF">
          <?php if (!empty($edit['receipt'])): ?><div class="hint">Vorhanden: <a href="?a=receipt&id=<?= $edit['id'] ?>" target="_blank"><?= h($edit['receipt_name'] ?: 'Quittung') ?></a> – eine neue Datei ersetzt sie.</div><?php endif; ?></div>
        <div class="field"><label>Notiz</label><input name="note" value="<?= h($edit['note'] ?? '') ?>"></div>
      </details>
      <div class="btn-row"><button class="btn pri"><?= icon('check') ?> Speichern</button><a class="btn ghost" href="<?= h($q()) ?>">Abbrechen</a></div>
    </form>
    <?php endif; ?>

    <?php if (!$entries): ?>
      <div class="empty small"><?= $imported ? 'Für übernommene Monate gibt es keine tagesgenauen Zeiten.' : 'Noch keine Einträge.' ?></div>
    <?php else: ?>
      <div class="elist">
      <?php foreach ($entries as $en): $t = strtotime($en['date']); ?>
        <div class="erow <?= $edit && (int)$edit['id'] === (int)$en['id'] ? 'sel' : '' ?>">
          <div class="dbox"><b><?= date('j', $t) ?></b><span><?= WD_DE[(int)date('N', $t)] ?></span></div>
          <div class="einfo">
            <b><?= $en['time_from'] ? h($en['time_from'] . '–' . $en['time_to']) : 'ohne Zeiten' ?></b><?= $en['pause_min'] ? ' <span class="mut small">−' . (int)$en['pause_min'] . ' Min.</span>' : '' ?>
            <?php if ($en['source'] === 'emp'): ?><span class="chip" title="selbst erfasst"><?= h(emp_first($E)) ?></span><?php endif; ?>
            <?php if ($en['note'] || (float)$en['expense']): ?><div class="small mut">
              <?= h($en['note']) ?>
              <?php if ((float)$en['expense']): ?><?= $en['note'] ? ' · ' : '' ?>Auslagen CHF <?= chf((float)$en['expense']) ?> <?= h($en['expense_note']) ?>
                <?= $en['receipt'] ? '<a href="?a=receipt&id=' . $en['id'] . '" target="_blank">' . icon('doc', 13) . ' Quittung</a>' : '<span class="chip warn">ohne Quittung</span>' ?> <?= exp_chip($en) ?><?php endif; ?>
              <?php if (($en['exp_status'] ?? '') === 'rejected' && $en['exp_reason']): ?><div style="color:var(--err)">Abgelehnt: <?= h($en['exp_reason']) ?></div><?php endif; ?>
            </div>
            <?php if (!$locked && ($en['exp_status'] ?? '') === 'pending'): ?><div class="exp-act" style="margin-top:6px"><?= exp_buttons($en, $back, emp_first($E)) ?></div><?php endif; ?>
            <?php endif; ?>
          </div>
          <div class="ehrs"><?= hrs((float)$en['hours']) ?><small>Std.</small></div>
          <?php if (!$locked): ?><div class="eact">
            <a class="btn sm ghost" href="<?= h($q(['edit' => $en['id']])) ?>#form" title="Bearbeiten"><?= icon('edit', 16) ?></a>
            <form class="inline" method="post" data-confirm="Eintrag löschen?"><?= hidden(['a' => 'entry_del', 'id' => $en['id'], 'e' => $E['id'], 'back' => $back]) ?><button class="btn sm ghost danger" title="Löschen"><?= icon('trash', 16) ?></button></form>
          </div><?php endif; ?>
        </div>
      <?php endforeach; ?>
      </div>
      <div class="etotal"><span>Total</span><b><?= hrs(array_sum(array_column($entries, 'hours'))) ?> Std.</b></div>
    <?php endif; ?>

    <?php if (!$locked || $absences):
      [$sw, $sy, $sfrom] = sick_pay_weeks($E, ym_first($y, $m));
      $usedSick = 0;
      if ($sfrom) { $st = db()->prepare("SELECT COUNT(DISTINCT date) FROM absences WHERE employee_id=? AND kind='krank' AND pct>0 AND date>=? AND date<=?"); $st->execute([$E['id'], $sfrom, sprintf('%04d-%02d-%02d', $y, $m, last_day($y, $m))]); $usedSick = (int)$st->fetchColumn(); } ?>
    <details class="extras" id="abs" <?= $absences ? 'open' : '' ?>>
      <summary>Absenzen <span class="mut">(Krankheit, Unfall, Ferien)</span><?= $absences ? ' · ' . count($absences) : '' ?></summary>
      <?php foreach ($absences as $a): ?>
        <div class="xrow"><span class="chip <?= $a['kind'] === 'ferien' ? 'info' : 'warn' ?>"><?= h(ABSENCE_KINDS[$a['kind']] ?? $a['kind']) ?></span>
          <span style="flex:1"><?= fmt_date($a['date']) ?> · <?= hrs((float)$a['hours']) ?> Std.<?= (float)$a['pct'] > 0 ? ' · Lohn ' . (float)$a['pct'] . ' %' : ($a['kind'] === 'ferien' ? ' · mit Ferienzuschlag abgegolten' : ' · ohne Lohn') ?><?= $a['note'] ? ' <span class="small mut">· ' . h($a['note']) . '</span>' : '' ?></span>
          <?php if (!$locked): ?><form class="inline" method="post" data-confirm="Absenz löschen?"><?= hidden(['a' => 'absence_del', 'id' => $a['id'], 'e' => $E['id'], 'back' => $q() . '#abs']) ?><button class="btn sm ghost danger"><?= icon('trash', 16) ?></button></form><?php endif; ?></div>
      <?php endforeach; ?>
      <?php if (!$locked): $avg = avg_hours_per_visit($E, ym_first($y, $m)); ?>
      <form method="post" style="margin-top:8px"><?= hidden(['a' => 'absence_add', 'e' => $E['id'], 'back' => $q() . '#abs']) ?>
        <div class="g12">
          <div class="span-6"><div class="field"><label>Datum</label><input type="date" name="date" required value="<?= h($suggest) ?>"></div></div>
          <div class="span-6"><div class="field"><label>Art</label><select name="kind">
            <?php foreach (ABSENCE_KINDS as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div></div>
          <div class="span-6"><div class="field"><label>Stunden</label><input name="hours" inputmode="decimal" value="<?= h(number_format($avg, 2, '.', '')) ?>"></div></div>
          <div class="span-6"><div class="field"><label>Lohn %</label><input name="pct" inputmode="decimal" value="" placeholder="automatisch nach Regeln"><div class="hint">Leer = Vorschlag nach den Regeln (Einstellungen → Absenzen bzw. bei der Person)</div></div></div>
          <div class="span-12"><div class="field"><label>Notiz</label><input name="note" placeholder="z. B. Arztzeugnis vorhanden"></div></div>
        </div>
        <button class="btn"><?= icon('plus') ?> Absenz erfassen</button>
      </form>
      <?php $ar = abs_rules($E, ym_first($y, $m)); $ent = abs_entitlement($E, ym_first($y, $m)); ?>
      <p class="small mut" style="margin-top:8px">Stunden = was sie an diesem Tag gearbeitet hätte (Vorschlag: Durchschnitt der letzten 6 Monate). Lohn % leer lassen = Vorschlag nach den Regeln:
        <?= $ar['sick_ktg'] ? 'Krankheit mit KTG: ' . (float)$ar['sick_wait_pct'] . ' % während ' . (int)$ar['sick_wait'] . ' Tagen Wartefrist, danach Taggeld der Versicherung' : 'Krankheit ohne KTG: ' . (float)$ar['sick_pct'] . ' % nach ' . ['zh' => 'Zürcher', 'be' => 'Berner', 'bs' => 'Basler'][$ar['scale']] . ' Skala' ?>;
        Unfall: <?= (float)$ar['acc_wait_pct'] ?> % am Unfalltag und 2 Folgetagen, danach <?= $ar['acc_employer'] ? (float)$ar['acc_after_pct'] . ' % durch euch (Taggeld an euch)' : 'Taggeld der Unfallversicherung' ?>.
        Ferien sind beim Stundenlohn mit dem Ferienzuschlag bereits bezahlt (0 %). <a href="?p=settings&tab=Absenzen">Regeln anpassen</a>
      <?php if ($ent && !$ar['sick_ktg']): ?><br>Anspruch bei Krankheit: <?= $ent[3] ? "<b>{$ent[0]} Wochen</b> im {$ent[1]}. Dienstjahr (= {$ent[3]} Arbeitstage), bisher <b>$usedSick Tag(e)</b> beansprucht" : 'noch keiner (erste 3 Monate)' ?>.<?php endif; ?></p>
      <?php endif; ?>
    </details>
    <?php endif; ?>

    <?php if (!$locked || $extras || $recur): ?>
    <details class="extras" <?= $extras || $recur ? 'open' : '' ?>>
      <summary>Weitere Positionen <span class="mut">(Zulage, Spesen, Abzug)</span><?= $extras || $recur ? ' · ' . (count($extras) + count($recur)) : '' ?></summary>
      <?php foreach ($recur as $x): ?>
        <div class="xrow"><span class="chip info"><?= RECURRING_KINDS[$x['kind']] ?></span><span style="flex:1"><?= h($x['label']) ?> <span class="small mut">· wiederkehrend</span></span><b><?= chf((float)$x['amount']) ?></b>
          <a class="btn sm ghost" href="?p=person&id=<?= $E['id'] ?>#lohn" title="Bei der Person bearbeiten"><?= icon('edit', 16) ?></a></div>
      <?php endforeach; ?>
      <?php foreach ($extras as $x): ?>
        <div class="xrow"><span class="chip"><?= ['spesen' => 'Spesen', 'zulage' => 'Zulage', 'abzug' => 'Abzug'][$x['kind']] ?></span><span style="flex:1"><?= h($x['label']) ?></span><b><?= chf((float)$x['amount']) ?></b>
          <?php if (!$locked): ?><form class="inline" method="post"><?= hidden(['a' => 'extra_del', 'id' => $x['id'], 'e' => $E['id'], 'y' => $y, 'm' => $m, 'back' => $back]) ?><button class="btn sm ghost danger"><?= icon('trash', 16) ?></button></form><?php endif; ?></div>
      <?php endforeach; ?>
      <?php if (!$locked): ?>
      <form method="post" class="row" style="margin-top:8px"><?= hidden(['a' => 'extra_add', 'e' => $E['id'], 'y' => $y, 'm' => $m, 'back' => $back]) ?>
        <div class="field" style="flex:0 0 140px"><select name="kind"><option value="zulage">Zulage</option><option value="spesen">Spesen</option><option value="abzug">Abzug</option></select></div>
        <div class="field"><input name="label" placeholder="z. B. Weihnachtsgeld"></div>
        <div class="field" style="flex:0 0 100px"><input name="amount" inputmode="decimal" placeholder="CHF"></div>
        <div class="field" style="flex:0 0 auto"><button class="btn"><?= icon('plus') ?></button></div>
      </form>
      <?php endif; ?>
    </details>
    <?php endif; ?>
  </div>
</div>

<div>
  <?php if ($hasPay || $slip): ?>
  <div class="card">
    <div class="card-head"><h2><?= $slip ? 'Abrechnung' : 'Vorschau' ?></h2></div>
    <div class="sum">
      <div><span>Bruttolohn</span><b><?= chf((float)$d['gross']) ?></b></div>
      <div><span>Abzüge (AHV, ALV<?= (float)$d['tax'] ? ', Steuer' : '' ?>)</span><b>−<?= chf((float)$d['total_ded']) ?></b></div>
      <?php if ((float)$d['spesen']): ?><div><span>Spesen</span><b>+<?= chf((float)$d['spesen']) ?></b></div><?php endif; ?>
      <div class="tot"><span>Auszahlung</span><b>CHF <?= chf((float)$d['payout']) ?></b></div>
    </div>
    <details>
      <summary>Alle Positionen und Arbeitgeberbeiträge</summary>
      <table class="small">
        <?php foreach (norm_lines($d['lines']) as $l): ?>
          <tr><td><?= h($l[1]) ?></td><td class="r mut"><?= $l[3] !== null ? h(rtrim(rtrim(number_format((float)$l[3], 3), '0'), '.')) . ' %' : ($l[4] !== null ? hrs((float)$l[4]) . ' × ' . chf((float)$l[2]) : '') ?></td><td class="r"><?= chf((float)$l[5]) ?></td></tr>
        <?php endforeach; ?>
      </table>
      <?php if (!empty($d['ag'])): ?><p class="small mut">Arbeitgeber: AHV <?= chf($d['ag']['ahv']) ?> · ALV <?= chf($d['ag']['alv']) ?> · VK <?= chf($d['ag']['vk']) ?> · FAK <?= chf($d['ag']['fak']) ?> · UVG <?= chf($d['ag']['uvg']) ?> = <b><?= chf($d['ag_total']) ?></b></p><?php endif; ?>
    </details>
  </div>
  <?php endif; ?>

  <?php if ($slip || $entries): ?>
  <div class="card">
    <div class="card-head"><h2>Unterlagen</h2></div>
    <div class="doc-tiles">
      <?php if ($slip): ?><a class="doc-tile" href="?a=pdf&id=<?= $slip['id'] ?>" target="_blank"><?= icon('doc', 22) ?><b>Lohnabrechnung</b><span><?= $imported ? 'Kopie (übernommen)' : 'PDF' ?></span></a>
      <?php elseif ($hasPay): ?><a class="doc-tile" href="?a=draftpdf&e=<?= $E['id'] ?>&y=<?= $y ?>&m=<?= $m ?>" target="_blank"><?= icon('doc', 22) ?><b>Lohnabrechnung</b><span>Entwurf</span></a><?php endif; ?>
      <?php if ($entries): ?><a class="doc-tile" href="?a=hourspdf&e=<?= $E['id'] ?>&y=<?= $y ?>&m=<?= $m ?>" target="_blank"><?= icon('clock', 22) ?><b>Arbeitszeiten</b><span><?= count($entries) ?> Tage</span></a><?php endif; ?>
      <?php if ($hasExp): ?><a class="doc-tile" href="?a=spesenpdf&e=<?= $E['id'] ?>&y=<?= $y ?>&m=<?= $m ?>" target="_blank"><?= icon('coins', 22) ?><b>Spesen</b><span>mit Quittungen</span></a><?php endif; ?>
    </div>
    <p class="small" style="margin:12px 0 0"><a href="?a=hourspdf&e=<?= $E['id'] ?>&y=<?= $y ?>" target="_blank"><?= icon('print', 14) ?> Arbeitszeiten ganzes Jahr <?= $y ?></a></p>
  </div>
  <?php endif; ?>

  <?php if ($slip && $imported): ?>
  <details class="card more">
    <summary>Weitere Aktionen</summary>
    <div class="btn-row" style="margin-top:12px">
      <a class="btn sm" href="?a=pdf&id=<?= $slip['id'] ?>" target="_blank"><?= icon('doc', 16) ?> Lohnabrechnung (Kopie)</a>
      <?php if ($E['emp_email']): ?><form class="inline" method="post"><?= hidden(['a' => 'payslip_mail', 'id' => $slip['id'], 'back' => $back]) ?><button class="btn sm"><?= icon('mail', 16) ?> Kopie an <?= h(emp_first($E)) ?> mailen</button></form><?php endif; ?>
      <form class="inline" method="post" data-confirm="Übernommenen Monat löschen? Danach kann er hier neu abgerechnet werden. Achtung: Er wurde bereits extern bezahlt."><?= hidden(['a' => 'payslip_del', 'id' => $slip['id'], 'back' => $back]) ?><button class="btn sm danger"><?= icon('trash', 16) ?> Übernommene Daten löschen</button></form>
    </div>
    <p class="small mut" style="margin:10px 0 0">Extern abgerechnet und bezahlt – eine Zahlungsdatei gibt es dafür nicht.</p>
  </details>
  <?php endif; ?>
  <?php if ($slip && !$imported): ?>
  <details class="card more">
    <summary>Weitere Aktionen</summary>
    <div class="btn-row" style="margin-top:12px">
      <form class="inline" method="post"><?= hidden(['a' => 'payslip_mail', 'id' => $slip['id'], 'back' => $back]) ?><button class="btn sm"><?= icon('mail', 16) ?> <?= $slip['emailed_at'] ? 'Erneut mailen' : 'An ' . h(emp_first($E)) . ' mailen' ?></button></form>
      <a class="btn sm" href="?a=pain&id=<?= $slip['id'] ?>"><?= icon('download', 16) ?> Zahlungsdatei <?= $slip['pain_at'] ? 'erneut herunterladen' : 'herunterladen' ?></a>
      <?php if ($slip['paid_at']): ?><form class="inline" method="post"><?= hidden(['a' => 'payslip_paid', 'id' => $slip['id'], 'undo' => 1, 'back' => $back]) ?><button class="btn sm">«bezahlt» zurücknehmen</button></form><?php endif; ?>
      <form class="inline" method="post" data-confirm="Abrechnung löschen und Monat wieder öffnen?"><?= hidden(['a' => 'payslip_del', 'id' => $slip['id'], 'back' => $back]) ?><button class="btn sm danger"><?= icon('trash', 16) ?> Abrechnung löschen</button></form>
    </div>
    <?php if ($slip['pain_at']): ?><p class="small" style="margin:10px 0 0;color:var(--warn)">Zahlungsdatei erneut hochladen nur, wenn die erste im eBanking gelöscht oder nicht ausgeführt wurde – sonst wird doppelt bezahlt.</p><?php endif; ?>
    <p class="small mut" style="margin:10px 0 0">Mail: <?= $slip['emailed_at'] ? date('d.m.Y H:i', strtotime($slip['emailed_at'])) : 'nicht gesendet' ?> · Zahlungsdatei: <?= $slip['pain_at'] ? date('d.m.Y H:i', strtotime($slip['pain_at'])) : 'noch nicht erstellt' ?></p>
  </details>
  <?php endif; ?>
</div>
</div>
<?= exp_reject_dialog() ?>
<?php page_foot();
