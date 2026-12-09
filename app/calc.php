<?php
declare(strict_types=1);

/** Rundung auf 5 Rappen (oder 1 Rappen), kaufmännisch */
function rnd(float $v, float $step = 0.05): float
{
    $n = round($v / $step + 1e-9 * ($v >= 0 ? 1 : -1));
    return round($n * $step, 2);
}

/**
 * Berechnet eine Monatsabrechnung.
 * $s = calc_settings($employee): globale Einstellungen + Werte der Person.
 * Zeilen: [code, bezeichnung_de, basis, prozent, menge, betrag, gruppe]
 */
function compute_payslip(int $y, int $m, array $entries, array $extras, array $s, array $absences = []): array
{
    $step  = (float)($s['rounding'] ?: 0.05);
    $rate  = (float)$s['rate_hour'];
    $hours = 0.0; $visits = 0; $expLines = [];
    foreach ($entries as $e) {
        $hours += (float)$e['hours'];
        if ((float)$e['hours'] > 0) $visits++;
        if (exp_counts($e)) {
            $expLines[] = [trim('Auslagen ' . fmt_date($e['date']) . ' ' . ($e['expense_note'] ?? '')), (float)$e['expense']];
        }
    }
    $hours = round($hours, 2);

    $lines = [];
    $base = rnd($hours * $rate, $step);
    $lines[] = ['1005', 'Stundenlohn', $rate, null, $hours, $base, 'lohn'];
    // Lohnfortzahlung bei Absenzen (Krankheit/Unfall); Ferien sind beim Stundenlohn mit dem Zuschlag abgegolten
    $absPay = 0.0; $absHours = 0.0; $absList = [];
    $grp = [];
    foreach ($absences as $a) {
        $absList[] = ['date' => $a['date'], 'kind' => $a['kind'], 'hours' => (float)$a['hours'], 'pct' => (float)$a['pct'], 'note' => (string)($a['note'] ?? '')];
        if ((float)$a['pct'] <= 0 || (float)$a['hours'] <= 0) continue;
        $k = $a['kind'] . '|' . (float)$a['pct'];
        $grp[$k] = ($grp[$k] ?? 0) + (float)$a['hours'];
    }
    foreach ($grp as $k => $h) {
        [$kind, $pct] = explode('|', $k);
        $amt = rnd($h * $rate * (float)$pct / 100, $step);
        $absPay += $amt; $absHours += $h;
        $lines[] = [$kind === 'unfall' ? '1075' : '1070', 'Lohnfortzahlung ' . (['krank' => 'Krankheit', 'unfall' => 'Unfall'][$kind] ?? $kind), $rate, (float)$pct, round($h, 2), $amt, 'lohn'];
    }
    $absPay = round($absPay, 2);

    $vacPct = (float)$s['pct_vac'];
    $vacBase = round($base + $absPay, 2);
    $vac = $vacPct > 0 ? rnd($vacBase * $vacPct / 100, $step) : 0.0;
    if ($vac != 0.0) $lines[] = ['1160', 'Ferienvergütung', $vacBase, $vacPct, null, $vac, 'lohn'];
    $holPct = (float)($s['pct_hol'] ?? 0);
    $hol = $holPct > 0 ? rnd($vacBase * $holPct / 100, $step) : 0.0;
    if ($hol != 0.0) $lines[] = ['1170', 'Feiertagsvergütung', $vacBase, $holPct, null, $hol, 'lohn'];

    $zulagen = 0.0;
    foreach ($extras as $x) if ($x['kind'] === 'zulage') {
        $zulagen += (float)$x['amount'];
        $lines[] = ['1900', $x['label'] ?: 'Zulage', null, null, null, (float)$x['amount'], 'lohn'];
    }
    $gross = round($base + $absPay + $vac + $hol + $zulagen, 2);

    $exempt = ($s['ahv_exempt'] ?? '0') === '1';
    // Ordentliches Verfahren: kein Steuerabzug (Lohn wird mit dem Lohnausweis versteuert)
    $ord = ($s['sva_procedure'] ?? 'vereinfacht') === 'ordentlich';
    if ($ord) $s['pct_tax'] = '0';
    $ded = [];
    foreach ([
        ['5010', 'AHV/IV/EO-Beitrag', 'pct_ahv', 'ahv'],
        ['5020', 'ALV-Beitrag', 'pct_alv', 'alv'],
        ['5040', 'NBU-Beitrag', 'pct_nbu', 'nbu'],
        ['5060', 'Steuerabzug (vereinfachtes Verfahren)', 'pct_tax', 'tax'],
    ] as [$code, $label, $key, $id]) {
        $p = (float)$s[$key];
        if ($exempt && in_array($id, ['ahv', 'alv'], true)) $p = 0.0;
        $amt = $p > 0 ? rnd($gross * $p / 100, $step) : 0.0;
        $ded[$id] = $amt;
        if ($p > 0) $lines[] = [$code, $label, $gross, $p, null, -$amt, 'abzug'];
    }
    $otherDed = 0.0;
    foreach ($extras as $x) if ($x['kind'] === 'abzug') {
        $otherDed += abs((float)$x['amount']);
        $lines[] = ['5900', $x['label'] ?: 'Abzug', null, null, null, -abs((float)$x['amount']), 'abzug'];
    }
    $totalDed = round(array_sum($ded) + $otherDed, 2);
    $net = round($gross - $totalDed, 2);

    // Spesen (nicht AHV-pflichtig)
    $spLines = [];
    $pv = (float)$s['spesen_per_visit'];
    if ($pv > 0 && $visits > 0) $spLines[] = ['6100', 'Spesenpauschale pro Einsatz', $pv, null, $visits, round($pv * $visits, 2), 'spesen'];
    $pm = (float)$s['spesen_per_month'];
    if ($pm > 0 && $hours > 0) $spLines[] = ['6110', 'Spesenpauschale Monat', null, null, null, $pm, 'spesen'];
    foreach ($expLines as [$l, $a]) $spLines[] = ['6120', $l, null, null, null, round($a, 2), 'spesen'];
    foreach ($extras as $x) if ($x['kind'] === 'spesen') $spLines[] = ['6130', $x['label'] ?: 'Spesen', null, null, null, (float)$x['amount'], 'spesen'];
    $spesen = 0.0;
    foreach ($spLines as $l) { $spesen += $l[5]; $lines[] = $l; }
    $spesen = round($spesen, 2);
    $payout = round($net + $spesen, 2);

    // Arbeitgeberbeiträge (Information)
    $agAhvP = $exempt ? 0.0 : (float)$s['pct_ag_ahv'];
    $agAlvP = $exempt ? 0.0 : (float)$s['pct_ag_alv'];
    $agAhv = $agAhvP > 0 ? rnd($gross * $agAhvP / 100, $step) : 0.0;
    $agAlv = $agAlvP > 0 ? rnd($gross * $agAlvP / 100, $step) : 0.0;
    // Verwaltungskosten auf den ungerundeten AHV-Beiträgen (AN+AG), wie bei der SVA üblich
    $vk  = rnd($gross * (($exempt ? 0 : (float)$s['pct_ahv']) + $agAhvP) / 100 * (float)$s['pct_vk'] / 100, $step);
    $fak = rnd($gross * (float)$s['pct_fak'] / 100, $step);
    $uvg = rnd($gross * (float)$s['pct_uvg'] / 100, $step);
    $ag = ['ahv' => $agAhv, 'alv' => $agAlv, 'vk' => $vk, 'fak' => $fak, 'uvg' => $uvg];

    $pick = fn(array $keys) => array_intersect_key($s, array_flip($keys));
    return [
        'v' => 2, 'year' => $y, 'month' => $m, 'proc' => $ord ? 'o' : 'v',
        'hours' => $hours, 'visits' => $visits, 'rate' => $rate,
        'base' => $base, 'abs_pay' => $absPay, 'abs_hours' => round($absHours, 2), 'absences' => $absList, 'vac' => $vac, 'zulagen' => $zulagen, 'gross' => $gross,
        'ahv' => $ded['ahv'], 'alv' => $ded['alv'], 'nbu' => $ded['nbu'], 'tax' => $ded['tax'],
        'other_ded' => $otherDed, 'total_ded' => $totalDed,
        'net' => $net, 'spesen' => $spesen, 'payout' => $payout,
        'ag' => $ag, 'ag_total' => round(array_sum($ag), 2),
        'lines' => $lines,
        'entries' => array_map(fn($e) => [
            'date' => $e['date'], 'from' => $e['time_from'], 'to' => $e['time_to'],
            'pause' => (int)$e['pause_min'], 'hours' => (float)$e['hours'], 'note' => $e['note'],
        ], $entries),
        'rates' => $pick(['rate_hour', 'pct_vac', 'pct_hol', 'pct_ahv', 'pct_alv', 'pct_nbu', 'pct_tax', 'pct_ag_ahv', 'pct_ag_alv', 'pct_vk', 'pct_fak', 'pct_uvg']),
        'employer' => $pick(['employer_name', 'employer_street', 'employer_zip', 'employer_city', 'employer_phone', 'employer_iban', 'employer_bic', 'sva_member_no']),
        'employee' => $pick(['id', 'emp_name', 'emp_sex', 'emp_street', 'emp_zip', 'emp_city', 'emp_iban', 'emp_ahv', 'emp_birth', 'emp_grade', 'emp_entry', 'emp_job', 'emp_lang']),
    ];
}

