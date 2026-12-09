<?php
/**
 * Fachliche Regeln: Richtwerte der Sozialversicherungen pro Jahr, Lohnfortzahlung bei Krankheit und Unfall.
 * Grundlagen (Stand Dezember 2026):
 * - AHV/IV/EO 10.6 % (je 5.3 %), ALV 2.2 % (je 1.1 %) bis CHF 148'200 – unverändert 2026/2027
 * - Vereinfachtes Verfahren: Einzellohn bis BVG-Eintrittsschwelle, Lohnsumme bis doppelte max. AHV-Jahresrente, Steuer 5 %
 * - Privathaushalt: AHV auf jedem Lohn; beitragsfrei bis CHF 750/Jahr für Jugendliche bis 25; Rentner-Freibetrag CHF 16'800/Jahr
 * - NAV Hauswirtschaft (Bund) Mindestlöhne ab 1.1.2026, gültig bis 31.12.2028
 * - NAV Kanton Zürich (LS 821.12): Zürcher Skala (3 Wo., 8 Wo., +1 Wo./Jahr bis 6 Monate), KTG-Pflicht 80 % ab 31. Tag (720 Tage),
 *   in der Wartefrist zahlt der Arbeitgeber dieselben 80 %, Prämie mind. zur Hälfte Arbeitgeber; ohne KTG haftet der Arbeitgeber
 * - Unfall (Art. 324b OR, UVG): Unfalltag + 2 Tage 80 % durch Arbeitgeber, ab 3. Tag UVG-Taggeld 80 %
 */

/** Richtwerte pro Jahr (gilt bis zum nächsten Eintrag) */
function sv_reference(?int $y = null): array
{
    $y ??= (int)date('Y');
    $R = [
        2026 => ['ahv' => 5.30, 'alv' => 1.10, 'alv_max' => 148200, 'va_single' => 22680, 'va_total' => 60480, 'bvg' => 22680, 'rentner' => 16800,
                 'youth' => 750, 'tax_va' => 5.00, 'hol_zh' => 3.59, 'nbu_hours' => 8,
                 'min' => ['ungelernt' => 20.35, 'erfahren' => 22.30, 'efz' => 24.55, 'eba' => 22.30], 'stand' => '1.1.2026'],
        2027 => ['ahv' => 5.30, 'alv' => 1.10, 'alv_max' => 148200, 'va_single' => 23040, 'va_total' => 61440, 'bvg' => 23040, 'rentner' => 16800,
                 'youth' => 750, 'tax_va' => 5.00, 'hol_zh' => 3.59, 'nbu_hours' => 8,
                 'min' => ['ungelernt' => 20.35, 'erfahren' => 22.30, 'efz' => 24.55, 'eba' => 22.30], 'stand' => '1.1.2027'],
    ];
    $r = $R[2026];
    foreach ($R as $yy => $v) if ($yy <= $y) $r = $v + ['year' => $yy];
    return $r + ['year' => 2026];
}

/**
 * Ordentliches statt vereinfachtes Abrechnungsverfahren im Monat?
 * Ohne Monat: für das ganze Jahr massgebend (Stand Dezember – gewechselt wird auf den 1. Januar).
 */
function sva_ordinary(?int $y = null, ?int $m = null): bool
{
    $y ??= (int)date('Y');
    return (settings_at($y, $m ?? 12)['sva_procedure'] ?? 'vereinfacht') === 'ordentlich';
}

const NAV_CATS = ['ungelernt' => 'ungelernt', 'erfahren' => 'ungelernt, mind. 4 Jahre Erfahrung', 'efz' => 'gelernt mit EFZ', 'eba' => 'gelernt mit EBA'];

/** Mindestlohn NAV Hauswirtschaft für die Kategorie der Person */
function nav_min_for(array $e, ?int $y = null): float
{
    $cat = array_search($e['emp_nav_cat'] ?? '', NAV_CATS, true) ?: 'ungelernt';
    return (float)sv_reference($y)['min'][$cat];
}

