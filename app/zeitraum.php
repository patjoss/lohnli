<?php
declare(strict_types=1);
/**
 * Zeiträume: Werte, die ab einem Monat gelten (Lohn, Arbeitszeiten, Adresse, Arbeitgeber, Sätze).
 * Jeder Zeitraum beginnt an einem Monatsersten und gilt bis zum Beginn des nächsten.
 * Der erste Zeitraum sind die Stammwerte (Person bzw. Einstellungen), die weiteren liegen in rate_periods.
 * Abgeschlossene Zeiträume (Ende vor dem laufenden Monat) sind schreibgeschützt.
 */

/** Gruppen: owner emp|global, Titel, Felder mit Spaltenbreite (12er-Raster) */
function pz_groups(): array
{
    return [
        'lohn' => ['emp', 'Lohn & Zeiten', 'Stundenlohn, Abzüge, Spesen und übliche Arbeitszeiten', [
            ['Lohn & Abzüge', [['rate_hour', 4], ['pct_vac', 4], ['pct_hol', 4], ['pct_tax', 4], ['pct_nbu', 4], ['emp_grade', 4], ['emp_nav_cat', 6], ['ahv_exempt', 6]]],
            ['Spesen', [['spesen_per_visit', 4], ['spesen_per_month', 4], ['spesen_emp_allowed', 4]]],
            ['Arbeitszeiten', [['work_days', 12], ['work_start', 4], ['work_hours', 4], ['emp_edit_days', 4]]],
            ['Absenzen – Lohnfortzahlung (leer = wie Arbeitgeber)', [['emp_abs_sick_ktg', 4], ['emp_abs_sick_wait', 4], ['emp_abs_sick_wait_pct', 4], ['emp_abs_sick_scale', 4], ['emp_abs_sick_pct', 4], ['emp_abs_sick_start', 4], ['emp_abs_acc_wait_pct', 4], ['emp_abs_acc_after', 4], ['emp_abs_acc_after_pct', 4]]],
        ]],
        'stamm' => ['emp', 'Stammdaten', 'Person, Wohnadresse, Lohnkonto und Anstellung', [
            ['Person', [['emp_name', 8], ['emp_short', 4], ['emp_last', 8], ['emp_sex', 4], ['emp_email', 6], ['emp_phone', 6], ['emp_lang', 6], ['emp_birth', 6], ['emp_nation', 6], ['emp_relation', 6]]],
            ['Wohnadresse', [['emp_street', 6], ['emp_zip', 2], ['emp_city', 4], ['emp_canton', 4]]],
            ['Lohnkonto & AHV', [['emp_iban', 8], ['emp_ahv', 4]]],
            ['Anstellung', [['emp_job', 6], ['uvg_code', 6], ['emp_entry', 6], ['emp_exit', 6]]],
        ]],
        'firma' => ['global', 'Arbeitgeber – Anschrift', 'Erscheint auf allen Dokumenten', [
            ['', [['employer_name', 6], ['employer_phone', 6], ['employer_street', 6], ['employer_zip', 2], ['employer_city', 2], ['employer_canton', 2]]],
        ]],
        'sv' => ['global', 'Sozialversicherungssätze', 'Abzüge der Arbeitnehmenden und Beiträge des Arbeitgebers', [
            ['Abrechnungsverfahren', [['sva_procedure', 12]]],
            ['Abzüge Arbeitnehmende', [['pct_ahv', 6], ['pct_alv', 6]]],
            ['Beiträge Arbeitgeber (Information)', [['pct_ag_ahv', 4], ['pct_ag_alv', 4], ['pct_vk', 4], ['pct_fak', 6], ['pct_uvg', 6]]],
        ]],
    ];
}

function pz_fields(string $g): array
{
    $f = [];
    foreach (pz_groups()[$g][3] as [, $fields]) foreach ($fields as [$k]) $f[] = $k;
    return $f;
}