/** Zeilen aus Abrechnungen der Version 1 (mit portugiesischer Spalte) in Version 2 umwandeln */
function norm_lines(array $lines): array
{
    return array_map(fn($l) => count($l) === 8 ? [$l[0], $l[1], $l[3], $l[4], $l[5], $l[6], $l[7]] : $l, $lines);
}

/** Jahressummen – für eine Person oder alle (eid = null) */
function year_totals(int $y, ?int $eid = null): array
{
    $sql = 'SELECT * FROM payslips WHERE year=?' . ($eid ? ' AND employee_id=?' : '') . ' ORDER BY month';
    $st = db()->prepare($sql);
    $st->execute($eid ? [$y, $eid] : [$y]);
    $t = ['months' => [], 'hours' => 0.0, 'gross' => 0.0, 'ahv' => 0.0, 'alv' => 0.0, 'nbu' => 0.0, 'tax' => 0.0, 'net' => 0.0, 'spesen' => 0.0, 'payout' => 0.0,
          'ag' => ['ahv' => 0.0, 'alv' => 0.0, 'vk' => 0.0, 'fak' => 0.0, 'uvg' => 0.0], 'ag_total' => 0.0, 'from' => null, 'to' => null, 'count' => 0];
    foreach ($st->fetchAll() as $r) {
        $d = json_decode($r['data'], true) ?: [];
        $m = (int)$r['month'];
        if (!isset($t['months'][$m])) $t['months'][$m] = ['hours' => 0.0, 'gross' => 0.0, 'ahv' => 0.0, 'alv' => 0.0, 'nbu' => 0.0, 'tax' => 0.0, 'net' => 0.0, 'spesen' => 0.0, 'payout' => 0.0, 'ag_total' => 0.0, 'imported' => 0, 'rows' => []];
        foreach (['hours', 'gross', 'ahv', 'alv', 'nbu', 'tax', 'net', 'spesen', 'payout', 'ag_total'] as $k) {
            $t[$k] += (float)$r[$k];
            $t['months'][$m][$k] += (float)$r[$k];
        }
        $t['months'][$m]['imported'] |= (int)$r['imported'];
        $t['months'][$m]['rows'][] = $r;
        foreach ($t['ag'] as $k => $_) $t['ag'][$k] += (float)($d['ag'][$k] ?? 0);
        if ((float)$r['gross'] > 0) { $t['from'] = min($t['from'] ?? 13, $m); $t['to'] = max($t['to'] ?? 0, $m); }
        $t['count']++;
    }
    foreach ($t as $k => $v) if (is_float($v)) $t[$k] = round($v, 2);
    foreach ($t['ag'] as $k => $v) $t['ag'][$k] = round($v, 2);
    return $t;
}