/** Regeln für Absenzen: Arbeitgeber, überschrieben durch die Person (leer / «wie Arbeitgeber» = übernehmen) */
function abs_rules(array $e, string $date): array
{
    $s = settings_at((int)substr($date, 0, 4), (int)substr($date, 5, 2));
    $ee = isset($e['id']) ? emp_at($e, (int)substr($date, 0, 4), (int)substr($date, 5, 2)) : $e;
    $r = [];
    foreach (['sick_ktg', 'sick_wait', 'sick_wait_pct', 'sick_scale', 'sick_pct', 'sick_start', 'acc_wait_pct', 'acc_after', 'acc_after_pct'] as $k) {
        $v = trim((string)($ee['emp_abs_' . $k] ?? ''));
        $r[$k] = ($v === '' || $v === 'wie Arbeitgeber') ? (string)($s['abs_' . $k] ?? settings_def()['abs_' . $k][0]) : $v;
    }
    $r['sick_ktg'] = in_array($r['sick_ktg'], ['1', 'ja'], true);
    $r['scale'] = str_starts_with($r['sick_scale'], 'Berner') ? 'be' : (str_starts_with($r['sick_scale'], 'Basler') ? 'bs' : 'zh');
    $r['start3m'] = str_contains($r['sick_start'], '3 Monat');
    $r['acc_employer'] = str_starts_with($r['acc_after'], 'Arbeitgeber');
    return $r;
}

/** Wochen Lohnfortzahlung im Dienstjahr $n (1 = erstes Jahr) nach Skala */
function abs_scale_weeks(string $scale, int $n): int
{
    return match ($scale) {
        'be' => $n <= 1 ? 3 : ($n === 2 ? 4 : ($n <= 4 ? 9 : ($n <= 9 ? 13 : ($n <= 14 ? 17 : ($n <= 19 ? 22 : 26))))),
        'bs' => $n <= 1 ? 3 : ($n <= 3 ? 9 : ($n <= 10 ? 13 : ($n <= 15 ? 17 : ($n <= 20 ? 22 : 26)))),
        default => $n <= 1 ? 3 : ($n === 2 ? 8 : min(26, 9 + ($n - 3))),
    };
}

/** Anspruch am Datum: [Wochen, Dienstjahr, Beginn Dienstjahr, Arbeitstage-Anspruch] – null ohne Eintrittsdatum */
function abs_entitlement(array $e, string $date): ?array
{
    if (empty($e['emp_entry'])) return null;
    $r = abs_rules($e, $date);
    $start = new DateTimeImmutable($e['emp_entry']);
    $d = new DateTimeImmutable($date);
    if ($r['start3m'] && $d < $start->modify('+3 months')) return [0, 1, $start->format('Y-m-d'), 0];
    $years = (int)$start->diff($d)->y;
    $weeks = abs_scale_weeks($r['scale'], $years + 1);
    $ee = emp_at($e, (int)$d->format('Y'), (int)$d->format('n'));
    $perWeek = max(1, count(array_filter(explode(',', (string)$ee['work_days']), 'strlen')));
    return [$weeks, $years + 1, $start->modify("+$years years")->format('Y-m-d'), $weeks * $perWeek];
}

/** Erster Tag einer zusammenhängenden Absenz (gleiche Art, Lücken bis 4 Tage) */
function abs_episode_start(int $eid, string $kind, string $date): string
{
    $st = db()->prepare('SELECT date FROM absences WHERE employee_id=? AND kind=? AND date<? ORDER BY date DESC LIMIT 60');
    $st->execute([$eid, $kind, $date]);
    $cur = $date;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $prev) {
        if ((strtotime($cur) - strtotime($prev)) / 86400 > 4) break;
        $cur = $prev;
    }
    return $cur;
}

/**
 * Vorschlag Lohn-% für eine Absenz: [Prozent, Begründung].
 * Berücksichtigt Einstellungen (Arbeitgeber/Person), Tag der Absenz und bereits bezogene Tage im Dienstjahr.
 */