/** Alle Felder, die über Zeiträume bei den Einstellungen geführt werden */
function pz_global_fields(): array
{
    static $f = null;
    return $f ??= array_merge(pz_fields('firma'), pz_fields('sv'));
}

function pz_defs(string $g): array
{
    return pz_groups()[$g][0] === 'emp' ? employee_def() : settings_def();
}

/**
 * Zeiträume einer Gruppe: [from ('' = Stammwerte), start, end, values, row_id, note, locked, current, future]
 */
function pz_list(string $g, ?int $eid): array
{
    $fields = pz_fields($g);
    if (pz_groups()[$g][0] === 'emp') {
        $e = employee((int)$eid);
        $base = $e['_base'];
        $start = $base['emp_entry'] ? substr($base['emp_entry'], 0, 7) . '-01' : null;
        $rows = rate_periods((int)$eid);
    } else {
        $base = settings_raw();
        $start = null;
        $rows = rate_periods(null);
    }
    $vals = array_intersect_key($base, array_flip($fields));
    $list = [['from' => '', 'start' => $start, 'values' => $vals, 'row' => null, 'note' => '']];
    foreach ($rows as $r) {
        $mine = array_intersect_key($r['values'], array_flip($fields));
        if (!$mine) continue;
        $vals = array_merge($vals, array_map('strval', $mine));
        $list[] = ['from' => $r['valid_from'], 'start' => $r['valid_from'], 'values' => $vals, 'row' => (int)$r['id'], 'note' => (string)$r['note']];
    }
    $month = date('Y-m-01');
    $n = count($list);
    foreach ($list as $i => &$p) {
        $next = $list[$i + 1]['start'] ?? null;
        $p['end'] = $next ? date('Y-m-d', strtotime($next . ' -1 day')) : null;
        $p['future'] = $p['start'] !== null && $p['start'] > $month;
        $p['current'] = !$p['future'] && (!$next || $next > $month);
        $p['locked'] = $p['end'] !== null && $p['end'] < $month;
        $p['idx'] = $i;
    }
    unset($p);
    return $list;
}

/** Werte eines Zeitraums speichern ($from '' = Stammwerte) */
function pz_save(string $g, ?int $eid, string $from, array $vals): void
{
    $vals = array_map('strval', array_intersect_key($vals, array_flip(pz_fields($g))));
    foreach (pz_list($g, $eid) as $p) {
        if ($p['from'] !== $from) continue;
        if ($p['locked']) throw new RuntimeException('Dieser Zeitraum ist abgeschlossen und kann nicht mehr geändert werden.');
        if ($from === '') {
            if (pz_groups()[$g][0] === 'emp') { $e = employee((int)$eid); save_employee((int)$eid, array_merge($e['_base'], $vals)); }
            else foreach ($vals as $k => $v) set_setting($k, $v);
        } else {
            $st = db()->prepare('SELECT data FROM rate_periods WHERE id=?'); $st->execute([$p['row']]);
            $data = array_merge(json_decode((string)$st->fetchColumn(), true) ?: [], $vals);
            db()->prepare('UPDATE rate_periods SET data=? WHERE id=?')->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $p['row']]);
        }
        rate_periods_reset(); setting('__reset');
        return;
    }
    throw new RuntimeException('Zeitraum nicht gefunden.');
}

