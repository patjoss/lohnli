<?php
declare(strict_types=1);

require_once __DIR__ . '/pdf.php';

function pdf_num(?float $v, int $dec = 2): string
{
    return $v === null ? '' : number_format($v, $dec, '.', '’');
}

function iban_fmt(string $iban): string
{
    return trim(chunk_split(strtoupper(preg_replace('/\s+/', '', $iban)), 4, ' '));
}

/** PDF der Monatsabrechnung aus eingefrorenen Daten */
function payslip_pdf(array $d, array $row): string
{
    require_once __DIR__ . '/pdf_style.php';
    $p = new MiniPdf();
    $y = (int)$d['year']; $m = (int)$d['month'];
    $er = $d['employer']; $ee = $d['employee'];
    $lang = doc_lang($ee);
    $lines = norm_lines($d['lines']);
    $p->title = dt('Lohnabrechnung') . ' ' . dt_month($m) . " $y";
    $p->addPage();
    $X = PDF_X; $R = PDF_X + PDF_W;

    // Kopf: Akzentlinie, Logo + Absender links, Dokumentart rechts
    pc($p, PC_ACC); $p->rect(0, 0, 210, 2.2, -1);
    $lw = pdf_logo($p, $X, 11, 13);
    $tx = $X + ($lw ? $lw + 3.5 : 0);
    pc($p, PC_INK); $p->font('B', 10); $p->text($tx, 15.5, $er['employer_name']);
    pc($p, PC_MUT); $p->font('', 8);
    $p->text($tx, 19.8, $er['employer_street'] . ', ' . $er['employer_zip'] . ' ' . $er['employer_city']);
    if (!empty($er['employer_phone'])) $p->text($tx, 23.6, 'Tel. ' . $er['employer_phone']);
    pc($p, PC_ACC); $p->font('B', 7.5); $p->text($R, 15.5, pdf_spaced(mb_strtoupper(dt('Lohnabrechnung'))), 'R');

    // Empfänger im Fenster links
    pc($p, PC_MUT); $p->font('', 6.6);
    $p->text($X, 47, $er['employer_name'] . ' · ' . $er['employer_street'] . ' · ' . $er['employer_zip'] . ' ' . $er['employer_city']);
    pc($p, PC_INK); $p->font('', 10.5);
    $p->text($X, 53, dt(($ee['emp_sex'] ?? 'F') === 'M' ? 'Herr' : 'Frau'));
    $p->font('B', 10.5); $p->text($X, 58, $ee['emp_name']);
    $p->font('', 10.5);
    $p->text($X, 63, $ee['emp_street']);
    $p->text($X, 68, $ee['emp_zip'] . ' ' . $ee['emp_city']);
    if (!empty($ee['emp_ahv'])) { pc($p, PC_MUT); $p->font('', 7.5); $p->text($X, 73.5, dt('AHV-Nr.') . ' ' . $ee['emp_ahv']); pc($p, PC_INK); }

    // Titel rechts neben dem Fenster
    pc($p, PC_INK); $p->font('B', 22); $p->text($R, 58, dt_month($m) . ' ' . $y, 'R');
    if (!empty($row['draft'])) pdf_pill($p, $R, 49.5, dt('ENTWURF'), 'red', 'R');
    elseif (!empty($d['imported'])) pdf_pill($p, $R, 49.5, dt('Kopie – extern abgerechnet'), 'mut', 'R');

    // Kennzahlen
    $visits = empty($d['imported']) ? (int)($d['visits'] ?? count($d['entries'])) : 0;
    $yy = pdf_kpis($p, 80, [
        [dt('Lohnperiode'), sprintf('%02d.%02d. – %02d.%02d.%d', 1, $m, last_day($y, $m), $m, $y)],
        [dt('Arbeitsstunden'), pdf_num((float)$d['hours']) . ' ' . dt('Std.'), $visits ? $visits . ' ' . dt('Einsätze') : ''],
        [dt('Zahltag'), fmt_date($row['pay_date'] ?? '') ?: '–'],
        [dt('Auszahlung'), 'CHF ' . pdf_num($d['payout']), '', true],
    ]);

    // Lohnarten
    $pctFmt = fn($v) => $v === null ? '' : rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.') . ' %';
    $cols = [[dt('Lohnart'), 82, 'L'], [dt('Basis'), 24, 'R'], [dt('Satz'), 20, 'R'], [dt('Menge'), 18, 'R'], [dt('Betrag CHF'), 26, 'R']];
    $rows = [];
    $add = function (array $l) use (&$rows, $pctFmt) {
        [, $de, $basis, $pct, $qty, $amt] = $l;
        $rows[] = [dt($de), pdf_num($basis), $pctFmt($pct), pdf_num($qty), pdf_num($amt)];
    };
    foreach ($lines as $l) if ($l[6] === 'lohn') $add($l);
    $rows[] = ['_sub' => [dt('Bruttolohn'), '', '', '', pdf_num($d['gross'])]];
    foreach ($lines as $l) if ($l[6] === 'abzug') $add($l);
    $rows[] = ['_sub' => [dt('Total Abzüge'), '', '', '', pdf_num(-$d['total_ded'])]];
    $rows[] = ['_total' => [dt('Nettolohn'), '', '', '', pdf_num($d['net'])]];
    $hasSp = false;
    foreach ($lines as $l) if ($l[6] === 'spesen') { $add($l); $hasSp = true; }
    if ($hasSp) $rows[] = ['_sub' => [dt('Spesen total'), '', '', '', pdf_num($d['spesen'])]];
    $rows[] = ['_hl' => [dt('Auszahlung'), '', '', '', 'CHF ' . pdf_num($d['payout'])]];
    pdf_table($p, $yy, $cols, $rows, ['onBreak' => function () use ($p) { pdf_foot($p); $p->addPage(); return 22.0; }]);

    // Überweisung
    $yy += 1;
    if ($yy > 250) { pdf_foot($p); $p->addPage(); $yy = 22; }
    $pd = fmt_date($row['pay_date'] ?? '');
    $p->roundRect($X, $yy, PDF_W, 15, 2.5, PC_SOFT, PC_LINE, 0.25);
    pc($p, PC_MUT); $p->font('B', 6.6); $p->text($X + 4, $yy + 5.4, mb_strtoupper(dt('Überweisung am')) . ' ' . $pd);
    pc($p, PC_INK); $p->font('B', 10); $p->text($X + 4, $yy + 11.3, iban_fmt($ee['emp_iban']));
    pc($p, PC_TXT); $p->font('', 8.5); $p->text($X + 74, $yy + 11.3, $ee['emp_name']);
    pc($p, PC_ACC_D); $p->font('B', 11); $p->text($R - 4, $yy + 11.3, 'CHF ' . pdf_num($d['payout']), 'R');
    pc($p, PC_INK);
    $yy += 23;

    // Arbeitszeiten
    $brk = function () use ($p) { pdf_foot($p); $p->addPage(); return 22.0; };
    if ($d['entries']) {
        if ($yy > 240) $yy = $brk();
        $yy = pdf_section($p, $yy, dt('Arbeitszeiten'));
        $rows = [];
        foreach ($d['entries'] as $e) {
            $ts = strtotime($e['date']);
            $span = ($e['from'] && $e['to']) ? $e['from'] . ' – ' . $e['to'] : '';
            $rows[] = [dt_wd((int)date('N', $ts)) . ' ' . date('d.m.Y', $ts), $span, $e['pause'] ? $e['pause'] . ' ' . dt('Min.') : '', pdf_num($e['hours']), mb_strimwidth((string)$e['note'], 0, 55, '…')];
        }
        $rows[] = ['_total' => [dt('Total'), '', '', pdf_num($d['hours']), '']];
        pdf_table($p, $yy, [[dt('Datum'), 34, 'L'], [dt('Zeit'), 32, 'L'], [dt('Pause'), 18, 'R'], [dt('Std.'), 18, 'R'], [dt('Bemerkung'), 68, 'L']], $rows, ['size' => 8.2, 'rowh' => 5.8, 'mutCol' => 4, 'boldCol' => 3, 'onBreak' => $brk]);
    }

    // Absenzen
    if (!empty($d['absences'])) {
        if ($yy > 245) $yy = $brk();
        $yy = pdf_section($p, $yy, dt('Absenzen'));
        $rows = [];
        foreach ($d['absences'] as $a) {
            $ts = strtotime($a['date']);
            $kind = ['krank' => 'Krankheit', 'unfall' => 'Unfall', 'ferien' => 'Ferien'][$a['kind']] ?? $a['kind'];
            $rows[] = [dt_wd((int)date('N', $ts)) . ' ' . date('d.m.Y', $ts), dt($kind), pdf_num($a['hours']), $a['pct'] > 0 ? dt('Lohn {pct} %', ['pct' => rtrim(rtrim(number_format($a['pct'], 1, '.', ''), '0'), '.')]) : dt('mit Ferienzuschlag abgegolten')];
        }
        pdf_table($p, $yy, [[dt('Datum'), 34, 'L'], [dt('Art'), 50, 'L'], [dt('Std.'), 18, 'R'], [dt('Lohn'), 68, 'L']], $rows, ['size' => 8.2, 'rowh' => 5.8, 'mutCol' => 3, 'onBreak' => $brk]);
    }

    pdf_foot($p, dt(($d['proc'] ?? 'v') === 'o' ? 'fuss_nr_o' : 'fuss_nr', ['nr' => $er['sva_member_no']]));
    return $p->output();
}