function abs_suggest(array $e, string $kind, string $date, ?string $episodeStart = null): array
{
    if ($kind === 'ferien') {
        $ee = emp_at($e, (int)substr($date, 0, 4), (int)substr($date, 5, 2));
        return (float)$ee['pct_vac'] > 0 ? [0.0, 'mit Ferienzuschlag abgegolten'] : [100.0, 'Ferienlohn'];
    }
    $r = abs_rules($e, $date);
    $first = $episodeStart ?? abs_episode_start((int)$e['id'], $kind, $date);
    $day = (int)round((strtotime($date) - strtotime($first)) / 86400);   // 0 = erster Tag
    if ($kind === 'unfall') {
        if ($day <= 2) return [(float)$r['acc_wait_pct'], 'Unfalltag und 2 Folgetage (Art. 324b OR)'];
        return $r['acc_employer'] ? [(float)$r['acc_after_pct'], 'ab dem 3. Tag nach dem Unfalltag – Arbeitgeber zahlt weiter, UVG-Taggeld an Arbeitgeber']
                                  : [0.0, 'ab dem 3. Tag nach dem Unfalltag zahlt die Unfallversicherung das Taggeld'];
    }
    // Krankheit
    $ent = abs_entitlement($e, $date);
    if ($ent && $ent[3] === 0) return [0.0, 'noch kein Anspruch (erste 3 Monate)'];
    if ($r['sick_ktg']) {
        $wait = max(0, (int)$r['sick_wait']);
        return $day < $wait ? [(float)$r['sick_wait_pct'], "Wartefrist KTG (Tag " . ($day + 1) . " von $wait)"]
                            : [0.0, 'ab Tag ' . ($wait + 1) . ' zahlt die Krankentaggeldversicherung'];
    }
    if ($ent) {
        $st = db()->prepare("SELECT COUNT(DISTINCT date) FROM absences WHERE employee_id=? AND kind='krank' AND pct>0 AND date>=? AND date<?");
        $st->execute([$e['id'], $ent[2], $date]);
        $used = (int)$st->fetchColumn();
        if ($used >= $ent[3]) return [0.0, sprintf('Anspruch ausgeschöpft (%d Wochen im %d. Dienstjahr)', $ent[0], $ent[1])];
        return [(float)$r['sick_pct'], sprintf('%s Skala: %d Wochen im %d. Dienstjahr, %d von %d Arbeitstagen bezogen', ['zh' => 'Zürcher', 'be' => 'Berner', 'bs' => 'Basler'][$r['scale']], $ent[0], $ent[1], $used, $ent[3])];
    }
    return [(float)$r['sick_pct'], 'Lohnfortzahlung bei Krankheit'];
}

/**
 * Prüfung der Einstellungen und Personen gegen die Richtwerte des Jahres.
 * Gibt [[Status ok|warn|info, Titel, Detail], …] zurück.
 */