/** Neuen Zeitraum ab Monat anlegen (übernimmt die bis dahin gültigen Werte); beendet den laufenden */
function pz_create(string $g, ?int $eid, string $from, string $note = ''): void
{
    if (!preg_match('/^\d{4}-\d{2}-01$/', $from)) throw new RuntimeException('Bitte einen Monat wählen.');
    $list = pz_list($g, $eid);
    $prev = null;
    foreach ($list as $p) {
        if ($p['start'] === $from) throw new RuntimeException('Ab diesem Monat gibt es bereits einen Zeitraum.');
        if ($p['start'] === null || $p['start'] < $from) $prev = $p;
    }
    if (!$prev || $prev['locked'] || ($prev['end'] !== null && $prev['end'] < date('Y-m-01'))) throw new RuntimeException('Ein neuer Zeitraum muss nach dem Beginn des laufenden Zeitraums beginnen.');
    if ($prev['start'] !== null && $from <= $prev['start']) throw new RuntimeException('Der neue Zeitraum muss nach dem ' . fmt_date($prev['start']) . ' beginnen.');
    $owner = pz_groups()[$g][0] === 'emp' ? (int)$eid : null;
    $st = $owner ? db()->prepare('SELECT * FROM rate_periods WHERE employee_id=? AND valid_from=?') : db()->prepare('SELECT * FROM rate_periods WHERE employee_id IS NULL AND valid_from=?');
    $st->execute($owner ? [$owner, $from] : [$from]);
    if ($row = $st->fetch()) {
        $data = array_merge(json_decode($row['data'], true) ?: [], $prev['values']);
        db()->prepare("UPDATE rate_periods SET data=?, note=COALESCE(NULLIF(?, ''), note) WHERE id=?")->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $note, $row['id']]);
    } else {
        db()->prepare('INSERT INTO rate_periods (employee_id, valid_from, data, note, created_at) VALUES (?,?,?,?,?)')
            ->execute([$owner, $from, json_encode($prev['values'], JSON_UNESCAPED_UNICODE), $note, date('c')]);
    }
    rate_periods_reset(); setting('__reset');
}

/** Künftigen Zeitraum löschen (nur die Felder dieser Gruppe) */
function pz_delete(string $g, ?int $eid, string $from): void
{
    foreach (pz_list($g, $eid) as $p) {
        if ($p['from'] !== $from || $from === '') continue;
        if (!$p['future']) throw new RuntimeException('Nur künftige Zeiträume können gelöscht werden.');
        $st = db()->prepare('SELECT data FROM rate_periods WHERE id=?'); $st->execute([$p['row']]);
        $data = array_diff_key(json_decode((string)$st->fetchColumn(), true) ?: [], array_flip(pz_fields($g)));
        if ($data) db()->prepare('UPDATE rate_periods SET data=? WHERE id=?')->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $p['row']]);
        else db()->prepare('DELETE FROM rate_periods WHERE id=?')->execute([$p['row']]);
        rate_periods_reset(); setting('__reset');
        return;
    }
    throw new RuntimeException('Zeitraum nicht gefunden.');
}

/** Lesbare Darstellung eines Werts */
function pz_fmt(string $k, string $v, array $def): string
{
    return match ($def[3]) {
        'bool' => dt($v === '1' ? 'ja' : 'nein'),
        'pct' => rtrim(rtrim(number_format((float)$v, 3, '.', ''), '0'), '.') . ' %',
        'money' => 'CHF ' . number_format((float)$v, 2, '.', '’'),
        'weekdays' => implode(', ', array_map(fn($d) => dt_wd((int)$d), array_filter(explode(',', $v), 'strlen'))) ?: '–',
        default => $v === '' ? '–' : $v,
    };
}

/** Geänderte Felder zwischen zwei Wertesätzen: [[key, alt, neu], …] */
function pz_diff(string $g, array $a, array $b): array
{
    $defs = pz_defs($g); $out = [];
    foreach (pz_fields($g) as $k) {
        $x = (string)($a[$k] ?? ''); $y = (string)($b[$k] ?? '');
        $num = in_array($defs[$k][3], ['pct', 'money', 'number'], true);
        if ($num ? abs((float)$x - (float)$y) > 0.00001 : $x !== $y) $out[] = [$k, $x, $y];
    }
    return $out;
}

function pz_range(array $p): string
{
    if (!$p['start']) return $p['end'] ? 'bis ' . fmt_date($p['end']) : 'seit Beginn';
    return $p['end'] ? fmt_date($p['start']) . ' – ' . fmt_date($p['end']) : 'ab ' . fmt_date($p['start']);
}