/** Jahresübersicht für SVA / UVG / Lohnausweis (alle Mitarbeitenden) */
function year_pdf(int $y): string
{
    doc_lang_cur('de');   // Dokument nur auf Deutsch
    require_once __DIR__ . '/pdf_style.php';
    $s = all_settings();
    $all = year_totals($y);
    $p = new MiniPdf();
    $p->title = "Jahresübersicht Lohn $y";
    $people = [];
    foreach (employees() as $e) { $t = year_totals($y, $e['id']); if ($t['count']) $people[] = [$e, $t]; }
    $maxMonths = 0; foreach ($people as [, $t]) $maxMonths = max($maxMonths, count($t['months']));
    $lastM = $y < (int)date('Y') ? 12 : max(1, (int)date('n') - 0);
    $badge = $maxMonths < 12 && $people ? [$maxMonths . ' von 12 Monaten abgerechnet', 'amb'] : ($people ? ['Vollständig', 'acc'] : null);
    $first = true;
    $newPage = function () use ($p, $s, $y, $badge, &$first) {
        if (!$first) pdf_foot($p, 'Jahresübersicht Lohn ' . $y);
        $p->addPage();
        if ($first) {
            $first = false;
            return pdf_head($p, $s, 'Jahresübersicht', "Jahresübersicht Lohn $y",
                $s['employer_name'] . ', ' . $s['employer_street'] . ', ' . $s['employer_zip'] . ' ' . $s['employer_city'],
                'SVA Zürich Mitglied-Nr. ' . $s['sva_member_no'] . '  ·  UVG ' . $s['uvg_insurer'] . ' ' . $s['uvg_contract'], $badge);
        }
        pc($p, PC_ACC); $p->rect(0, 0, 210, 2.2, -1);
        pc($p, PC_MUT); $p->font('', 8); $p->text(PDF_X, 14, "Jahresübersicht Lohn $y"); pc($p, PC_INK);
        return 24.0;
    };
    $yy = $newPage();
    $yy = pdf_kpis($p, $yy, [
        ['Bruttolohn', 'CHF ' . pdf_num($all['gross']), $all['count'] . ' Abrechnungen'],
        ['Ausbezahlt', 'CHF ' . pdf_num($all['payout']), 'netto inkl. Spesen'],
        ['Stunden', pdf_num($all['hours']), $all['hours'] > 0 ? 'Ø CHF ' . pdf_num($all['gross'] / $all['hours']) . '/Std. brutto' : ''],
        ['Kosten Arbeitgeber', 'CHF ' . pdf_num($all['gross'] + $all['spesen'] + $all['ag_total']), 'Lohn + Spesen + AG-Beiträge', true],
    ]);
    if ($maxMonths < 12 && $people) $yy = pdf_notice($p, $yy - 2, 'Noch nicht alle Monate abgerechnet – die Jahreswerte sind vorläufig. Für SVA, UVG und Lohnausweis erst nach der Dezember-Abrechnung verwenden.', 'amb');

    $brk = fn() => $newPage();
    foreach ($people as [$e, $t]) {
        if ($yy > 170) $yy = $brk();
        $yy = pdf_section($p, $yy, $e['emp_name'], 'AHV ' . $e['emp_ahv'] . '  ·  geb. ' . fmt_date($e['emp_birth']) . '  ·  ' . ($e['emp_sex'] === 'M' ? 'männlich' : 'weiblich') . '  ·  UVG-Code ' . $e['uvg_code']);
        $vals = []; foreach (range(1, 12) as $mm) $vals[] = round((float)($t['months'][$mm]['gross'] ?? 0), 2);
        pdf_bars($p, PDF_X, $yy - 3, PDF_W, 36, array_map(fn($mm) => mb_substr(MONTHS_DE[$mm], 0, 3), range(1, 12)), $vals, -1, '%.0f');
        $yy += 38;
        $rows = [];
        foreach ($t['months'] as $mm => $r) {
            $rows[] = [MONTHS_DE[$mm] . ($r['imported'] ? ' *' : ''), pdf_num((float)$r['hours']), pdf_num((float)$r['gross']), pdf_num((float)$r['ahv']), pdf_num((float)$r['alv']), pdf_num((float)$r['tax']), pdf_num((float)$r['net']), pdf_num((float)$r['spesen']), pdf_num((float)$r['payout'])];
        }
        $rows[] = ['_total' => ['Total', pdf_num($t['hours']), pdf_num($t['gross']), pdf_num($t['ahv']), pdf_num($t['alv']), pdf_num($t['tax']), pdf_num($t['net']), pdf_num($t['spesen']), pdf_num($t['payout'])]];
        pdf_table($p, $yy, [['Monat', 26, 'L'], ['Std.', 16, 'R'], ['Brutto', 21, 'R'], ['AHV', 17, 'R'], ['ALV', 15, 'R'], ['Steuer', 17, 'R'], ['Netto', 20, 'R'], ['Spesen', 17, 'R'], ['Auszahlung', 21, 'R']], $rows, ['size' => 8, 'rowh' => 5.6, 'boldCol' => 8, 'onBreak' => $brk]);
        $yy += 3;
        $z9 = $t['ahv'] + $t['alv'] + $t['nbu'];
        $la = [
            ['Zeitraum', $t['from'] ? sprintf('01.%02d. – %02d.%02d.%d', $t['from'], last_day($y, $t['to']), $t['to'], $y) : '–'],
            ['Ziff. 1/8  Bruttolohn', 'CHF ' . pdf_num($t['gross'])],
            ['Ziff. 9  Beiträge AHV/IV/EO/ALV/NBUV', 'CHF ' . pdf_num($z9)],
            ['Ziff. 11  Nettolohn', 'CHF ' . pdf_num($t['gross'] - $z9), true],
            ['Ziff. 13.1.2  Effektive Spesen', $t['spesen'] > 0 ? 'CHF ' . pdf_num($t['spesen']) : '–'],
            ['Ziff. 15  Bemerkungen', $e['emp_grade'] ? pdf_num((float)$e['emp_grade']) . '%-Stelle' : '–'],
        ];
        if ($yy + 52 > PDF_BOTTOM) $yy = $brk();
        $yy += pdf_card($p, PDF_X, $yy, PDF_W, "Lohnausweis $y – " . emp_first($e), $la, true) + 6;
    }

    // SVA, UVG, Kosten – zwei Spalten
    $cw = (PDF_W - 5) / 2;
    $sva = [];
    foreach ($people as [$e, $t]) $sva[] = [emp_first($e) . ' (' . $e['emp_ahv'] . ')', 'CHF ' . pdf_num($t['gross'])];
    $sva[] = ['AHV-/ALV-pflichtige Lohnsumme', 'CHF ' . pdf_num($all['gross']), true];
    if (sva_ordinary($y)) {
        $ak = sva_akonto_total($y);
        $sva[] = ['Beiträge gemäss Abrechnungen ca.', 'CHF ' . pdf_num(sva_expected($all))];
        $sva[] = ['Bezahlte Akontobeiträge', 'CHF ' . pdf_num($ak)];
        $sva[] = [sva_expected($all) >= $ak ? 'Nachzahlung ca.' : 'Gutschrift ca.', 'CHF ' . pdf_num(abs(sva_expected($all) - $ak))];
    } else {
        $sva[] = ['Abgezogener Steuerabzug', 'CHF ' . pdf_num($all['tax'])];
        $sva[] = ['Erwartete SVA-Rechnung ca.', 'CHF ' . pdf_num(sva_expected($all))];
    }
    $uvg = [
        ['Vertrag', (string)$s['uvg_contract']],
        ['Kunde', (string)$s['uvg_customer']],
        ['UVG-Lohnsumme', 'CHF ' . pdf_num($all['gross']), true],
        ['Prämie BU (Schätzung)', 'CHF ' . pdf_num($all['ag']['uvg'])],
    ];
    $cost = [
        ['Bruttolöhne + Spesen', 'CHF ' . pdf_num($all['gross'] + $all['spesen'])],
        ['AG-Beiträge AHV/ALV', 'CHF ' . pdf_num($all['ag']['ahv'] + $all['ag']['alv'])],
        ['Verwaltungskosten, FAK', 'CHF ' . pdf_num($all['ag']['vk'] + $all['ag']['fak'])],
        ['UVG Berufsunfall', 'CHF ' . pdf_num($all['ag']['uvg'])],
        ['Total Kosten', 'CHF ' . pdf_num($all['gross'] + $all['spesen'] + $all['ag_total']), true],
    ];
    $h1 = max(11 + count($sva) * 6.2 + 2, 11 + count($uvg) * 6.2 + 2);
    $h2 = 11 + count($cost) * 6.2 + 2;
    if ($yy + $h1 + $h2 + 14 > PDF_BOTTOM) $yy = $brk();
    $yy = pdf_section($p, $yy, 'Meldungen und Kosten');
    pdf_card($p, PDF_X, $yy, $cw, 'SVA Zürich – Lohndeklaration', $sva, false, $h1);
    pdf_card($p, PDF_X + $cw + 5, $yy, $cw, 'UVG ' . $s['uvg_insurer'], $uvg, false, $h1);
    $yy += $h1 + 5;
    pdf_card($p, PDF_X, $yy, PDF_W, 'Kosten Arbeitgeber (Information)', $cost, true);
    pdf_foot($p, 'Jahresübersicht Lohn ' . $y . ' · * übernommen (extern abgerechnet)', 'Lohnausweis mit dem offiziellen Formular 11 der ESTV ausstellen.');
    return $p->output();
}

