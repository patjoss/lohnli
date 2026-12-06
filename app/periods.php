<?php
declare(strict_types=1);

/** Wiederkehrende Zulagen/Abzüge/Spesen einer Person */
function recurring_card(int $eid, string $back): string
{
    $st = db()->prepare('SELECT * FROM recurring WHERE employee_id=? ORDER BY valid_from, id');
    $st->execute([$eid]);
    $rows = $st->fetchAll();
    $today = date('Y-m-01');
    ob_start(); ?>
    <?php if ($rows): ?><div class="table-wrap"><table class="small">
      <tr><th>Art</th><th>Bezeichnung</th><th>Zeitraum</th><th class="r">CHF / Monat</th><th></th></tr>
      <?php foreach ($rows as $r): $active = $r['valid_from'] <= $today && (!$r['valid_to'] || $r['valid_to'] >= $today); ?>
      <tr class="<?= $active ? '' : 'mut' ?>"><td><span class="chip <?= $r['kind'] === 'abzug' ? 'warn' : ($r['kind'] === 'spesen' ? 'info' : 'ok') ?>"><?= RECURRING_KINDS[$r['kind']] ?></span></td><td><?= h($r['label']) ?></td>
        <td><?= month_label($r['valid_from']) ?> – <?= $r['valid_to'] ? month_label($r['valid_to']) : 'offen' ?></td>
        <td class="r"><b><?= $r['kind'] === 'abzug' ? '−' : '' ?><?= chf((float)$r['amount']) ?></b></td>
        <td class="r"><form class="inline" method="post" data-confirm="Position löschen? Bereits erstellte Abrechnungen bleiben unverändert."><?= hidden(['a' => 'recurring_del', 'id' => $r['id'], 'back' => $back]) ?><button class="btn sm ghost danger" title="Löschen"><?= icon('trash', 16) ?></button></form></td></tr>
      <?php endforeach; ?>
    </table></div><?php else: ?><p class="small mut">Keine. Hier erfasst du z. B. eine monatliche Zulage, ein Telefon-/Fahrtgeld oder einen regelmässigen Abzug (Darlehen). Einmalige Positionen erfasst du direkt im Monat.</p><?php endif; ?>
    <details class="addbox">
      <summary>Wiederkehrende Position</summary>
      <form method="post"><?= hidden(['a' => 'recurring_add', 'employee_id' => $eid, 'back' => $back]) ?>
        <div class="g12">
          <div class="span-3"><div class="field"><label>Art</label><select name="kind"><?php foreach (RECURRING_KINDS as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div></div>
          <div class="span-6"><div class="field"><label>Bezeichnung</label><input name="label" required placeholder="z. B. Fahrtkostenbeitrag"></div></div>
          <div class="span-3"><div class="field"><label>CHF pro Monat</label><input name="amount" required inputmode="decimal"></div></div>
          <div class="span-6"><div class="field"><label>Ab (Monat)</label><input type="month" name="valid_from" required value="<?= date('Y-m') ?>"></div></div>
          <div class="span-6"><div class="field"><label>Bis (Monat, optional)</label><input type="month" name="valid_to"></div></div>
        </div>
        <p class="small mut">Zulagen sind AHV-pflichtig und erhöhen den Bruttolohn; Spesen werden ohne Abzüge ausbezahlt; Abzüge werden vom Nettolohn abgezogen.</p>
        <button class="btn pri"><?= icon('check') ?> Speichern</button>
      </form>
    </details>
    <?php return ob_get_clean();
}


/** Liste aller Änderungen einer Person ab Datum (Adresse, Name, Lohn …) mit vorher → nachher */
function mutation_list(array $e, string $back): string
{
    $periods = rate_periods((int)$e['id']);
    $defs = employee_def();
    $today = date('Y-m-01');
    if (!$periods) return '<p class="small mut">Noch keine. Beim Speichern der Personenangaben «Änderung ab» wählen, um z. B. eine neue Adresse ab 1. Januar zu erfassen.</p>';
    ob_start(); ?>
    <div class="table-wrap"><table class="small">
      <tr><th>Gültig ab</th><th>Feld</th><th>Vorher</th><th>Neu</th><th></th></tr>
      <?php foreach ($periods as $i => $p):
        $prev = apply_periods($e['_base'], array_slice($periods, 0, $i), $p['valid_from'], emp_mutable_fields());
        $keys = array_keys(array_intersect_key($p['values'], $defs)); $first = true;
        foreach ($keys as $k): $old = (string)($prev[$k] ?? ''); $new = (string)$p['values'][$k]; if ($old === $new) continue; ?>
        <tr class="<?= $p['valid_from'] > $today ? 'future' : '' ?>">
          <td><?php if ($first): ?><b><?= fmt_date($p['valid_from']) ?></b><?= $p['valid_from'] > $today ? ' <span class="chip info">geplant</span>' : '' ?><?= $p['note'] ? '<div class="mut">' . h($p['note']) . '</div>' : '' ?><?php endif; ?></td>
          <td><?= h($defs[$k][1]) ?></td>
          <td class="mut"><?= h(mutation_fmt($defs[$k], $old)) ?></td>
          <td><b><?= h(mutation_fmt($defs[$k], $new)) ?></b></td>
          <td class="r"><?php if ($first): ?><form class="inline" method="post" data-confirm="Alle Änderungen ab <?= fmt_date($p['valid_from']) ?> löschen?"><?= hidden(['a' => 'period_del', 'id' => $p['id'], 'back' => $back]) ?><button class="btn sm ghost danger" title="Änderungen dieses Datums löschen"><?= icon('trash', 16) ?></button></form><?php endif; ?></td>
        </tr>
      <?php $first = false; endforeach; endforeach; ?>
    </table></div>
    <?php return ob_get_clean();
}

function mutation_fmt(array $def, string $v): string
{
    if ($v === '') return '–';
    if ($def[3] === 'bool') return $v === '1' ? 'ja' : 'nein';
    if ($def[3] === 'date') return fmt_date($v);
    if ($def[3] === 'weekdays') return implode(', ', array_map(fn($d) => WD_DE[(int)$d] ?? $d, array_filter(explode(',', $v))));
    return mb_strimwidth($v, 0, 60, '…');
}