/**
 * Zeitraum-Editor: oben die Zeiträume zur Auswahl, darunter die Werte des gewählten Zeitraums.
 * $url: Seite ohne Anker (z. B. ?p=person&id=1), $anchor: Anker der Karte
 */
function pz_editor(string $g, ?int $eid, string $url, string $anchor, array $opts = []): string
{
    [$owner, $title, $sub, $sections] = pz_groups()[$g];
    $defs = pz_defs($g);
    $list = pz_list($g, $eid);
    $selFrom = $_GET['pz_' . $g] ?? null;
    $sel = null;
    foreach ($list as $p) if ($selFrom !== null && $p['from'] === $selFrom) $sel = $p;
    if (!$sel) foreach ($list as $p) if ($p['current']) $sel = $p;
    $sel ??= end($list);
    $prev = $sel['idx'] > 0 ? $list[$sel['idx'] - 1] : null;
    $diff = $prev ? pz_diff($g, $prev['values'], $sel['values']) : [];
    $back = $url . '&pz_' . $g . '=' . urlencode($sel['from']) . '#' . $anchor;
    $last = end($list);
    $suggest = date('Y-m', strtotime(date('Y-m-01') . ' +1 month'));
    if ((int)date('n') >= 10) $suggest = (date('Y') + 1) . '-01';
    if ($last['start'] && $last['start'] >= $suggest . '-01') $suggest = date('Y-m', strtotime($last['start'] . ' +1 month'));
    $dlg = 'dlg-zr-' . $g;
    ob_start(); ?>
<div class="card zr" id="<?= h($anchor) ?>">
  <div class="card-head"><div><h2><?= h($title) ?></h2><p class="small mut" style="margin:2px 0 0"><?= h($sub) ?></p></div>
    <button type="button" class="btn pri sm" data-open="<?= $dlg ?>"><?= icon('plus', 16) ?> Neuer Zeitraum</button></div>
  <div class="zr-line" role="tablist" aria-label="Zeiträume">
    <?php foreach ($list as $p): $on = $p['from'] === $sel['from']; ?>
    <a role="tab" aria-selected="<?= $on ? 'true' : 'false' ?>" class="zr-chip<?= $on ? ' on' : '' ?><?= $p['locked'] ? ' locked' : '' ?><?= $p['future'] ? ' future' : '' ?>" href="<?= h($url . '&pz_' . $g . '=' . urlencode($p['from']) . '#' . $anchor) ?>">
      <span class="zr-d"><?= h(pz_range($p)) ?></span>
      <span class="zr-s"><?= $p['locked'] ? icon('key', 12) . ' abgeschlossen' : ($p['current'] ? 'aktuell' : ($p['future'] ? 'geplant' : '')) ?></span>
    </a>
    <?php endforeach; ?>
  </div>

  <form method="post" class="zr-form"><?= hidden(['a' => 'pz_save', 'g' => $g, 'eid' => (string)($eid ?? 0), 'from' => $sel['from'], 'back' => $back]) ?>
    <div class="zr-head">
      <div><b>Zeitraum <?= h(pz_range($sel)) ?></b>
        <?= $sel['locked'] ? '<span class="chip">' . icon('key', 12) . ' abgeschlossen – nur lesen</span>' : ($sel['current'] ? '<span class="chip ok">aktuell</span>' : ($sel['future'] ? '<span class="chip info">geplant</span>' : '')) ?>
        <?php if ($sel['note']): ?><div class="small mut"><?= h($sel['note']) ?></div><?php endif; ?></div>
      <?php if ($diff): ?><div class="small mut"><?= count($diff) ?> Änderung<?= count($diff) === 1 ? '' : 'en' ?> gegenüber dem vorherigen Zeitraum</div><?php endif; ?>
    </div>
    <fieldset <?= $sel['locked'] ? 'disabled' : '' ?> class="zr-fields">
      <?php foreach ($sections as [$st, $fields]): ?>
        <?php if ($st !== ''): ?><h3 class="zr-sec"><?= h($st) ?></h3><?php endif; ?>
        <div class="g12">
        <?php foreach ($fields as [$k, $span]): $chg = $prev && in_array($k, array_column($diff, 0), true); ?>
          <div class="span-<?= $span ?><?= $chg ? ' zr-chg' : '' ?>"><?= def_field($k, $defs[$k], (string)($sel['values'][$k] ?? $defs[$k][0]), 'pz') ?><?php if ($chg): ?><div class="zr-was">bisher: <?= h(pz_fmt($k, (string)$prev['values'][$k], $defs[$k])) ?></div><?php endif; ?></div>
        <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </fieldset>
    <div class="zr-actions">
      <?php if (!$sel['locked']): ?><button class="btn pri"><?= icon('check') ?> Zeitraum speichern</button><?php endif; ?>
      <?php if ($g === 'lohn' && $eid && $diff): ?>
        <a class="btn" href="?a=pz_notice&e=<?= (int)$eid ?>&from=<?= h($sel['from']) ?>" target="_blank"><?= icon('doc') ?> Mitteilung (PDF)</a>
        <button class="btn" form="zr-mail-<?= $g ?>"><?= icon('mail') ?> Mitteilung mailen</button>
      <?php endif; ?>
      <?php if ($sel['future']): ?><button class="btn ghost danger" form="zr-del-<?= $g ?>"><?= icon('trash', 16) ?> Zeitraum löschen</button><?php endif; ?>
    </div>
    <?php if (!$sel['locked']): ?><p class="hint"><?= $sel['current'] ? 'Gilt für alle Monate ab ' . ($sel['start'] ? fmt_date($sel['start']) : 'Beginn') . ', die noch nicht abgerechnet sind. Bereits erstellte Abrechnungen bleiben unverändert.' : 'Wird ab ' . fmt_date((string)$sel['start']) . ' verwendet; der vorherige Zeitraum endet automatisch am ' . fmt_date((string)($prev['end'] ?? '')) . '.' ?></p><?php endif; ?>
  </form>
  <?php if ($g === 'lohn' && $eid && $diff): ?><form method="post" id="zr-mail-<?= $g ?>" data-confirm="Mitteilung per Mail an die Person senden?"><?= hidden(['a' => 'pz_notice_mail', 'e' => (string)$eid, 'from' => $sel['from'], 'back' => $back]) ?></form><?php endif; ?>
  <?php if ($sel['future']): ?><form method="post" id="zr-del-<?= $g ?>" data-confirm="Zeitraum ab <?= fmt_date((string)$sel['start']) ?> löschen? Der vorherige gilt dann wieder unbefristet."><?= hidden(['a' => 'pz_delete', 'g' => $g, 'eid' => (string)($eid ?? 0), 'from' => $sel['from'], 'back' => $url . '#' . $anchor]) ?></form><?php endif; ?>

  <dialog class="dlg" id="<?= $dlg ?>">
    <form method="post" class="dlg-body"><?= hidden(['a' => 'pz_create', 'g' => $g, 'eid' => (string)($eid ?? 0), 'back' => $url . '#' . $anchor]) ?>
      <div class="dlg-head"><h2><?= icon('plus') ?> Neuer Zeitraum – <?= h($title) ?></h2><button type="button" class="icon-btn" data-close aria-label="Schliessen"><?= icon('x', 20) ?></button></div>
      <p class="small mut" style="margin-top:0">Der neue Zeitraum übernimmt die bisherigen Werte – danach nur noch anpassen, was sich ändert. Der laufende Zeitraum endet automatisch am Vortag.</p>
      <div class="g12">
        <div class="span-5 field"><label>Gültig ab (Monat)</label><input type="month" name="valid_from" required value="<?= h($suggest) ?>"></div>
        <div class="span-7 field"><label>Notiz (optional)</label><input name="note" placeholder="<?= $g === 'lohn' ? 'z. B. Lohnerhöhung 2027' : ($g === 'stamm' ? 'z. B. Umzug, Heirat, neues Konto' : ($g === 'firma' ? 'z. B. Umzug' : 'z. B. neue Sätze 2027')) ?>"></div>
      </div>
      <div class="dlg-foot"><button type="button" class="btn ghost" data-close>Abbrechen</button><button class="btn pri"><?= icon('check') ?> Zeitraum erstellen</button></div>
    </form>
  </dialog>
</div>
<?php return (string)ob_get_clean();
}