/**
 * Lohnausweis im Aufbau des amtlichen Formulars 11 (A4, Ziffern 1–15, Felder A–I).
 */
function la_pdf(array $e, int $y, ?string $issueDate = null): string
{
    $e = emp_at($e, $y, 12);   // Angaben per Ende Jahr
    // Bevorzugt das amtliche Formular 11 ausfüllen; sonst eigener Nachbau
    require_once __DIR__ . '/pdf_form.php';
    try { $official = la_official_pdf($e, $y, $issueDate); if ($official) return $official; }
    catch (Throwable $ex) { app_log('Formular 11 konnte nicht ausgefüllt werden: ' . $ex->getMessage(), 'System'); }
    return la_pdf_own($e, $y, $issueDate);
}

function la_pdf_own(array $e, int $y, ?string $issueDate = null): string
{
    doc_lang_cur('de');   // Dokument nur auf Deutsch
    $s = all_settings();
    $t = year_totals($y, $e['id']);
    $z9 = round($t['ahv'] + $t['alv'] + $t['nbu'], 2);
    $net = round($t['gross'] - $z9, 2);
    $from = $t['from'] ? sprintf('01.%02d.%d', $t['from'], $y) : '';
    $to = $t['to'] ? sprintf('%02d.%02d.%d', last_day($y, $t['to']), $t['to'], $y) : '';
    // Eintritt/Austritt im Jahr berücksichtigen
    if ($e['emp_entry'] && substr($e['emp_entry'], 0, 4) == $y) $from = fmt_date($e['emp_entry']);
    if ($e['emp_exit'] && substr($e['emp_exit'], 0, 4) == $y) $to = fmt_date($e['emp_exit']);

    $p = new MiniPdf();
    $p->title = "Lohnausweis $y " . $e['emp_name'];
    $p->addPage();
    $L = 15; $R = 195; $AMT = 190;
    $box = function (float $x, float $y0, bool $checked) use ($p) {
        $p->line($x, $y0, $x + 3.6, $y0, 0.25); $p->line($x, $y0 + 3.6, $x + 3.6, $y0 + 3.6, 0.25);
        $p->line($x, $y0, $x, $y0 + 3.6, 0.25); $p->line($x + 3.6, $y0, $x + 3.6, $y0 + 3.6, 0.25);
        if ($checked) { $p->font('B', 9); $p->text($x + 0.7, $y0 + 3.1, 'X'); }
    };
    $small = function (float $x, float $y0, string $txt, float $sz = 6.3) use ($p) { $p->font('', $sz); $p->color(.3, .3, .3); $p->text($x, $y0, $txt); $p->color(0, 0, 0); };

    // Kopf A/B
    $p->font('B', 9); $p->text($L, 16, 'A'); $box($L + 5, 13.3, true);
    $p->font('B', 10); $p->text($L + 11, 16, 'Lohnausweis – Certificat de salaire – Certificato di salario');
    $p->font('B', 9); $p->text($L, 22, 'B'); $box($L + 5, 19.3, false);
    $p->font('', 8.5); $p->text($L + 11, 22, 'Rentenbescheinigung – Attestation de rentes – Attestazione delle rendite');

    // C: AHV-Nr / Geburtsdatum
    $p->font('B', 9); $p->text($L, 31, 'C');
    $small($L + 5, 28, 'AHV-Nr. – No AVS – N. AVS');
    $p->font('', 10); $p->text($L + 5, 33, $e['emp_ahv']);
    $small($L + 50, 28, 'Geburtsdatum – Date de naissance – Data di nascita');
    $p->font('', 10); $p->text($L + 50, 33, fmt_date($e['emp_birth']));
    // F/G
    $box(120, 26.5, false); $small(125, 29, 'F  Unentgeltliche Beförderung zwischen Wohn- und Arbeitsort');
    $box(120, 31.5, false); $small(125, 34, 'G  Kantinenverpflegung / Lunch-Checks');
    // D/E
    $p->font('B', 9); $p->text($L, 42, 'D');
    $small($L + 5, 39, 'Jahr – Année – Anno'); $p->font('B', 10); $p->text($L + 5, 44, (string)$y);
    $p->font('B', 9); $p->text($L + 30, 42, 'E');
    $small($L + 35, 39, 'von – du – dal'); $p->font('', 10); $p->text($L + 35, 44, $from);
    $small($L + 62, 39, 'bis – au – al'); $p->font('', 10); $p->text($L + 62, 44, $to);
    // H: Adresse
    $p->font('B', 9); $p->text(118, 48, 'H');
    $p->font('', 10.5);
    $p->text(124, 52, $e['emp_name']);
    $p->text(124, 57, $e['emp_street']);
    $p->text(124, 62, $e['emp_zip'] . ' ' . $e['emp_city']);

    // Ziffern
    $yy = 76;
    $p->line($L, $yy - 5, $R, $yy - 5, 0.4);
    $p->font('B', 7); $p->text($AMT, $yy - 6.2, 'CHF', 'R');
    $row = function (string $nr, string $de, string $fr, ?float $val, string $sign = '+', bool $bold = false, string $art = '') use ($p, &$yy, $L, $R, $AMT) {
        $p->font($bold ? 'B' : '', 8.5); $p->text($L, $yy, $nr);
        $p->font($bold ? 'B' : '', 8.5); $p->text($L + 12, $yy, $de);
        $p->font('I', 6.3); $p->color(.4, .4, .4); $p->text($L + 12, $yy + 3, $fr); $p->color(0, 0, 0);
        if ($art !== '') { $p->font('', 7.5); $p->text(118, $yy, $art); }
        $p->font('', 8.5); $p->text($AMT + 4, $yy, $sign);
        $p->font($bold ? 'B' : '', 9.5); $p->text($AMT, $yy, $val === null || abs($val) < 0.005 ? '' : number_format($val, 2, '.', '’'), 'R');
        $p->line($L, $yy + 4.2, $R, $yy + 4.2, 0.1, 0.75);
        $yy += 7.6;
    };
    $row('1.', 'Lohn soweit nicht unter Ziffer 2–7 aufzuführen / Rente', 'Salaire qui ne concerne pas les chiffres 2 à 7 / Rente', $t['gross']);
    $row('2.1', 'Gehaltsnebenleistungen: Verpflegung, Unterkunft', 'Prestations salariales accessoires: pension, logement', null);
    $row('2.2', 'Privatanteil Geschäftsfahrzeug', 'Part privée voiture de service', null);
    $row('2.3', 'Andere', 'Autres', null);
    $row('3.', 'Unregelmässige Leistungen', 'Prestations non périodiques', null);
    $row('4.', 'Kapitalleistungen', 'Prestations en capital', null);
    $row('5.', 'Beteiligungsrechte gemäss Beiblatt', 'Droits de participation selon annexe', null);
    $row('6.', 'Verwaltungsratsentschädigungen', 'Indemnités des membres de l\'administration', null);
    $row('7.', 'Andere Leistungen', 'Autres prestations', null);
    $row('8.', 'Bruttolohn total / Rente', 'Salaire brut total / Rente', $t['gross'], '=', true);
    $row('9.', 'Beiträge AHV/IV/EO/ALV/NBUV', 'Cotisations AVS/AI/APG/AC/AANP', $z9, '–');
    $row('10.1', 'Berufliche Vorsorge 2. Säule: Ordentliche Beiträge', 'Prévoyance professionnelle 2e pilier: cotisations ordinaires', null, '–');
    $row('10.2', 'Berufliche Vorsorge 2. Säule: Beiträge für den Einkauf', 'Prévoyance professionnelle 2e pilier: rachat', null, '–');
    $row('11.', 'Nettolohn / Rente – in die Steuererklärung übertragen', 'Salaire net / Rente – à reporter sur la déclaration d\'impôt', $net, '=', true);
    $row('12.', 'Quellensteuerabzug', 'Retenue de l\'impôt à la source', null, '');
    $row('13.1.1', 'Effektive Spesen: Reise, Verpflegung, Übernachtung', 'Frais effectifs: voyage, repas, nuitées', null, '');
    $row('13.1.2', 'Effektive Spesen: Übrige', 'Frais effectifs: autres', $t['spesen'], '', false, $t['spesen'] > 0 ? 'Art: Auslagen / Fahrspesen' : '');
    $row('13.2', 'Pauschalspesen: Repräsentation / Auto / Übrige', 'Frais forfaitaires: représentation / voiture / autres', null, '');
    $row('13.3', 'Beiträge an die Weiterbildung', 'Contributions au perfectionnement', null, '');
    $row('14.', 'Weitere Gehaltsnebenleistungen', 'Autres prestations salariales accessoires', null, '');

    // 15 Bemerkungen
    $yy += 2;
    $p->font('B', 8.5); $p->text($L, $yy, '15.');
    $p->font('', 8.5); $p->text($L + 12, $yy, 'Bemerkungen – Observations – Osservazioni');
    $remark = trim(($e['emp_grade'] ? number_format((float)$e['emp_grade'], 2, '.', '') . '%-Stelle. ' : '')
        . ($t['tax'] > 0 ? 'Steuer im vereinfachten Abrechnungsverfahren abgerechnet (CHF ' . number_format($t['tax'], 2, '.', '’') . ').' : ''));
    $p->font('', 9); $p->wrap($L + 12, $yy + 5.5, 165, $remark, 4.4);
    $yy += 16;

    // I: Ort, Datum, Arbeitgeber
    $p->line($L, $yy - 4, $R, $yy - 4, 0.4);
    $p->font('B', 9); $p->text($L, $yy + 2, 'I');
    $small($L + 5, $yy, 'Ort und Datum – Lieu et date – Luogo e data');
    $p->font('', 10); $p->text($L + 5, $yy + 6, $s['employer_city'] . ', ' . fmt_date($issueDate ?: date('Y-m-d')));
    $small(105, $yy, 'Die Richtigkeit und Vollständigkeit bestätigt, inkl. genauer');
    $small(105, $yy + 2.7, 'Anschrift und Telefonnummer des Arbeitgebers – Certifié exact et complet');
    $p->font('B', 9.5); $p->text(105, $yy + 10, $s['employer_name']);
    $p->font('', 9);
    $p->text(105, $yy + 14.5, $s['employer_street']);
    $p->text(105, $yy + 19, $s['employer_zip'] . ' ' . $s['employer_city']);
    if ($s['employer_phone']) $p->text(105, $yy + 23.5, 'Tel. ' . $s['employer_phone']);

    $p->font('', 6.3); $p->color(.5, .5, .5);
    $p->text($L, 290, 'Form. 11 · Lohnausweis nach Wegleitung der ESTV · erstellt am ' . date('d.m.Y') . ' · AHV-pflichtiger Lohn ' . number_format($t['gross'], 2, '.', '’'));
    $p->color(0, 0, 0);
    return $p->output();
}