function sv_checks(int $y): array
{
    $ref = sv_reference($y);
    $s = settings_at($y, 1);
    $out = [];
    $cmp = function (string $label, $have, $want) use (&$out) {
        $ok = abs((float)$have - (float)$want) < 0.001;
        $out[] = [$ok ? 'ok' : 'warn', $label, $ok ? number_format((float)$want, 2) . ' %' : 'eingestellt ' . number_format((float)$have, 2) . ' %, Richtwert ' . number_format((float)$want, 2) . ' %'];
    };
    $cmp('AHV/IV/EO Arbeitnehmer', $s['pct_ahv'], $ref['ahv']);
    $cmp('AHV/IV/EO Arbeitgeber', $s['pct_ag_ahv'], $ref['ahv']);
    $cmp('ALV Arbeitnehmer', $s['pct_alv'], $ref['alv']);
    $cmp('ALV Arbeitgeber', $s['pct_ag_alv'], $ref['alv']);
    $ord = sva_ordinary($y);
    $out[] = ['info', 'Abrechnungsverfahren', $ord ? 'Ordentlich: SVA stellt Akontorechnungen, kein Steuerabzug.' : 'Vereinfacht: AHV und Steuerabzug einmal jährlich mit der SVA.'];
    $total = 0.0;
    foreach (employees() as $e) {
        if (!$e['active']) continue;
        $ee = emp_at($e, $y, 1);
        $t = year_totals($y, $e['id']);
        $gross = (float)$t['gross'];
        $total += $gross;
        $min = nav_min_for($ee, $y);
        $rate = (float)$ee['rate_hour'];
        $out[] = [$rate >= $min ? 'ok' : 'warn', emp_first($e) . ': Mindestlohn NAV Hauswirtschaft', sprintf('CHF %.2f/Std. – Minimum %s CHF %.2f (ohne Ferien-/Feiertagszuschlag, ab durchschnittlich 5 Std./Woche)', $rate, $ee['emp_nav_cat'] ?: 'ungelernt', $min)];
        if (!$ord && (float)$ee['pct_tax'] > 0) $out[] = [abs((float)$ee['pct_tax'] - $ref['tax_va']) < 0.001 ? 'ok' : 'warn', emp_first($e) . ': Steuerabzug vereinfachtes Verfahren', sprintf('%.2f %% (Richtwert %.2f %%)', $ee['pct_tax'], $ref['tax_va'])];
        if ($gross > 0) {
            $proj = $t['count'] ? $gross / $t['count'] * 12 : $gross;
            if ($ord) $out[] = [$proj <= $ref['bvg'] ? 'ok' : 'warn', emp_first($e) . ': BVG-Eintrittsschwelle', sprintf('Jahreslohn %d bisher CHF %s (hochgerechnet CHF %s) – Schwelle CHF %s. Darüber: BVG-Pflicht (Pensionskasse, wird von Lohnli nicht berechnet).', $y, chf($gross), chf($proj), chf($ref['bvg']))];
            else $out[] = [$proj <= $ref['va_single'] ? 'ok' : 'warn', emp_first($e) . ': Grenze vereinfachtes Verfahren / BVG', sprintf('Jahreslohn %d bisher CHF %s (hochgerechnet CHF %s) – Grenze CHF %s. Darüber: kein vereinfachtes Verfahren mehr, BVG-Pflicht.', $y, chf($gross), chf($proj), chf($ref['va_single']))];
        }
        if (!empty($ee['emp_birth'])) {
            $age = (int)(new DateTimeImmutable($ee['emp_birth']))->diff(new DateTimeImmutable("$y-12-31"))->y;
            if ($age <= 25) $out[] = ['info', emp_first($e) . ': Jugendliche bis 25', sprintf('Bis CHF %d Jahreslohn im Privathaushalt beitragsfrei (auf Verlangen abrechenbar).', $ref['youth'])];
            $refAge = (($ee['emp_sex'] ?? 'F') !== 'M' && (int)substr($ee['emp_birth'], 0, 4) <= 1963) ? 64 : 65;   // Frauen der Übergangsjahrgänge: ca. 64
            if ($age >= $refAge) $out[] = ['info', emp_first($e) . ': Referenzalter erreicht', sprintf('Freibetrag CHF %s pro Jahr; ALV entfällt. Bitte AHV/ALV-Einstellung prüfen.', chf($ref['rentner']))];
        }
    }
    if ($ord) $out[] = ['info', 'Lohnsumme', sprintf('Alle Personen %d: CHF %s. Bis CHF %s wäre auch das vereinfachte Verfahren möglich.', $y, chf($total), chf($ref['va_total']))];
    else $out[] = [$total <= $ref['va_total'] ? 'ok' : 'warn', 'Lohnsumme vereinfachtes Verfahren', sprintf('Alle Personen %d: CHF %s – Grenze CHF %s', $y, chf($total), chf($ref['va_total']))];
    return $out;
}

/** Akontobeiträge an die SVA (ordentliches Verfahren) für ein Jahr */
function sva_akonto(int $y): array
{
    $st = db()->prepare('SELECT * FROM sva_akonto WHERE year=? ORDER BY paid_on, id');
    $st->execute([$y]);
    return $st->fetchAll();
}

function sva_akonto_total(int $y): float
{
    return round(array_sum(array_map(fn($r) => (float)$r['amount'], sva_akonto($y))), 2);
}

/** Erwartete SVA-Rechnung aus den Jahressummen: AHV/ALV beider Seiten, Verwaltungskosten, FAK und Steuerabzug */
function sva_expected(array $t): float
{
    return round($t['ahv'] + $t['alv'] + $t['ag']['ahv'] + $t['ag']['alv'] + $t['ag']['vk'] + $t['ag']['fak'] + $t['tax'], 2);
}