/** Mitteilung an die Person über geänderte Anstellungsbedingungen (PDF, zweisprachig) */
function pz_notice_pdf(array $e, string $from): string
{
    require_once __DIR__ . '/pdf_style.php';
    $list = pz_list('lohn', (int)$e['id']);
    $sel = null; $prev = null;
    foreach ($list as $p) { if ($p['from'] === $from) { $sel = $p; break; } $prev = $p; }
    if (!$sel || !$prev) throw new RuntimeException('Zeitraum nicht gefunden.');
    $diff = pz_diff('lohn', $prev['values'], $sel['values']);
    $s = all_settings();
    $ee = emp_at($e, (int)substr($from, 0, 4), (int)substr($from, 5, 2));
    $L = doc_lang($e);
    $T = [
        'de' => ['t' => 'Anpassung der Anstellungsbedingungen', 'intro' => 'Ab dem %s gelten für Ihre Anstellung die folgenden neuen Bedingungen:', 'old' => 'Bisher', 'new' => 'Neu', 'rest' => 'Alle übrigen Bestimmungen des Arbeitsvertrags bleiben unverändert.', 'thanks' => 'Herzlichen Dank für Ihre wertvolle Arbeit.', 'ack' => 'Zur Kenntnis genommen', 'emp' => 'Arbeitgeber'],
        'en' => ['t' => 'Change to your terms of employment', 'intro' => 'From %s the following new terms apply to your employment:', 'old' => 'Previous', 'new' => 'New', 'rest' => 'All other terms of the employment contract remain unchanged.', 'thanks' => 'Thank you very much for your valuable work.', 'ack' => 'Acknowledged', 'emp' => 'Employer'],
        'fr' => ['t' => 'Modification des conditions de travail', 'intro' => 'Dès le %s, les nouvelles conditions suivantes s’appliquent à votre emploi :', 'old' => 'Jusqu’ici', 'new' => 'Nouveau', 'rest' => 'Toutes les autres dispositions du contrat de travail restent inchangées.', 'thanks' => 'Un grand merci pour votre précieux travail.', 'ack' => 'Pris connaissance', 'emp' => 'Employeur'],
        'it' => ['t' => 'Modifica delle condizioni di lavoro', 'intro' => 'Dal %s valgono per il suo impiego le seguenti nuove condizioni:', 'old' => 'Finora', 'new' => 'Nuovo', 'rest' => 'Tutte le altre disposizioni del contratto di lavoro restano invariate.', 'thanks' => 'Grazie mille per il suo prezioso lavoro.', 'ack' => 'Preso atto', 'emp' => 'Datore di lavoro'],
        'es' => ['t' => 'Cambio de las condiciones de trabajo', 'intro' => 'A partir del %s se aplican a su empleo las siguientes nuevas condiciones:', 'old' => 'Hasta ahora', 'new' => 'Nuevo', 'rest' => 'Todas las demás disposiciones del contrato de trabajo se mantienen sin cambios.', 'thanks' => 'Muchas gracias por su valioso trabajo.', 'ack' => 'Enterada/o', 'emp' => 'Empleador'],
        'pt' => ['t' => 'Alteração das condições de trabalho', 'intro' => 'A partir de %s aplicam-se as seguintes novas condições ao seu contrato:', 'old' => 'Anterior', 'new' => 'Novo', 'rest' => 'Todas as outras disposições do contrato de trabalho mantêm-se inalteradas.', 'thanks' => 'Muito obrigado pelo seu valioso trabalho.', 'ack' => 'Tomei conhecimento', 'emp' => 'Empregador'],
    ];
    $FL = [
        'en' => ['rate_hour' => 'Hourly wage', 'pct_vac' => 'Holiday pay', 'pct_hol' => 'Public holiday pay', 'pct_tax' => 'Tax deduction', 'pct_nbu' => 'Non-occupational accident ins.', 'emp_grade' => 'Workload', 'ahv_exempt' => 'Exempt from AHV/ALV', 'spesen_per_visit' => 'Expenses per visit', 'spesen_per_month' => 'Expenses per month', 'spesen_emp_allowed' => 'May enter expenses', 'work_days' => 'Usual working days', 'work_start' => 'Start time', 'work_hours' => 'Hours per visit', 'emp_edit_days' => 'Days to correct entries'],
        'fr' => ['rate_hour' => 'Salaire horaire', 'pct_vac' => 'Indemnité de vacances', 'pct_hol' => 'Indemnité de jours fériés', 'pct_tax' => 'Impôt à la source', 'pct_nbu' => 'Assurance accidents non professionnels', 'emp_grade' => 'Taux d’occupation', 'ahv_exempt' => 'Exempté(e) AVS/AC', 'spesen_per_visit' => 'Frais par intervention', 'spesen_per_month' => 'Frais par mois', 'spesen_emp_allowed' => 'Peut saisir des frais', 'work_days' => 'Jours de travail habituels', 'work_start' => 'Heure de début', 'work_hours' => 'Heures par intervention', 'emp_edit_days' => 'Jours pour corriger les saisies'],
        'it' => ['rate_hour' => 'Salario orario', 'pct_vac' => 'Indennità per vacanze', 'pct_hol' => 'Indennità giorni festivi', 'pct_tax' => 'Imposta alla fonte', 'pct_nbu' => 'Assicurazione infortuni non professionali', 'emp_grade' => 'Grado di occupazione', 'ahv_exempt' => 'Esente AVS/AD', 'spesen_per_visit' => 'Spese per intervento', 'spesen_per_month' => 'Spese al mese', 'spesen_emp_allowed' => 'Può registrare spese', 'work_days' => 'Giorni lavorativi abituali', 'work_start' => 'Ora di inizio', 'work_hours' => 'Ore per intervento', 'emp_edit_days' => 'Giorni per correggere le registrazioni'],
        'es' => ['rate_hour' => 'Salario por hora', 'pct_vac' => 'Compensación de vacaciones', 'pct_hol' => 'Compensación de festivos', 'pct_tax' => 'Retención de impuestos', 'pct_nbu' => 'Seguro de accidentes no laborales', 'emp_grade' => 'Porcentaje de jornada', 'ahv_exempt' => 'Exenta/o de AVS/AD', 'spesen_per_visit' => 'Gastos por servicio', 'spesen_per_month' => 'Gastos por mes', 'spesen_emp_allowed' => 'Puede registrar gastos', 'work_days' => 'Días laborables habituales', 'work_start' => 'Hora de inicio', 'work_hours' => 'Horas por servicio', 'emp_edit_days' => 'Días para corregir registros'],
        'pt' => ['rate_hour' => 'Salário por hora', 'pct_vac' => 'Subsídio de férias', 'pct_hol' => 'Subsídio de feriados', 'pct_tax' => 'Imposto retido', 'pct_nbu' => 'Seguro de acidentes não profissionais', 'emp_grade' => 'Taxa de ocupação', 'ahv_exempt' => 'Isenta de AVS/AD', 'spesen_per_visit' => 'Despesas por visita', 'spesen_per_month' => 'Despesas por mês', 'spesen_emp_allowed' => 'Pode registar despesas', 'work_days' => 'Dias de trabalho habituais', 'work_start' => 'Hora de início', 'work_hours' => 'Horas por visita', 'emp_edit_days' => 'Dias para corrigir registos'],
    ];
    $k1 = fn(string $k) => $T[$L][$k] ?? $T['de'][$k];
    $defs = employee_def();
    $p = new MiniPdf();
    $p->title = dt('Mitteilung') . ' ' . $k1('t');
    $p->addPage();
    // Kopf wie Lohnabrechnung
    pc($p, PC_ACC); $p->rect(0, 0, 210, 2.2, -1);
    $lw = pdf_logo($p, PDF_X, 11, 13); $tx = PDF_X + ($lw ? $lw + 3.5 : 0);
    pc($p, PC_INK); $p->font('B', 10); $p->text($tx, 15.5, $s['employer_name']);
    pc($p, PC_MUT); $p->font('', 8); $p->text($tx, 19.8, $s['employer_street'] . ', ' . $s['employer_zip'] . ' ' . $s['employer_city']);
    if ($s['employer_phone']) $p->text($tx, 23.6, 'Tel. ' . $s['employer_phone']);
    pc($p, PC_ACC); $p->font('B', 7.5); $p->text(PDF_X + PDF_W, 15.5, pdf_spaced(mb_strtoupper(dt('Mitteilung'))), 'R');
    pc($p, PC_MUT); $p->font('', 7.5); $p->text(PDF_X + PDF_W, 19.6, $s['employer_city'] . ', ' . date('d.m.Y'), 'R');
    pc($p, PC_MUT); $p->font('', 6.6); $p->text(PDF_X, 47, $s['employer_name'] . ' · ' . $s['employer_street'] . ' · ' . $s['employer_zip'] . ' ' . $s['employer_city']);
    pc($p, PC_INK); $p->font('', 10.5);
    $p->text(PDF_X, 53, dt($ee['emp_sex'] === 'M' ? 'Herr' : 'Frau'));
    $p->font('B', 10.5); $p->text(PDF_X, 58, $ee['emp_name']); $p->font('', 10.5);
    $p->text(PDF_X, 63, $ee['emp_street']); $p->text(PDF_X, 68, $ee['emp_zip'] . ' ' . $ee['emp_city']);

    $y = 92;
    pc($p, PC_INK); $p->font('B', 17); $p->text(PDF_X, $y, $k1('t'));
    pc($p, PC_MUT); $p->font('', 9.5); $p->text(PDF_X, $y + 6, dt('gültig ab') . ' ' . fmt_date($from));
    $y += 16;
    pc($p, PC_TXT); $p->font('', 10); $p->text(PDF_X, $y, dt($ee['emp_sex'] === 'M' ? 'Guten Tag Herr {name}' : 'Guten Tag Frau {name}', ['name' => emp_last($ee)]));
    $y += 7;
    $y = $p->wrap(PDF_X, $y, PDF_W, sprintf($k1('intro'), fmt_date($from)), 5);
    $y += 4;
    $rows = [];
    foreach ($diff as [$k, $a, $b]) $rows[] = [$L !== 'de' ? ($FL[$L][$k] ?? $defs[$k][1]) : $defs[$k][1], pz_fmt($k, $a, $defs[$k]), pz_fmt($k, $b, $defs[$k])];
    pdf_table($p, $y, [['', 80, 'L'], [$k1('old'), 45, 'R'], [$k1('new'), 45, 'R']], $rows, ['boldCol' => 2, 'size' => 9.5, 'rowh' => 8]);
    $y += 4;
    pc($p, PC_TXT); $p->font('', 10);
    $y = $p->wrap(PDF_X, $y, PDF_W, $k1('rest') . ' ' . $k1('thanks'), 5);
    $y += 8;
    pc($p, PC_TXT); $p->font('', 10); $p->text(PDF_X, $y, dt('Freundliche Grüsse')); $p->text(PDF_X, $y + 5.5, $s['employer_name']);
    pdf_foot($p, dt('Mitteilung zum Arbeitsvertrag') . ' · ' . dt('gültig ab') . ' ' . fmt_date($from));
    return $p->output();
}