/** Arbeitszeitrapport für einen Monat oder ein ganzes Jahr (jeder Tag einzeln) */
function hours_pdf(array $e, int $y, ?int $m = null): string
{
    require_once __DIR__ . '/pdf_style.php';
    $e = emp_at($e, $y, $m ?? 12);
    $s = all_settings();
    $lang = doc_lang($e);
    $months = $m ? [$m] : range(1, 12);
    $p = new MiniPdf();
    $title = ($m ? dt_month($m) . ' ' : '') . $y;
    $AZ = dt('Arbeitszeiten');
    $p->title = $AZ . ' ' . $title . ' ' . $e['emp_name'];

    // Daten sammeln
    $data = []; $tot = ['h' => 0.0, 'v' => 0, 'x' => 0.0];
    foreach ($months as $mm) {
        $rows = entries_for($e['id'], $y, $mm);
        $mh = 0.0; $mx = 0.0; $mv = 0;
        foreach ($rows as $r) { $mh += (float)$r['hours']; $mx += exp_counts($r) ? (float)$r['expense'] : 0; if ((float)$r['hours'] > 0) $mv++; }
        $data[$mm] = [$rows, $mh, $mv, $mx];
        $tot['h'] += $mh; $tot['x'] += $mx; $tot['v'] += $mv;
    }
    $sub = $e['emp_name'] . ($e['emp_ahv'] ? '  ·  AHV ' . $e['emp_ahv'] : '');
    $first = true;
    $newPage = function () use ($p, $s, $title, $sub, $AZ, &$first) {
        if (!$first) pdf_foot($p, $AZ . ' ' . $title);
        $p->addPage();
        if ($first) { $first = false; return pdf_head($p, $s, $AZ, $AZ . ' ' . $title, $sub); }
        pc($p, PC_ACC); $p->rect(0, 0, 210, 2.2, -1);
        pc($p, PC_MUT); $p->font('', 8); $p->text(PDF_X, 14, $AZ . ' ' . $title . '  ·  ' . $sub); pc($p, PC_INK);
        return 24.0;
    };
    $yy = $newPage();
    $yy = pdf_kpis($p, $yy, [
        [dt('Einsätze'), (string)$tot['v']],
        [dt('Ø pro Einsatz'), $tot['v'] ? pdf_num($tot['h'] / $tot['v']) . ' ' . dt('Std.') : '–'],
        [dt('Auslagen'), $tot['x'] ? 'CHF ' . pdf_num($tot['x']) : '–'],
        [dt('Stunden'), pdf_num($tot['h']), '', true],
    ]);
    if (!$m) {
        $labels = array_map(fn($mm) => mb_substr(dt_month($mm), 0, 3), range(1, 12));
        $vals = array_map(fn($mm) => round($data[$mm][1], 2), range(1, 12));
        $yy = pdf_section($p, $yy, dt('Stunden pro Monat'));
        pdf_bars($p, PDF_X, $yy - 2, PDF_W, 42, $labels, $vals, -1, '%.1f');
        $yy += 46;
    }
    $cols = [[dt('Datum'), 30, 'L'], [dt('Von'), 17, 'L'], [dt('Bis'), 17, 'L'], [dt('Pause'), 16, 'R'], [dt('Std.'), 18, 'R'], [dt('Auslagen'), 22, 'R'], [dt('Bemerkung'), 50, 'L']];
    $brk = function () use ($newPage) { return $newPage(); };
    foreach ($months as $mm) {
        [$rows, $mh, $mv, $mx] = $data[$mm];
        if (!$rows && !$m) continue;
        if ($yy > 235) $yy = $brk();
        if (!$m) $yy = pdf_section($p, $yy + 2, dt_month($mm), '', $mv . ' ' . dt('Einsätze') . ' · ' . pdf_num($mh) . ' ' . dt('Std.'));
        $tr = [];
        foreach ($rows as $r) {
            $t = strtotime($r['date']);
            $note = trim(($r['note'] ?? '') . ((float)$r['expense'] && $r['expense_note'] ? ' (' . $r['expense_note'] . ')' : '') . (($r['receipt'] ?? '') ? ' ' . dt('[Beleg]') : '') . (($r['exp_status'] ?? '') === 'pending' ? ' ' . dt('[Spesen offen]') : (($r['exp_status'] ?? '') === 'rejected' ? ' ' . dt('[Spesen abgelehnt]') : '')));
            $tr[] = [dt_wd((int)date('N', $t)) . ' ' . date('d.m.Y', $t), (string)$r['time_from'], (string)$r['time_to'], $r['pause_min'] ? $r['pause_min'] . "'" : '', pdf_num((float)$r['hours']), (float)$r['expense'] ? pdf_num((float)$r['expense']) : '', $note];
        }
        if (!$tr) $tr[] = ['_note' => dt('Keine Einträge.')];
        $tr[] = ['_total' => [dt('Total') . ($m ? '' : ' ' . dt_month($mm)), '', '', '', pdf_num($mh), $mx ? pdf_num($mx) : '', $mv . ' ' . dt('Einsätze')]];
        pdf_table($p, $yy, $cols, $tr, ['size' => 8.2, 'rowh' => 5.9, 'boldCol' => 4, 'mutCol' => 6, 'onBreak' => $brk]);
        $yy += 2;
    }
    if (!$m) {
        if ($yy > 200) $yy = $brk();
        $yy = pdf_section($p, $yy + 2, dt('Zusammenfassung') . ' ' . $y);
        $sr = [];
        foreach (range(1, 12) as $mm) { [, $mh, $mv, $mx] = $data[$mm]; if ($mv || $mh) $sr[] = [dt_month($mm), (string)$mv, pdf_num($mh), $mv ? pdf_num($mh / $mv) : '', $mx ? pdf_num($mx) : '']; }
        $sr[] = ['_total' => [dt('Total') . ' ' . $y, (string)$tot['v'], pdf_num($tot['h']), $tot['v'] ? pdf_num($tot['h'] / $tot['v']) : '', $tot['x'] ? pdf_num($tot['x']) : '']];
        pdf_table($p, $yy, [[dt('Monat'), 50, 'L'], [dt('Einsätze'), 28, 'R'], [dt('Stunden'), 30, 'R'], [dt('Ø Std.'), 30, 'R'], [dt('Auslagen'), 32, 'R']], $sr, ['size' => 8.4, 'boldCol' => 2, 'onBreak' => $brk]);
    }
    pdf_foot($p, $AZ . ' ' . $title . ' · ' . $e['emp_name']);
    return $p->output();
}

/**
 * Abrechnungsdaten vollständig machen – bei übernommenen Monaten werden
 * die Lohnarten aus den Summen rekonstruiert und Arbeitgeber/Person ergänzt.
 */
function payslip_data_full(array $row): array
{
    $d = json_decode($row['data'], true) ?: [];
    $e = employee((int)$row['employee_id']);
    $s = all_settings();
    if (empty($d['employer'])) $d['employer'] = array_intersect_key($s, array_flip(['employer_name', 'employer_street', 'employer_zip', 'employer_city', 'employer_phone', 'employer_iban', 'employer_bic', 'sva_member_no']));
    if (empty($d['employee']) && $e) $d['employee'] = array_intersect_key($e, array_flip(['id', 'emp_name', 'emp_sex', 'emp_street', 'emp_zip', 'emp_city', 'emp_iban', 'emp_ahv', 'emp_birth', 'emp_grade', 'emp_entry', 'emp_job', 'emp_lang']));
    if (empty($d['lines']) && !empty($d['imported'])) {
        $hours = (float)$d['hours'];
        $base = (float)$d['base']; $gross = (float)$d['gross'];
        $rate = $hours > 0 ? round($base / $hours, 2) : 0;
        $pct = fn(float $a, float $b) => $b > 0 ? round($a / $b * 100, 2) : null;
        $d['lines'] = [['1005', 'Stundenlohn', $rate, null, $hours, $base, 'lohn']];
        if ((float)$d['vac']) $d['lines'][] = ['1160', 'Ferienvergütung', $base, $pct((float)$d['vac'], $base), null, (float)$d['vac'], 'lohn'];
        foreach ([['5010', 'AHV/IV/EO-Beitrag', 'ahv'], ['5020', 'ALV-Beitrag', 'alv'], ['5060', 'Steuerabzug (vereinfachtes Verfahren)', 'tax']] as [$c, $l, $k])
            if ((float)$d[$k]) $d['lines'][] = [$c, $l, $gross, $pct((float)$d[$k], $gross), null, -(float)$d[$k], 'abzug'];
        $d['visits'] = $d['visits'] ?? 0;
        $d['entries'] = $d['entries'] ?? [];
    }
    return $d;
}

/** Spesenabrechnung für einen Monat oder ein Jahr, mit Quittungen im Anhang */
function spesen_pdf(array $e, int $y, ?int $m = null): string
{
    $e = emp_at($e, $y, $m ?? 12);
    $s = all_settings();
    doc_lang($e);
    $from = sprintf('%04d-%02d-01', $y, $m ?: 1);
    $to = sprintf('%04d-%02d-%02d', $y, $m ?: 12, last_day($y, $m ?: 12));
    $st = db()->prepare("SELECT * FROM entries WHERE employee_id=? AND date BETWEEN ? AND ? AND expense <> 0 AND COALESCE(exp_status, 'approved') = 'approved' ORDER BY date");
    $st->execute([$e['id'], $from, $to]);
    $items = $st->fetchAll();
    // Pauschalen und Spesen-Positionen aus den Abrechnungen
    $flat = [];
    $ps = db()->prepare('SELECT * FROM payslips WHERE employee_id=? AND year=?' . ($m ? ' AND month=?' : '') . ' ORDER BY month');
    $ps->execute($m ? [$e['id'], $y, $m] : [$e['id'], $y]);
    foreach ($ps as $r) {
        foreach (norm_lines((json_decode($r['data'], true) ?: [])['lines'] ?? []) as $l)
            if ($l[6] === 'spesen' && $l[0] !== '6120') $flat[] = [dt_month((int)$r['month']), dt($l[1]), (float)$l[5]];
    }
    // Spesen-Positionen offener Monate
    $xq = db()->prepare("SELECT * FROM extras WHERE employee_id=? AND year=? AND kind='spesen'" . ($m ? ' AND month=?' : ''));
    $xq->execute($m ? [$e['id'], $y, $m] : [$e['id'], $y]);
    foreach ($xq as $x) if (!payslip_for($e['id'], $y, (int)$x['month'])) $flat[] = [dt_month((int)$x['month']), $x['label'] ?: dt('Spesen'), (float)$x['amount']];

    $p = new MiniPdf();
    $title = dt('Spesenabrechnung') . ' ' . ($m ? dt_month($m) . ' ' : '') . $y;
    $p->title = $title . ' ' . $e['emp_name'];
    $p->addPage();
    $p->color(0.06, 0.46, 0.43); $p->rect(0, 0, 210, 4, -1); $p->color(0, 0, 0);
    $p->font('B', 15); $p->text(20, 20, $title);
    $p->font('', 9.5);
    $p->text(20, 28, $e['emp_name'] . ($e['emp_iban'] ? ' · ' . iban_fmt($e['emp_iban']) : ''));
    $p->text(20, 33, dt('Arbeitgeber') . ': ' . $s['employer_name'] . ', ' . $s['employer_street'] . ', ' . $s['employer_zip'] . ' ' . $s['employer_city']);
    $yy = 46;
    $p->rect(18, $yy - 4.6, 174, 7, 0.93);
    $p->font('B', 8.5);
    $p->text(20, $yy, dt('Nr.')); $p->text(30, $yy, dt('Datum')); $p->text(55, $yy, dt('Beschreibung')); $p->text(150, $yy, dt('Beleg')); $p->text(190, $yy, 'CHF', 'R');
    $yy += 7;
    $total = 0.0; $n = 0;
    foreach ($items as $it) {
        if ($yy > 270) { $p->addPage(); $yy = 22; }
        $n++;
        $p->font('', 9);
        $p->text(20, $yy, (string)$n);
        $p->text(30, $yy, fmt_date($it['date']));
        $p->text(55, $yy, mb_strimwidth(($it['expense_note'] ?: dt('Auslagen')) . ($it['note'] ? ' – ' . $it['note'] : ''), 0, 60, '…'));
        $p->text(150, $yy, $it['receipt'] ? dt('Beleg') . ' ' . $n : dt('fehlt'));
        $p->text(190, $yy, pdf_num((float)$it['expense']), 'R');
        $p->line(20, $yy + 1.8, 190, $yy + 1.8, 0.1, 0.85);
        $yy += 6;
        $total += (float)$it['expense'];
    }
    foreach ($flat as [$mon, $label, $amt]) {
        if ($yy > 270) { $p->addPage(); $yy = 22; }
        $p->font('', 9);
        $p->text(30, $yy, $mon);
        $p->text(55, $yy, mb_strimwidth($label, 0, 60, '…'));
        $p->text(150, $yy, dt('Pauschale'));
        $p->text(190, $yy, pdf_num($amt), 'R');
        $p->line(20, $yy + 1.8, 190, $yy + 1.8, 0.1, 0.85);
        $yy += 6;
        $total += $amt;
    }
    if (!$items && !$flat) { $p->font('I', 9); $p->text(20, $yy, dt('Keine Spesen in diesem Zeitraum.')); $yy += 6; }
    $p->line(18, $yy - 3.4, 192, $yy - 3.4, 0.35);
    $p->font('B', 10); $p->text(20, $yy + 1.5, dt('Total Spesen')); $p->text(190, $yy + 1.5, 'CHF ' . pdf_num($total), 'R');
    $yy += 10;
    $p->font('', 8); $p->color(.35, .35, .35);
    $p->wrap(20, $yy, 170, dt('spesen_note'), 4);
    $p->color(0, 0, 0);

    // Belege anhängen (Bilder eingebettet, PDF-Belege als Hinweis)
    $n = 0;
    foreach ($items as $it) {
        $n++;
        if (!$it['receipt']) continue;
        $file = receipt_dir() . '/' . $it['receipt'];
        if (!is_file($file)) continue;
        $p->addPage();
        $p->font('B', 11); $p->text(20, 18, dt('Beleg') . ' ' . $n . ' · ' . fmt_date($it['date']) . ' · CHF ' . pdf_num((float)$it['expense']));
        $p->font('', 9); $p->color(.35, .35, .35); $p->text(20, 23.5, mb_strimwidth($it['expense_note'] ?: dt('Auslagen'), 0, 90, '…')); $p->color(0, 0, 0);
        $ok = str_ends_with($it['receipt'], '.pdf') ? false : $p->image((string)file_get_contents($file), 20, 30, 170, 250);
        if (!$ok) {
            $p->font('', 10);
            $p->wrap(20, 40, 170, dt('beleg_pdf', ['ext' => strtoupper(pathinfo($file, PATHINFO_EXTENSION)), 'name' => $it['receipt_name'] ?: $it['receipt']]), 5);
        }
    }
    return $p->output();
}
